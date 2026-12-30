<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Journeys;

use OCA\Chronos\Traditions\TraditionRules;

/**
 * Pure rules of "Journeys": every time somebody left home, told from the days
 * and positions of the photos.
 *
 * No Nextcloud, no database, no clock (JourneyRulesTest). A photo is
 *   ['id' => int, 'date' => int (20190714, wall clock), 'takenAt' => int,
 *    'lat' => ?float, 'lon' => ?float, 'favorite' => bool, 'quality' => float,
 *    'path' => string]
 * Positions never leave this class: a result only says how far and in which
 * direction from home something was.
 *
 * How it works
 *  1. Home is where photos were taken on the most days. A year in which
 *     another place clearly leads has its own home (people move).
 *  2. A day is away when most of its photos are more than AWAY_KM from home.
 *  3. Away days form a journey until a day at home, or more than MAX_GAP_DAYS
 *     without a photo.
 */
final class JourneyRules {
	public const AWAY_KM = 60.0;
	/** A new stop of a journey begins this far from the one before. */
	public const STOP_KM = 25.0;
	public const MAX_GAP_DAYS = 3;
	/** Longer than this is living somewhere else, not a journey. */
	public const MAX_DAYS = 90;
	public const MIN_PHOTOS = 3;
	/** Days with photos in one place before it can be called home. */
	public const MIN_HOME_DAYS = 10;
	private const YEAR_HOME_DAYS = 20;
	private const YEAR_HOME_SHARE = 0.4;
	/** About 22 km. */
	private const CELL = 0.2;
	public const MAX_STOPS = 12;
	public const SHOWN_PHOTOS = 9;
	public const FILM_PHOTOS = 40;
	public const MAX_LISTED = 200;
	public const EARTH_KM = 40075;

	/**
	 * @param list<array<string, mixed>> $photos oldest first
	 * @return array{
	 *     home: bool, located: int,
	 *     journeys: list<array<string, mixed>>, total: int,
	 *     km: int, days: int, farthest: ?int, longest: ?int
	 * } journeys newest first
	 */
	public static function find(array $photos): array {
		$located = array_values(array_filter($photos, self::hasPosition(...)));
		$empty = ['home' => false, 'located' => count($located), 'journeys' => [], 'total' => 0, 'km' => 0, 'days' => 0, 'farthest' => null, 'longest' => null];
		usort($located, static fn (array $a, array $b): int => [$a['date'], $a['takenAt'], $a['id']] <=> [$b['date'], $b['takenAt'], $b['id']]);
		$home = self::home($located, self::MIN_HOME_DAYS);
		if ($home === null) {
			return $empty;
		}
		$homes = self::homesByYear($located, $home);

		$days = [];
		foreach ($located as $photo) {
			$days[$photo['date']][] = $photo;
		}

		$journeys = [];
		$open = null;
		$close = static function () use (&$open, &$journeys): void {
			if ($open !== null && count($open['photos']) >= self::MIN_PHOTOS
				&& $open['last'] - $open['first'] < self::MAX_DAYS) {
				$journeys[] = self::describe($open);
			}
			$open = null;
		};
		foreach ($days as $date => $list) {
			$base = $homes[intdiv($date, 10000)];
			$number = self::dayNumber($date);
			// a journey over New Year's Eve keeps the home it started from
			if ($open !== null && $number - $open['last'] <= self::MAX_GAP_DAYS + 1) {
				$base = $open['home'];
			}
			$away = array_values(array_filter($list, static fn (array $p): bool => self::km($base[0], $base[1], $p['lat'], $p['lon']) > self::AWAY_KM));
			if (count($away) * 2 <= count($list)) {
				$close();
				continue;
			}
			if ($open !== null && $number - $open['last'] > self::MAX_GAP_DAYS + 1) {
				$close();
			}
			$open ??= ['home' => $base, 'from' => $date, 'first' => $number, 'photos' => []];
			$open['to'] = $date;
			$open['last'] = $number;
			array_push($open['photos'], ...$away);
		}
		$close();

		if ($journeys === []) {
			return ['home' => true] + $empty;
		}
		$journeys = array_reverse($journeys);
		$farthest = $journeys[0];
		$longest = $journeys[0];
		foreach ($journeys as $journey) {
			if ($journey['far'] > $farthest['far']) {
				$farthest = $journey;
			}
			if ($journey['days'] > $longest['days']) {
				$longest = $journey;
			}
		}
		$listed = array_slice($journeys, 0, self::MAX_LISTED);
		// the records are always part of the list, however old they are
		foreach ([$farthest, $longest] as $record) {
			if (!in_array($record['id'], array_column($listed, 'id'), true)) {
				$listed[] = $record;
			}
		}
		return [
			'home' => true,
			'located' => count($located),
			'journeys' => $listed,
			'total' => count($journeys),
			'km' => array_sum(array_column($journeys, 'km')),
			'days' => array_sum(array_column($journeys, 'days')),
			'farthest' => $farthest['id'],
			'longest' => $longest['id'],
		];
	}

	private static function hasPosition(array $photo): bool {
		$lat = $photo['lat'];
		$lon = $photo['lon'];
		return $lat !== null && $lon !== null && abs($lat) <= 90 && abs($lon) <= 180
			&& (abs($lat) > 0.0001 || abs($lon) > 0.0001);
	}

	/** @return array{0: int, 1: int} row and column of the grid cell */
	private static function cell(float $lat, float $lon): array {
		$row = (int)floor($lat / self::CELL);
		return [$row, (int)floor($lon * max(0.05, cos(deg2rad($row * self::CELL))) / self::CELL)];
	}

	/**
	 * The place with photos on the most days.
	 *
	 * @param list<array<string, mixed>> $photos
	 * @return array{0: float, 1: float, 2: int}|null latitude, longitude, days there
	 */
	private static function home(array $photos, int $minDays): ?array {
		$cells = [];
		foreach ($photos as $i => $photo) {
			[$row, $column] = self::cell($photo['lat'], $photo['lon']);
			$cells[$row . ':' . $column]['days'][$photo['date']] = true;
			$cells[$row . ':' . $column]['photos'][] = $i;
		}
		$best = null;
		foreach ($cells as $cell) {
			if ($best === null || count($cell['days']) > count($best['days'])) {
				$best = $cell;
			}
		}
		if ($best === null || count($best['days']) < $minDays) {
			return null;
		}
		// the middle of everything close to the leading cell, so a home on a cell border is not off
		$seed = $photos[$best['photos'][0]];
		$lat = 0.0;
		$lon = 0.0;
		$n = 0;
		$days = [];
		foreach ($photos as $photo) {
			if (self::km($seed['lat'], $seed['lon'], $photo['lat'], $photo['lon']) <= self::STOP_KM) {
				$lat += $photo['lat'];
				// relative to the seed, so the date line does no harm
				$lon += fmod($photo['lon'] - $seed['lon'] + 540.0, 360.0) - 180.0;
				$n++;
				$days[$photo['date']] = true;
			}
		}
		return [$lat / $n, fmod($seed['lon'] + $lon / $n + 540.0, 360.0) - 180.0, count($days)];
	}

	/**
	 * @param list<array<string, mixed>> $photos
	 * @return array<int, array{0: float, 1: float, 2: int}>
	 */
	private static function homesByYear(array $photos, array $overall): array {
		$years = [];
		foreach ($photos as $photo) {
			$years[intdiv($photo['date'], 10000)][] = $photo;
		}
		$homes = [];
		foreach ($years as $year => $list) {
			$own = self::home($list, self::YEAR_HOME_DAYS);
			$all = count(array_unique(array_column($list, 'date')));
			$homes[$year] = $own !== null && $own[2] >= self::YEAR_HOME_SHARE * $all ? $own : $overall;
		}
		return $homes;
	}

	/** Great circle distance in kilometres. */
	public static function km(float $lat1, float $lon1, float $lat2, float $lon2): float {
		$a = sin(deg2rad($lat2 - $lat1) / 2) ** 2
			+ cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lon2 - $lon1) / 2) ** 2;
		return 12742.0 * asin(min(1.0, sqrt($a)));
	}

	/** Initial compass direction from one point to another, 0 to 359, north is 0. */
	public static function bearing(float $lat1, float $lon1, float $lat2, float $lon2): int {
		$d = deg2rad($lon2 - $lon1);
		$y = sin($d) * cos(deg2rad($lat2));
		$x = cos(deg2rad($lat1)) * sin(deg2rad($lat2)) - sin(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos($d);
		return ((int)round(rad2deg(atan2($y, $x))) + 360) % 360;
	}

	private static function dayNumber(int $date): int {
		return intdiv((int)gmmktime(12, 0, 0, intdiv($date, 100) % 100, $date % 100, intdiv($date, 10000)), 86400);
	}

	/** @return array<string, mixed> */
	private static function describe(array $trip): array {
		[$homeLat, $homeLon] = $trip['home'];
		$photos = $trip['photos'];
		$far = 0.0;
		$direction = 0;
		$stops = [];
		foreach ($photos as $photo) {
			$distance = self::km($homeLat, $homeLon, $photo['lat'], $photo['lon']);
			if ($distance > $far) {
				$far = $distance;
				$direction = self::bearing($homeLat, $homeLon, $photo['lat'], $photo['lon']);
			}
			$last = $stops[count($stops) - 1] ?? null;
			if ($last === null || self::km($last[0], $last[1], $photo['lat'], $photo['lon']) > self::STOP_KM) {
				$stops[] = [$photo['lat'], $photo['lon']];
			}
		}
		// there and back in straight lines from stop to stop: the least that was travelled
		$km = 0.0;
		$from = [$homeLat, $homeLon];
		foreach ([...$stops, [$homeLat, $homeLon]] as $stop) {
			$km += self::km($from[0], $from[1], $stop[0], $stop[1]);
			$from = $stop;
		}
		$shape = array_map(static fn (array $s): array => [
			(int)round(self::km($homeLat, $homeLon, $s[0], $s[1])),
			self::bearing($homeLat, $homeLon, $s[0], $s[1]),
		], self::thin($stops, self::MAX_STOPS));

		return [
			'id' => $photos[0]['id'],
			'name' => self::name($photos),
			'from' => TraditionRules::iso($trip['from']),
			'to' => TraditionRules::iso($trip['to']),
			'days' => $trip['last'] - $trip['first'] + 1,
			'count' => count($photos),
			'far' => (int)round($far),
			'bearing' => $direction,
			'km' => (int)round($km),
			'stops' => $shape,
			'photos' => self::pick($photos, self::SHOWN_PHOTOS),
			'film' => self::pick($photos, self::FILM_PHOTOS),
		];
	}

	/** The folder most of the photos lie in, when its name says something. */
	private static function name(array $photos): string {
		$folders = [];
		foreach ($photos as $photo) {
			$folder = basename(dirname($photo['path']));
			$folders[$folder] = ($folders[$folder] ?? 0) + 1;
		}
		arsort($folders);
		$folder = (string)array_key_first($folders);
		if ($folders[$folder] < 0.6 * count($photos) || in_array($folder, ['', '.', '/', 'files'], true)
			|| preg_match(TraditionRules::GENERIC_FOLDER, $folder) === 1) {
			return '';
		}
		return mb_substr($folder, 0, 80);
	}

	/**
	 * The best photos, taken from every day in turn, in the order they were taken.
	 *
	 * @param list<array<string, mixed>> $photos in the order they were taken
	 * @return list<int> file ids
	 */
	private static function pick(array $photos, int $max): array {
		$days = [];
		foreach ($photos as $i => $photo) {
			$days[$photo['date']][] = [(int)$photo['favorite'], (float)$photo['quality'], -$i, $i];
		}
		foreach ($days as &$day) {
			rsort($day);
		}
		unset($day);
		// more days than places: spread over the whole journey
		$days = self::thin(array_values($days), $max);
		$chosen = [];
		for ($round = 0; count($chosen) < $max; $round++) {
			$added = false;
			foreach ($days as $day) {
				if (isset($day[$round]) && count($chosen) < $max) {
					$chosen[] = $day[$round][3];
					$added = true;
				}
			}
			if (!$added) {
				break;
			}
		}
		sort($chosen);
		return array_map(static fn (int $i): int => $photos[$i]['id'], $chosen);
	}

	/**
	 * At most $max entries of a list, evenly spread and with both ends.
	 *
	 * @template T
	 * @param list<T> $list
	 * @return list<T>
	 */
	private static function thin(array $list, int $max): array {
		$count = count($list);
		if ($count <= $max) {
			return $list;
		}
		$out = [];
		for ($i = 0; $i < $max; $i++) {
			$out[] = $list[(int)round($i * ($count - 1) / ($max - 1))];
		}
		return $out;
	}
}
