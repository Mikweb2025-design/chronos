<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\ThenNow;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Pure rules of "Then & now": which photos were taken at the same place, which
 * two of them make the best pair and which years form the strip in between.
 *
 * No Nextcloud, no database, no clock (ThenNowRulesTest). Coordinates come in
 * and are used for grouping only: nothing returned here contains a position or
 * a distance.
 *
 * A photo is a plain array:
 *   ['id' => int, 'date' => int (20190714, wall clock), 'takenAt' => int,
 *    'fileDated' => bool, 'lat' => float, 'lon' => float, 'width' => int,
 *    'height' => int, 'favorite' => bool, 'etag' => string]
 *
 * A look is a stored FrameSignature: ['aspect' => float, 'shape' => list<int>|null]
 */
final class ThenNowRules {
	/** Photos inside this radius around the middle of a place belong to it. */
	public const RADIUS_M = 60.0;
	/** Places examined in detail (previews, framing) and places shown. */
	public const MAX_PLACES = 60;
	public const MAX_SHOWN = 40;
	/** Photos compared per place, spread over its years. */
	public const MAX_CANDIDATES = 14;
	public const MAX_STOPS = 12;
	public const MAX_PEOPLE = 12;

	/** Below this, two views have so little in common that they are no pair. */
	public const FRAMING_MIN = 0.25;
	/** A step of the strip was not chosen by its framing, so it has to earn its place. */
	private const FRAMING_STOP = 0.28;
	public const FRAMING_SIMILAR = 0.42;
	public const FRAMING_CLOSE = 0.6;
	/** Used while a photo has not been looked at yet. */
	private const FRAMING_UNKNOWN = 0.25;

	private const M_PER_DEGREE = 111_320.0;

	// ----- dates ---------------------------------------------------------

	/**
	 * Calendar date of a photo as 20190714. EXIF and Memories store the wall
	 * clock of the camera as if it were UTC; a date that was copied from the
	 * file (takenAt = mtime) is a real instant and follows the user's zone.
	 */
	public static function dateOf(int $takenAt, int $mtime, DateTimeZone $tz): int {
		$date = new DateTimeImmutable('@' . $takenAt);
		if ($takenAt === $mtime) {
			$date = $date->setTimezone($tz);
		}
		return (int)$date->format('Ymd');
	}

	public static function yearOf(int $date): int {
		return intdiv($date, 10000);
	}

	public static function iso(int $date): string {
		return sprintf('%04d-%02d-%02d', intdiv($date, 10000), intdiv($date, 100) % 100, $date % 100);
	}

	/** At least one full calendar year between two dates, in either order. */
	public static function yearApart(int $a, int $b): bool {
		return abs($a - $b) >= 10000;
	}

	/** 'same' time of year, 'opposite' half of the year, or ''. */
	public static function season(int $a, int $b): string {
		$gap = abs(self::dayOfYear($a) - self::dayOfYear($b));
		$gap = min($gap, 365 - $gap);
		return $gap <= 31 ? 'same' : ($gap >= 150 ? 'opposite' : '');
	}

	private static function dayOfYear(int $date): int {
		// a fixed non-leap year; 29 February counts as 1 March
		return (int)gmdate('z', (int)gmmktime(12, 0, 0, intdiv($date, 100) % 100, $date % 100, 2001));
	}

	// ----- frames --------------------------------------------------------

	/** 'landscape', 'portrait', 'square', or '' when the size is unknown. */
	public static function orientation(float $aspect): string {
		if ($aspect <= 0) {
			return '';
		}
		return $aspect > 1.08 ? 'landscape' : ($aspect < 0.92 ? 'portrait' : 'square');
	}

	/**
	 * @param array<string, mixed> $photo
	 * @param array{aspect: float, shape: list<int>|null}|null $look the preview knows best (rotation applied)
	 */
	private static function orientationOf(array $photo, ?array $look): string {
		if ($look !== null && $look['aspect'] > 0) {
			return self::orientation($look['aspect']);
		}
		return $photo['height'] > 0 ? self::orientation($photo['width'] / $photo['height']) : '';
	}

	// ----- places --------------------------------------------------------

	public static function validPosition(?float $lat, ?float $lon): bool {
		if ($lat === null || $lon === null || abs($lat) > 90 || abs($lon) > 180) {
			return false;
		}
		// 0/0 is what cameras write when they had no signal
		return abs($lat) > 0.0001 || abs($lon) > 0.0001;
	}

	/**
	 * Groups photos into places. Two passes: photos join the nearest seed
	 * within the radius (or become one), then every photo moves to the busiest
	 * middle within reach, so a place does not depend on which photo happened
	 * to come first and stragglers do not found a second place next door.
	 *
	 * @param list<array<string, mixed>> $photos
	 * @return list<list<array<string, mixed>>> only places with photos a year apart
	 */
	public static function places(array $photos): array {
		$centres = [];
		$grid = [];
		$sums = [];
		foreach ($photos as $photo) {
			$at = self::nearest($photo['lat'], $photo['lon'], $centres, $grid);
			if ($at === null) {
				$at = count($centres);
				$centres[$at] = [$photo['lat'], $photo['lon']];
				$grid[self::cell($photo['lat'], $photo['lon'])][] = $at;
				$sums[$at] = [0.0, 0.0, 0];
			}
			$sums[$at][0] += $photo['lat'];
			// relative to the seed: safe across the 180th meridian
			$sums[$at][1] += self::lonDelta($photo['lon'], $centres[$at][1]);
			$sums[$at][2]++;
		}
		$grid = [];
		foreach ($sums as $at => [$lat, $lon, $n]) {
			$centres[$at] = [$lat / $n, self::wrapLon($centres[$at][1] + $lon / $n)];
			$grid[self::cell(...$centres[$at])][] = $at;
		}
		$sizes = array_column($sums, 2);
		$members = [];
		foreach ($photos as $photo) {
			$at = self::nearest($photo['lat'], $photo['lon'], $centres, $grid, $sizes);
			if ($at !== null) {
				$members[$at][] = $photo;
			}
		}
		$places = [];
		foreach ($members as $list) {
			$dates = array_column($list, 'date');
			if (self::yearApart(min($dates), max($dates))) {
				$places[] = $list;
			}
		}
		return $places;
	}

	/**
	 * The nearest middle within the radius, or the busiest one if sizes are given.
	 *
	 * @param array<int, array{0: float, 1: float}> $centres
	 * @param array<string, list<int>> $grid
	 * @param list<int> $sizes
	 */
	private static function nearest(float $lat, float $lon, array $centres, array $grid, array $sizes = []): ?int {
		$best = null;
		$bestRank = [PHP_INT_MIN, 0.0];
		$row = self::row($lat);
		for ($r = $row - 1; $r <= $row + 1; $r++) {
			$columns = self::columns($r);
			$column = self::column($lon, $columns);
			// near the poles a row has very few columns: visit each one once
			$seen = [];
			for ($c = $column - 1; $c <= $column + 1; $c++) {
				$wrapped = (($c % $columns) + $columns) % $columns;
				if (isset($seen[$wrapped])) {
					continue;
				}
				$seen[$wrapped] = true;
				foreach ($grid[$r . ':' . $wrapped] ?? [] as $index) {
					$distance = self::metres($lat, $lon, $centres[$index][0], $centres[$index][1]);
					$rank = [$sizes[$index] ?? 0, -$distance];
					if ($distance <= self::RADIUS_M && $rank > $bestRank) {
						$bestRank = $rank;
						$best = $index;
					}
				}
			}
		}
		return $best;
	}

	private static function row(float $lat): int {
		return (int)floor($lat * self::M_PER_DEGREE / self::RADIUS_M);
	}

	/** Columns of a grid row, at least one radius wide everywhere in it. */
	private static function columns(int $row): int {
		$edge = min(90.0, max(abs($row), abs($row + 1)) * self::RADIUS_M / self::M_PER_DEGREE);
		return max(1, (int)floor(360 * self::M_PER_DEGREE * cos(deg2rad($edge)) / self::RADIUS_M));
	}

	private static function column(float $lon, int $columns): int {
		return min($columns - 1, (int)floor(($lon + 180) / 360 * $columns));
	}

	private static function cell(float $lat, float $lon): string {
		$row = self::row($lat);
		return $row . ':' . self::column($lon, self::columns($row));
	}

	private static function lonDelta(float $a, float $b): float {
		return self::wrapLon($a - $b);
	}

	private static function wrapLon(float $lon): float {
		return $lon > 180 ? $lon - 360 : ($lon < -180 ? $lon + 360 : $lon);
	}

	/** Flat-earth distance: exact enough for a radius of a few steps. */
	private static function metres(float $latA, float $lonA, float $latB, float $lonB): float {
		$y = ($latA - $latB) * self::M_PER_DEGREE;
		$x = self::lonDelta($lonA, $lonB) * self::M_PER_DEGREE * cos(deg2rad(($latA + $latB) / 2));
		return sqrt($x * $x + $y * $y);
	}

	// ----- pairs ---------------------------------------------------------

	/**
	 * The photos of a place worth comparing: the years take turns (oldest,
	 * newest, then inwards), favourites first, the rest in a stable shuffle so
	 * a burst of forty near-identical shots does not use up every seat.
	 *
	 * @param list<array<string, mixed>> $photos
	 * @return list<array<string, mixed>>
	 */
	public static function candidates(array $photos, int $max = self::MAX_CANDIDATES): array {
		$years = [];
		foreach ($photos as $photo) {
			$years[self::yearOf($photo['date'])][] = $photo;
		}
		ksort($years);
		foreach ($years as &$list) {
			usort($list, static fn (array $a, array $b): int => [$b['favorite'], crc32((string)$a['id']), $a['id']] <=> [$a['favorite'], crc32((string)$b['id']), $b['id']]);
		}
		unset($list);
		$order = [];
		$keys = array_keys($years);
		while ($keys !== []) {
			$order[] = array_shift($keys);
			if ($keys !== []) {
				$order[] = array_pop($keys);
			}
		}
		$out = [];
		for ($round = 0; count($out) < $max; $round++) {
			$added = false;
			foreach ($order as $year) {
				if (isset($years[$year][$round]) && count($out) < $max) {
					$out[] = $years[$year][$round];
					$added = true;
				}
			}
			if (!$added) {
				break;
			}
		}
		return $out;
	}

	public static function pairKey(int $a, int $b): string {
		return min($a, $b) . '-' . max($a, $b);
	}

	/**
	 * Similarity of two framings, or null while one of them is unknown.
	 *
	 * @param array<int, array{aspect: float, shape: list<int>|null}> $looks
	 * @param array<string, float> $memo
	 */
	private static function framing(int $a, int $b, array $looks, array &$memo): ?float {
		$shapeA = $looks[$a]['shape'] ?? null;
		$shapeB = $looks[$b]['shape'] ?? null;
		if ($shapeA === null || $shapeB === null) {
			return null;
		}
		return $memo[self::pairKey($a, $b)] ??= FrameSignature::similarity($shapeA, $shapeB);
	}

	/** Framing first, then the years in between, then light and season. */
	private static function score(?float $framing, int $dateA, int $dateB, bool $favorite): float {
		$years = abs($dateA - $dateB) / 10000;
		return 0.55 * ($framing ?? self::FRAMING_UNKNOWN)
			+ 0.25 * sqrt(min(1.0, $years / 12))
			+ match (self::season($dateA, $dateB)) {
				'same' => 0.12,
				'opposite' => 0.09,
				default => 0.0,
			}
			+ ($favorite ? 0.08 : 0.0);
	}

	/**
	 * The best pair of a place and its strip of years, or null.
	 *
	 * @param list<array<string, mixed>> $candidates
	 * @param array<int, array{aspect: float, shape: list<int>|null}> $looks
	 * @param array<string, true> $dismissed pair keys the user turned down
	 * @return array{then: int, now: int, score: float, view: string, season: string, stops: list<array<string, mixed>>}|null
	 */
	public static function bestPair(array $candidates, array $looks, array $dismissed = []): ?array {
		usort($candidates, static fn (array $a, array $b): int => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);
		$memo = [];
		$best = null;
		$count = count($candidates);
		for ($i = 0; $i < $count; $i++) {
			for ($j = $count - 1; $j > $i; $j--) {
				[$then, $now] = [$candidates[$i], $candidates[$j]];
				if (!self::yearApart($then['date'], $now['date'])) {
					break;
				}
				if (isset($dismissed[self::pairKey($then['id'], $now['id'])]) || !self::sameOrientation($then, $now, $looks)) {
					continue;
				}
				$framing = self::framing($then['id'], $now['id'], $looks, $memo);
				if ($framing !== null && $framing < self::FRAMING_MIN) {
					continue;
				}
				$score = self::score($framing, $then['date'], $now['date'], $then['favorite'] || $now['favorite']);
				if ($best === null || $score > $best['score']) {
					$best = ['then' => $then, 'now' => $now, 'score' => $score, 'framing' => $framing];
				}
			}
		}
		if ($best === null) {
			return null;
		}
		return [
			'then' => $best['then']['id'],
			'now' => $best['now']['id'],
			'score' => round($best['score'], 4),
			'view' => self::viewLabel($best['framing']),
			'season' => self::season($best['then']['date'], $best['now']['date']),
			'stops' => self::stops($candidates, $best['then'], $best['now'], $looks, $dismissed, $memo),
		];
	}

	public static function viewLabel(?float $framing): string {
		return match (true) {
			$framing === null => '',
			$framing >= self::FRAMING_CLOSE => 'close',
			$framing >= self::FRAMING_SIMILAR => 'similar',
			default => '',
		};
	}

	/**
	 * One photo per year, the one that fits the chosen pair best. A year whose
	 * photos all look somewhere else is left out.
	 *
	 * @param list<array<string, mixed>> $candidates sorted by date
	 * @param array<string, mixed> $then
	 * @param array<string, mixed> $now
	 * @param array<int, array{aspect: float, shape: list<int>|null}> $looks
	 * @param array<string, true> $dismissed
	 * @param array<string, float> $memo
	 * @return list<array<string, mixed>>
	 */
	private static function stops(array $candidates, array $then, array $now, array $looks, array $dismissed, array &$memo): array {
		$fixed = [self::yearOf($then['date']) => $then, self::yearOf($now['date']) => $now];
		$years = [];
		foreach ($candidates as $photo) {
			$year = self::yearOf($photo['date']);
			if (isset($fixed[$year])
				|| isset($dismissed[self::pairKey($then['id'], $photo['id'])])
				|| isset($dismissed[self::pairKey($now['id'], $photo['id'])])
				|| !self::sameOrientation($then, $photo, $looks)) {
				continue;
			}
			$a = self::framing($then['id'], $photo['id'], $looks, $memo);
			$b = self::framing($now['id'], $photo['id'], $looks, $memo);
			$fit = $a === null || $b === null ? self::FRAMING_STOP : max($a, $b);
			if ($fit >= self::FRAMING_STOP && $fit > ($years[$year]['fit'] ?? -1.0)) {
				$years[$year] = ['fit' => $fit, 'photo' => $photo];
			}
		}
		// too many years: the best fitting ones stay
		uasort($years, static fn (array $a, array $b): int => $b['fit'] <=> $a['fit']);
		$chosen = $fixed;
		foreach (array_slice($years, 0, self::MAX_STOPS - count($fixed), true) as $year => $entry) {
			$chosen[$year] = $entry['photo'];
		}
		ksort($chosen);
		return array_values($chosen);
	}

	/**
	 * @param array<string, mixed> $a
	 * @param array<string, mixed> $b
	 * @param array<int, array{aspect: float, shape: list<int>|null}> $looks
	 */
	private static function sameOrientation(array $a, array $b, array $looks): bool {
		$first = self::orientationOf($a, $looks[$a['id']] ?? null);
		$second = self::orientationOf($b, $looks[$b['id']] ?? null);
		return $first === '' || $second === '' || $first === $second;
	}

	/**
	 * All places, best first: one entry per place, never two.
	 *
	 * @param list<array<string, mixed>> $photos
	 * @param array<int, array{aspect: float, shape: list<int>|null}> $looks
	 * @param array<string, true> $dismissed pair keys
	 * @param array<int, true> $hidden photos whose whole place the user turned down
	 * @return array{places: int, items: list<array<string, mixed>>, want: list<array{0: int, 1: string}>} `want` = photos to look at, most useful first, with their etag
	 */
	public static function plan(array $photos, array $looks, array $dismissed = [], array $hidden = []): array {
		$places = array_values(array_filter(
			self::places($photos),
			static function (array $members) use ($hidden): bool {
				foreach ($members as $photo) {
					if (isset($hidden[$photo['id']])) {
						return false;
					}
				}
				return true;
			},
		));
		$promise = static function (array $members): array {
			$years = array_unique(array_map(static fn (array $p): int => self::yearOf($p['date']), $members));
			return [max($years) - min($years) + count($years), count($members), -$members[0]['id']];
		};
		$order = array_map($promise, $places);
		arsort($order);

		$items = [];
		$want = [];
		$rank = 0;
		foreach (array_slice(array_keys($order), 0, self::MAX_PLACES) as $index) {
			$candidates = self::candidates($places[$index]);
			foreach ($candidates as $seat => $photo) {
				$want[] = [$rank + 4 * $seat, $photo['id'], $photo['etag']];
			}
			$rank++;
			$pair = self::bestPair($candidates, $looks, $dismissed);
			if ($pair !== null) {
				$items[] = ['kind' => 'place'] + $pair;
			}
		}
		sort($want);
		usort($items, static fn (array $a, array $b): int => [$b['score'], $a['then']] <=> [$a['score'], $b['then']]);
		return [
			'places' => count($places),
			'items' => array_slice($items, 0, self::MAX_SHOWN),
			'want' => array_map(static fn (array $w): array => [$w[1], $w[2]], $want),
		];
	}

	// ----- people --------------------------------------------------------

	/**
	 * The strip of one person: the clearest face of each year, all in the same
	 * orientation, compared from the first year to the last.
	 *
	 * @param list<array<string, mixed>> $photos photos with an extra 'face' => ['x','y','w','h'] (0..1)
	 * @param array<string, true> $dismissed
	 * @return array{then: int, now: int, score: float, view: string, season: string, stops: list<array<string, mixed>>}|null
	 */
	public static function personPair(array $photos, array $dismissed = []): ?array {
		$byOrientation = [];
		foreach ($photos as $photo) {
			$area = $photo['face']['w'] * $photo['face']['h'];
			$orientation = self::orientationOf($photo, null);
			if ($orientation === '' || $area < 0.006) {
				continue;
			}
			$year = self::yearOf($photo['date']);
			$known = $byOrientation[$orientation][$year] ?? null;
			if ($known === null || $area > $known['face']['w'] * $known['face']['h']) {
				$byOrientation[$orientation][$year] = $photo;
			}
		}
		$best = null;
		foreach ($byOrientation as $years) {
			ksort($years);
			$stops = array_values($years);
			$count = count($stops);
			for ($i = 0; $i < $count; $i++) {
				for ($j = $count - 1; $j > $i; $j--) {
					[$then, $now] = [$stops[$i], $stops[$j]];
					if (!self::yearApart($then['date'], $now['date'])) {
						break;
					}
					if (isset($dismissed[self::pairKey($then['id'], $now['id'])])) {
						continue;
					}
					$ratio = min($then['face']['h'], $now['face']['h']) / max($then['face']['h'], $now['face']['h']);
					$score = 0.6 * sqrt(min(1.0, abs($then['date'] - $now['date']) / 180000)) + 0.4 * $ratio;
					if ($best === null || $score > $best['score']) {
						$best = ['then' => $then['id'], 'now' => $now['id'], 'score' => round($score, 4), 'view' => '', 'season' => '', 'stops' => $stops];
					}
				}
			}
		}
		if ($best !== null && count($best['stops']) > self::MAX_STOPS) {
			$best['stops'] = self::thin($best['stops'], [$best['then'], $best['now']]);
		}
		return $best;
	}

	/**
	 * Evenly spread stops that always keep the chosen two.
	 *
	 * @param list<array<string, mixed>> $stops
	 * @param list<int> $keep
	 * @return list<array<string, mixed>>
	 */
	private static function thin(array $stops, array $keep): array {
		$others = array_values(array_filter($stops, static fn (array $s): bool => !in_array($s['id'], $keep, true)));
		$room = self::MAX_STOPS - count($keep);
		$chosen = array_flip($keep);
		for ($i = 0; $i < $room; $i++) {
			$chosen[$others[(int)floor($i * count($others) / $room)]['id']] = true;
		}
		return array_values(array_filter($stops, static fn (array $s): bool => isset($chosen[$s['id']])));
	}

	// ----- alignment -----------------------------------------------------

	/**
	 * Keeps a stored alignment inside what the editor can produce: shift as a
	 * fraction of the frame, zoom, rotation in degrees.
	 *
	 * @return array{x: float, y: float, s: float, r: float}
	 */
	public static function normalizeAlign(float $x, float $y, float $s, float $r): array {
		$clamp = static fn (float $v, float $min, float $max, float $default): float => is_finite($v) ? round(max($min, min($max, $v)), 4) : $default;
		return [
			'x' => $clamp($x, -0.5, 0.5, 0.0),
			'y' => $clamp($y, -0.5, 0.5, 0.0),
			's' => $clamp($s, 0.5, 3.0, 1.0),
			'r' => $clamp($r, -20.0, 20.0, 0.0),
		];
	}
}
