<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\OneDay;

/**
 * Pure rules of "One day": every photo of a life laid on one 24 hour clock.
 *
 * The day is cut into 96 quarter hours. Only photos with a camera time count:
 * when the index had to fall back to the file time (taken_at equals mtime) the
 * clock time would be a guess. A camera writes its own wall clock, which the
 * index stores as if it were UTC, so reading it as UTC gives the time the
 * photographer saw.
 */
final class OneDayRules {
	public const SLOTS = 96;
	public const SLOT_MINUTES = 15;
	/** A day of photos starts here: what is taken before still belongs to the night. */
	public const DAY_STARTS = 4 * 60;
	/** Photos listed for one quarter hour; the count stays the real one. */
	public const PER_SLOT = 8;
	public const MIN_YEAR = 1900;

	/** Minute of the day on the camera clock, or null when there is none. */
	public static function minuteOf(int $takenAt, int $mtime): ?int {
		if ($takenAt === $mtime) {
			return null;
		}
		return intdiv((($takenAt % 86400) + 86400) % 86400, 60);
	}

	/** Minutes since the start of the day at 04:00. */
	private static function sinceStart(int $minute): int {
		return ($minute - self::DAY_STARTS + 1440) % 1440;
	}

	/**
	 * @param iterable<array{id: int, takenAt: int, mtime: int, quality: float, favorite: bool}> $photos
	 * @param int $today as 20261226
	 * @param int $seed another seed puts other photos of equal rank in front
	 * @return array{
	 *     slots: array<int, array{count: int, years: int, photos: list<array{id: int, date: int, minute: int}>}>,
	 *     photos: int, untimed: int, years: int, first: int, last: int,
	 *     busiest: array{hour: int, count: int}|null,
	 *     earliest: array{id: int, date: int, minute: int}|null,
	 *     latest: array{id: int, date: int, minute: int}|null,
	 *     quiet: array{from: int, hours: int}|null
	 * }
	 */
	public static function collect(iterable $photos, int $today, int $seed = 0): array {
		$slots = [];
		$years = [];
		$hours = array_fill(0, 24, 0);
		$count = 0;
		$untimed = 0;
		$earliest = null;
		$latest = null;
		foreach ($photos as $photo) {
			$minute = self::minuteOf($photo['takenAt'], $photo['mtime']);
			if ($minute === null) {
				$untimed++;
				continue;
			}
			$date = (int)gmdate('Ymd', $photo['takenAt']);
			$year = intdiv($date, 10000);
			if ($year < self::MIN_YEAR || $date > $today) {
				$untimed++;
				continue;
			}
			$count++;
			$hours[intdiv($minute, 60)]++;
			$years[$year] = true;
			$entry = ['id' => $photo['id'], 'date' => $date, 'minute' => $minute];

			$since = self::sinceStart($minute);
			if ($earliest === null || [$since, $date] < [self::sinceStart($earliest['minute']), $earliest['date']]) {
				$earliest = $entry;
			}
			if ($latest === null || [$since, $date] > [self::sinceStart($latest['minute']), $latest['date']]) {
				$latest = $entry;
			}

			$slot = intdiv($minute, self::SLOT_MINUTES);
			$rank = [(int)$photo['favorite'], (float)$photo['quality'], crc32($seed . ':' . $photo['id']), $photo['id']];
			$slots[$slot] ??= ['count' => 0, 'years' => [], 'best' => []];
			$slots[$slot]['count']++;
			$slots[$slot]['years'][$year] = true;
			// keep only the best few, so a big library stays small in memory
			$slots[$slot]['best'][] = [$rank, $entry];
			if (count($slots[$slot]['best']) > self::PER_SLOT) {
				usort($slots[$slot]['best'], static fn (array $a, array $b): int => $b[0] <=> $a[0]);
				array_pop($slots[$slot]['best']);
			}
		}

		ksort($slots);
		foreach ($slots as &$slot) {
			usort($slot['best'], static fn (array $a, array $b): int => $b[0] <=> $a[0]);
			$slot = ['count' => $slot['count'], 'years' => count($slot['years']), 'photos' => array_column($slot['best'], 1)];
		}
		unset($slot);

		$busiest = null;
		foreach ($hours as $hour => $n) {
			// ties: the later hour of the day, so evenings beat the night
			if ($n > 0 && ($busiest === null || $n > $busiest['count'] || ($n === $busiest['count'] && self::sinceStart($hour * 60) > self::sinceStart($busiest['hour'] * 60)))) {
				$busiest = ['hour' => $hour, 'count' => $n];
			}
		}

		return [
			'slots' => $slots,
			'photos' => $count,
			'untimed' => $untimed,
			'years' => count($years),
			'first' => $years === [] ? 0 : min(array_keys($years)),
			'last' => $years === [] ? 0 : max(array_keys($years)),
			'busiest' => $busiest,
			'earliest' => $earliest,
			'latest' => $latest,
			'quiet' => $count === 0 ? null : self::quiet($hours),
		];
	}

	/**
	 * The longest run of full hours without any photo, around the clock.
	 * Ties: the run that starts first after 04:00.
	 *
	 * @param array<int, int> $hours photos per hour, 0 to 23
	 * @return array{from: int, hours: int}|null
	 */
	public static function quiet(array $hours): ?array {
		if (array_sum($hours) === 0) {
			return null;
		}
		$found = null;
		for ($i = 0; $i < 24; $i++) {
			$from = (intdiv(self::DAY_STARTS, 60) + $i) % 24;
			if ($hours[$from] !== 0 || $hours[($from + 23) % 24] === 0) {
				continue;
			}
			$length = 0;
			while ($hours[($from + $length) % 24] === 0) {
				$length++;
			}
			if ($found === null || $length > $found['hours']) {
				$found = ['from' => $from, 'hours' => $length];
			}
		}
		return $found;
	}

	/**
	 * The front photo of up to $max quarter hours, spread evenly, from morning to night; first and last are kept.
	 *
	 * @param array<int, array{photos: list<array{id: int}>}> $slots
	 * @return list<int> file ids
	 */
	public static function sequence(array $slots, int $max): array {
		$start = intdiv(self::DAY_STARTS, self::SLOT_MINUTES);
		$ids = [];
		for ($i = 0; $i < self::SLOTS; $i++) {
			$slot = ($start + $i) % self::SLOTS;
			if (isset($slots[$slot]['photos'][0])) {
				$ids[] = $slots[$slot]['photos'][0]['id'];
			}
		}
		return self::thin($ids, $max);
	}

	/**
	 * At most $max entries of a list, evenly spread and with both ends.
	 *
	 * @template T
	 * @param list<T> $list
	 * @return list<T>
	 */
	public static function thin(array $list, int $max): array {
		$count = count($list);
		if ($count <= $max || $max < 2) {
			return $max < 2 ? array_slice($list, 0, max(0, $max)) : $list;
		}
		$out = [];
		for ($i = 0; $i < $max; $i++) {
			$out[] = $list[(int)round($i * ($count - 1) / ($max - 1))];
		}
		return $out;
	}
}
