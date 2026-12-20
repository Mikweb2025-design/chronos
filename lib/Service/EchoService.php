<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\Db\CapsuleItemMapper;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Echoes\EchoRules;
use OCA\Chronos\OnThisDay\OnThisDayRules;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;

/**
 * "Echoes" of a capsule: the owner's indexed photos and videos taken on
 * the same calendar day as the capsule's unlock date, in other years.
 *
 * What it promises
 *  - Owner only: the capsule is resolved through CapsuleService::getOwned(),
 *    so another account (including a recipient) gets a 404 and never sees
 *    photos that are not part of the capsule they may open.
 *  - Read-only and honest: a sealed or draft capsule answers with its
 *    status and an empty list. Nothing is marked opened here.
 *  - Index only, like "On this day": rows come from the media index
 *    (takenAt = Memories metadata, EXIF, or file mtime as the fallback the
 *    indexer stored), limited to the folders the user chose for the index
 *    and outside the folder Chronos writes its films to. Before a year is
 *    returned, its files are checked to still be readable by the owner.
 *  - The capsule's own items (original file ids) never echo.
 *
 * The payload carries numbers and file ids only; the frontend words and
 * labels everything.
 */
class EchoService {
	public function __construct(
		private CapsuleService $capsules,
		private CapsuleItemMapper $items,
		private MediaMapper $media,
		private SettingsService $settings,
		private IRootFolder $rootFolder,
		private ITimeFactory $time,
	) {
	}

	/**
	 * @return array<string, mixed>
	 */
	public function echoes(string $userId, int $capsuleId, int $perYear = EchoRules::PER_YEAR): array {
		$capsule = $this->capsules->getOwned($userId, $capsuleId);
		$now = $this->time->getTime();
		$tz = $this->timeZone($capsule->getUnlockTz());
		$unlockAt = (int)$capsule->getUnlockAt();
		$unlockLocal = EchoRules::localDate($unlockAt, $tz);
		$status = EchoRules::statusFor($capsule->getState(), $unlockAt, $now);

		$out = [
			'capsuleId' => (int)$capsule->getId(),
			'status' => $status,
			'unlockAt' => $unlockAt,
			'month' => $unlockLocal['month'],
			'day' => $unlockLocal['day'],
			'unlockYear' => $unlockLocal['year'],
			'timeZone' => $tz->getName(),
			'years' => [],
			'total' => 0,
		];
		if ($status !== 'ok') {
			return $out;
		}

		$stats = $this->media->stats($userId);
		if ($stats['count'] === 0 || $stats['min'] <= 0) {
			return $out;
		}
		$earliestYear = EchoRules::localDate((int)$stats['min'], $tz)['year'];
		$currentYear = EchoRules::localDate($now, $tz)['year'];
		$windows = EchoRules::windows($unlockLocal['month'], $unlockLocal['day'], $unlockLocal['year'], $currentYear, $earliestYear, $tz);
		if ($windows === []) {
			return $out;
		}

		$rows = $this->media->findInWindows($userId, $windows);
		$chosen = $this->settings->getMediaFolders($userId);
		$filmFolder = $this->settings->getFilmFolder();
		$rows = array_values(array_filter($rows, static fn (array $row): bool => OnThisDayRules::pathAllowed((string)$row['path'], $chosen, $filmFolder)));

		$ownFileIds = [];
		foreach ($this->items->findByCapsule($capsuleId) as $item) {
			$originalFileId = $item->getOriginalFileId();
			if ($originalFileId !== null && $originalFileId > 0) {
				$ownFileIds[] = $originalFileId;
			}
		}

		$grouped = EchoRules::group($rows, $unlockLocal['month'], $unlockLocal['day'], $unlockLocal['year'], $tz, $ownFileIds, max(1, $perYear));
		$years = $this->verify($userId, $grouped);

		$total = 0;
		$outYears = [];
		foreach ($years as $year) {
			$total += $year['count'];
			$outYears[] = [
				'year' => $year['year'],
				'count' => $year['count'],
				'items' => array_map(static fn (array $row): array => [
					'fileId' => (int)$row['fileId'],
					'kind' => (string)$row['kind'],
					'takenAt' => (int)$row['takenAt'],
				], $year['items']),
			];
		}

		$out['years'] = $outYears;
		$out['total'] = $total;
		return $out;
	}

	/**
	 * Drops what the owner cannot open any more (deleted, unshared, storage
	 * gone) and the years that become empty. `count` keeps the unverified
	 * remainder, exactly like "On this day".
	 *
	 * @param list<array{year: int, count: int, items: list<array<string, mixed>>}> $years
	 * @return list<array{year: int, count: int, items: list<array<string, mixed>>}>
	 */
	private function verify(string $userId, array $years): array {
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
			foreach ($year['items'] as $row) {
				if ($this->readable($home, (int)$row['fileId'])) {
					$valid[] = $row;
				}
			}
			if ($valid === []) {
				continue;
			}
			$count = count($valid) + max(0, $year['count'] - count($year['items']));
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

	private function timeZone(string $name): \DateTimeZone {
		try {
			return new \DateTimeZone($name !== '' ? $name : 'UTC');
		} catch (\Throwable) {
			return new \DateTimeZone('UTC');
		}
	}
}
