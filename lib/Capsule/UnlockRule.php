<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Capsule;

use InvalidArgumentException;

/**
 * Pure date logic for capsule unlock dates.
 *
 * Two rule shapes are supported:
 *
 *   ['type' => 'fixed',    'at' => '2043-03-14T09:00:00', 'tz' => 'Europe/Berlin']
 *   ['type' => 'birthday', 'month' => 3, 'day' => 14, 'year' => 2043,
 *    'tz' => 'Europe/Berlin', 'contactUid' => 'lena', 'label' => 'Lena']
 *
 * All results are UTC timestamps (integers), because the database stores
 * timestamps as UTC integers and the server never trusts a client clock.
 */
class UnlockRule {
	/**
	 * @throws InvalidArgumentException
	 */
	public static function toTimestamp(array $rule): int {
		$tzName = (string)($rule['tz'] ?? 'UTC');
		try {
			$tz = new \DateTimeZone($tzName);
		} catch (\Exception $e) {
			throw new InvalidArgumentException('Unknown timezone: ' . $tzName, 0, $e);
		}

		$type = $rule['type'] ?? 'fixed';
		if ($type === 'fixed') {
			$at = (string)($rule['at'] ?? '');
			if ($at === '') {
				throw new InvalidArgumentException('Fixed unlock rule requires "at"');
			}
			try {
				$date = new \DateTimeImmutable($at, $tz);
			} catch (\Exception $e) {
				throw new InvalidArgumentException('Invalid unlock date: ' . $at, 0, $e);
			}
			return $date->setTimezone(new \DateTimeZone('UTC'))->getTimestamp();
		}

		if ($type === 'birthday') {
			$month = (int)($rule['month'] ?? 0);
			$day = (int)($rule['day'] ?? 0);
			$year = (int)($rule['year'] ?? 0);
			if ($month < 1 || $month > 12 || $day < 1 || $day > 31 || $year < 1970) {
				throw new InvalidArgumentException('Birthday rule requires month, day and year');
			}

			$hour = (int)($rule['hour'] ?? 9);
			$minute = (int)($rule['minute'] ?? 0);

			// A person born on 29 February celebrates on 28 February in
			// non-leap years. We clamp to the last day of the month so the
			// capsule never opens "one day late" on 1 March.
			$lastDay = (int)(new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), $tz))->format('t');
			$effectiveDay = min($day, $lastDay);

			$date = new \DateTimeImmutable(
				sprintf('%04d-%02d-%02d %02d:%02d:00', $year, $month, $effectiveDay, $hour, $minute),
				$tz
			);
			return $date->setTimezone(new \DateTimeZone('UTC'))->getTimestamp();
		}

		throw new InvalidArgumentException('Unknown unlock rule type: ' . $type);
	}

	/**
	 * Human readable preview, e.g. "14. März 2043, 09:00 (Europe/Berlin)".
	 */
	public static function describe(array $rule, string $locale = 'de'): array {
		$ts = self::toTimestamp($rule);
		$tz = new \DateTimeZone((string)($rule['tz'] ?? 'UTC'));
		$date = (new \DateTimeImmutable('@' . $ts))->setTimezone($tz);

		$months = [
			'de' => [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'],
			'en' => [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
			'it' => [1 => 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'],
		];

		$monthName = $months[$locale][(int)$date->format('n')] ?? $date->format('F');
		$day = $date->format('j');
		$year = $date->format('Y');
		$text = match ($locale) {
			'de' => sprintf('%s. %s %s', $day, $monthName, $year),
			'it' => sprintf('%s %s %s', $day, $monthName, $year),
			default => sprintf('%s %s, %s', $monthName, $day, $year),
		};

		return [
			'timestamp' => $ts,
			'iso' => $date->format('c'),
			'text' => trim($text . ', ' . $date->format('H:i')),
			'timezone' => $tz->getName(),
		];
	}

	/**
	 * Years/month/days between now and the unlock date; negative values mean
	 * the date lies in the past.
	 */
	public static function remaining(int $unlockAt, int $now): array {
		$diff = $unlockAt - $now;
		$past = $diff < 0;
		$abs = abs($diff);

		$days = intdiv($abs, 86400);
		$years = intdiv($days, 365);
		$restDays = $days - $years * 365;
		$months = intdiv($restDays, 30);
		$restDays -= $months * 30;

		return [
			'past' => $past,
			'seconds' => $diff,
			'years' => $years,
			'months' => $months,
			'days' => $restDays,
		];
	}

	/**
	 * Fraction (0..1) of the waiting time that has passed since sealing.
	 */
	public static function progress(int $sealedAt, int $unlockAt, int $now): float {
		$total = $unlockAt - $sealedAt;
		if ($total <= 0) {
			return $now >= $unlockAt ? 1.0 : 0.0;
		}
		$passed = $now - $sealedAt;
		return max(0.0, min(1.0, $passed / $total));
	}
}
