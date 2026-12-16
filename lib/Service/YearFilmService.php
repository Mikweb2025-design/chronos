<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\BackgroundJob\RenderJob;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Db\Project;
use OCA\Chronos\Db\ProjectMapper;
use OCA\Chronos\Notification\Notifier;
use OCA\Chronos\YearFilm\YearFilmSchedule;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\Config\IUserConfig;
use OCP\Config\ValueType;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IDateTimeZone;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;

/**
 * The automatic "year in review" film.
 *
 * Everything here works on the user's own indexed media only and never calls
 * out of the server. The schedule rules live in YearFilmSchedule (pure); this
 * class is the glue to preferences, the project table, the render queue and
 * notifications.
 *
 * State per user is kept in Nextcloud user preferences (app `chronos`, keys
 * `yearfilm_*`), which core deletes with the account; forgetUser() also removes
 * the films and files, because those are not preferences.
 *
 * The marker that makes the job idempotent is `yearfilm_done_year`: it is set
 * in the same step that inserts the project, before anything is rendered.
 */
class YearFilmService {
	/** Projects created per job run (previews are cheap, renders are serialised separately). */
	public const MAX_USERS_PER_RUN = 3;
	/** A render that has not reported progress for this long is treated as dead. */
	private const STALE_RENDER_SECONDS = 10800;

	private const K_ENABLED = 'yearfilm_enabled';
	private const K_MONTH = 'yearfilm_month';
	private const K_DAY = 'yearfilm_day';
	private const K_SKIP = 'yearfilm_skip_year';
	private const K_DONE = 'yearfilm_done_year';
	private const K_MANUAL = 'yearfilm_last_manual';
	private const K_PENDING = 'yearfilm_pending';
	private const K_LAST = 'yearfilm_last_project';
	private const K_CHECK_AT = 'yearfilm_check_at';
	private const K_CHECK_YEAR = 'yearfilm_check_year';
	private const K_ERROR = 'yearfilm_error';
	private const ALL_KEYS = [
		self::K_ENABLED, self::K_MONTH, self::K_DAY, self::K_SKIP, self::K_DONE, self::K_MANUAL,
		self::K_PENDING, self::K_LAST, self::K_CHECK_AT, self::K_CHECK_YEAR, self::K_ERROR,
	];

	public function __construct(
		private IUserConfig $userConfig,
		private IUserManager $userManager,
		private IDateTimeZone $dateTimeZone,
		private ITimeFactory $time,
		private MediaMapper $media,
		private ProjectMapper $projects,
		private StoryboardService $storyboards,
		private CapabilityService $capabilities,
		private SettingsService $settings,
		private IJobList $jobList,
		private INotificationManager $notifications,
		private IFactory $l10nFactory,
		private IRootFolder $rootFolder,
		private LoggerInterface $logger,
	) {
	}

	// ----- preferences ---------------------------------------------------

	/**
	 * @return array{enabled: bool, month: int, day: int, skipYear: int, doneYear: int}
	 */
	public function prefs(string $userId): array {
		$date = YearFilmSchedule::normalizeDate(
			$this->int($userId, self::K_MONTH, YearFilmSchedule::DEFAULT_MONTH),
			$this->int($userId, self::K_DAY, YearFilmSchedule::DEFAULT_DAY),
		);
		return [
			'enabled' => $this->userConfig->getValueBool($userId, Application::APP_ID, self::K_ENABLED, false),
			'month' => $date['month'],
			'day' => $date['day'],
			'skipYear' => $this->int($userId, self::K_SKIP, 0),
			'doneYear' => $this->int($userId, self::K_DONE, 0),
		];
	}

	/**
	 * @return array{enabled: bool, month: int, day: int}
	 */
	public function saveSettings(string $userId, ?bool $enabled, ?int $month, ?int $day): array {
		$current = $this->prefs($userId);
		if ($month !== null || $day !== null) {
			$date = YearFilmSchedule::normalizeDate($month ?? $current['month'], $day ?? $current['day']);
			$this->setInt($userId, self::K_MONTH, $date['month']);
			$this->setInt($userId, self::K_DAY, $date['day']);
		}
		if ($enabled !== null) {
			$this->retry($userId, fn () => $this->userConfig->setValueBool($userId, Application::APP_ID, self::K_ENABLED, $enabled));
			if ($enabled && !$current['enabled']) {
				// an explicit "yes" cancels an earlier "not this year"
				$this->setInt($userId, self::K_SKIP, 0);
				$this->userConfig->deleteUserConfig($userId, Application::APP_ID, self::K_ERROR);
			}
		}
		$now = $this->prefs($userId);
		return ['enabled' => $now['enabled'], 'month' => $now['month'], 'day' => $now['day']];
	}

	/** "Not this year": the next film is skipped, the following year is back on. */
	public function skipNext(string $userId, bool $undo = false): void {
		if ($undo) {
			$this->setInt($userId, self::K_SKIP, 0);
			return;
		}
		$tz = $this->timeZone($userId);
		$next = YearFilmSchedule::nextRun($this->prefs($userId), $this->time->getTime(), $tz);
		if ($next !== null) {
			$this->setInt($userId, self::K_SKIP, $next['year']);
		}
	}

	// ----- state for the UI ----------------------------------------------

	/**
	 * @return array<string, mixed>
	 */
	public function state(string $userId): array {
		$now = $this->time->getTime();
		$tz = $this->timeZone($userId);
		$prefs = $this->prefs($userId);
		$next = YearFilmSchedule::nextRun($prefs, $now, $tz);
		$manualYear = YearFilmSchedule::defaultManualYear($now, $tz);

		$last = null;
		$lastId = $this->int($userId, self::K_LAST, 0);
		if ($lastId > 0) {
			$project = $this->projects->findByIdAndUser($lastId, $userId);
			if ($project !== null) {
				$marker = $this->marker($project);
				$last = [
					'projectId' => (int)$project->getId(),
					'year' => (int)($marker['year'] ?? 0),
					'source' => (string)($marker['source'] ?? 'auto'),
					'status' => $project->getStatus(),
					'progress' => $project->getProgress(),
					'outputFileId' => $project->getOutputFileId(),
					'error' => $project->getError(),
					'createdAt' => $project->getCreatedAt(),
				];
			}
		}

		return [
			'enabled' => $prefs['enabled'],
			'month' => $prefs['month'],
			'day' => $prefs['day'],
			'skipYear' => $prefs['skipYear'],
			'next' => $next,
			'nextMedia' => $next !== null ? $this->countYear($userId, $next['year']) : null,
			'manualYear' => $manualYear,
			'manualMedia' => $this->countYear($userId, $manualYear),
			'minMedia' => YearFilmSchedule::MIN_MEDIA,
			'rendererAvailable' => $this->rendererAvailable(),
			'manualWaitSeconds' => YearFilmSchedule::manualWaitSeconds($this->int($userId, self::K_MANUAL, 0), $now),
			'last' => $last,
			'lastError' => $this->userConfig->getValueString($userId, Application::APP_ID, self::K_ERROR, ''),
			'timeZone' => $tz->getName(),
		];
	}

	// ----- manual trigger ------------------------------------------------

	/**
	 * "Generate my year film now". Same code path as the job; rate limited to
	 * once per hour per user. $admin skips the rate limit (occ).
	 *
	 * @return array{status: string, project?: Project, retryAfter?: int, count?: int, year?: int}
	 */
	public function generateNow(string $userId, ?int $year = null, bool $admin = false): array {
		$now = $this->time->getTime();
		$tz = $this->timeZone($userId);
		$year ??= YearFilmSchedule::defaultManualYear($now, $tz);
		if (!YearFilmSchedule::isValidYear($year, $now, $tz)) {
			return ['status' => 'invalid_year'];
		}
		if (!$admin) {
			$wait = YearFilmSchedule::manualWaitSeconds($this->int($userId, self::K_MANUAL, 0), $now);
			if ($wait > 0) {
				return ['status' => 'rate_limited', 'retryAfter' => $wait];
			}
		}
		if ($this->hasActiveFilm($userId)) {
			return ['status' => 'busy'];
		}
		$this->setInt($userId, self::K_MANUAL, $now);
		return $this->generate($userId, $year, 'manual');
	}

	// ----- the job -------------------------------------------------------

	/**
	 * One run of the background job: notify finished films, then make films
	 * for users who are due. Returns counters for `occ` and the log.
	 *
	 * @return array{finalized: int, created: int, skipped: int, checked: int}
	 */
	public function runDue(?int $maxUsers = null): array {
		$stats = ['finalized' => 0, 'created' => 0, 'skipped' => 0, 'checked' => 0];
		$maxUsers ??= self::MAX_USERS_PER_RUN;

		$stats['finalized'] = $this->finalizePending();

		$now = $this->time->getTime();
		$renderer = $this->rendererAvailable();
		// one render at a time: nothing new starts while a render is waiting or running
		if ($renderer && $this->projects->countActive() > 0) {
			return $stats;
		}

		foreach ($this->userConfig->searchUsersByValueBool(Application::APP_ID, self::K_ENABLED, true) as $userId) {
			$userId = (string)$userId;
			$user = $this->userManager->get($userId);
			if ($user === null) {
				$this->forgetUser($userId);
				continue;
			}
			if (!$user->isEnabled()) {
				continue;
			}
			$prefs = $this->prefs($userId);
			$year = YearFilmSchedule::dueYear($prefs, $now, $this->timeZone($userId));
			if ($year === null) {
				continue;
			}
			if (!YearFilmSchedule::shouldRecheck($this->int($userId, self::K_CHECK_YEAR, 0), $this->int($userId, self::K_CHECK_AT, 0), $year, $now)) {
				continue;
			}
			if ($this->hasActiveFilm($userId)) {
				continue;
			}

			$stats['checked']++;
			$result = $this->generate($userId, $year, 'auto');
			if ($result['status'] === 'created') {
				$stats['created']++;
			} else {
				$stats['skipped']++;
			}
			if ($result['status'] === 'created' && ($result['queued'] ?? false)) {
				break;
			}
			if ($stats['checked'] >= $maxUsers) {
				break;
			}
		}
		return $stats;
	}

	/**
	 * Create the film of $year for the user and queue its render. The one place
	 * where a year film comes into being.
	 *
	 * @return array{status: string, project?: Project, count?: int, year?: int, queued?: bool}
	 */
	public function generate(string $userId, int $year, string $source): array {
		$now = $this->time->getTime();
		$count = $this->countYear($userId, $year);
		if (!YearFilmSchedule::hasEnoughMedia($count)) {
			$this->rememberCheck($userId, $year, $now);
			return ['status' => 'too_few', 'count' => $count, 'year' => $year];
		}

		$user = $this->userManager->get($userId);
		$language = $user !== null ? $this->l10nFactory->getUserLanguage($user) : 'en';
		$params = [
			'template' => 'year',
			'year' => $year,
			'style' => 'cinema',
			'durationSeconds' => 60,
			'quality' => 'high',
			'aspect' => '16:9',
			'locale' => substr($language, 0, 2),
			'yearFilm' => ['year' => $year, 'source' => $source],
		];

		try {
			$built = $this->storyboards->buildFilm($userId, $params);
		} catch (\Throwable $e) {
			$this->rememberCheck($userId, $year, $now);
			$this->userConfig->setValueString($userId, Application::APP_ID, self::K_ERROR, mb_substr($e->getMessage(), 0, 300));
			$this->logger->warning('Chronos: Year film for ' . $userId . ' could not be planned: ' . $e->getMessage());
			return ['status' => 'failed', 'year' => $year];
		}
		if (($built['storyboard']['clips'] ?? []) === []) {
			$this->rememberCheck($userId, $year, $now);
			return ['status' => 'too_few', 'count' => $count, 'year' => $year];
		}

		$render = $this->rendererAvailable();
		$project = new Project();
		$project->setUserId($userId);
		$project->setType('film');
		$project->setTemplate('year');
		$project->setTitle((string)$built['title']);
		$project->setParams($params);
		$project->setStoryboard($built['storyboard']);
		$project->setStatus($render ? 'queued' : 'draft');
		$project->setProgress(0);
		$project->setOutputFormat('mp4');
		$project->setCreatedAt($now);
		$project->setUpdatedAt($now);
		$project = $this->projects->insert($project);

		// marker first: from here on the job never makes a second film for this year
		$done = max($year, $this->int($userId, self::K_DONE, 0));
		$this->setInt($userId, self::K_DONE, $done);
		$this->setInt($userId, self::K_LAST, (int)$project->getId());
		$this->setInt($userId, self::K_PENDING, (int)$project->getId());
		$this->userConfig->deleteUserConfig($userId, Application::APP_ID, self::K_ERROR);

		if ($render) {
			$this->jobList->add(RenderJob::class, ['projectId' => (int)$project->getId()]);
		} else {
			// preview only: nothing to wait for, the film can be opened right away
			$this->onFinished($project);
		}

		return ['status' => 'created', 'project' => $project, 'year' => $year, 'queued' => $render];
	}

	// ----- after the render ----------------------------------------------

	/** Called by RenderJob for every finished render; ignores projects that are not year films. */
	public function onRenderFinished(int $projectId): void {
		$project = $this->projects->findById($projectId);
		if ($project === null || $this->marker($project) === []) {
			return;
		}
		if (in_array($project->getStatus(), ['done', 'failed'], true)) {
			$this->onFinished($project);
		}
	}

	/** Safety net for crashed workers: finished or dead year films still get their notification. */
	public function finalizePending(): int {
		$now = $this->time->getTime();
		$count = 0;
		$pending = $this->userConfig->getValuesByUsers(Application::APP_ID, self::K_PENDING, ValueType::INT);
		foreach ($pending as $userId => $projectId) {
			$userId = (string)$userId;
			$project = $this->projects->findByIdAndUser((int)$projectId, $userId);
			if ($project === null) {
				$this->userConfig->deleteUserConfig($userId, Application::APP_ID, self::K_PENDING);
				continue;
			}
			if ($project->getStatus() === 'rendering' && $project->getUpdatedAt() < $now - self::STALE_RENDER_SECONDS) {
				$project->setStatus('failed');
				$project->setError('Render was interrupted');
				$project->setProgress(0);
				$project->setUpdatedAt($now);
				$project = $this->projects->update($project);
			}
			if (in_array($project->getStatus(), ['done', 'failed'], true)) {
				$this->onFinished($project);
				$count++;
			}
		}
		return $count;
	}

	private function onFinished(Project $project): void {
		$userId = $project->getUserId();
		$marker = $this->marker($project);
		$year = (int)($marker['year'] ?? 0);

		// clear first: a notification that fails to send must not repeat every run
		$this->userConfig->deleteUserConfig($userId, Application::APP_ID, self::K_PENDING);

		if ($project->getStatus() === 'failed') {
			$state = 'failed';
			$this->userConfig->setValueString($userId, Application::APP_ID, self::K_ERROR, (string)($project->getError() ?? ''));
		} elseif ($project->getStatus() === 'done') {
			$state = 'ready';
		} else {
			$state = 'preview';
		}

		// a render the user cancelled himself needs no "could not be rendered" note
		if ($state === 'failed' && $project->getError() === 'Cancelled by the user') {
			return;
		}

		try {
			$user = $this->userManager->get($userId);
			if ($user === null || !$user->isEnabled()) {
				return;
			}
			$old = $this->notifications->createNotification();
			$old->setApp(Application::APP_ID)->setUser($userId)->setObject('yearfilm', (string)$year);
			$this->notifications->markProcessed($old);

			$notification = $this->notifications->createNotification();
			$notification->setApp(Application::APP_ID)
				->setUser($userId)
				->setDateTime(new \DateTime())
				->setObject('yearfilm', (string)$year)
				->setSubject(Notifier::SUBJECT_YEAR_FILM, [
					'year' => $year,
					'projectId' => (int)$project->getId(),
					'state' => $state,
				]);
			$this->notifications->notify($notification);
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not send the year film notification: ' . $e->getMessage());
		}
	}

	// ----- account deletion ----------------------------------------------

	/** Everything the year film feature keeps about a user: preferences, films, rendered files. */
	public function forgetUser(string $userId): void {
		try {
			foreach ($this->projects->findByUser($userId, 'film', 1000) as $project) {
				if ($this->marker($project) === [] || $project->getOutputFileId() === null) {
					continue;
				}
				try {
					$node = $this->rootFolder->getUserFolder($userId)->getFirstNodeById((int)$project->getOutputFileId());
					if ($node instanceof File) {
						$node->delete();
					}
				} catch (\Throwable $e) {
					// the account's files may already be gone
				}
			}
			$this->projects->deleteByUser($userId);
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not remove the films of ' . $userId . ': ' . $e->getMessage());
		}
		foreach (self::ALL_KEYS as $key) {
			try {
				$this->userConfig->deleteUserConfig($userId, Application::APP_ID, $key);
			} catch (\Throwable $e) {
				$this->logger->debug('Chronos: Could not delete preference ' . $key . ': ' . $e->getMessage());
			}
		}
		try {
			$n = $this->notifications->createNotification();
			$n->setApp(Application::APP_ID)->setUser($userId);
			$this->notifications->markProcessed($n);
		} catch (\Throwable $e) {
			$this->logger->debug('Chronos: Could not clear notifications: ' . $e->getMessage());
		}
	}

	// ----- helpers -------------------------------------------------------

	public function rendererAvailable(): bool {
		return $this->capabilities->detectFfmpeg()['available'] || $this->capabilities->detectExApp();
	}

	private function hasActiveFilm(string $userId): bool {
		$lastId = $this->int($userId, self::K_LAST, 0);
		if ($lastId <= 0) {
			return false;
		}
		$project = $this->projects->findByIdAndUser($lastId, $userId);
		return $project !== null && in_array($project->getStatus(), ['queued', 'rendering'], true);
	}

	private function countYear(string $userId, int $year): int {
		$bounds = YearFilmSchedule::yearBoundsUtc($year);
		return $this->media->countInRange($userId, $bounds['from'], $bounds['to'], $this->settings->getFilmFolder());
	}

	private function rememberCheck(string $userId, int $year, int $now): void {
		$this->setInt($userId, self::K_CHECK_YEAR, $year);
		$this->setInt($userId, self::K_CHECK_AT, $now);
	}

	private function timeZone(string $userId): \DateTimeZone {
		return $this->dateTimeZone->getTimeZone($this->time->getTime(), $userId);
	}

	private function setInt(string $userId, string $key, int $value): void {
		$this->retry($userId, fn () => $this->userConfig->setValueInt($userId, Application::APP_ID, $key, $value));
	}

	/**
	 * Two requests that create the same preference at the same moment make the
	 * second insert fail (the settings page saves day and month together).
	 * The row exists after that, so one retry with a fresh cache succeeds.
	 */
	private function retry(string $userId, callable $write): void {
		try {
			$write();
		} catch (\Throwable $e) {
			$this->userConfig->clearCache($userId, true);
			$write();
		}
	}

	private function int(string $userId, string $key, int $default): int {
		return $this->userConfig->getValueInt($userId, Application::APP_ID, $key, $default);
	}

	/**
	 * @return array{year?: int, source?: string}
	 */
	private function marker(Project $project): array {
		$marker = $project->getParams()['yearFilm'] ?? null;
		return is_array($marker) ? $marker : [];
	}
}
