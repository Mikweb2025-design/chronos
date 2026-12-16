<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Chronos\OnThisDay\OnThisDayRules;
use PHPUnit\Framework\TestCase;

class OnThisDayRulesTest extends TestCase {
	private function ts(string $local, string $tz = 'UTC'): int {
		return (new DateTimeImmutable($local, new DateTimeZone($tz)))->getTimestamp();
	}

	private function row(int $id, string $takenUtc, float $quality = 0.5, bool $favorite = false, string $kind = 'image'): array {
		return ['fileId' => $id, 'kind' => $kind, 'takenAt' => $this->ts($takenUtc), 'quality' => $quality, 'favorite' => $favorite, 'path' => '/Photos/' . $id . '.jpg'];
	}

	public function testParseDateUsesTheLocalDayOfTheUser(): void {
		// 23:30 UTC on 15 Dec is already 16 Dec in Rome
		$now = $this->ts('2026-12-15 23:30:00');
		self::assertSame(['month' => 12, 'day' => 15], OnThisDayRules::parseDate(null, $now, new DateTimeZone('UTC')));
		self::assertSame(['month' => 12, 'day' => 16], OnThisDayRules::parseDate('', $now, new DateTimeZone('Europe/Rome')));
	}

	public function testParseDateAcceptsRealDatesOnly(): void {
		$tz = new DateTimeZone('UTC');
		self::assertSame(['month' => 2, 'day' => 29], OnThisDayRules::parseDate('02-29', 0, $tz));
		foreach (['02-30', '13-01', '00-10', '12-00', '1-1', 'abc', '2026-12-15', "12-15\n12-16"] as $bad) {
			try {
				OnThisDayRules::parseDate($bad, 0, $tz);
				self::fail('accepted ' . json_encode($bad));
			} catch (\InvalidArgumentException) {
				self::assertTrue(true);
			}
		}
	}

	public function testWindowsCoverTheDayAndOneDayOnEachSide(): void {
		$windows = OnThisDayRules::windows(12, 16, 2026);
		self::assertSame(2025, $windows[0]['year']);
		self::assertSame($this->ts('2025-12-15 00:00:00'), $windows[0]['from']);
		self::assertSame($this->ts('2025-12-17 23:59:59'), $windows[0]['to']);
		self::assertSame(2026 - OnThisDayRules::MAX_YEARS, end($windows)['year']);
	}

	public function testWindowsStopAtTheOldestPhoto(): void {
		$windows = OnThisDayRules::windows(5, 1, 2026, 2022);
		self::assertSame([2025, 2024, 2023, 2022], array_column($windows, 'year'));
		self::assertSame([], OnThisDayRules::windows(5, 1, 2026, 2026));
	}

	public function testTheTwentyNinthOfFebruaryBecomesTheTwentyEighth(): void {
		$windows = OnThisDayRules::windows(2, 29, 2026, 2023);
		$byYear = array_column($windows, null, 'year');
		self::assertSame($this->ts('2025-02-27 00:00:00'), $byYear[2025]['from']);
		self::assertSame($this->ts('2024-02-28 00:00:00'), $byYear[2024]['from']); // leap year: the real 29th is the centre
		self::assertSame($this->ts('2024-03-01 23:59:59'), $byYear[2024]['to']);
	}

	public function testNewYearsDayWindowReachesBackIntoTheOldYearButBelongsToTheWindowYear(): void {
		$windows = OnThisDayRules::windows(1, 1, 2026, 2024);
		// 31 December 2024 22:00 is inside the 1 January 2025 window, whose year is 2025
		self::assertSame(2025, OnThisDayRules::yearOf($this->ts('2024-12-31 22:00:00'), $windows));
		self::assertNull(OnThisDayRules::yearOf($this->ts('2025-01-04 12:00:00'), $windows));
	}

	public function testYearsWithTooFewPhotosAreLeftOut(): void {
		$windows = OnThisDayRules::windows(12, 16, 2026, 2022);
		$rows = [
			$this->row(1, '2025-12-16 10:00:00'), $this->row(2, '2025-12-15 18:00:00'), $this->row(3, '2025-12-17 09:00:00'),
			$this->row(4, '2024-12-16 10:00:00'), $this->row(5, '2024-12-16 11:00:00'), // only two in 2024
			$this->row(6, '2023-12-16 08:00:00'), $this->row(7, '2023-12-16 09:00:00'), $this->row(8, '2023-12-16 10:00:00'), $this->row(9, '2023-12-16 11:00:00'),
			$this->row(10, '2023-06-16 10:00:00'), // another day: ignored
		];
		$years = OnThisDayRules::groupByYear($rows, $windows);
		self::assertSame([2025, 2023], array_column($years, 'year'));
		self::assertSame([3, 4], array_column($years, 'count'));
	}

	public function testFavouritesAndQualityComeFirstAndCountIsTheRealNumber(): void {
		$windows = OnThisDayRules::windows(12, 16, 2026, 2025);
		$rows = [
			$this->row(1, '2025-12-16 10:00:00', 0.2),
			$this->row(2, '2025-12-16 11:00:00', 0.9),
			$this->row(3, '2025-12-16 12:00:00', 0.5, true),
			$this->row(4, '2025-12-16 13:00:00', 0.5),
		];
		$years = OnThisDayRules::groupByYear($rows, $windows, 2);
		self::assertSame(4, $years[0]['count']);
		self::assertSame([3, 2], array_map(static fn ($i) => $i['fileId'], $years[0]['items']));
	}

	public function testFilmSelectionTakesTurnsBetweenYears(): void {
		$years = [
			['year' => 2025, 'count' => 5, 'items' => [['fileId' => 1], ['fileId' => 2], ['fileId' => 3], ['fileId' => 4], ['fileId' => 5]]],
			['year' => 2020, 'count' => 3, 'items' => [['fileId' => 10], ['fileId' => 11], ['fileId' => 12]]],
		];
		self::assertSame([1, 10, 2, 11, 3, 12, 4, 5], OnThisDayRules::filmSelection($years));
		self::assertSame([1, 10, 2], OnThisDayRules::filmSelection($years, 3));
	}

	public function testPathRules(): void {
		self::assertTrue(OnThisDayRules::pathAllowed('/Photos/a.jpg', [], '/Chronos/Filme'));
		self::assertFalse(OnThisDayRules::pathAllowed('/Chronos/Filme/x.mp4', [], '/Chronos/Filme'));
		self::assertTrue(OnThisDayRules::pathAllowed('/Chronos/Filmex/x.jpg', [], '/Chronos/Filme'));
		self::assertTrue(OnThisDayRules::pathAllowed('/Photos/2020/a.jpg', ['/Photos'], '/Chronos/Filme'));
		self::assertFalse(OnThisDayRules::pathAllowed('/Documents/a.jpg', ['/Photos'], '/Chronos/Filme'));
		self::assertFalse(OnThisDayRules::pathAllowed('/Photos2/a.jpg', ['/Photos'], '/Chronos/Filme'));
	}

	public function testExcludedDatesAreCleaned(): void {
		self::assertSame(['02-29', '12-16'], OnThisDayRules::normalizeExcluded(['12-16', '02-29', '12-16', '02-30', 5, 'x']));
		self::assertSame(['03-01'], OnThisDayRules::normalizeExcluded('["03-01","bogus"]'));
		self::assertSame([], OnThisDayRules::normalizeExcluded('not json'));
		self::assertSame([], OnThisDayRules::normalizeExcluded(null));
	}

	public function testNotificationIsDueOnceADayFromTheChosenHour(): void {
		$tz = new DateTimeZone('Europe/Rome');
		$prefs = ['notify' => true, 'hour' => 8];
		self::assertNull(OnThisDayRules::notificationDue($prefs, $this->ts('2026-12-16 07:59:00', 'Europe/Rome'), $tz, ''));
		self::assertSame('2026-12-16', OnThisDayRules::notificationDue($prefs, $this->ts('2026-12-16 08:00:00', 'Europe/Rome'), $tz, ''));
		self::assertSame('2026-12-16', OnThisDayRules::notificationDue($prefs, $this->ts('2026-12-16 23:59:00', 'Europe/Rome'), $tz, '2026-12-15'));
		self::assertNull(OnThisDayRules::notificationDue($prefs, $this->ts('2026-12-16 12:00:00', 'Europe/Rome'), $tz, '2026-12-16'));
		self::assertNull(OnThisDayRules::notificationDue(['notify' => false, 'hour' => 8], $this->ts('2026-12-16 12:00:00', 'Europe/Rome'), $tz, ''));
	}

	public function testNotificationUsesTheLocalHourNotUtc(): void {
		$prefs = ['notify' => true, 'hour' => 8];
		// 07:30 UTC is 08:30 in Rome (winter) but 02:30 in New York
		$now = $this->ts('2026-12-16 07:30:00');
		self::assertSame('2026-12-16', OnThisDayRules::notificationDue($prefs, $now, new DateTimeZone('Europe/Rome'), ''));
		self::assertNull(OnThisDayRules::notificationDue($prefs, $now, new DateTimeZone('America/New_York'), ''));
	}

	public function testHourFallsBackToTheDefault(): void {
		self::assertSame(8, OnThisDayRules::normalizeHour(-1));
		self::assertSame(8, OnThisDayRules::normalizeHour(24));
		self::assertSame(0, OnThisDayRules::normalizeHour(0));
		self::assertSame(23, OnThisDayRules::normalizeHour(23));
	}
}
