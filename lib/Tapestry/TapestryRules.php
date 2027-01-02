<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tapestry;

use OCA\Chronos\Weeks\WeekRules;

/**
 * Pure rules of the "Tapestry": one row per calendar year, one thread per
 * week (the cells of WeekRules), and which photos a thread is spun from.
 */
final class TapestryRules {
	/** Photos read for one week: enough for its colours, few enough to finish. */
	public const PER_WEEK = 4;

	/**
	 * The photos of every week: the best one of each day first (a favourite,
	 * then quality, then the earliest), so a single party does not take the
	 * whole thread.
	 *
	 * @param iterable<array{id: int, date: int, mtime: int, quality: float, favorite: bool, lat: ?float}> $photos
	 * @return array{cells: array<int, array{0: int, 1: list<array{0: int, 1: int}>}>, photos: int, outside: int, south: bool}
	 *         cell => [photos in the week, [fileId, mtime] of the chosen ones]
	 */
	public static function plan(iterable $photos, int $today): array {
		$weeks = [];
		$counts = [];
		$total = 0;
		$outside = 0;
		$latitudes = 0;
		foreach ($photos as $photo) {
			$cell = $photo['date'] > $today ? null : WeekRules::cell($photo['date']);
			if ($cell === null) {
				$outside++;
				continue;
			}
			$total++;
			$latitudes += $photo['lat'] === null ? 0 : ($photo['lat'] < 0 ? -1 : 1);
			$counts[$cell] = ($counts[$cell] ?? 0) + 1;
			// only the best few of a day can ever be chosen
			$day = &$weeks[$cell][$photo['date']];
			$day[] = [[(int)$photo['favorite'], $photo['quality'], -$photo['id']], $photo['id'], $photo['mtime']];
			if (count($day) > self::PER_WEEK) {
				usort($day, self::byRank(...));
				array_pop($day);
			}
			unset($day);
		}
		ksort($weeks);
		$cells = [];
		foreach ($weeks as $cell => $days) {
			$turns = [];
			foreach ($days as $day) {
				usort($day, self::byRank(...));
				foreach ($day as $turn => $photo) {
					$turns[$turn][] = $photo;
				}
			}
			$chosen = [];
			ksort($turns);
			foreach ($turns as $turn) {
				usort($turn, self::byRank(...));
				array_push($chosen, ...$turn);
			}
			$cells[$cell] = [
				$counts[$cell],
				array_map(static fn (array $p): array => [$p[1], $p[2]], array_slice($chosen, 0, self::PER_WEEK)),
			];
		}
		return ['cells' => $cells, 'photos' => $total, 'outside' => $outside, 'south' => $latitudes < 0];
	}

	/**
	 * What to read next: first one photo of every week, newest week first, so
	 * the whole cloth appears early; then the second of every week, and so on.
	 *
	 * @param array<int, array{0: int, 1: list<array{0: int, 1: int}>}> $cells
	 * @param callable(int, int): bool $known fileId, mtime
	 * @return list<array{0: int, 1: int, 2: int}> cell, fileId, mtime
	 */
	public static function queue(array $cells, callable $known): array {
		$out = [];
		$newest = array_reverse($cells, true);
		for ($turn = 0; $turn < self::PER_WEEK; $turn++) {
			foreach ($newest as $cell => [, $chosen]) {
				if (isset($chosen[$turn]) && !$known(...$chosen[$turn])) {
					$out[] = [$cell, ...$chosen[$turn]];
				}
			}
		}
		return $out;
	}

	private static function byRank(array $one, array $two): int {
		return $two[0] <=> $one[0];
	}
}
