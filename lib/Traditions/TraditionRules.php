<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Traditions;

/**
 * Pure rules of "Traditions": what somebody does again and again at the same
 * time of the year.
 *
 * No Nextcloud, no database, no clock (TraditionRulesTest). A photo is
 *   ['id' => int, 'date' => int (20190714, wall clock), 'lat' => ?float,
 *    'lon' => ?float, 'favorite' => bool, 'quality' => float, 'path' => string]
 * Positions are used to group and are never part of anything returned.
 *
 * How a tradition is found
 *  1. Photos of one place on days next to each other are one "visit".
 *  2. Places photographed on many days are everyday places ("home"); they are
 *     treated like photos without a position.
 *  3. A visit counts when it is more than a passing snapshot: a few photos
 *     away from home, clearly more than usual at home.
 *  4. Visits of different years around the same time of the year form a
 *     tradition: at least three years, and not explainable by simply being
 *     there all the time.
 */
final class TraditionRules {
	public const MIN_YEARS = 3;
	/** Days before and after the usual date: away from home / at home. */
	public const WINDOW_AWAY = 10;
	public const WINDOW_HOME = 3;
	public const PLACE_RADIUS_M = 750.0;
	public const MIN_AWAY_PHOTOS = 3;
	public const MIN_HOME_PHOTOS = 6;
	/** A place with photos on this many days, and this share of all days, is everyday. */
	private const HOME_DAYS = 15;
	private const HOME_SHARE = 0.08;
	/** Above this chance of hitting the window by accident, nothing is claimed. */
	private const MAX_CHANCE = 0.45;
	/** Above this chance, most years have to agree, not just three. */
	private const DOUBTFUL_CHANCE = 0.2;
	private const DOUBTFUL_SHARE = 0.6;
	/** A visit longer than this is a stay, not an occasion. */
	private const MAX_VISIT_DAYS = 31;
	public const MAX_TRADITIONS = 24;
	public const MAX_WHEEL_YEARS = 12;
	public const PHOTOS_PER_YEAR = 6;
	/** Days before the usual date from which a tradition is "coming up". */
	public const SOON_DAYS = 45;
	private const M_PER_DEGREE = 111_320.0;
	private const GENERIC_FOLDER = '/^(photos?|fotos?|foto|bilder|pictures|immagini|images|media|dcim|uploads?|instantupload|backup|sync|handy|phone|iphone|android|neuer ordner|new folder|[0-9]{1,4}([-_ .]?[0-9]{1,2}){0,2}|.*camera.*|.*kamera.*|.*fotocamera.*|[0-9]{3}[a-z_]+)$/iu';

	/** Day of the year 0..364 in a fixed non-leap year; 29 February counts as 1 March. */
	public static function dayOfYear(int $date): int {
		return (int)gmdate('z', (int)gmmktime(12, 0, 0, intdiv($date, 100) % 100, $date % 100, 2001));
	}

	private static function dayNumber(int $date): int {
		return intdiv((int)gmmktime(12, 0, 0, intdiv($date, 100) % 100, $date % 100, intdiv($date, 10000)), 86400);
	}

	public static function iso(int $date): string {
		return sprintf('%04d-%02d-%02d', intdiv($date, 10000), intdiv($date, 100) % 100, $date % 100);
	}

	/** Signed distance in days on the circle of the year, -182..182. */
	public static function circular(int $doy, int $centre): int {
		$d = ($doy - $centre) % 365;
		if ($d > 182) {
			$d -= 365;
		} elseif ($d < -182) {
			$d += 365;
		}
		return $d;
	}

	/**
	 * The year an occasion belongs to: 1 January next to an occasion around
	 * New Year's Eve still belongs to the year before.
	 */
	public static function seasonYear(int $date, int $centre): int {
		$year = intdiv($date, 10000);
		$gap = self::dayOfYear($date) - $centre;
		return $gap < -182 ? $year - 1 : ($gap > 182 ? $year + 1 : $year);
	}

	/**
	 * @param list<array<string, mixed>> $photos
	 * @return list<array<string, mixed>> strongest first, at most MAX_TRADITIONS
	 */
	public static function find(array $photos): array {
		if ($photos === []) {
			return [];
		}
		[$placeOf] = self::places($photos);

		$dates = [];
		$placeDates = [];
		foreach ($photos as $i => $photo) {
			$dates[$photo['date']] = ($dates[$photo['date']] ?? 0) + 1;
			if (isset($placeOf[$i])) {
				$placeDates[$placeOf[$i]][$photo['date']] = true;
			}
		}
		$everyday = [];
		$threshold = max(self::HOME_DAYS, self::HOME_SHARE * count($dates));
		foreach ($placeDates as $place => $seen) {
			if (count($seen) >= $threshold) {
				$everyday[$place] = true;
			}
		}
		$counts = array_values($dates);
		sort($counts);
		$median = $counts[intdiv(count($counts) - 1, 2)];
		$homeMin = max(self::MIN_HOME_PHOTOS, (int)ceil(2.5 * $median));

		// photos by group and date; group -1 is home and everything without a position
		$groups = [];
		foreach ($photos as $i => $photo) {
			$group = isset($placeOf[$i]) && !isset($everyday[$placeOf[$i]]) ? $placeOf[$i] : -1;
			$groups[$group][$photo['date']][] = $i;
		}

		$found = [];
		foreach ($groups as $group => $byDate) {
			$home = $group === -1;
			if ($home) {
				// a single snapshot the day after must not stretch an occasion
				$byDate = array_filter($byDate, static fn (array $list): bool => count($list) >= self::MIN_AWAY_PHOTOS);
			}
			$visits = [];
			foreach (self::visits($byDate) as $visit) {
				if (count($visit['photos']) >= ($home ? $homeMin : self::MIN_AWAY_PHOTOS)) {
					$visits[] = $visit;
				}
			}
			$window = $home ? self::WINDOW_HOME : self::WINDOW_AWAY;
			foreach (self::recurring($visits, $window) as $tradition) {
				$found[] = $tradition + ['home' => $home];
			}
		}
		$found = self::merge($found);
		usort($found, static fn (array $a, array $b): int => [count($b['years']), $b['count'], $a['centre']]
			<=> [count($a['years']), $a['count'], $b['centre']]);

		return array_map(
			static fn (array $tradition): array => self::describe($tradition, $photos),
			array_slice($found, 0, self::MAX_TRADITIONS),
		);
	}

	/**
	 * Groups positions into places of about PLACE_RADIUS_M.
	 *
	 * @param list<array<string, mixed>> $photos
	 * @return array{0: array<int, int>, 1: int} photo index => place, number of places
	 */
	private static function places(array $photos): array {
		$cell = self::PLACE_RADIUS_M / self::M_PER_DEGREE;
		$grid = [];
		$centres = [];
		$placeOf = [];
		foreach ($photos as $i => $photo) {
			$lat = $photo['lat'];
			$lon = $photo['lon'];
			if ($lat === null || $lon === null || abs($lat) > 90 || abs($lon) > 180
				|| (abs($lat) <= 0.0001 && abs($lon) <= 0.0001)) {
				continue;
			}
			// each row of cells has its own width in degrees of longitude
			$row = (int)floor($lat / $cell);
			$column = static fn (int $r): int => (int)floor($lon * max(0.05, cos(deg2rad($r * $cell))) / $cell);
			$best = null;
			$bestDistance = self::PLACE_RADIUS_M;
			for ($r = $row - 1; $r <= $row + 1; $r++) {
				$middle = $column($r);
				for ($c = $middle - 2; $c <= $middle + 2; $c++) {
					foreach ($grid[$r . ':' . $c] ?? [] as $place) {
						$distance = self::metres($lat, $lon, $centres[$place][0], $centres[$place][1]);
						if ($distance <= $bestDistance) {
							$bestDistance = $distance;
							$best = $place;
						}
					}
				}
			}
			if ($best === null) {
				$best = count($centres);
				$centres[$best] = [$lat, $lon];
				$grid[$row . ':' . $column($row)][] = $best;
			}
			$placeOf[$i] = $best;
		}
		return [$placeOf, count($centres)];
	}

	private static function metres(float $lat1, float $lon1, float $lat2, float $lon2): float {
		$dLon = fmod($lon1 - $lon2 + 540.0, 360.0) - 180.0;
		$x = $dLon * cos(deg2rad(($lat1 + $lat2) / 2));
		return sqrt(($lat1 - $lat2) ** 2 + $x ** 2) * self::M_PER_DEGREE;
	}

	/**
	 * Days at most two days apart are one visit (a weekend, a holiday).
	 *
	 * @param array<int, list<int>> $byDate
	 * @return list<array{from: int, to: int, photos: list<int>}>
	 */
	private static function visits(array $byDate): array {
		ksort($byDate);
		$visits = [];
		$last = null;
		foreach ($byDate as $date => $photos) {
			$day = self::dayNumber($date);
			$n = count($visits) - 1;
			if ($last !== null && $day - $last <= 2 && $day - self::dayNumber($visits[$n]['from']) < self::MAX_VISIT_DAYS) {
				$visits[$n]['to'] = $date;
				array_push($visits[$n]['photos'], ...$photos);
			} else {
				$visits[] = ['from' => $date, 'to' => $date, 'photos' => $photos];
			}
			$last = $day;
		}
		foreach ($visits as &$visit) {
			$middle = intdiv(self::dayNumber($visit['from']) + self::dayNumber($visit['to']), 2);
			$visit['middle'] = (int)gmdate('Ymd', $middle * 86400 + 43200);
		}
		return $visits;
	}

	/**
	 * @param list<array<string, mixed>> $visits of one place
	 * @return list<array{centre: int, window: int, years: array<int, array<string, mixed>>, count: int}>
	 */
	private static function recurring(array $visits, int $window): array {
		if (count($visits) < self::MIN_YEARS) {
			return [];
		}
		$visitYears = [];
		foreach ($visits as $visit) {
			$visitYears[intdiv($visit['middle'], 10000)] = true;
		}
		// how likely is one of this place's visits to fall into a given window anyway?
		$chance = 1 - (1 - (2 * $window + 1) / 365) ** (count($visits) / count($visitYears));
		if ($chance > self::MAX_CHANCE) {
			return [];
		}
		$need = self::MIN_YEARS;
		if ($chance > self::DOUBTFUL_CHANCE) {
			$need = max($need, (int)ceil(self::DOUBTFUL_SHARE * count($visitYears)));
		}

		$doy = [];
		foreach ($visits as $i => $visit) {
			$doy[$i] = self::dayOfYear($visit['middle']);
		}
		$free = $doy;
		$out = [];
		while (count($free) >= $need) {
			$best = null;
			$bestRank = [0, 0, 0];
			// distinct days of the year are enough as centres
			foreach (array_unique($free) as $centre) {
				$years = [];
				$photos = 0;
				$spread = 0;
				foreach ($free as $i => $day) {
					$gap = abs(self::circular($day, $centre));
					if ($gap <= $window) {
						$years[self::seasonYear($visits[$i]['middle'], $centre)] = true;
						$photos += count($visits[$i]['photos']);
						$spread += $gap;
					}
				}
				$rank = [count($years), -$spread, $photos];
				if ($rank > $bestRank) {
					$bestRank = $rank;
					$best = $centre;
				}
			}
			if ($best === null || $bestRank[0] < $need) {
				break;
			}
			$years = [];
			$count = 0;
			foreach ($free as $i => $day) {
				if (abs(self::circular($day, $best)) > $window) {
					continue;
				}
				$visit = $visits[$i];
				$year = self::seasonYear($visit['middle'], $best);
				$years[$year] = isset($years[$year]) ? self::join($years[$year], $visit) : $visit;
				$count += count($visit['photos']);
				unset($free[$i]);
			}
			ksort($years);
			$out[] = ['centre' => $best, 'window' => $window, 'years' => $years, 'count' => $count];
		}
		return $out;
	}

	private static function join(array $a, array $b): array {
		return [
			'from' => min($a['from'], $b['from']),
			'to' => max($a['to'], $b['to']),
			'middle' => $a['middle'],
			'photos' => array_merge($a['photos'], $b['photos']),
		];
	}

	/** Two places visited on the same days (hotel and beach) are one tradition. */
	private static function merge(array $found): array {
		usort($found, static fn (array $a, array $b): int => [count($b['years']), $b['count']] <=> [count($a['years']), $a['count']]);
		$out = [];
		foreach ($found as $tradition) {
			foreach ($out as $at => $known) {
				$overlap = 0;
				foreach ($tradition['years'] as $year => $visit) {
					$other = $known['years'][$year] ?? null;
					if ($other !== null
						&& self::dayNumber($visit['from']) <= self::dayNumber($other['to']) + 2
						&& self::dayNumber($other['from']) <= self::dayNumber($visit['to']) + 2) {
						$overlap++;
					}
				}
				if ($overlap * 3 >= 2 * min(count($tradition['years']), count($known['years']))) {
					foreach ($tradition['years'] as $year => $visit) {
						$out[$at]['years'][$year] = isset($out[$at]['years'][$year]) ? self::join($out[$at]['years'][$year], $visit) : $visit;
					}
					ksort($out[$at]['years']);
					$out[$at]['count'] += $tradition['count'];
					$out[$at]['home'] = $known['home'] && $tradition['home'];
					continue 2;
				}
			}
			$out[] = $tradition;
		}
		return $out;
	}

	/**
	 * @param list<array<string, mixed>> $photos
	 * @return array<string, mixed>
	 */
	private static function describe(array $tradition, array $photos): array {
		$centre = $tradition['centre'];
		$offsets = [];
		$years = [];
		$folders = [];
		$total = 0;
		foreach ($tradition['years'] as $year => $visit) {
			$offsets[] = self::circular(self::dayOfYear($visit['middle']), $centre);
			$list = array_map(static fn (int $i): array => $photos[$i], $visit['photos']);
			usort($list, static fn (array $a, array $b): int => [$b['favorite'], $b['quality'], $a['date'], $a['id']]
				<=> [$a['favorite'], $a['quality'], $b['date'], $b['id']]);
			foreach ($list as $photo) {
				$folder = basename(dirname($photo['path']));
				$folders[$folder] = ($folders[$folder] ?? 0) + 1;
			}
			$total += count($list);
			$years[] = [
				'year' => $year,
				'from' => self::iso($visit['from']),
				'to' => self::iso($visit['to']),
				'count' => count($list),
				'photos' => array_column(array_slice($list, 0, self::PHOTOS_PER_YEAR), 'id'),
			];
		}
		sort($offsets);
		$usual = (($centre + $offsets[intdiv(count($offsets) - 1, 2)]) % 365 + 365) % 365;

		return [
			// the best photo of the first year: stays the same while the tradition grows
			'id' => $years[0]['photos'][0],
			'home' => $tradition['home'],
			'day' => $usual,
			'window' => $tradition['window'],
			'folder' => self::folderName($folders, $total),
			'count' => $total,
			'years' => $years,
		];
	}

	/**
	 * A folder most of the photos share and that says something ("Lake Garda",
	 * not "Camera" or "2019").
	 *
	 * @param array<int|string, int> $folders
	 */
	public static function folderName(array $folders, int $total): string {
		if ($folders === [] || $total < 1) {
			return '';
		}
		arsort($folders);
		$name = (string)array_key_first($folders);
		if ($folders[$name] * 3 < 2 * $total || $name === '.' || $name === '' || $name === '/'
			|| preg_match(self::GENERIC_FOLDER, $name) === 1) {
			return '';
		}
		return $name;
	}

	/**
	 * When it is due next and whether it was kept.
	 *
	 * status: 'kept' (already done this time round), 'soon', 'later' or
	 * 'paused' (the last time it was due, nothing happened).
	 *
	 * @param list<int> $years the years it happened, ascending
	 * @return array{next: string, daysLeft: int, status: string, streak: int, missed: list<int>}
	 */
	public static function outlook(int $usual, int $window, array $years, int $today): array {
		$thisYear = intdiv($today, 10000);
		$anchor = (int)gmmktime(12, 0, 0, 1, 1 + $usual, 2001);
		$monthDay = (int)gmdate('n', $anchor) * 100 + (int)gmdate('j', $anchor);
		$on = static fn (int $year): int => $year * 10000 + $monthDay;
		// the first year whose window has not passed yet
		$year = $thisYear - 1;
		while (self::dayNumber($on($year)) + $window < self::dayNumber($today)) {
			$year++;
		}
		$last = max($years);
		$kept = $last >= $year;
		if ($kept) {
			$year = $last + 1;
		}
		$next = $on($year);
		$daysLeft = max(0, self::dayNumber($next) - self::dayNumber($today));

		$streak = 0;
		for ($y = $last; in_array($y, $years, true); $y--) {
			$streak++;
		}
		$missed = [];
		for ($y = min($years) + 1; $y < $year; $y++) {
			if (!in_array($y, $years, true)) {
				$missed[] = $y;
			}
		}
		$status = $year - $last >= 2 ? 'paused' : ($kept ? 'kept' : ($daysLeft <= self::SOON_DAYS ? 'soon' : 'later'));

		return [
			'next' => self::iso($next),
			'daysLeft' => $daysLeft,
			'status' => $status,
			'streak' => $streak,
			'missed' => $missed,
		];
	}

	/**
	 * Every day with photos for the year wheel: year => list of [day of year, photos].
	 *
	 * @param list<array<string, mixed>> $photos
	 * @return array<int, list<array{0: int, 1: int}>> the latest MAX_WHEEL_YEARS years
	 */
	public static function wheel(array $photos): array {
		$dates = [];
		foreach ($photos as $photo) {
			$dates[$photo['date']] = ($dates[$photo['date']] ?? 0) + 1;
		}
		ksort($dates);
		$wheel = [];
		foreach ($dates as $date => $count) {
			$wheel[intdiv($date, 10000)][] = [self::dayOfYear($date), $count];
		}
		return array_slice($wheel, -self::MAX_WHEEL_YEARS, null, true);
	}
}
