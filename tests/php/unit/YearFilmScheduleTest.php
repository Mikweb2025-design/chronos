<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Chronos\YearFilm\YearFilmSchedule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class YearFilmScheduleTest extends TestCase {
	private function ts(string $local, string $tz = 'UTC'): int {
		return (new DateTimeImmutable($local, new DateTimeZone($tz)))->getTimestamp();
	}

	private function on(array $over = []): array {
		return $over + ['enabled' => true, 'month' => 12, 'day' => 15, 'skipYear' => 0, 'doneYear' => 0];
	}

	public function testNothingIsDueWhenTheFeatureIsOff(): void {
		$tz = new DateTimeZone('UTC');
		self::assertNull(YearFilmSchedule::dueYear($this->on(['enabled' => false]), $this->ts('2026-12-20 12:00'), $tz));
		self::assertNull(YearFilmSchedule::nextRun($this->on(['enabled' => false]), $this->ts('2026-12-20 12:00'), $tz));
	}

	public function testDueOnlyFromTheDayAtThreeInTheMorning(): void {
		$tz = new DateTimeZone('UTC');
		self::assertNull(YearFilmSchedule::dueYear($this->on(), $this->ts('2026-12-15 02:59:59'), $tz));
		self::assertSame(2026, YearFilmSchedule::dueYear($this->on(), $this->ts('2026-12-15 03:00:00'), $tz));
		self::assertSame(2026, YearFilmSchedule::dueYear($this->on(), $this->ts('2026-12-31 23:59:59'), $tz));
	}

	public function testNotDueBeforeTheDateInSummer(): void {
		self::assertNull(YearFilmSchedule::dueYear($this->on(), $this->ts('2026-07-01 12:00'), new DateTimeZone('UTC')));
	}

	public function testTheDayIsTheUsersLocalDay(): void {
		// 15 Dec 03:00 in Tokyo (UTC+9) is 14 Dec 18:00 UTC
		$tz = new DateTimeZone('Asia/Tokyo');
		self::assertNull(YearFilmSchedule::dueYear($this->on(), $this->ts('2026-12-14 17:59:59'), $tz));
		self::assertSame(2026, YearFilmSchedule::dueYear($this->on(), $this->ts('2026-12-14 18:00:00'), $tz));

		// the same UTC moment is still 14 Dec 13:00 in New York: not due there
		$ny = new DateTimeZone('America/New_York');
		self::assertNull(YearFilmSchedule::dueYear($this->on(), $this->ts('2026-12-14 18:00:00'), $ny));
		self::assertSame(2026, YearFilmSchedule::dueYear($this->on(), $this->ts('2026-12-15 08:00:00'), $ny));
	}

	public function testYearBoundaryUsesTheLocalYear(): void {
		// 1 Jan 2027 00:30 in Berlin is still 31 Dec 2026 in UTC; for a Berlin user it is already 2027
		$berlin = new DateTimeZone('Europe/Berlin');
		$now = $this->ts('2026-12-31 23:30:00', 'UTC');
		self::assertSame(2027, YearFilmSchedule::localYear($now, $berlin));
		self::assertSame(2026, YearFilmSchedule::localYear($now, new DateTimeZone('UTC')));
		// done for 2026: in January nothing more is due
		self::assertNull(YearFilmSchedule::dueYear($this->on(['doneYear' => 2026]), $now, $berlin));
	}

	public function testMissedFilmIsMadeInJanuaryButNotLater(): void {
		$tz = new DateTimeZone('UTC');
		$prefs = $this->on();
		self::assertSame(2026, YearFilmSchedule::dueYear($prefs, $this->ts('2027-01-10 12:00'), $tz));
		self::assertSame(2026, YearFilmSchedule::dueYear($prefs, $this->ts('2027-01-31 23:59:59'), $tz));
		self::assertNull(YearFilmSchedule::dueYear($prefs, $this->ts('2027-02-01 00:00:01'), $tz));
	}

	public function testAFilmThatExistsIsNeverMadeAgain(): void {
		$tz = new DateTimeZone('UTC');
		self::assertNull(YearFilmSchedule::dueYear($this->on(['doneYear' => 2026]), $this->ts('2026-12-20 12:00'), $tz));
		// a newer film also blocks the older year (in the grace period)
		self::assertNull(YearFilmSchedule::dueYear($this->on(['doneYear' => 2027]), $this->ts('2027-01-10 12:00'), $tz));
		// next year it is due again
		self::assertSame(2027, YearFilmSchedule::dueYear($this->on(['doneYear' => 2026]), $this->ts('2027-12-16 12:00'), $tz));
	}

	public function testNotThisYearSkipsOnlyThatYear(): void {
		$tz = new DateTimeZone('UTC');
		$prefs = $this->on(['skipYear' => 2026]);
		self::assertNull(YearFilmSchedule::dueYear($prefs, $this->ts('2026-12-20 12:00'), $tz));
		// no catch-up of the skipped year in January either
		self::assertNull(YearFilmSchedule::dueYear($prefs, $this->ts('2027-01-05 12:00'), $tz));
		self::assertSame(2027, YearFilmSchedule::dueYear($prefs, $this->ts('2027-12-16 12:00'), $tz));
	}

	public function testEnablingLateInTheYearMakesTheFilmAtOnce(): void {
		self::assertSame(2026, YearFilmSchedule::dueYear($this->on(['month' => 3, 'day' => 1]), $this->ts('2026-08-08 08:00'), new DateTimeZone('UTC')));
	}

	public function testLeapDayFallsBackToTheLastDayOfFebruary(): void {
		self::assertSame(28, YearFilmSchedule::effectiveDay(2027, 2, 29));
		self::assertSame(29, YearFilmSchedule::effectiveDay(2028, 2, 29));
		$tz = new DateTimeZone('UTC');
		$prefs = $this->on(['month' => 2, 'day' => 29]);
		self::assertNull(YearFilmSchedule::dueYear($prefs, $this->ts('2027-02-27 12:00'), $tz));
		self::assertSame(2027, YearFilmSchedule::dueYear($prefs, $this->ts('2027-02-28 12:00'), $tz));
	}

	#[DataProvider('dates')]
	public function testDateNormalisation(int $month, int $day, int $expectedMonth, int $expectedDay): void {
		self::assertSame(['month' => $expectedMonth, 'day' => $expectedDay], YearFilmSchedule::normalizeDate($month, $day));
	}

	public static function dates(): array {
		return [
			'default month and day for nonsense' => [0, 0, 12, 15],
			'month too big' => [13, 5, 12, 5],
			'31 April becomes 30 April' => [4, 31, 4, 30],
			'31 February becomes 29 February' => [2, 31, 2, 29],
			'normal date is kept' => [7, 4, 7, 4],
			'negative day' => [7, -3, 7, 15],
		];
	}

	public function testNextRunPointsAtThisYearThenNextYear(): void {
		$tz = new DateTimeZone('UTC');
		$next = YearFilmSchedule::nextRun($this->on(), $this->ts('2026-07-01 12:00'), $tz);
		self::assertSame(2026, $next['year']);
		self::assertFalse($next['overdue']);
		self::assertSame($this->ts('2026-12-15 03:00'), $next['timestamp']);

		$after = YearFilmSchedule::nextRun($this->on(['doneYear' => 2026]), $this->ts('2026-12-20 12:00'), $tz);
		self::assertSame(2027, $after['year']);
		self::assertFalse($after['overdue']);

		$waiting = YearFilmSchedule::nextRun($this->on(), $this->ts('2026-12-20 12:00'), $tz);
		self::assertSame(2026, $waiting['year']);
		self::assertTrue($waiting['overdue']);

		$skipped = YearFilmSchedule::nextRun($this->on(['skipYear' => 2026]), $this->ts('2026-07-01 12:00'), $tz);
		self::assertSame(2027, $skipped['year']);
	}

	public function testMinimumMediaRule(): void {
		self::assertFalse(YearFilmSchedule::hasEnoughMedia(0));
		self::assertFalse(YearFilmSchedule::hasEnoughMedia(11));
		self::assertTrue(YearFilmSchedule::hasEnoughMedia(12));
		self::assertTrue(YearFilmSchedule::hasEnoughMedia(5000));
	}

	public function testRecheckOfUsersWithTooFewPhotosIsThrottled(): void {
		$now = 1_800_000_000;
		self::assertTrue(YearFilmSchedule::shouldRecheck(0, 0, 2026, $now), 'never checked');
		self::assertFalse(YearFilmSchedule::shouldRecheck(2026, $now - 60, 2026, $now), 'checked a minute ago');
		self::assertFalse(YearFilmSchedule::shouldRecheck(2026, $now - 86399, 2026, $now));
		self::assertTrue(YearFilmSchedule::shouldRecheck(2026, $now - 86400, 2026, $now), 'a day later');
		self::assertTrue(YearFilmSchedule::shouldRecheck(2025, $now - 60, 2026, $now), 'other year');
		self::assertTrue(YearFilmSchedule::shouldRecheck(2026, $now + 500, 2026, $now), 'clock went back');
	}

	public function testManualRateLimitIsOncePerHour(): void {
		$now = 1_800_000_000;
		self::assertSame(0, YearFilmSchedule::manualWaitSeconds(null, $now));
		self::assertSame(0, YearFilmSchedule::manualWaitSeconds(0, $now));
		self::assertSame(3600, YearFilmSchedule::manualWaitSeconds($now, $now));
		self::assertSame(1800, YearFilmSchedule::manualWaitSeconds($now - 1800, $now));
		self::assertSame(1, YearFilmSchedule::manualWaitSeconds($now - 3599, $now));
		self::assertSame(0, YearFilmSchedule::manualWaitSeconds($now - 3600, $now));
		self::assertSame(0, YearFilmSchedule::manualWaitSeconds($now - 86400, $now));
		// a clock that moved backwards never locks a user out for more than the hour
		self::assertSame(3600, YearFilmSchedule::manualWaitSeconds($now + 9999, $now));
	}

	public function testManualYearIsThePastYearInJanuary(): void {
		$tz = new DateTimeZone('Europe/Berlin');
		self::assertSame(2026, YearFilmSchedule::defaultManualYear($this->ts('2026-12-16 10:00'), $tz));
		self::assertSame(2026, YearFilmSchedule::defaultManualYear($this->ts('2027-01-03 10:00'), $tz));
		self::assertSame(2027, YearFilmSchedule::defaultManualYear($this->ts('2027-02-01 10:00'), $tz));
	}

	public function testOnlyPastAndCurrentYearsAreValid(): void {
		$tz = new DateTimeZone('UTC');
		$now = $this->ts('2026-12-16 10:00');
		self::assertTrue(YearFilmSchedule::isValidYear(2026, $now, $tz));
		self::assertTrue(YearFilmSchedule::isValidYear(2015, $now, $tz));
		self::assertFalse(YearFilmSchedule::isValidYear(2027, $now, $tz));
		self::assertFalse(YearFilmSchedule::isValidYear(1969, $now, $tz));
	}

	public function testYearBoundsMatchTheFilmTemplate(): void {
		$bounds = YearFilmSchedule::yearBoundsUtc(2026);
		self::assertSame('2026-01-01 00:00:00', gmdate('Y-m-d H:i:s', $bounds['from']));
		self::assertSame('2026-12-31 23:59:59', gmdate('Y-m-d H:i:s', $bounds['to']));
	}

	public function testDaylightSavingDoesNotMoveTheDueHour(): void {
		// 28 March 2027 is the spring-forward day in Berlin; 03:00 does not exist and PHP moves it to 04:00
		$tz = new DateTimeZone('Europe/Berlin');
		$due = YearFilmSchedule::dueTimestamp(2027, 3, 28, $tz);
		self::assertSame('2027-03-28', (new DateTimeImmutable('@' . $due))->setTimezone($tz)->format('Y-m-d'));
		self::assertGreaterThanOrEqual($this->ts('2027-03-28 00:00', 'Europe/Berlin'), $due);
		self::assertLessThan($this->ts('2027-03-29 00:00', 'Europe/Berlin'), $due);
	}
}
