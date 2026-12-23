<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Traditions\TraditionRules;
use PHPUnit\Framework\TestCase;

class TraditionRulesTest extends TestCase {
	private int $next = 0;

	/** @return list<array<string, mixed>> */
	private function photos(string $day, int $n, ?float $lat = null, ?float $lon = null, string $folder = 'Camera'): array {
		$out = [];
		for ($i = 0; $i < $n; $i++) {
			$id = ++$this->next;
			$out[] = [
				'id' => $id, 'date' => (int)str_replace('-', '', $day), 'lat' => $lat, 'lon' => $lon,
				'favorite' => false, 'quality' => 0.5, 'path' => '/Photos/' . $folder . '/' . $id . '.jpg',
			];
		}
		return $out;
	}

	/** Single photos at home, one on each of the given weekdays of every month. */
	private function everyday(int $from, int $to): array {
		$out = [];
		for ($y = $from; $y <= $to; $y++) {
			for ($m = 1; $m <= 12; $m++) {
				foreach ([4, 19] as $d) {
					$out = array_merge($out, $this->photos(sprintf('%d-%02d-%02d', $y, $m, $d), 1, 48.1, 11.5));
				}
			}
		}
		return $out;
	}

	public function testEmptyAndOnePhotoGiveNothing(): void {
		$this->assertSame([], TraditionRules::find([]));
		$this->assertSame([], TraditionRules::find($this->photos('2020-06-01', 1)));
		$this->assertSame([], TraditionRules::wheel([]));
	}

	public function testAPlaceVisitedEveryJuneIsATradition(): void {
		$photos = $this->everyday(2021, 2025);
		foreach (['2021-06-12', '2022-06-18', '2023-06-10', '2025-06-14'] as $day) {
			$photos = array_merge($photos, $this->photos($day, 5, 45.65, 10.70, 'Lake Garda'));
		}
		$found = TraditionRules::find($photos);
		$this->assertCount(1, $found);
		$this->assertFalse($found[0]['home']);
		$this->assertSame('Lake Garda', $found[0]['folder']);
		$this->assertSame([2021, 2022, 2023, 2025], array_column($found[0]['years'], 'year'));
		$this->assertSame(20, $found[0]['count']);
		$this->assertStringNotContainsString('45.6', (string)json_encode($found));
	}

	public function testTwoYearsAreNotEnough(): void {
		$photos = $this->everyday(2021, 2024);
		foreach (['2021-06-12', '2022-06-12'] as $day) {
			$photos = array_merge($photos, $this->photos($day, 8, 45.65, 10.70));
		}
		$this->assertSame([], TraditionRules::find($photos));
	}

	public function testChristmasAtHomeCountsAsOccasion(): void {
		$photos = $this->everyday(2021, 2025);
		foreach ([2021, 2022, 2023, 2024] as $year) {
			$photos = array_merge($photos, $this->photos($year . '-12-24', 12, 48.1, 11.5));
		}
		$found = TraditionRules::find($photos);
		$this->assertCount(1, $found);
		$this->assertTrue($found[0]['home']);
		$this->assertSame(TraditionRules::dayOfYear(20210000 + 1224), $found[0]['day']);
	}

	public function testNewYearBelongsToTheYearBefore(): void {
		$photos = array_merge(
			$this->everyday(2021, 2023),
			$this->photos('2021-12-31', 9),
			$this->photos('2023-01-01', 9),
			$this->photos('2023-12-30', 9),
		);
		$found = TraditionRules::find($photos);
		$this->assertCount(1, $found);
		$this->assertSame([2021, 2022, 2023], array_column($found[0]['years'], 'year'));
	}

	public function testAPlaceYouAreAtAllTheTimeClaimsNothing(): void {
		$photos = [];
		for ($y = 2022; $y <= 2025; $y++) {
			for ($m = 1; $m <= 12; $m++) {
				$photos = array_merge($photos, $this->photos(sprintf('%d-%02d-07', $y, $m), 4, 45.65, 10.70));
				$photos = array_merge($photos, $this->photos(sprintf('%d-%02d-21', $y, $m), 4, 45.65, 10.70));
			}
		}
		$this->assertSame([], TraditionRules::find($photos));
	}

	public function testOnePlaceStaysOneAcrossAHalfDegreeOfLatitude(): void {
		$photos = $this->everyday(2021, 2023);
		foreach ([2021, 2022, 2023] as $year) {
			$photos = array_merge($photos, $this->photos($year . '-08-03', 2, 46.4996, 12.1), $this->photos($year . '-08-03', 2, 46.5004, 12.1));
		}
		$this->assertSame(12, TraditionRules::find($photos)[0]['count']);
	}

	public function testHotelAndBeachAreOneTradition(): void {
		$photos = $this->everyday(2021, 2023);
		foreach ([2021, 2022, 2023] as $year) {
			$photos = array_merge($photos, $this->photos($year . '-08-03', 4, 44.00, 12.00), $this->photos($year . '-08-04', 4, 44.05, 12.00));
		}
		$found = TraditionRules::find($photos);
		$this->assertCount(1, $found);
		$this->assertSame(24, $found[0]['count']);
		$this->assertSame('2023-08-04', $found[0]['years'][2]['to']);
		$this->assertCount(TraditionRules::PHOTOS_PER_YEAR, $found[0]['years'][0]['photos']);
	}

	public function testOutlook(): void {
		$june = TraditionRules::dayOfYear(20250614);
		$soon = TraditionRules::outlook($june, 10, [2023, 2024, 2025], 20260520);
		$this->assertSame(['next' => '2026-06-14', 'daysLeft' => 25, 'status' => 'soon', 'streak' => 3, 'missed' => []], $soon);
		$kept = TraditionRules::outlook($june, 10, [2024, 2025, 2026], 20260620);
		$this->assertSame(['2027-06-14', 'kept'], [$kept['next'], $kept['status']]);
		// inside the window, not done yet: still due this year
		$late = TraditionRules::outlook($june, 10, [2023, 2024, 2025], 20260620);
		$this->assertSame(['2026-06-14', 0, 'soon'], [$late['next'], $late['daysLeft'], $late['status']]);
		$paused = TraditionRules::outlook($june, 10, [2021, 2022, 2024], 20260801);
		$this->assertSame(['paused', 1, [2023, 2025, 2026]], [$paused['status'], $paused['streak'], $paused['missed']]);
		// leap years keep the calendar day; a year end rolls over
		$this->assertSame('2028-06-14', TraditionRules::outlook($june, 10, [2025, 2026, 2027], 20280101)['next']);
		$eve = TraditionRules::outlook(TraditionRules::dayOfYear(20001231), 3, [2023, 2024, 2025], 20270102);
		$this->assertSame(['2026-12-31', 0], [$eve['next'], $eve['daysLeft']]);
	}

	public function testGenericFoldersAreNoNames(): void {
		foreach (['Camera', 'DCIM', '2019', '2019-06', 'Photos', '100APPLE'] as $name) {
			$this->assertSame('', TraditionRules::folderName([$name => 9], 9), $name);
		}
		$this->assertSame('Oktoberfest', TraditionRules::folderName(['Oktoberfest' => 7, 'Camera' => 2], 9));
		$this->assertSame('', TraditionRules::folderName(['A' => 5, 'B' => 4], 9));
	}

	public function testWheelCountsDaysAndKeepsTheLatestYears(): void {
		$photos = [];
		for ($y = 2005; $y <= 2025; $y++) {
			$photos = array_merge($photos, $this->photos($y . '-03-01', 2));
		}
		$wheel = TraditionRules::wheel($photos);
		$this->assertCount(TraditionRules::MAX_WHEEL_YEARS, $wheel);
		$this->assertSame([[59, 2]], $wheel[2025]);
	}
}
