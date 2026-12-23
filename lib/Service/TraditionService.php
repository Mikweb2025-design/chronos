<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Db\Project;
use OCA\Chronos\Db\ProjectMapper;
use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\OnThisDay\OnThisDayRules;
use OCA\Chronos\ThenNow\ThenNowRules;
use OCA\Chronos\Traditions\TraditionRules;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IDateTimeZone;
use Psr\Log\LoggerInterface;

/**
 * "Traditions": what the user does again every year, found in the media index.
 *
 * What it promises
 *  - Index only, limited to the folders the user chose and outside the film
 *    folder. No file is opened to find anything.
 *  - Positions group photos on the server; no payload contains one.
 *  - The result is kept in app data until the library or the day changes, so
 *    opening the page costs one count query.
 *  - Every id a client sends is matched against the user's own traditions.
 */
class TraditionService {
	private const K_STATE = 'traditions';
	private const CACHE_FOLDER = 'traditions';
	private const CACHE_VERSION = 1;
	private const MAX_HIDDEN = 100;
	private const MAX_NAMES = 100;
	public const MAX_NAME_LENGTH = 80;
	/** Photos of a film across all years. */
	private const FILM_PHOTOS = 60;

	public function __construct(
		private MediaMapper $media,
		private SettingsService $settings,
		private StoryboardService $storyboards,
		private ProjectMapper $projects,
		private IUserConfig $userConfig,
		private IAppDataFactory $appDataFactory,
		private IRootFolder $rootFolder,
		private IDateTimeZone $dateTimeZone,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @return array<string, mixed>
	 */
	public function overview(string $userId): array {
		$tz = $this->dateTimeZone->getTimeZone($this->time->getTime(), $userId);
		$today = (int)(new \DateTimeImmutable('@' . $this->time->getTime()))->setTimezone($tz)->format('Ymd');
		$plan = $this->plan($userId, $tz, $today);
		$state = $this->state($userId);

		$items = [];
		$hidden = 0;
		foreach ($plan['traditions'] as $tradition) {
			$ids = self::idsOf($tradition);
			foreach ($state['hidden'] as $anchors) {
				if (array_intersect($anchors, $ids) !== []) {
					$hidden++;
					continue 2;
				}
			}
			$name = '';
			foreach ($state['names'] as $entry) {
				if (array_intersect($entry['a'], $ids) !== []) {
					$name = $entry['n'];
					break;
				}
			}
			$outlook = TraditionRules::outlook($tradition['day'], $tradition['window'], array_column($tradition['years'], 'year'), $today);
			$items[] = ['name' => $name] + $tradition + $outlook;
		}
		// what comes next first; what lapsed at the end
		usort($items, static fn (array $a, array $b): int => [$a['status'] === 'paused', $a['daysLeft'], $a['id']]
			<=> [$b['status'] === 'paused', $b['daysLeft'], $b['id']]);

		return [
			'traditions' => $items,
			'wheel' => (object)$plan['wheel'],
			'photos' => $plan['photos'],
			'libraryYears' => $plan['libraryYears'],
			'located' => $plan['located'],
			'today' => TraditionRules::iso($today),
			'hidden' => $hidden,
		];
	}

	public function hide(string $userId, int $id): void {
		$tradition = $this->owned($userId, $id);
		$state = $this->state($userId);
		$state['hidden'][] = self::anchors($tradition);
		$this->saveState($userId, $state);
	}

	public function restore(string $userId): void {
		$state = $this->state($userId);
		$state['hidden'] = [];
		$this->saveState($userId, $state);
	}

	/** An empty name goes back to the automatic one. */
	public function rename(string $userId, int $id, string $name): string {
		$tradition = $this->owned($userId, $id);
		$name = mb_substr(trim((string)preg_replace('/[\p{Cc}\s]+/u', ' ', $name)), 0, self::MAX_NAME_LENGTH);
		$ids = self::idsOf($tradition);
		$state = $this->state($userId);
		$state['names'] = array_values(array_filter($state['names'], static fn (array $e): bool => array_intersect($e['a'], $ids) === []));
		if ($name !== '') {
			$state['names'][] = ['a' => self::anchors($tradition), 'n' => $name];
		}
		$this->saveState($userId, $state);
		return $name;
	}

	/**
	 * A draft film with the best photos of every year of one tradition.
	 *
	 * @return array<string, mixed>
	 */
	public function film(string $userId, int $id, string $title, string $locale): array {
		$tradition = $this->owned($userId, $id);
		$perYear = max(1, min(TraditionRules::PHOTOS_PER_YEAR, intdiv(self::FILM_PHOTOS, count($tradition['years']))));
		$home = $this->rootFolder->getUserFolder($userId);
		$fileIds = [];
		foreach ($tradition['years'] as $year) {
			foreach (array_slice($year['photos'], 0, $perYear) as $fileId) {
				if ($home->getFirstNodeById($fileId) !== null) {
					$fileIds[] = $fileId;
				}
			}
		}
		if ($fileIds === []) {
			throw new CapsuleNotFoundException('File not found');
		}
		$title = mb_substr(trim($title), 0, self::MAX_NAME_LENGTH);
		$params = [
			'template' => 'otd',
			'fileIds' => $fileIds,
			'title' => $title,
			'locale' => preg_match('/^[a-z]{2}/', $locale) === 1 ? substr($locale, 0, 2) : 'en',
			'durationSeconds' => max(20, min(90, count($fileIds) * 2)),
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
		$this->userConfig->deleteUserConfig($userId, Application::APP_ID, self::K_STATE);
		$folder = $this->cacheFolder();
		if ($folder->fileExists($this->cacheName($userId))) {
			$folder->getFile($this->cacheName($userId))->delete();
		}
	}

	/** @return array<string, mixed> */
	private function owned(string $userId, int $id): array {
		$tz = $this->dateTimeZone->getTimeZone($this->time->getTime(), $userId);
		$today = (int)(new \DateTimeImmutable('@' . $this->time->getTime()))->setTimezone($tz)->format('Ymd');
		foreach ($this->plan($userId, $tz, $today)['traditions'] as $tradition) {
			if ($tradition['id'] === $id) {
				return $tradition;
			}
		}
		throw new CapsuleNotFoundException('Tradition not found');
	}

	/** @return list<int> */
	private static function idsOf(array $tradition): array {
		return array_merge(...array_column($tradition['years'], 'photos'));
	}

	/** The best photo of each year: enough to know the tradition again. */
	private static function anchors(array $tradition): array {
		return array_slice(array_map(static fn (array $year): int => $year['photos'][0], $tradition['years']), 0, 8);
	}

	/**
	 * @return array{traditions: list<array<string, mixed>>, wheel: array<int, mixed>, photos: int, libraryYears: int, located: int}
	 */
	private function plan(string $userId, \DateTimeZone $tz, int $today): array {
		$print = $this->media->photoFingerprint($userId);
		$folders = $this->settings->getMediaFolders($userId);
		$filmFolder = $this->settings->getFilmFolder();
		$key = md5((string)json_encode([$print, $folders, $filmFolder, $tz->getName(), $today]));
		$cached = $this->readCache($userId);
		if ($cached !== null && $cached['key'] === $key) {
			return $cached['plan'];
		}

		$allowed = static fn (string $path): bool => OnThisDayRules::pathAllowed($path, $folders, $filmFolder);
		$photos = $print['photos'] > 0 ? $this->media->findDated($userId, $allowed) : [];
		$located = 0;
		$years = [];
		foreach ($photos as &$photo) {
			$photo['date'] = ThenNowRules::dateOf($photo['takenAt'], $photo['mtime'], $tz);
			$years[intdiv($photo['date'], 10000)] = true;
			$located += $photo['lat'] !== null ? 1 : 0;
		}
		unset($photo);

		$plan = [
			'traditions' => TraditionRules::find($photos),
			'wheel' => TraditionRules::wheel($photos),
			'photos' => count($photos),
			'libraryYears' => count($years),
			'located' => $located,
		];
		$this->writeCache($userId, $key, $plan);
		return $plan;
	}

	/** @return array{hidden: list<list<int>>, names: list<array{a: list<int>, n: string}>} */
	private function state(string $userId): array {
		$raw = json_decode($this->userConfig->getValueString($userId, Application::APP_ID, self::K_STATE, '', true), true);
		return ['hidden' => $raw['hidden'] ?? [], 'names' => $raw['names'] ?? []];
	}

	private function saveState(string $userId, array $state): void {
		$state['hidden'] = array_slice($state['hidden'], -self::MAX_HIDDEN);
		$state['names'] = array_slice($state['names'], -self::MAX_NAMES);
		$this->userConfig->setValueString($userId, Application::APP_ID, self::K_STATE, (string)json_encode($state), true);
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
			$this->logger->debug('Chronos: Traditions start over: ' . $e->getMessage());
		}
		return null;
	}

	private function writeCache(string $userId, string $key, array $plan): void {
		$json = (string)json_encode(['v' => self::CACHE_VERSION, 'key' => $key, 'plan' => $plan]);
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
			$this->logger->warning('Chronos: Could not store the traditions: ' . $e->getMessage());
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
