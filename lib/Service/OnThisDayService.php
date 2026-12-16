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
use OCA\Chronos\OnThisDay\OnThisDayRules;
use OCA\Chronos\YearFilm\YearFilmSchedule;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\Config\IUserConfig;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IDateTimeZone;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;

/**
 * "On this day": the photos and videos of today's calendar date (one day
 * either side) in earlier years, from the metadata index only.
 *
 * What it promises
 *  - It reads the media index, never the files, except to check that a file
 *    can still be opened by the user before it is shown (and never for the
 *    notification job, which only counts index rows).
 *  - It never leaves the folders the user chose for the index, never shows
 *    the films Chronos wrote itself and never lists a file the user cannot read.
 *  - A year is shown only with at least three items.
 *  - The film of a day goes through the normal project and render queue:
 *    one render at a time per user and one film per hour.
 *
 * State per user lives in Nextcloud user preferences (app `chronos`, keys
 * `otd_*`), which core removes with the account.
 */
class OnThisDayService {
	private const K_CARD = 'otd_card';
	private const K_NOTIFY = 'otd_notify';
	private const K_HOUR = 'otd_hour';
	private const K_EXCLUDED = 'otd_excluded';
	private const K_LAST = 'otd_last_notified';
	private const K_FILM_AT = 'otd_last_film';
	private const ALL_KEYS = [self::K_CARD, self::K_NOTIFY, self::K_HOUR, self::K_EXCLUDED, self::K_LAST, self::K_FILM_AT];

	/** Users handled per job run; everybody else is picked up by the next run. */
	public const MAX_USERS_PER_RUN = 200;
	/** Rows looked at per verification pass (file lookups are the only costly part). */
	private const VERIFY_LIMIT = 60;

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
	 * @return array{card: bool, notify: bool, hour: int, excluded: list<string>}
	 */
	public function prefs(string $userId): array {
		return [
			'card' => $this->userConfig->getValueBool($userId, Application::APP_ID, self::K_CARD, true),
			'notify' => $this->userConfig->getValueBool($userId, Application::APP_ID, self::K_NOTIFY, false),
			'hour' => OnThisDayRules::normalizeHour($this->userConfig->getValueInt($userId, Application::APP_ID, self::K_HOUR, OnThisDayRules::DEFAULT_HOUR)),
			'excluded' => OnThisDayRules::normalizeExcluded($this->userConfig->getValueString($userId, Application::APP_ID, self::K_EXCLUDED, '')),
		];
	}

	/**
	 * @return array{card: bool, notify: bool, hour: int, excluded: list<string>}
	 */
	public function saveSettings(string $userId, ?bool $card, ?bool $notify, ?int $hour): array {
		if ($card !== null) {
			$this->retry($userId, fn () => $this->userConfig->setValueBool($userId, Application::APP_ID, self::K_CARD, $card));
		}
		if ($notify !== null) {
			$this->retry($userId, fn () => $this->userConfig->setValueBool($userId, Application::APP_ID, self::K_NOTIFY, $notify));
		}
		if ($hour !== null) {
			$value = OnThisDayRules::normalizeHour($hour);
			$this->retry($userId, fn () => $this->userConfig->setValueInt($userId, Application::APP_ID, self::K_HOUR, $value));
		}
		return $this->prefs($userId);
	}

	/**
	 * "Do not show this day": the date leaves the card and the notification.
	 *
	 * @return list<string> the excluded dates
	 */
	public function setExcluded(string $userId, string $date, bool $exclude): array {
		$parsed = OnThisDayRules::parseDate($date, 0, new \DateTimeZone('UTC'));
		$key = OnThisDayRules::key($parsed['month'], $parsed['day']);
		$list = $this->prefs($userId)['excluded'];
		$list = $exclude ? array_merge($list, [$key]) : array_values(array_diff($list, [$key]));
		$list = OnThisDayRules::normalizeExcluded($list);
		$json = json_encode($list);
		$this->retry($userId, fn () => $this->userConfig->setValueString($userId, Application::APP_ID, self::K_EXCLUDED, (string)$json));
		return $list;
	}

	// ----- the memories of a day -----------------------------------------

	/**
	 * Everything the card and the page need.
	 *
	 * @param string|null $date 'MM-DD', null = today in the user's time zone
	 * @param int $perYear items returned per year
	 * @return array<string, mixed>
	 */
	public function memories(string $userId, ?string $date = null, int $perYear = 24): array {
		$now = $this->time->getTime();
		$tz = $this->timeZone($userId);
		$day = OnThisDayRules::parseDate($date, $now, $tz);
		$key = OnThisDayRules::key($day['month'], $day['day']);
		$todayKey = $this->todayKey($now, $tz);
		$prefs = $this->prefs($userId);
		$excluded = in_array($key, $prefs['excluded'], true);
		$currentYear = YearFilmSchedule::localYear($now, $tz);

		$years = [];
		if (!$excluded || $date !== null) {
			$years = $this->verify($userId, $this->groupedYears($userId, $day['month'], $day['day'], $currentYear, 60), $perYear);
		}
		$total = 0;
		$out = [];
		foreach ($years as $year) {
			$total += $year['count'];
			$out[] = [
				'year' => $year['year'],
				'yearsAgo' => $currentYear - $year['year'],
				'count' => $year['count'],
				'items' => array_map(static fn (array $row): array => [
					'fileId' => $row['fileId'],
					'kind' => $row['kind'],
					'takenAt' => $row['takenAt'],
				], array_slice($year['items'], 0, $perYear)),
			];
		}

		return [
			'date' => ['month' => $day['month'], 'day' => $day['day'], 'key' => $key],
			'isToday' => $key === $todayKey,
			'excluded' => $excluded,
			'settings' => $prefs,
			'years' => $out,
			'total' => $total,
			'minPerYear' => OnThisDayRules::MIN_PER_YEAR,
			'rendererAvailable' => $this->rendererAvailable(),
			'filmWaitSeconds' => YearFilmSchedule::manualWaitSeconds($this->userConfig->getValueInt($userId, Application::APP_ID, self::K_FILM_AT, 0), $now),
			'busy' => $this->projects->countActiveByUser($userId) > 0,
			'timeZone' => $tz->getName(),
		];
	}

	/**
	 * Index only: years of a day with enough items, no file is opened.
	 *
	 * @return list<array{year: int, count: int, items: list<array<string, mixed>>}>
	 */
	public function groupedYears(string $userId, int $month, int $day, int $currentYear, int $perYear): array {
		$stats = $this->media->stats($userId);
		if ($stats['count'] === 0) {
			return [];
		}
		$earliest = (int)gmdate('Y', max(0, $stats['min']));
		$windows = OnThisDayRules::windows($month, $day, $currentYear, $earliest);
		$rows = $this->media->findInWindows($userId, $windows);
		$chosen = $this->settings->getMediaFolders($userId);
		$filmFolder = $this->settings->getFilmFolder();
		$rows = array_values(array_filter($rows, static fn (array $row): bool => OnThisDayRules::pathAllowed($row['path'], $chosen, $filmFolder)));
		return OnThisDayRules::groupByYear($rows, $windows, $perYear);
	}

	/**
	 * Drops what the user cannot open (deleted, unshared, storage gone) and
	 * the years that fall below the minimum without it.
	 *
	 * @param list<array{year: int, count: int, items: list<array<string, mixed>>}> $years
	 * @return list<array{year: int, count: int, items: list<array<string, mixed>>}>
	 */
	private function verify(string $userId, array $years, int $keep): array {
		if ($years === []) {
			return [];
		}
		try {
			$home = $this->rootFolder->getUserFolder($userId);
		} catch (\Throwable) {
			return [];
		}
		$out = [];
		foreach ($years as $year) {
			$valid = [];
			$checked = 0;
			foreach ($year['items'] as $row) {
				if ($checked >= self::VERIFY_LIMIT) {
					break;
				}
				$checked++;
				if ($this->readable($home, (int)$row['fileId'])) {
					$valid[] = $row;
				}
			}
			// the real total: rows checked and found readable, plus the rows never looked at
			$count = count($valid) + max(0, $year['count'] - $checked);
			if ($count < OnThisDayRules::MIN_PER_YEAR || $valid === []) {
				continue;
			}
			$out[] = ['year' => $year['year'], 'count' => $count, 'items' => $valid];
		}
		return $out;
	}

	private function readable(Folder $home, int $fileId): bool {
		try {
			$node = $home->getFirstNodeById($fileId);
			return $node instanceof File && $node->isReadable();
		} catch (\Throwable) {
			return false;
		}
	}

	// ----- the film of a day ---------------------------------------------

	/**
	 * Builds the film of a day and queues its render.
	 *
	 * @return array{status: string, project?: Project, retryAfter?: int, count?: int}
	 */
	public function createFilm(string $userId, ?string $date = null): array {
		$now = $this->time->getTime();
		$tz = $this->timeZone($userId);
		$day = OnThisDayRules::parseDate($date, $now, $tz);

		$wait = YearFilmSchedule::manualWaitSeconds($this->userConfig->getValueInt($userId, Application::APP_ID, self::K_FILM_AT, 0), $now);
		if ($wait > 0) {
			return ['status' => 'rate_limited', 'retryAfter' => $wait];
		}
		if ($this->projects->countActiveByUser($userId) > 0) {
			return ['status' => 'busy'];
		}

		$currentYear = YearFilmSchedule::localYear($now, $tz);
		$years = $this->verify($userId, $this->groupedYears($userId, $day['month'], $day['day'], $currentYear, 60), 60);
		$ids = OnThisDayRules::filmSelection($years);
		if (count($ids) < OnThisDayRules::FILM_MIN_CLIPS) {
			return ['status' => 'too_few', 'count' => count($ids)];
		}

		$user = $this->userManager->get($userId);
		$language = $user !== null ? $this->l10nFactory->getUserLanguage($user) : 'en';
		$params = [
			'template' => 'otd',
			'fileIds' => $ids,
			'title' => $this->title($language, $day['month'], $day['day']),
			'style' => 'nostalgia',
			'durationSeconds' => 45,
			'quality' => 'high',
			'aspect' => '16:9',
			'locale' => substr($language, 0, 2),
			'onThisDay' => ['month' => $day['month'], 'day' => $day['day']],
		];

		try {
			$built = $this->storyboards->buildFilm($userId, $params);
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: The film of a day could not be planned: ' . $e->getMessage());
			return ['status' => 'failed'];
		}
		if (($built['storyboard']['clips'] ?? []) === []) {
			return ['status' => 'too_few', 'count' => 0];
		}

		$render = $this->rendererAvailable();
		$project = new Project();
		$project->setUserId($userId);
		$project->setType('film');
		$project->setTemplate('otd');
		$project->setTitle((string)$built['title']);
		$project->setParams($params);
		$project->setStoryboard($built['storyboard']);
		$project->setStatus($render ? 'queued' : 'draft');
		$project->setProgress(0);
		$project->setOutputFormat('mp4');
		$project->setCreatedAt($now);
		$project->setUpdatedAt($now);
		$project = $this->projects->insert($project);

		$this->retry($userId, fn () => $this->userConfig->setValueInt($userId, Application::APP_ID, self::K_FILM_AT, $now));
		if ($render) {
			$this->jobList->add(RenderJob::class, ['projectId' => (int)$project->getId()]);
		}
		return ['status' => 'created', 'project' => $project];
	}

	/** "On this day · 16 December", in the user's language. */
	private function title(string $language, int $month, int $day): string {
		$l = $this->l10nFactory->get(Application::APP_ID, $language);
		$name = (string)$month . '/' . $day;
		if (class_exists(\IntlDateFormatter::class)) {
			$locale = str_replace('_', '-', $language);
			$formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN, 'd MMMM');
			$formatted = $formatter->format(gmmktime(12, 0, 0, $month, $day, 2000));
			if (is_string($formatted) && $formatted !== '') {
				$name = $formatted;
			}
		}
		return mb_substr($l->t('On this day') . ' · ' . $name, 0, 120);
	}

	// ----- the job -------------------------------------------------------

	/**
	 * One run of the background job. Only index queries: no file is opened,
	 * nothing is rendered. At most one notification per user and local day.
	 *
	 * @return array{checked: int, notified: int}
	 */
	public function runDue(?int $maxUsers = null): array {
		$stats = ['checked' => 0, 'notified' => 0];
		$maxUsers ??= self::MAX_USERS_PER_RUN;
		$now = $this->time->getTime();

		foreach ($this->userConfig->searchUsersByValueBool(Application::APP_ID, self::K_NOTIFY, true) as $userId) {
			$userId = (string)$userId;
			$user = $this->userManager->get($userId);
			if ($user === null) {
				$this->forgetUser($userId);
				continue;
			}
			if (!$user->isEnabled()) {
				continue;
			}
			$tz = $this->timeZone($userId);
			$prefs = $this->prefs($userId);
			$last = $this->userConfig->getValueString($userId, Application::APP_ID, self::K_LAST, '');
			$today = OnThisDayRules::notificationDue($prefs, $now, $tz, $last);
			if ($today === null) {
				continue;
			}
			if (++$stats['checked'] > $maxUsers) {
				break;
			}

			// the day is used up first: a failure below never turns into a second try today
			$this->retry($userId, fn () => $this->userConfig->setValueString($userId, Application::APP_ID, self::K_LAST, $today));

			$day = OnThisDayRules::parseDate(null, $now, $tz);
			if (in_array(OnThisDayRules::key($day['month'], $day['day']), $prefs['excluded'], true)) {
				continue;
			}
			try {
				$years = $this->groupedYears($userId, $day['month'], $day['day'], YearFilmSchedule::localYear($now, $tz), 1);
			} catch (\Throwable $e) {
				$this->logger->warning('Chronos: On this day could not read the index of ' . $userId . ': ' . $e->getMessage());
				continue;
			}
			if ($years === []) {
				continue;
			}
			if ($this->notify($userId, $today, $day, $years, YearFilmSchedule::localYear($now, $tz))) {
				$stats['notified']++;
			}
		}
		return $stats;
	}

	/**
	 * @param array{month: int, day: int} $day
	 * @param list<array{year: int, count: int, items: list<array<string, mixed>>}> $years
	 */
	private function notify(string $userId, string $today, array $day, array $years, int $currentYear): bool {
		try {
			// every note has the same object id, so an unread note of an earlier day
			// is cleared the moment today's arrives: at most one is ever on the list
			$old = $this->notifications->createNotification();
			$old->setApp(Application::APP_ID)->setUser($userId)->setObject('onthisday', 'daily');
			$this->notifications->markProcessed($old);

			$total = 0;
			$yearList = [];
			foreach ($years as $year) {
				$total += $year['count'];
				$yearList[] = $year['year'];
			}
			$notification = $this->notifications->createNotification();
			$notification->setApp(Application::APP_ID)
				->setUser($userId)
				->setDateTime(new \DateTime())
				->setObject('onthisday', 'daily')
				->setSubject(Notifier::SUBJECT_ON_THIS_DAY, [
					'date' => OnThisDayRules::key($day['month'], $day['day']),
					'years' => array_slice($yearList, 0, 6),
					'yearCount' => count($yearList),
					'yearsAgo' => $currentYear - $yearList[0],
					'count' => $total,
				]);
			$this->notifications->notify($notification);
			return true;
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not send the on this day notification: ' . $e->getMessage());
			return false;
		}
	}

	// ----- account deletion ----------------------------------------------

	public function forgetUser(string $userId): void {
		foreach (self::ALL_KEYS as $key) {
			try {
				$this->userConfig->deleteUserConfig($userId, Application::APP_ID, $key);
			} catch (\Throwable $e) {
				$this->logger->debug('Chronos: Could not delete preference ' . $key . ': ' . $e->getMessage());
			}
		}
	}

	// ----- helpers -------------------------------------------------------

	public function rendererAvailable(): bool {
		return $this->capabilities->detectFfmpeg()['available'] || $this->capabilities->detectExApp();
	}

	private function todayKey(int $now, \DateTimeZone $tz): string {
		$day = OnThisDayRules::parseDate(null, $now, $tz);
		return OnThisDayRules::key($day['month'], $day['day']);
	}

	private function timeZone(string $userId): \DateTimeZone {
		return $this->dateTimeZone->getTimeZone($this->time->getTime(), $userId);
	}

	/** Same retry as the year film: two first-time writes at once make one insert fail. */
	private function retry(string $userId, callable $write): void {
		try {
			$write();
		} catch (\Throwable) {
			$this->userConfig->clearCache($userId, true);
			$write();
		}
	}
}
