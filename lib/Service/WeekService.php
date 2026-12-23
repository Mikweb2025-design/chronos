<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Db\Capsule;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Db\Project;
use OCA\Chronos\Db\ProjectMapper;
use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\OnThisDay\OnThisDayRules;
use OCA\Chronos\ThenNow\ThenNowRules;
use OCA\Chronos\Weeks\WeekColour;
use OCA\Chronos\Weeks\WeekRules;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IDateTimeZone;
use OCP\IPreview;
use Psr\Log\LoggerInterface;

/**
 * "Life in weeks": every week of the user's life as one tile, in the colour of
 * that week's best photo, with the sealed time capsules.
 *
 * What it promises
 *  - Index only, limited to the folders the user chose and outside the film
 *    folder. Colours come from previews, a few at a time, and are kept.
 *  - The birthday is optional, belongs to the user and is only used to start
 *    the rows.
 *  - A client names weeks, never files: nothing outside the own index is read.
 */
class WeekService {
	private const K_BIRTHDAY = 'weeks_birthday';
	private const CACHE_FOLDER = 'weeks';
	private const CACHE_VERSION = 1;
	private const PREVIEW_SIZE = 64;
	/** Photos listed for one week; the count stays the real one. */
	private const PER_WEEK = 48;
	private const FILM_PHOTOS = 40;

	public function __construct(
		private MediaMapper $media,
		private SettingsService $settings,
		private CapsuleService $capsules,
		private StoryboardService $storyboards,
		private ProjectMapper $projects,
		private IUserConfig $userConfig,
		private IAppDataFactory $appDataFactory,
		private IRootFolder $rootFolder,
		private IPreview $preview,
		private IDateTimeZone $dateTimeZone,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/** @return array<string, mixed> */
	public function overview(string $userId): array {
		[$tz, $today] = $this->now($userId);
		$birthday = $this->birthday($userId, $today);
		$cache = $this->plan($userId, $tz, $today, $birthday);
		$plan = $cache['plan'];
		$capsules = $this->capsulesByCell($userId, $tz, $birthday);

		$filled = array_keys($plan['cells']);
		$todayCell = (int)WeekRules::cell($today, $birthday);
		[$firstRow, $lastRow] = WeekRules::rows($filled, array_column($capsules, 'cell'), $today, $birthday);
		$start = $birthday !== null ? 0 : ($filled[0] ?? $todayCell);

		$weeks = [];
		$pending = 0;
		foreach ($plan['cells'] as $cell => [$count, $fileId, $mtime]) {
			$colour = self::colourOf($cache['colours'], $fileId, $mtime);
			$pending += $colour === null ? 1 : 0;
			$weeks[] = [$cell, $count, $colour ?? ''];
		}
		$silence = WeekRules::silence($filled, $todayCell);
		if ($silence !== null) {
			$silence['from'] = WeekRules::iso(WeekRules::range($silence['cell'], $birthday)['from']);
			$silence['to'] = WeekRules::iso(WeekRules::range($silence['cell'] + $silence['weeks'] - 1, $birthday)['to']);
		}

		return [
			'birthday' => $birthday === null ? '' : WeekRules::iso($birthday),
			'today' => WeekRules::iso($today),
			'todayCell' => $todayCell,
			'firstRow' => $firstRow,
			'lastRow' => $lastRow,
			'weeks' => $weeks,
			'capsules' => $capsules,
			'photos' => $plan['photos'],
			'outside' => $plan['outside'],
			'weeksSoFar' => $todayCell - $start + 1,
			'silence' => $silence,
			'fullest' => WeekRules::fullest($plan['cells']),
			'pending' => $pending,
		];
	}

	/**
	 * Takes the colour of weeks that have none yet, for at most $budgetSeconds.
	 *
	 * @return array{weeks: list<array{0: int, 1: string}>, pending: int}
	 */
	public function paint(string $userId, float $budgetSeconds): array {
		$start = microtime(true);
		[$tz, $today] = $this->now($userId);
		$cache = $this->plan($userId, $tz, $today, $this->birthday($userId, $today));
		$colours = $cache['colours'];
		$wanted = array_filter(
			$cache['plan']['cells'],
			static fn (array $cell): bool => self::colourOf($colours, $cell[1], $cell[2]) === null,
		);
		if ($wanted === []) {
			return ['weeks' => [], 'pending' => 0];
		}
		$home = $this->rootFolder->getUserFolder($userId);
		$done = [];
		// the latest weeks first: they are what is on screen
		foreach (array_reverse($wanted, true) as $cell => [, $fileId, $mtime]) {
			$colour = $this->colourFrom($home, $fileId);
			$cache['colours'][$fileId] = [$mtime, $colour];
			$done[] = [$cell, $colour];
			if (microtime(true) - $start >= $budgetSeconds) {
				break;
			}
		}
		$this->writeCache($userId, $cache);
		return ['weeks' => $done, 'pending' => count($wanted) - count($done)];
	}

	/** @return array<string, mixed> */
	public function week(string $userId, int $cell): array {
		[$tz, $today] = $this->now($userId);
		$birthday = $this->birthday($userId, $today);
		$range = $this->rangeOf($cell, $birthday);
		$photos = $this->photosOf($userId, $range, $tz, $today);
		return [
			'cell' => $cell,
			'from' => WeekRules::iso($range['from']),
			'to' => WeekRules::iso($range['to']),
			'count' => count($photos),
			'photos' => array_map(
				static fn (array $p): array => ['fileId' => $p['id'], 'date' => WeekRules::iso($p['date'])],
				array_slice($photos, 0, self::PER_WEEK),
			),
		];
	}

	/** An empty date goes back to calendar years. */
	public function saveBirthday(string $userId, string $date): string {
		if ($date === '') {
			$this->userConfig->deleteUserConfig($userId, Application::APP_ID, self::K_BIRTHDAY);
			return '';
		}
		[, $today] = $this->now($userId);
		$birthday = WeekRules::parse($date);
		if ($birthday === null || !WeekRules::birthdayOk($birthday, $today)) {
			throw new \InvalidArgumentException('Please enter a valid birth date');
		}
		$this->userConfig->setValueString($userId, Application::APP_ID, self::K_BIRTHDAY, $date, true);
		return $date;
	}

	/** @return array<string, mixed> a draft film of one week */
	public function film(string $userId, int $cell, string $title, string $locale): array {
		[$tz, $today] = $this->now($userId);
		$range = $this->rangeOf($cell, $this->birthday($userId, $today));
		$photos = $this->photosOf($userId, $range, $tz, $today);
		// spread over the whole week when there are many
		$step = max(1.0, count($photos) / self::FILM_PHOTOS);
		$home = $this->rootFolder->getUserFolder($userId);
		$fileIds = [];
		for ($i = 0.0; (int)$i < count($photos); $i += $step) {
			$id = $photos[(int)$i]['id'];
			if ($home->getFirstNodeById($id) !== null) {
				$fileIds[] = $id;
			}
		}
		if ($fileIds === []) {
			throw new CapsuleNotFoundException('File not found');
		}
		$params = [
			'template' => 'otd',
			'fileIds' => $fileIds,
			'title' => mb_substr(trim($title), 0, 80),
			'locale' => preg_match('/^[a-z]{2}/', $locale) === 1 ? substr($locale, 0, 2) : 'en',
			'durationSeconds' => max(15, min(90, count($fileIds) * 2)),
		];
		$built = $this->storyboards->buildFilm($userId, $params);

		$project = new Project();
		$project->setUserId($userId);
		$project->setType('film');
		$project->setTemplate('otd');
		$project->setTitle($built['title']);
		$project->setParams($params);
		$project->setStoryboard($built['storyboard']);
		$project->setStatus('draft');
		$project->setProgress(0);
		$project->setOutputFormat('mp4');
		$project->setCreatedAt($this->time->getTime());
		$project->setUpdatedAt($this->time->getTime());
		return $this->projects->insert($project)->toClientArray();
	}

	public function forgetUser(string $userId): void {
		$this->userConfig->deleteUserConfig($userId, Application::APP_ID, self::K_BIRTHDAY);
		$folder = $this->cacheFolder();
		if ($folder->fileExists($this->cacheName($userId))) {
			$folder->getFile($this->cacheName($userId))->delete();
		}
	}

	/** @return array{0: \DateTimeZone, 1: int} time zone and today of the user */
	private function now(string $userId): array {
		$now = $this->time->getTime();
		$tz = $this->dateTimeZone->getTimeZone($now, $userId);
		return [$tz, (int)(new \DateTimeImmutable('@' . $now))->setTimezone($tz)->format('Ymd')];
	}

	private function birthday(string $userId, int $today): ?int {
		$date = WeekRules::parse($this->userConfig->getValueString($userId, Application::APP_ID, self::K_BIRTHDAY, '', true));
		return $date !== null && WeekRules::birthdayOk($date, $today) ? $date : null;
	}

	/** @return array{from: int, to: int} */
	private function rangeOf(int $cell, ?int $birthday): array {
		$row = intdiv($cell, WeekRules::COLUMNS);
		$valid = $birthday !== null
			? $row >= 0 && $row <= WeekRules::MAX_AGE + WeekRules::MAX_AHEAD
			: $row >= WeekRules::MIN_YEAR && $row <= 2200;
		if (!$valid) {
			throw new CapsuleNotFoundException('Week not found');
		}
		return WeekRules::range($cell, $birthday);
	}

	/**
	 * The own, allowed photos of a date range, oldest first.
	 *
	 * @param array{from: int, to: int} $range
	 * @return list<array{id: int, date: int}>
	 */
	private function photosOf(string $userId, array $range, \DateTimeZone $tz, int $today): array {
		$utc = new \DateTimeZone('UTC');
		$folders = $this->settings->getMediaFolders($userId);
		$filmFolder = $this->settings->getFilmFolder();
		// two days of slack on both sides: the exact day is decided below
		$found = $this->media->findCandidates($userId, [
			'from' => (new \DateTimeImmutable(WeekRules::iso($range['from']), $utc))->getTimestamp() - 2 * 86400,
			'to' => (new \DateTimeImmutable(WeekRules::iso($range['to']), $utc))->getTimestamp() + 3 * 86400,
			'kinds' => ['image'],
			'limit' => 5000,
		]);
		$out = [];
		foreach ($found as $media) {
			$date = ThenNowRules::dateOf((int)$media->getTakenAt(), (int)$media->getMtime(), $tz);
			if ($date >= $range['from'] && $date <= $range['to'] && $date <= $today
				&& OnThisDayRules::pathAllowed((string)$media->getPath(), $folders, $filmFolder)) {
				$out[] = ['id' => (int)$media->getFileId(), 'date' => $date];
			}
		}
		return $out;
	}

	/** @return list<array{cell: int, id: int, title: string, date: string, role: string, open: bool}> */
	private function capsulesByCell(string $userId, \DateTimeZone $tz, ?int $birthday): array {
		$out = [];
		$now = $this->time->getTime();
		foreach (array_merge($this->capsules->listOwn($userId), $this->capsules->listIncoming($userId)) as $capsule) {
			$at = (int)($capsule['unlockAt'] ?? 0);
			// a draft has not been promised to any day yet
			if ($at <= 0 || !in_array($capsule['state'] ?? '', [Capsule::STATE_SEALED, Capsule::STATE_OPENED], true)) {
				continue;
			}
			$date = (int)(new \DateTimeImmutable('@' . $at))->setTimezone($tz)->format('Ymd');
			$cell = WeekRules::cell($date, $birthday);
			if ($cell === null) {
				continue;
			}
			$out[] = [
				'cell' => $cell,
				'id' => (int)$capsule['id'],
				'title' => (string)$capsule['title'],
				'date' => WeekRules::iso($date),
				'role' => (string)$capsule['role'],
				'open' => $at <= $now,
			];
		}
		usort($out, static fn (array $a, array $b): int => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);
		return $out;
	}

	/** null while the week was not looked at, '' when the photo has no preview */
	private static function colourOf(array $colours, int $fileId, int $mtime): ?string {
		return isset($colours[$fileId]) && $colours[$fileId][0] === $mtime ? (string)$colours[$fileId][1] : null;
	}

	private function colourFrom(\OCP\Files\Folder $home, int $fileId): string {
		try {
			$file = $home->getFirstNodeById($fileId);
			if ($file instanceof File && $this->preview->isAvailable($file)) {
				$content = $this->preview->getPreview($file, self::PREVIEW_SIZE, self::PREVIEW_SIZE, false)->getContent();
				return WeekColour::fromImage($content) ?? '';
			}
		} catch (\Throwable $e) {
			$this->logger->debug('Chronos: No colour for file ' . $fileId . ': ' . $e->getMessage());
		}
		return '';
	}

	/**
	 * The stored cells while nothing they depend on changed; colours survive.
	 *
	 * @return array{v: int, key: string, plan: array<string, mixed>, colours: array<int, array{0: int, 1: string}>}
	 */
	private function plan(string $userId, \DateTimeZone $tz, int $today, ?int $birthday): array {
		$print = $this->media->photoFingerprint($userId);
		$folders = $this->settings->getMediaFolders($userId);
		$filmFolder = $this->settings->getFilmFolder();
		$key = md5((string)json_encode([$print, $folders, $filmFolder, $tz->getName(), $today, $birthday]));
		$cache = $this->readCache($userId);
		if ($cache !== null && $cache['key'] === $key) {
			return $cache;
		}

		$allowed = static fn (string $path): bool => OnThisDayRules::pathAllowed($path, $folders, $filmFolder);
		$photos = $print['photos'] > 0 ? $this->media->findDated($userId, $allowed) : [];
		foreach ($photos as &$photo) {
			$photo['date'] = ThenNowRules::dateOf($photo['takenAt'], $photo['mtime'], $tz);
		}
		unset($photo);
		$plan = WeekRules::collect($photos, $birthday, $today);

		// colours of photos that no longer stand for a week are dropped
		$used = array_flip(array_column($plan['cells'], 1));
		$cache = [
			'v' => self::CACHE_VERSION,
			'key' => $key,
			'plan' => $plan,
			'colours' => array_intersect_key($cache['colours'] ?? [], $used),
		];
		$this->writeCache($userId, $cache);
		return $cache;
	}

	private function readCache(string $userId): ?array {
		try {
			$data = json_decode($this->cacheFolder()->getFile($this->cacheName($userId))->getContent(), true);
			if (is_array($data) && ($data['v'] ?? 0) === self::CACHE_VERSION) {
				return $data;
			}
		} catch (NotFoundException) {
			// first visit
		} catch (\Throwable $e) {
			$this->logger->debug('Chronos: Life in weeks starts over: ' . $e->getMessage());
		}
		return null;
	}

	private function writeCache(string $userId, array $cache): void {
		$json = (string)json_encode($cache);
		try {
			$folder = $this->cacheFolder();
			$name = $this->cacheName($userId);
			if ($folder->fileExists($name)) {
				$folder->getFile($name)->putContent($json);
			} else {
				$folder->newFile($name, $json);
			}
		} catch (\Throwable $e) {
			// without the cache the page is slower, not wrong
			$this->logger->warning('Chronos: Could not store the weeks: ' . $e->getMessage());
		}
	}

	private function cacheFolder(): ISimpleFolder {
		$appData = $this->appDataFactory->get(Application::APP_ID);
		try {
			return $appData->getFolder(self::CACHE_FOLDER);
		} catch (NotFoundException) {
			return $appData->newFolder(self::CACHE_FOLDER);
		}
	}

	private function cacheName(string $userId): string {
		return sha1($userId) . '.json';
	}
}
