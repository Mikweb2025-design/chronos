<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Chronos\Calendar\CalendarRules;
use PHPUnit\Framework\TestCase;

class CalendarRulesTest extends TestCase {
	private function ts(string $local, string $tz = 'UTC'): int {
		return (new DateTimeImmutable($local, new DateTimeZone($tz)))->getTimestamp();
	}

	private function row(int $id, int $takenAt, float $quality = 0.5, bool $favorite = false, string $kind = 'image'): array {
		return ['fileId' => $id, 'kind' => $kind, 'takenAt' => $takenAt, 'quality' => $quality, 'favorite' => $favorite, 'path' => '/Photos/' . $id . '.jpg'];
	}

	public function testRangeCoversTheLocalYear(): void {
		$tz = new DateTimeZone('Europe/Rome');
		$range = CalendarRules::range(2026, $tz);
		self::assertSame($this->ts('2026-01-01 00:00:00', 'Europe/Rome'), $range['from']);
		self::assertSame($this->ts('2027-01-01 00:00:00', 'Europe/Rome') - 1, $range['to']);
	}

	public function testLateEveningBelongsToTheUserLocalDay(): void {
		$tz = new DateTimeZone('Europe/Rome');
		// 23:30 UTC on 31 Dec 2025 is 00:30 on 1 Jan 2026 in Rome
		$taken = $this->ts('2025-12-31 23:30:00');
		self::assertSame('2026-01-01', CalendarRules::localDate($taken, $tz));
		self::assertSame(2026, CalendarRules::yearOf($taken, $tz));
		self::assertSame('2025-12-31', CalendarRules::localDate($taken, new DateTimeZone('UTC')));
	}

	public function testMonthsStartOnMondayAndFebruaryFollowsLeapYears(): void {
		$months = CalendarRules::months(2024);
		self::assertCount(12, $months);
		self::assertSame(['month' => 1, 'days' => 31, 'firstWeekday' => 1], $months[0]);
		self::assertSame(29, $months[1]['days']);
		self::assertSame(['month' => 2, 'days' => 28, 'firstWeekday' => 6], CalendarRules::months(2025)[1]);
		self::assertSame(6, $months[5]['firstWeekday']); // 1 June 2024 is a Saturday
	}

	public function testAggregateCountsDaysAndKeepsTheBestThumbnailsFirst(): void {
		$tz = new DateTimeZone('UTC');
		$rows = [
			$this->row(1, $this->ts('2026-03-02 10:00:00'), 0.4),
			$this->row(2, $this->ts('2026-03-02 11:00:00'), 0.9),
			$this->row(3, $this->ts('2026-03-02 12:00:00'), 0.2, true, 'video'),
			$this->row(4, $this->ts('2026-03-05 09:00:00'), 0.5),
			$this->row(5, $this->ts('2025-12-31 23:30:00'), 0.5), // UTC still 2025
		];
		$agg = CalendarRules::aggregate($rows, 2026, $tz, 2);
		self::assertSame(4, $agg['total']);
		self::assertSame(2, $agg['activeDays']);
		self::assertSame(3, $agg['maxPerDay']);
		self::assertSame(['date' => '2026-03-02', 'count' => 3], $agg['busiest']);
		self::assertSame(3, $agg['days']['2026-03-02']['count']);
		self::assertCount(2, $agg['days']['2026-03-02']['items']);
		self::assertSame([3, 2], array_column($agg['days']['2026-03-02']['items'], 'fileId'));
		self::assertSame([4], array_column($agg['days']['2026-03-05']['items'], 'fileId'));
	}

	public function testAggregateUsesTheLocalYearAndTieGoesToTheEarliestDay(): void {
		$tz = new DateTimeZone('Europe/Rome');
		$rows = [
			$this->row(1, $this->ts('2025-12-31 23:30:00')), // 2026-01-01 in Rome
			$this->row(2, $this->ts('2026-06-01 10:00:00')),
		];
		$agg = CalendarRules::aggregate($rows, 2026, $tz);
		self::assertSame(['2026-01-01', '2026-06-01'], array_keys($agg['days']));
		self::assertSame(['date' => '2026-01-01', 'count' => 1], $agg['busiest']);
		self::assertSame([], CalendarRules::aggregate([], 2026, $tz)['days']);
		self::assertNull(CalendarRules::aggregate([], 2026, $tz)['busiest']);
	}

	public function testLevelScalesWithTheBusiestDay(): void {
		self::assertSame(0, CalendarRules::level(0, 10));
		self::assertSame(0, CalendarRules::level(5, 0));
		self::assertSame(1, CalendarRules::level(1, 10));
		self::assertSame(2, CalendarRules::level(3, 10));
		self::assertSame(3, CalendarRules::level(5, 10));
		self::assertSame(4, CalendarRules::level(8, 10));
		self::assertSame(4, CalendarRules::level(10, 10));
	}
}
