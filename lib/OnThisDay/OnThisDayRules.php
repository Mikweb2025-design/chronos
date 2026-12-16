<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\OnThisDay;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Pure rules of "On this day": which time windows of earlier years belong to a
 * calendar day, how photos are grouped per year, when a notification is due.
 *
 * No Nextcloud, no database, no clock: the current time is always an argument,
 * so every rule is tested with fixed dates (OnThisDayRulesTest).
 *
 * Media rows are plain arrays:
 *   ['fileId' => int, 'kind' => 'image'|'video', 'takenAt' => int (UTC),
 *    'quality' => float, 'favorite' => bool, 'path' => string]
 */
final class OnThisDayRules {
	/** A year is only shown when it holds at least this many photos or videos. */
	public const MIN_PER_YEAR = 3;
	/** How far back the windows reach (and never before this year). */
	public const MAX_YEARS = 40;
	public const MIN_YEAR = 1970;
	/** Window around the day: one day before, one day after. */
	public const SPREAD_DAYS = 1;
	public const DEFAULT_HOUR = 8;
	/** Dates a user can hide: a year has 366, so this is "all of them" without being unbounded. */
	public const MAX_EXCLUDED = 366;
	/** Clips of the "film of this day". */
	public const FILM_MAX_CLIPS = 36;
	public const FILM_MIN_CLIPS = 3;

	/** @return string 'MM-DD' */
	public static function key(int $month, int $day): string {
		return sprintf('%02d-%02d', $month, $day);
	}

	/**
	 * 'MM-DD' (or null = today in the user's zone) to a real calendar date.
	 * 29 February is a valid choice; 30 February is not.
	 *
	 * @return array{month: int, day: int}
	 * @throws \InvalidArgumentException for anything that is not a date
	 */
	public static function parseDate(?string $value, int $now, DateTimeZone $tz): array {
		if ($value === null || trim($value) === '') {
			$local = (new DateTimeImmutable('@' . $now))->setTimezone($tz);
			return ['month' => (int)$local->format('n'), 'day' => (int)$local->format('j')];
		}
		if (preg_match('/^(\d{2})-(\d{2})$/', trim($value), $m) !== 1) {
			throw new \InvalidArgumentException('This date is not possible');
		}
		$month = (int)$m[1];
		$day = (int)$m[2];
		if ($month < 1 || $month > 12 || $day < 1 || $day > (int)(new DateTimeImmutable(sprintf('2024-%02d-01', $month), new DateTimeZone('UTC')))->format('t')) {
			throw new \InvalidArgumentException('This date is not possible');
		}
		return ['month' => $month, 'day' => $day];
	}

	/** 29 February is 28 February in a year that has none. */
	public static function effectiveDay(int $year, int $month, int $day): int {
		$last = (int)(new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new DateTimeZone('UTC')))->format('t');
		return min($day, $last);
	}

	/**
	 * One UTC window per earlier year, newest first: the day itself plus a day
	 * on each side, so a photo taken late the evening before still counts.
	 *
	 * @param int $earliestYear no window older than this (the oldest photo of the user)
	 * @return list<array{year: int, from: int, to: int}>
	 */
	public static function windows(int $month, int $day, int $currentYear, int $earliestYear = self::MIN_YEAR): array {
		$utc = new DateTimeZone('UTC');
		$lowest = max(self::MIN_YEAR, $earliestYear, $currentYear - self::MAX_YEARS);
		$out = [];
		for ($year = $currentYear - 1; $year >= $lowest; $year--) {
			$center = (new DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $year, $month, self::effectiveDay($year, $month, $day)), $utc))->getTimestamp();
			$out[] = [
				'year' => $year,
				'from' => $center - self::SPREAD_DAYS * 86400,
				'to' => $center + (self::SPREAD_DAYS + 1) * 86400 - 1,
			];
		}
		return $out;
	}

	/**
	 * @param list<array{year: int, from: int, to: int}> $windows
	 */
	public static function yearOf(int $takenAt, array $windows): ?int {
		foreach ($windows as $window) {
			if ($takenAt >= $window['from'] && $takenAt <= $window['to']) {
				return $window['year'];
			}
		}
		return null;
	}

	/**
	 * Photos inside the folders the user chose to index (empty = everywhere)
	 * and outside the folder Chronos writes its own films to.
	 *
	 * @param list<string> $chosen
	 */
	public static function pathAllowed(string $path, array $chosen, string $filmFolder): bool {
		$path = '/' . ltrim($path, '/');
		if ($filmFolder !== '' && str_starts_with($path, '/' . trim($filmFolder, '/') . '/')) {
			return false;
		}
		if ($chosen === []) {
			return true;
		}
		foreach ($chosen as $folder) {
			if (str_starts_with($path, rtrim($folder, '/') . '/')) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Groups media by the year of their window. Years with fewer than
	 * $min items are dropped; inside a year favourites and sharp photos come
	 * first. `count` is the real number, `items` is cut to $perYear.
	 *
	 * @param list<array<string, mixed>> $rows
	 * @param list<array{year: int, from: int, to: int}> $windows
	 * @return list<array{year: int, count: int, items: list<array<string, mixed>>}>
	 */
	public static function groupByYear(array $rows, array $windows, int $perYear = 24, int $min = self::MIN_PER_YEAR): array {
		$byYear = [];
		foreach ($rows as $row) {
			$year = self::yearOf((int)$row['takenAt'], $windows);
			if ($year === null) {
				continue;
			}
			$byYear[$year][] = $row;
		}
		krsort($byYear);
		$out = [];
		foreach ($byYear as $year => $items) {
			if (count($items) < $min) {
				continue;
			}
			usort($items, static function (array $a, array $b): int {
				return [(int)!empty($b['favorite']), (float)($b['quality'] ?? 0), (int)$a['takenAt'], (int)$a['fileId']]
					<=> [(int)!empty($a['favorite']), (float)($a['quality'] ?? 0), (int)$b['takenAt'], (int)$b['fileId']];
			});
			$out[] = ['year' => (int)$year, 'count' => count($items), 'items' => array_slice($items, 0, max(1, $perYear))];
		}
		return $out;
	}

	/**
	 * Clips for the film of the day: take turns between the years (best of
	 * each first), so a year with 400 photos does not drown a year with 5.
	 *
	 * @param list<array{year: int, count: int, items: list<array<string, mixed>>}> $years items must already be the candidates to choose from
	 * @return list<int> file ids
	 */
	public static function filmSelection(array $years, int $max = self::FILM_MAX_CLIPS): array {
		$ids = [];
		$round = 0;
		do {
			$added = false;
			foreach ($years as $year) {
				if (isset($year['items'][$round])) {
					$ids[] = (int)$year['items'][$round]['fileId'];
					$added = true;
					if (count($ids) >= $max) {
						return $ids;
					}
				}
			}
			$round++;
		} while ($added);
		return $ids;
	}

	/**
	 * @param mixed $raw stored JSON text or array
	 * @return list<string> sorted, unique, valid 'MM-DD' keys
	 */
	public static function normalizeExcluded(mixed $raw): array {
		if (is_string($raw)) {
			$raw = json_decode($raw, true);
		}
		if (!is_array($raw)) {
			return [];
		}
		$clean = [];
		foreach ($raw as $value) {
			if (!is_string($value)) {
				continue;
			}
			try {
				$date = self::parseDate($value, 0, new DateTimeZone('UTC'));
			} catch (\InvalidArgumentException) {
				continue;
			}
			$clean[self::key($date['month'], $date['day'])] = true;
		}
		$keys = array_keys($clean);
		sort($keys);
		return array_slice($keys, 0, self::MAX_EXCLUDED);
	}

	public static function normalizeHour(int $hour): int {
		return $hour < 0 || $hour > 23 ? self::DEFAULT_HOUR : $hour;
	}

	/**
	 * The local calendar date ('Y-m-d') a notification is due for, or null.
	 * Due from the chosen hour until the end of that local day, once per day.
	 *
	 * @param array{notify?: bool, hour?: int} $prefs
	 * @param string $lastNotified local date of the last notification, '' if never
	 */
	public static function notificationDue(array $prefs, int $now, DateTimeZone $tz, string $lastNotified): ?string {
		if (empty($prefs['notify'])) {
			return null;
		}
		$local = (new DateTimeImmutable('@' . $now))->setTimezone($tz);
		if ((int)$local->format('G') < self::normalizeHour((int)($prefs['hour'] ?? self::DEFAULT_HOUR))) {
			return null;
		}
		$today = $local->format('Y-m-d');
		return $lastNotified === $today ? null : $today;
	}
}
