<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Echoes;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Pure rules of "Echoes": the photos and videos taken on the same calendar
 * day (month-day) as a capsule's unlock date, in other years.
 *
 * No Nextcloud, no database, no clock: every rule takes its time arguments,
 * so the tests run with fixed dates (EchoRulesTest).
 *
 * Matching decisions, deliberately stricter than "On this day":
 *  - the day is the exact local calendar day in the capsule's unlock time
 *    zone — no ±1 day spread;
 *  - 29 February matches only 29 February, i.e. leap years only (a capsule
 *    that opens on 29 February echoes only leap-day photos, never 28 Feb
 *    or 1 Mar);
 *  - the unlock year itself never echoes (the capsule's own day is shown
 *    by the capsule, not by the gallery);
 *  - media without a usable taken date (takenAt <= 0) never matches.
 *
 * Media rows are plain arrays:
 *   ['fileId' => int, 'kind' => 'image'|'video', 'takenAt' => int (UTC),
 *    'quality' => float, 'favorite' => bool, 'path' => string]
 */
final class EchoRules {
	/** Items returned per year; `count` still holds the real total. */
	public const PER_YEAR = 24;
	/** How far back the query windows reach at most. */
	public const MAX_YEARS = 60;
	public const MIN_YEAR = 1970;

	/**
	 * Local calendar date of a UTC timestamp in $tz.
	 *
	 * @return array{year: int, month: int, day: int}
	 */
	public static function localDate(int $timestamp, DateTimeZone $tz): array {
		$local = (new DateTimeImmutable('@' . $timestamp))->setTimezone($tz);
		return [
			'year' => (int)$local->format('Y'),
			'month' => (int)$local->format('n'),
			'day' => (int)$local->format('j'),
		];
	}

	public static function isLeapYear(int $year): bool {
		return $year % 4 === 0 && ($year % 100 !== 0 || $year % 400 === 0);
	}

	/**
	 * Whether a year has the given month-day at all (29 February only in
	 * leap years; every other date exists every year).
	 */
	public static function dateExists(int $year, int $month, int $day): bool {
		if ($month === 2 && $day === 29) {
			return self::isLeapYear($year);
		}
		return checkdate($month, $day, $year);
	}

	/**
	 * One exact local-day UTC window per year, newest first: every year in
	 * [$earliestYear, $currentYear] except the unlock year, skipping years
	 * in which the date does not exist. Windows are built with local
	 * midnights, so a DST day is 23 or 25 hours long, not 24.
	 *
	 * @return list<array{year: int, from: int, to: int}>
	 */
	public static function windows(int $month, int $day, int $unlockYear, int $currentYear, int $earliestYear, DateTimeZone $tz): array {
		$lowest = max(self::MIN_YEAR, $earliestYear, $currentYear - self::MAX_YEARS);
		$out = [];
		for ($year = $currentYear; $year >= $lowest; $year--) {
			if ($year === $unlockYear) {
				continue;
			}
			if (!self::dateExists($year, $month, $day)) {
				continue;
			}
			$start = new DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $year, $month, $day), $tz);
			$out[] = [
				'year' => $year,
				'from' => $start->getTimestamp(),
				'to' => $start->modify('+1 day')->getTimestamp() - 1,
			];
		}
		return $out;
	}

	/**
	 * Honest status of a capsule for the echoes endpoint. Echoes exist only
	 * for a capsule whose contents are open: state opened/broken and the
	 * unlock moment reached (a broken seal is visible content at any
	 * time, like everywhere else in the app). A sealed capsule reports
	 * 'sealed' — even when its moment has come but nobody opened it yet —
	 * and a draft reports 'not_opened'.
	 */
	public static function statusFor(string $state, int $unlockAt, int $now): string {
		if ($state === 'broken') {
			return 'ok';
		}
		if ($state === 'opened') {
			return $now >= $unlockAt ? 'ok' : 'sealed';
		}
		if ($state === 'sealed') {
			return 'sealed';
		}
		return 'not_opened';
	}

	/**
	 * Groups media rows by their local calendar year, keeping only exact
	 * month-day matches in other years. Inside a year, favourites and
	 * sharp photos come first (same order as "On this day"); `count` is
	 * the real number, `items` is cut to $perYear.
	 *
	 * The exact re-check in $tz is what makes the rule hold even when the
	 * rows come from wider query windows.
	 *
	 * @param list<array<string, mixed>> $rows
	 * @param int[] $excludeFileIds file ids of the capsule's own items
	 * @return list<array{year: int, count: int, items: list<array<string, mixed>>}>
	 */
	public static function group(array $rows, int $month, int $day, int $unlockYear, DateTimeZone $tz, array $excludeFileIds = [], int $perYear = self::PER_YEAR): array {
		$exclude = [];
		foreach ($excludeFileIds as $fileId) {
			$exclude[(int)$fileId] = true;
		}
		$byYear = [];
		foreach ($rows as $row) {
			$takenAt = (int)($row['takenAt'] ?? 0);
			if ($takenAt <= 0) {
				continue;
			}
			$kind = (string)($row['kind'] ?? '');
			if ($kind !== 'image' && $kind !== 'video') {
				continue;
			}
			if (isset($exclude[(int)($row['fileId'] ?? 0)])) {
				continue;
			}
			$local = self::localDate($takenAt, $tz);
			if ($local['month'] !== $month || $local['day'] !== $day) {
				continue;
			}
			if ($local['year'] === $unlockYear) {
				continue;
			}
			$byYear[$local['year']][] = $row;
		}
		krsort($byYear);
		$out = [];
		foreach ($byYear as $year => $items) {
			usort($items, static function (array $a, array $b): int {
				return [(int)!empty($b['favorite']), (float)($b['quality'] ?? 0), (int)$a['takenAt'], (int)$a['fileId']]
					<=> [(int)!empty($a['favorite']), (float)($a['quality'] ?? 0), (int)$b['takenAt'], (int)$b['fileId']];
			});
			$out[] = ['year' => (int)$year, 'count' => count($items), 'items' => array_slice($items, 0, max(1, $perYear))];
		}
		return $out;
	}
}
