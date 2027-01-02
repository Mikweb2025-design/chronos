<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\OnThisDay\OnThisDayRules;
use OCA\Chronos\Tapestry\Palette;
use OCA\Chronos\Tapestry\TapestryRules;
use OCA\Chronos\ThenNow\ThenNowRules;
use OCA\Chronos\Weeks\WeekRules;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IDateTimeZone;
use OCP\IPreview;
use Psr\Log\LoggerInterface;

/**
 * "Tapestry": the colours of the user's photos as one cloth, a row per year
 * and a thread per week.
 *
 * What it promises
 *  - Index only, limited to the folders the user chose and outside the film
 *    folder. A client names weeks, never files.
 *  - Opening the page reads no photo. Colours are read from small previews in
 *    short batches the user starts, and kept: stopping loses nothing.
 *  - A photo the user cannot open gives no colour and is not listed.
 */
class TapestryService {
	private const CACHE_FOLDER = 'tapestry';
	private const CACHE_VERSION = 1;
	private const PREVIEW_SIZE = 64;
	/** A photo without a readable preview gets another chance after this. */
	private const RETRY_AFTER = 30 * 86400;

	public function __construct(
		private MediaMapper $media,
		private SettingsService $settings,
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
		$cache = $this->plan($userId, $tz, $today);
		$plan = $cache['plan'];
		$year = intdiv($today, 10000);
		$first = array_key_first($plan['cells']);
		$weeks = $this->threads($cache, array_keys($plan['cells']));
		if ($cache['changed'] ?? false) {
			$this->writeCache($userId, $cache);
		}
		return [
			'today' => WeekRules::iso($today),
			'todayCell' => (int)WeekRules::cell($today),
			'firstYear' => $first === null ? $year : intdiv($first, WeekRules::COLUMNS),
			'lastYear' => $year,
			'south' => $plan['south'],
			'photos' => $plan['photos'],
			'outside' => $plan['outside'],
			'weeks' => $weeks,
		] + $this->progress($cache);
	}

	/**
	 * Reads the colours of photos not looked at yet, for at most $budgetSeconds.
	 *
	 * @return array{weeks: list<array<int, mixed>>, total: int, pending: int, skipped: int}
	 */
	public function weave(string $userId, float $budgetSeconds): array {
		$start = microtime(true);
		[$tz, $today] = $this->now($userId);
		$cache = $this->plan($userId, $tz, $today);
		$found = [];
		$touched = [];
		$home = null;
		foreach (TapestryRules::queue($cache['plan']['cells'], $this->known($cache)) as [$cell, $fileId, $mtime]) {
			$home ??= $this->rootFolder->getUserFolder($userId);
			$palette = $this->paletteFrom($home, $fileId);
			$found[$fileId] = $palette === []
				? [$mtime, [], $this->time->getTime() + self::RETRY_AFTER]
				: [$mtime, $palette];
			$touched[$cell] = true;
			if (microtime(true) - $start >= $budgetSeconds) {
				break;
			}
		}
		if ($found !== []) {
			// another tab may have read other photos meanwhile: keep both
			$latest = $this->readCache($userId);
			$others = $latest !== null && $latest['key'] === $cache['key'] ? $latest['colours'] : [];
			$cache['colours'] = $found + $others + $cache['colours'];
		}
		$weeks = $this->threads($cache, array_keys($touched));
		if ($found !== []) {
			$this->writeCache($userId, $cache);
		}
		return ['weeks' => $weeks] + $this->progress($cache);
	}

	/** @return array<string, mixed> the photos one thread takes its colours from */
	public function week(string $userId, int $cell): array {
		$year = intdiv($cell, WeekRules::COLUMNS);
		if ($cell < 0 || $year < WeekRules::MIN_YEAR || $year > 2200) {
			throw new CapsuleNotFoundException('Week not found');
		}
		[$tz, $today] = $this->now($userId);
		$cache = $this->plan($userId, $tz, $today);
		$range = WeekRules::range($cell);
		[$count, $chosen] = $cache['plan']['cells'][$cell] ?? [0, []];
		$photos = [];
		$home = $chosen === [] ? null : $this->rootFolder->getUserFolder($userId);
		foreach ($chosen as [$fileId, $mtime]) {
			if ($home !== null && $this->fileFrom($home, $fileId) !== null) {
				$photos[] = ['fileId' => $fileId, 'colours' => $this->colours($cache, $fileId, $mtime) ?? []];
			}
		}
		return [
			'cell' => $cell,
			'from' => WeekRules::iso($range['from']),
			'to' => WeekRules::iso($range['to']),
			'count' => $count,
			'photos' => $photos,
		];
	}

	public function forgetUser(string $userId): void {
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

	/**
	 * The threads of some weeks. A finished one is kept with a mark of the
	 * photos it was spun from, so only new or changed weeks cost anything.
	 *
	 * @param list<int> $cells
	 * @return list<array{0: int, 1: int, 2: list<array{0: string, 1: int}>}> cell, photos in the week, colours so far
	 */
	private function threads(array &$cache, array $cells): array {
		$out = [];
		foreach ($cells as $cell) {
			[$count, $chosen] = $cache['plan']['cells'][$cell];
			$palettes = [];
			$mark = '';
			foreach ($chosen as [$fileId, $mtime]) {
				$palette = $this->colours($cache, $fileId, $mtime) ?? [];
				if ($palette !== []) {
					$palettes[] = $palette;
					$mark .= $fileId . ':' . $mtime . ' ';
				}
			}
			$mark = hash('xxh32', $mark);
			if (($cache['threads'][$cell][0] ?? '') !== $mark) {
				$cache['threads'][$cell] = [$mark, Palette::weave($palettes)];
				$cache['changed'] = true;
			}
			$out[] = [$cell, $count, $cache['threads'][$cell][1]];
		}
		return $out;
	}

	/** @return array{total: int, pending: int, skipped: int} photos, not weeks */
	private function progress(array $cache): array {
		$out = ['total' => 0, 'pending' => 0, 'skipped' => 0];
		foreach ($cache['plan']['cells'] as [, $chosen]) {
			foreach ($chosen as [$fileId, $mtime]) {
				$colours = $this->colours($cache, $fileId, $mtime);
				$out['total']++;
				$out['pending'] += $colours === null ? 1 : 0;
				$out['skipped'] += $colours === [] ? 1 : 0;
			}
		}
		return $out;
	}

	private function known(array $cache): callable {
		return fn (int $fileId, int $mtime): bool => $this->colours($cache, $fileId, $mtime) !== null;
	}

	/** @return list<array{0: string, 1: int}>|null null while nobody looked, [] when there was nothing to see */
	private function colours(array $cache, int $fileId, int $mtime): ?array {
		$entry = $cache['colours'][$fileId] ?? null;
		if ($entry === null || $entry[0] !== $mtime || (isset($entry[2]) && $entry[2] < $this->time->getTime())) {
			return null;
		}
		return $entry[1];
	}

	private function fileFrom(Folder $home, int $fileId): ?File {
		try {
			$file = $home->getFirstNodeById($fileId);
			return $file instanceof File && $file->isReadable() ? $file : null;
		} catch (\Throwable) {
			return null;
		}
	}

	/** @return list<array{0: string, 1: int}> */
	private function paletteFrom(Folder $home, int $fileId): array {
		$file = $this->fileFrom($home, $fileId);
		try {
			if ($file !== null && $this->preview->isAvailable($file)) {
				$content = $this->preview->getPreview($file, self::PREVIEW_SIZE, self::PREVIEW_SIZE, false)->getContent();
				return Palette::fromImage($content) ?? [];
			}
		} catch (\Throwable $e) {
			$this->logger->debug('Chronos: No colours for file ' . $fileId . ': ' . $e->getMessage());
		}
		return [];
	}

	/**
	 * The stored plan while nothing it depends on changed; colours survive.
	 *
	 * @return array{v: int, key: string, plan: array<string, mixed>, colours: array<int, array<int, mixed>>, threads: array<int, array{0: string, 1: list<array{0: string, 1: int}>}>}
	 */
	private function plan(string $userId, \DateTimeZone $tz, int $today): array {
		$print = $this->media->photoFingerprint($userId);
		$folders = $this->settings->getMediaFolders($userId);
		$filmFolder = $this->settings->getFilmFolder();
		$key = md5((string)json_encode([$print, $folders, $filmFolder, $tz->getName(), $today]));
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
		$plan = TapestryRules::plan($photos, $today);

		// colours of photos that no longer stand for a week are dropped
		$used = [];
		foreach ($plan['cells'] as [, $chosen]) {
			$used += array_flip(array_column($chosen, 0));
		}
		$cache = [
			'v' => self::CACHE_VERSION,
			'key' => $key,
			'plan' => $plan,
			'colours' => array_intersect_key($cache['colours'] ?? [], $used),
			'threads' => array_intersect_key($cache['threads'] ?? [], $plan['cells']),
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
			$this->logger->debug('Chronos: The tapestry starts over: ' . $e->getMessage());
		}
		return null;
	}

	private function writeCache(string $userId, array $cache): void {
		unset($cache['changed']);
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
			$this->logger->warning('Chronos: Could not store the tapestry: ' . $e->getMessage());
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
