<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\YearFilm;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Pure scheduling rules of the automatic "year in review" film.
 *
 * No Nextcloud, no database, no clock: every method takes the current time as
 * an argument, so the rules can be tested with fixed dates (see
 * YearFilmScheduleTest) the same way UnlockRule is.
 *
 * Preference shape (all keys optional):
 *   ['enabled' => true, 'month' => 12, 'day' => 15,
 *    'skipYear' => 0,   // year the user said "not this year" for
 *    'doneYear' => 0]   // newest year an auto/manual year film exists for
 */
final class YearFilmSchedule {
	public const DEFAULT_MONTH = 12;
	public const DEFAULT_DAY = 15;
	/** Fewer indexed photos/videos in the year and no film is made. */
	public const MIN_MEDIA = 12;
	/** Local hour at which a film becomes due, so renders start in the quiet hours. */
	public const DUE_HOUR = 3;
	/** A film that could not be made on its day (server off, too few photos) is still made for this many days after the end of its year. */
	public const GRACE_DAYS = 31;
	/** One manual "generate now" per user and hour. */
	public const MANUAL_COOLDOWN_SECONDS = 3600;
	/** A user who is due but has too few photos is looked at again at most this often. */
	public const RECHECK_SECONDS = 86400;

	/**
	 * Clamp month and day to a real calendar date. 31 February becomes the last
	 * day of February (the 29th is kept and applied per year by effectiveDay()).
	 *
	 * @return array{month: int, day: int}
	 */
	public static function normalizeDate(int $month, int $day): array {
		$month = $month < 1 || $month > 12 ? self::DEFAULT_MONTH : $month;
		$max = (int)(new DateTimeImmutable(sprintf('2024-%02d-01', $month), new DateTimeZone('UTC')))->format('t');
		$day = $day < 1 ? self::DEFAULT_DAY : min($day, $max);
		return ['month' => $month, 'day' => $day];
	}

	/** 29 February is 28 February in a non-leap year, never "1 March". */
	public static function effectiveDay(int $year, int $month, int $day): int {
		$last = (int)(new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new DateTimeZone('UTC')))->format('t');
		return min($day, $last);
	}

	/** The moment (UTC timestamp) the film of $year becomes due in the user's time zone. */
	public static function dueTimestamp(int $year, int $month, int $day, DateTimeZone $tz): int {
		$day = self::effectiveDay($year, $month, $day);
		return (new DateTimeImmutable(sprintf('%04d-%02d-%02d %02d:00:00', $year, $month, $day, self::DUE_HOUR), $tz))->getTimestamp();
	}

	/** Last moment a missed film of $year is still made (end of the year plus the grace days). */
	public static function graceEnd(int $year, DateTimeZone $tz): int {
		return (new DateTimeImmutable(sprintf('%04d-01-01 00:00:00', $year + 1), $tz))
			->modify('+' . self::GRACE_DAYS . ' days')->getTimestamp();
	}

	public static function localYear(int $now, DateTimeZone $tz): int {
		return (int)(new DateTimeImmutable('@' . $now))->setTimezone($tz)->format('Y');
	}

	/**
	 * The year whose film has to be made now, or null when nothing is due.
	 *
	 * @param array<string, mixed> $prefs
	 */
	public static function dueYear(array $prefs, int $now, DateTimeZone $tz): ?int {
		if (empty($prefs['enabled'])) {
			return null;
		}
		$date = self::normalizeDate((int)($prefs['month'] ?? 0), (int)($prefs['day'] ?? 0));
		$skip = (int)($prefs['skipYear'] ?? 0);
		$done = (int)($prefs['doneYear'] ?? 0);
		$current = self::localYear($now, $tz);

		foreach ([$current, $current - 1] as $year) {
			if ($done >= $year) {
				// a newer film exists, an older year is never made afterwards
				return null;
			}
			if ($skip === $year) {
				continue;
			}
			if ($now < self::dueTimestamp($year, $date['month'], $date['day'], $tz)) {
				continue;
			}
			if ($year < $current && $now > self::graceEnd($year, $tz)) {
				continue;
			}
			return $year;
		}
		return null;
	}

	/**
	 * What the UI shows as "next film": the year and its due moment, or null
	 * when the feature is off. `overdue` means the date has passed and the film
	 * is waiting (for photos, for the next job run).
	 *
	 * @param array<string, mixed> $prefs
	 * @return array{year: int, timestamp: int, overdue: bool}|null
	 */
	public static function nextRun(array $prefs, int $now, DateTimeZone $tz): ?array {
		if (empty($prefs['enabled'])) {
			return null;
		}
		$date = self::normalizeDate((int)($prefs['month'] ?? 0), (int)($prefs['day'] ?? 0));
		$skip = (int)($prefs['skipYear'] ?? 0);
		$done = (int)($prefs['doneYear'] ?? 0);

		$pending = self::dueYear($prefs, $now, $tz);
		if ($pending !== null) {
			return ['year' => $pending, 'timestamp' => self::dueTimestamp($pending, $date['month'], $date['day'], $tz), 'overdue' => true];
		}

		$year = self::localYear($now, $tz);
		while ($year <= $done || $year === $skip || self::dueTimestamp($year, $date['month'], $date['day'], $tz) <= $now) {
			$year++;
		}
		return ['year' => $year, 'timestamp' => self::dueTimestamp($year, $date['month'], $date['day'], $tz), 'overdue' => false];
	}

	public static function hasEnoughMedia(int $count): bool {
		return $count >= self::MIN_MEDIA;
	}

	/** Seconds until a manual run is allowed again; 0 means "now". */
	public static function manualWaitSeconds(?int $lastManualAt, int $now): int {
		if ($lastManualAt === null || $lastManualAt <= 0) {
			return 0;
		}
		$elapsed = max(0, $now - $lastManualAt);
		return max(0, self::MANUAL_COOLDOWN_SECONDS - $elapsed);
	}

	/**
	 * The year the "generate now" button offers: this year, but in January
	 * the year that just ended (that is the one people mean).
	 */
	public static function defaultManualYear(int $now, DateTimeZone $tz): int {
		$local = (new DateTimeImmutable('@' . $now))->setTimezone($tz);
		$year = (int)$local->format('Y');
		return (int)$local->format('n') === 1 ? $year - 1 : $year;
	}

	/** A film can be made for any past or current year, never for the future. */
	public static function isValidYear(int $year, int $now, DateTimeZone $tz): bool {
		return $year >= 1970 && $year <= self::localYear($now, $tz);
	}

	/** Whether a user who is due but had too few photos is worth another look. */
	public static function shouldRecheck(int $checkedYear, int $checkedAt, int $year, int $now): bool {
		return $checkedYear !== $year || $checkedAt <= 0 || $now - $checkedAt >= self::RECHECK_SECONDS || $checkedAt > $now;
	}

	/**
	 * UTC bounds of the calendar year, the same ones StoryboardService uses for
	 * the film template 'year'.
	 *
	 * @return array{from: int, to: int}
	 */
	public static function yearBoundsUtc(int $year): array {
		$utc = new DateTimeZone('UTC');
		return [
			'from' => (new DateTimeImmutable($year . '-01-01 00:00:00', $utc))->getTimestamp(),
			'to' => (new DateTimeImmutable($year . '-12-31 23:59:59', $utc))->getTimestamp(),
		];
	}
}
