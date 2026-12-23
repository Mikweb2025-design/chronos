<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Weeks;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Pure rules of "Life in weeks": a grid with one row per year and 52 cells.
 *
 * With a birthday a row is one year of life and starts on the birthday; without
 * one it is a calendar year. The first 51 cells are seven days long, the last
 * one takes the one or two days that are left over, so every day has exactly
 * one cell. Dates are integers like 20190714 (see ThenNowRules::dateOf).
 *
 * A cell is addressed by one number: row * 52 + column.
 */
final class WeekRules {
	public const COLUMNS = 52;
	/** Older dates are a camera without a clock, not a memory. */
	public const MIN_YEAR = 1900;
	/** Years ahead shown without a capsule asking for more. */
	public const AHEAD = 3;
	/** A capsule further away than this does not stretch the grid. */
	public const MAX_AHEAD = 30;
	public const MAX_AGE = 120;

	/** A real 'Y-m-d' date as an integer, or null. */
	public static function parse(string $iso): ?int {
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m) !== 1 || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
			return null;
		}
		return (int)($m[1] . $m[2] . $m[3]);
	}

	public static function iso(int $date): string {
		return sprintf('%04d-%02d-%02d', intdiv($date, 10000), intdiv($date, 100) % 100, $date % 100);
	}

	/** A birthday somebody alive today can have. */
	public static function birthdayOk(int $birthday, int $today): bool {
		return $birthday <= $today && intdiv($birthday, 10000) >= max(self::MIN_YEAR, intdiv($today, 10000) - self::MAX_AGE);
	}

	/** First day of a row. A 29 February birthday starts on 1 March in other years. */
	private static function rowStart(int $row, ?int $birthday): DateTimeImmutable {
		$base = new DateTimeImmutable('2000-01-01', new DateTimeZone('UTC'));
		if ($birthday === null) {
			return $base->setDate($row, 1, 1);
		}
		return $base->setDate(intdiv($birthday, 10000) + $row, intdiv($birthday, 100) % 100, $birthday % 100);
	}

	/**
	 * Cell of a day; null for days before the birthday (or before MIN_YEAR).
	 */
	public static function cell(int $date, ?int $birthday = null): ?int {
		$year = intdiv($date, 10000);
		if ($year < self::MIN_YEAR || ($birthday !== null && $date < $birthday)) {
			return null;
		}
		$day = new DateTimeImmutable(self::iso($date), new DateTimeZone('UTC'));
		$row = $year;
		if ($birthday !== null) {
			$row = $year - intdiv($birthday, 10000);
			if ($day < self::rowStart($row, $birthday)) {
				$row--;
			}
		}
		$days = (int)self::rowStart($row, $birthday)->diff($day)->days;
		return $row * self::COLUMNS + min(self::COLUMNS - 1, intdiv($days, 7));
	}

	/** @return array{from: int, to: int} first and last day of a cell */
	public static function range(int $cell, ?int $birthday = null): array {
		$row = intdiv($cell, self::COLUMNS);
		$column = $cell % self::COLUMNS;
		$from = self::rowStart($row, $birthday)->modify('+' . ($column * 7) . ' days');
		$to = $column === self::COLUMNS - 1
			? self::rowStart($row + 1, $birthday)->modify('-1 day')
			: $from->modify('+6 days');
		return ['from' => (int)$from->format('Ymd'), 'to' => (int)$to->format('Ymd')];
	}

	/**
	 * Photos per cell and the one that stands for the week: a favourite, then
	 * the best quality, then the earliest.
	 *
	 * @param iterable<array{id: int, date: int, mtime: int, quality: float, favorite: bool}> $photos
	 * @return array{cells: array<int, array{0: int, 1: int, 2: int}>, photos: int, outside: int} cell => [count, fileId, mtime]
	 */
	public static function collect(iterable $photos, ?int $birthday, int $today): array {
		$cells = [];
		$best = [];
		$count = 0;
		$outside = 0;
		foreach ($photos as $photo) {
			$cell = $photo['date'] > $today ? null : self::cell($photo['date'], $birthday);
			if ($cell === null) {
				$outside++;
				continue;
			}
			$count++;
			$rank = [(int)$photo['favorite'], (float)$photo['quality'], -$photo['date'], -$photo['id']];
			if (!isset($cells[$cell])) {
				$cells[$cell] = [1, $photo['id'], $photo['mtime']];
				$best[$cell] = $rank;
				continue;
			}
			$cells[$cell][0]++;
			if (($rank <=> $best[$cell]) > 0) {
				$cells[$cell][1] = $photo['id'];
				$cells[$cell][2] = $photo['mtime'];
				$best[$cell] = $rank;
			}
		}
		ksort($cells);
		return ['cells' => $cells, 'photos' => $count, 'outside' => $outside];
	}

	/**
	 * First and last row of the grid.
	 *
	 * @param list<int> $filled cells with photos, ascending
	 * @param list<int> $planned cells with a capsule
	 * @return array{0: int, 1: int}
	 */
	public static function rows(array $filled, array $planned, int $today, ?int $birthday): array {
		$now = intdiv((int)self::cell($today, $birthday), self::COLUMNS);
		$first = $now;
		if ($birthday !== null) {
			$first = 0;
		} else {
			foreach (array_merge($filled, $planned) as $cell) {
				$first = min($first, intdiv($cell, self::COLUMNS));
			}
		}
		$last = $now + self::AHEAD;
		foreach ($planned as $cell) {
			$last = max($last, min(intdiv($cell, self::COLUMNS), $now + self::MAX_AHEAD));
		}
		return [$first, $last];
	}

	/**
	 * The longest run of weeks without a photo, between the first week with one
	 * and today (the running week does not count). Ties: the latest run.
	 *
	 * @param list<int> $filled cells with photos, ascending
	 * @return array{cell: int, weeks: int}|null
	 */
	public static function silence(array $filled, int $todayCell): ?array {
		$found = null;
		$count = count($filled);
		for ($i = 0; $i < $count; $i++) {
			$next = $i + 1 < $count ? $filled[$i + 1] : $todayCell;
			$gap = $next - $filled[$i] - 1;
			if ($gap > 0 && ($found === null || $gap >= $found['weeks'])) {
				$found = ['cell' => $filled[$i] + 1, 'weeks' => $gap];
			}
		}
		return $found;
	}

	/**
	 * The week with the most photos; ties: the latest.
	 *
	 * @param array<int, array{0: int}> $cells
	 * @return array{cell: int, count: int}|null
	 */
	public static function fullest(array $cells): ?array {
		$found = null;
		foreach ($cells as $cell => $entry) {
			if ($found === null || $entry[0] > $found['count'] || ($entry[0] === $found['count'] && $cell > $found['cell'])) {
				$found = ['cell' => $cell, 'count' => $entry[0]];
			}
		}
		return $found;
	}
}
