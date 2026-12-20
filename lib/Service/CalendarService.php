<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\Calendar\CalendarRules;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\OnThisDay\OnThisDayRules;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDateTimeZone;

/**
 * "Memory calendar": a year of the user's indexed photos and videos laid on
 * twelve month grids, with counts and the best few thumbnails per day.
 *
 * What it promises
 *  - Index only, like "On this day": rows come from the media index, limited
 *    to the folders the user chose for the index and outside the folder
 *    Chronos writes its films to. No file is opened.
 *  - Days follow the user's time zone, so a photo taken late in the evening
 *    lands on the day the user remembers.
 *  - The payload carries numbers, dates and file ids only; the frontend
 *    words, colours and labels everything.
 */
class CalendarService {
	public function __construct(
		private MediaMapper $media,
		private SettingsService $settings,
		private ITimeFactory $time,
		private IDateTimeZone $dateTimeZone,
	) {
	}

	/**
	 * @return array<string, mixed>
	 */
	public function calendar(string $userId, ?int $year = null, int $perDay = CalendarRules::MAX_PER_DAY): array {
		$now = $this->time->getTime();
		$tz = $this->dateTimeZone->getTimeZone($now, $userId);
		$currentYear = CalendarRules::yearOf($now->getTimestamp(), $tz);
		$targetYear = $year === null ? $currentYear : $year;
		$targetYear = max(CalendarRules::MIN_YEAR, min($currentYear, $targetYear));
		$perDay = max(1, min(24, $perDay));

		$stats = $this->media->stats($userId);
		$histogram = $stats['count'] > 0 ? $this->media->yearHistogram($userId) : [];
		$years = array_map('intval', array_keys($histogram));
		$years[] = $currentYear;
		if ($stats['count'] > 0 && (int)$stats['min'] > 0) {
			$years[] = CalendarRules::yearOf((int)$stats['min'], $tz);
		}
		$years = array_values(array_unique(array_filter(
			$years,
			static fn (int $y): bool => $y >= CalendarRules::MIN_YEAR && $y <= $currentYear,
		)));
		rsort($years);

		$filmFolder = $this->settings->getFilmFolder();
		$folders = $this->settings->getMediaFolders($userId);
		$range = CalendarRules::range($targetYear, $tz);
		$rows = $stats['count'] > 0 ? $this->media->findInRange($userId, $range['from'], $range['to'], CalendarRules::MAX_ROWS) : [];
		$rows = array_values(array_filter(
			$rows,
			static fn (array $row): bool => OnThisDayRules::pathAllowed($row['path'], $folders, $filmFolder),
		));
		$aggregate = CalendarRules::aggregate($rows, $targetYear, $tz, $perDay);

		return [
			'year' => $targetYear,
			'currentYear' => $currentYear,
			'years' => $years,
			'timeZone' => $tz->getName(),
			'months' => CalendarRules::months($targetYear),
			'total' => $aggregate['total'],
			'activeDays' => $aggregate['activeDays'],
			'maxPerDay' => $aggregate['maxPerDay'],
			'busiest' => $aggregate['busiest'],
			'days' => (object)$aggregate['days'],
		];
	}
}
