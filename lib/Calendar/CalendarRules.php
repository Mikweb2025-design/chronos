<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Calendar;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Pure rules of the "Memory calendar": which local day a photo belongs to,
 * the twelve month grids of a year and how a year's media rows are counted
 * and ranked per day.
 *
 * No Nextcloud, no database, no clock: the time zone and the year are always
 * arguments, so every rule is tested with fixed dates (CalendarRulesTest).
 *
 * Media rows are plain arrays:
 *   ['fileId' => int, 'kind' => 'image'|'video', 'takenAt' => int (UTC),
 *    'quality' => float, 'favorite' => bool, 'path' => string]
 */
final class CalendarRules {
	public const MIN_YEAR = 1970;
	/** Thumbnails returned per day; the day keeps its real count. */
	public const MAX_PER_DAY = 8;
	/** Rows fetched for one year (the index never holds more photos than this). */
	public const MAX_ROWS = 50000;

	/** First and last second of a calendar year in the user's time zone. */
	public static function range(int $year, DateTimeZone $tz): array {
		$from = (new DateTimeImmutable(sprintf('%04d-01-01 00:00:00', $year), $tz))->getTimestamp();
		$to = (new DateTimeImmutable(sprintf('%04d-01-01 00:00:00', $year + 1), $tz))->getTimestamp() - 1;
		return ['from' => $from, 'to' => $to];
	}

	/** Local calendar year of a UTC timestamp. */
	public static function yearOf(int $takenAt, DateTimeZone $tz): int {
		return (int)(new DateTimeImmutable('@' . $takenAt))->setTimezone($tz)->format('Y');
	}

	/** Local date 'Y-m-d' of a UTC timestamp. */
	public static function localDate(int $takenAt, DateTimeZone $tz): string {
		return (new DateTimeImmutable('@' . $takenAt))->setTimezone($tz)->format('Y-m-d');
	}

	/**
	 * The twelve months of a year: number of days and ISO weekday of the first
	 * day (1 = Monday … 7 = Sunday), so the grid always starts on Monday.
	 *
	 * @return list<array{month: int, days: int, firstWeekday: int}>
	 */
	public static function months(int $year): array {
		$utc = new DateTimeZone('UTC');
		$out = [];
		for ($month = 1; $month <= 12; $month++) {
			$first = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), $utc);
			$out[] = [
				'month' => $month,
				'days' => (int)$first->format('t'),
				'firstWeekday' => (int)$first->format('N'),
			];
		}
		return $out;
	}

	/**
	 * Counts and best thumbnails per local day of one year. Rows outside the
	 * year (e.g. a photo taken 23:30 UTC on 31 December in Rome) are skipped.
	 * Favourites and sharp photos come first inside a day.
	 *
	 * @param list<array<string, mixed>> $rows
	 * @return array{total: int, activeDays: int, maxPerDay: int, busiest: ?array{date: string, count: int}, days: array<string, array{count: int, items: list<array<string, mixed>>}>}
	 */
	public static function aggregate(array $rows, int $year, DateTimeZone $tz, int $perDay = self::MAX_PER_DAY): array {
		$perDay = max(1, $perDay);
		$buckets = [];
		foreach ($rows as $row) {
			$takenAt = (int)($row['takenAt'] ?? 0);
			$date = self::localDate($takenAt, $tz);
			if ((int)substr($date, 0, 4) !== $year) {
				continue;
			}
			$buckets[$date][] = [
				'fileId' => (int)($row['fileId'] ?? 0),
				'kind' => (string)($row['kind'] ?? 'image'),
				'takenAt' => $takenAt,
				'quality' => (float)($row['quality'] ?? 0),
				'favorite' => !empty($row['favorite']),
			];
		}
		ksort($buckets);

		$days = [];
		$total = 0;
		$maxPerDay = 0;
		$busiest = null;
		foreach ($buckets as $date => $items) {
			$count = count($items);
			$total += $count;
			if ($count > $maxPerDay) {
				$maxPerDay = $count;
			}
			if ($busiest === null || $count > $busiest['count']) {
				$busiest = ['date' => (string)$date, 'count' => $count];
			}
			usort($items, static function (array $a, array $b): int {
				return [(int)$b['favorite'], $b['quality'], $a['takenAt'], $a['fileId']]
					<=> [(int)$a['favorite'], $a['quality'], $b['takenAt'], $b['fileId']];
			});
			$days[(string)$date] = [
				'count' => $count,
				'items' => array_map(static fn (array $item): array => [
					'fileId' => $item['fileId'],
					'kind' => $item['kind'],
					'takenAt' => $item['takenAt'],
				], array_slice($items, 0, $perDay)),
			];
		}

		return [
			'total' => $total,
			'activeDays' => count($days),
			'maxPerDay' => $maxPerDay,
			'busiest' => $busiest,
			'days' => $days,
		];
	}

	/** Heat level 1–4 of a day, relative to the busiest day of the year. */
	public static function level(int $count, int $maxPerDay): int {
		if ($count <= 0 || $maxPerDay <= 0) {
			return 0;
		}
		$ratio = $count / $maxPerDay;
		if ($ratio >= 0.75) {
			return 4;
		}
		if ($ratio >= 0.5) {
			return 3;
		}
		if ($ratio >= 0.25) {
			return 2;
		}
		return 1;
	}
}
