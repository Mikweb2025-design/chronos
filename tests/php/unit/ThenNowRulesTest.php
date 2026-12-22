<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use DateTimeZone;
use OCA\Chronos\ThenNow\FrameSignature;
use OCA\Chronos\ThenNow\ThenNowRules;
use PHPUnit\Framework\TestCase;

class ThenNowRulesTest extends TestCase {
	private const LAT = 47.4212;
	private const LON = 10.9861;

	/** @return array<string, mixed> */
	private static function photo(int $id, int $date, float $lat = self::LAT, float $lon = self::LON, array $more = []): array {
		return $more + [
			'id' => $id, 'date' => $date, 'takenAt' => 1, 'mtime' => 2, 'lat' => $lat, 'lon' => $lon,
			'width' => 4000, 'height' => 3000, 'favorite' => false, 'etag' => 'e' . $id,
		];
	}

	/** @return array{aspect: float, shape: list<int>} */
	private static function look(int $horizon, int $tower, float $aspect = 1.33): array {
		$luma = [];
		for ($y = 0; $y < 48; $y++) {
			for ($x = 0; $x < 48; $x++) {
				$luma[] = $x >= $tower && $x < $tower + 6 && $y >= $horizon - 20 && $y < $horizon ? 120 : ($y < $horizon ? 200 : 60);
			}
		}
		return ['aspect' => $aspect, 'shape' => FrameSignature::shape($luma)];
	}

	/** @param list<array<string, mixed>> $list */
	private static function ids(array $list): array {
		return array_column($list, 'id');
	}

	// ----- dates ---------------------------------------------------------

	public function testCameraTimeIsWallClockAndFileTimeFollowsTheZone(): void {
		$berlin = new DateTimeZone('Europe/Berlin');
		$newYearsEve = gmmktime(23, 30, 0, 12, 31, 2019);
		$this->assertSame(20191231, ThenNowRules::dateOf($newYearsEve, $newYearsEve + 999, $berlin));
		$this->assertSame(20200101, ThenNowRules::dateOf($newYearsEve, $newYearsEve, $berlin));
		$this->assertSame('2020-01-01', ThenNowRules::iso(20200101));
	}

	public function testAYearApart(): void {
		$this->assertTrue(ThenNowRules::yearApart(20190714, 20200714));
		$this->assertFalse(ThenNowRules::yearApart(20190714, 20200713));
		$this->assertTrue(ThenNowRules::yearApart(20200714, 20190714));
		// other calendar years, one day apart
		$this->assertFalse(ThenNowRules::yearApart(20191231, 20200101));
		// 29 February: one year later is 1 March
		$this->assertFalse(ThenNowRules::yearApart(20200229, 20210228));
		$this->assertTrue(ThenNowRules::yearApart(20200229, 20210301));
	}

	public function testSeason(): void {
		$this->assertSame('same', ThenNowRules::season(20100701, 20240722));
		$this->assertSame('same', ThenNowRules::season(20101225, 20240110)); // over the turn of the year
		$this->assertSame('opposite', ThenNowRules::season(20100701, 20240105));
		$this->assertSame('', ThenNowRules::season(20100701, 20241001));
		$this->assertSame('same', ThenNowRules::season(20200229, 20210301));
	}

	// ----- places --------------------------------------------------------

	public function testValidPosition(): void {
		$this->assertTrue(ThenNowRules::validPosition(-33.9, 18.4));
		$this->assertTrue(ThenNowRules::validPosition(0.0, 32.5));
		$this->assertFalse(ThenNowRules::validPosition(0.0, 0.0));
		$this->assertFalse(ThenNowRules::validPosition(null, 9.0));
		$this->assertFalse(ThenNowRules::validPosition(91.0, 9.0));
		$this->assertFalse(ThenNowRules::validPosition(9.0, 181.0));
	}

	public function testPlacesNeedAYearAndASmallRadius(): void {
		$this->assertSame([], ThenNowRules::places([]));
		$this->assertSame([], ThenNowRules::places([self::photo(1, 20100101)]));
		$this->assertSame([], ThenNowRules::places([self::photo(1, 20100101), self::photo(2, 20101231)]));

		$places = ThenNowRules::places([
			self::photo(1, 20100101),
			self::photo(2, 20200101, self::LAT + 0.0003), // about 33 m
			self::photo(3, 20210101, self::LAT + 0.002), // about 220 m
		]);
		$this->assertCount(1, $places);
		$this->assertSame([1, 2], self::ids($places[0]));
	}

	public function testPlacesAcrossTheDateLineAndNearThePole(): void {
		$places = ThenNowRules::places([
			self::photo(1, 20100101, -16.8, 179.9999),
			self::photo(2, 20200101, -16.8, -179.9999),
		]);
		$this->assertCount(1, $places);
		$places = ThenNowRules::places([
			self::photo(1, 20100101, 89.9999, 10.0),
			self::photo(2, 20200101, 89.9999, -120.0),
		]);
		$this->assertCount(1, $places);
	}

	public function testPlacesDoNotDependOnTheFirstPhoto(): void {
		// the first photo stands at the edge; the crowd is 50 m further on
		$photos = [self::photo(1, 20100101)];
		for ($i = 2; $i < 12; $i++) {
			$photos[] = self::photo($i, 20100101 + 10000 * $i, self::LAT + 0.00045);
		}
		$photos[] = self::photo(20, 20250101, self::LAT + 0.00085); // 45 m behind the crowd, 95 m from the first
		$places = ThenNowRules::places($photos);
		$this->assertCount(1, $places);
		$this->assertContains(20, self::ids($places[0]));
	}

	public function testManyPhotosStayFast(): void {
		$photos = [];
		mt_srand(7);
		for ($i = 1; $i <= 20000; $i++) {
			$photos[] = self::photo($i, 20050101 + 10000 * ($i % 20), 48 + mt_rand(0, 4000) / 10000, 11 + mt_rand(0, 4000) / 10000);
		}
		$start = microtime(true);
		$plan = ThenNowRules::plan($photos, []);
		$this->assertLessThan(5.0, microtime(true) - $start);
		$this->assertCount(ThenNowRules::MAX_SHOWN, $plan['items']);
		$this->assertLessThanOrEqual(ThenNowRules::MAX_PLACES * ThenNowRules::MAX_CANDIDATES, count($plan['want']));
	}

	// ----- pairs ---------------------------------------------------------

	public function testCandidatesTakeTurnsBetweenTheYears(): void {
		$photos = [];
		for ($i = 0; $i < 50; $i++) {
			$photos[] = self::photo(100 + $i, 20150601);
		}
		$photos[] = self::photo(1, 20080601);
		$photos[] = self::photo(2, 20240601);
		$photos[] = self::photo(3, 20150602, more: ['favorite' => true]);
		$picked = self::ids(ThenNowRules::candidates($photos, 6));
		$this->assertSame([1, 2, 3], array_slice($picked, 0, 3));
		$this->assertCount(6, $picked);
		$this->assertSame($picked, self::ids(ThenNowRules::candidates($photos, 6)));
	}

	public function testFramingBeatsMereYears(): void {
		$photos = [self::photo(1, 20080601), self::photo(2, 20120601), self::photo(3, 20240601)];
		$looks = [1 => self::look(12, 38), 2 => self::look(30, 12), 3 => self::look(31, 12)];
		$pair = ThenNowRules::bestPair($photos, $looks);
		$this->assertSame([2, 3], [$pair['then'], $pair['now']]);
		$this->assertSame('close', $pair['view']);
		$this->assertSame('same', $pair['season']);
	}

	public function testUnknownFramingStillPairsButClaimsNothing(): void {
		$pair = ThenNowRules::bestPair([self::photo(2, 20240601), self::photo(1, 20080601)], []);
		$this->assertSame([1, 2], [$pair['then'], $pair['now']]);
		$this->assertSame('', $pair['view']);
	}

	public function testOrientationMustMatchAndThePreviewKnowsBest(): void {
		$photos = [self::photo(1, 20080601), self::photo(2, 20240601, more: ['width' => 3000, 'height' => 4000])];
		$this->assertNull(ThenNowRules::bestPair($photos, []));
		// the index missed the rotation flag; the preview is upright
		$this->assertNotNull(ThenNowRules::bestPair($photos, [2 => ['aspect' => 1.33, 'shape' => null]]));
		// size unknown: allowed
		$photos[1]['width'] = $photos[1]['height'] = 0;
		$this->assertNotNull(ThenNowRules::bestPair($photos, []));
	}

	public function testDismissedPairGivesWayToTheNextBest(): void {
		$photos = [self::photo(1, 20080601), self::photo(2, 20160601), self::photo(3, 20240601)];
		$first = ThenNowRules::bestPair($photos, []);
		$this->assertSame([1, 3], [$first['then'], $first['now']]);
		$this->assertSame([1, 2, 3], self::ids($first['stops']));
		$second = ThenNowRules::bestPair($photos, [], ['1-3' => true]);
		$this->assertNotSame([1, 3], [$second['then'], $second['now']]);
		$this->assertNull(ThenNowRules::bestPair($photos, [], ['1-3' => true, '1-2' => true, '2-3' => true]));
	}

	public function testStopsHoldOnePhotoPerYearAndLeaveOutOtherViews(): void {
		$photos = [
			self::photo(1, 20080601), self::photo(2, 20120601), self::photo(3, 20120602),
			self::photo(4, 20160601), self::photo(5, 20240601),
		];
		$looks = [
			1 => self::look(30, 12), 2 => self::look(20, 30), 3 => self::look(30, 12),
			4 => ['aspect' => 1.33, 'shape' => FrameSignature::shape(array_fill(0, 48 * 48, 9))], 5 => self::look(30, 12),
		];
		$pair = ThenNowRules::bestPair($photos, $looks);
		$this->assertSame([1, 3, 5], self::ids($pair['stops']));
	}

	public function testStopsAreLimitedAndKeepThePair(): void {
		$photos = [];
		for ($i = 0; $i < 14; $i++) {
			$photos[] = self::photo($i + 1, 20050601 + 10000 * $i);
		}
		$pair = ThenNowRules::bestPair($photos, []);
		$this->assertCount(ThenNowRules::MAX_STOPS, $pair['stops']);
		$this->assertContains($pair['then'], self::ids($pair['stops']));
		$this->assertContains($pair['now'], self::ids($pair['stops']));
	}

	public function testPlanShowsAPlaceOnceAndHidesTurnedDownPlaces(): void {
		$photos = [];
		for ($i = 0; $i < 10; $i++) {
			$photos[] = self::photo($i + 1, 20100601 + 10000 * $i);
		}
		$photos[] = self::photo(50, 20100601, 50.0, 8.0);
		$photos[] = self::photo(51, 20120601, 50.0, 8.0);
		$plan = ThenNowRules::plan($photos, []);
		$this->assertSame(2, $plan['places']);
		$this->assertCount(2, $plan['items']);
		$this->assertSame([1, 'e1'], $plan['want'][0]);
		$this->assertCount(12, $plan['want']);

		$plan = ThenNowRules::plan($photos, [], [], [7 => true]);
		$this->assertCount(1, $plan['items']);
		$this->assertSame(50, $plan['items'][0]['then']);
	}

	// ----- people --------------------------------------------------------

	private static function portrait(int $id, int $date, float $size, array $more = []): array {
		return $more + ['face' => ['x' => 0.4, 'y' => 0.3, 'w' => $size, 'h' => $size]] + self::photo($id, $date);
	}

	public function testPersonTakesTheClearestFaceOfEachYear(): void {
		$pair = ThenNowRules::personPair([
			self::portrait(1, 20080601, 0.2), self::portrait(2, 20080701, 0.3), self::portrait(3, 20150601, 0.3),
			self::portrait(4, 20240601, 0.3), self::portrait(5, 20250601, 0.01),
			self::portrait(6, 20260601, 0.4, ['width' => 3000, 'height' => 4000]),
		]);
		$this->assertSame([2, 4], [$pair['then'], $pair['now']]);
		$this->assertSame([2, 3, 4], self::ids($pair['stops']));
	}

	public function testPersonNeedsTwoYears(): void {
		$this->assertNull(ThenNowRules::personPair([]));
		$this->assertNull(ThenNowRules::personPair([self::portrait(1, 20240101, 0.3), self::portrait(2, 20241201, 0.3)]));
		$this->assertNull(ThenNowRules::personPair([self::portrait(1, 20200101, 0.3), self::portrait(2, 20241201, 0.3)], ['1-2' => true]));
	}

	public function testPersonStripIsLimited(): void {
		$photos = [];
		for ($i = 0; $i < 25; $i++) {
			$photos[] = self::portrait($i + 1, 20000601 + 10000 * $i, 0.3);
		}
		$pair = ThenNowRules::personPair($photos);
		$this->assertCount(ThenNowRules::MAX_STOPS, $pair['stops']);
		$this->assertContains($pair['then'], self::ids($pair['stops']));
		$this->assertContains($pair['now'], self::ids($pair['stops']));
	}

	public function testAlignmentIsKeptInBounds(): void {
		$this->assertSame(['x' => 0.5, 'y' => -0.5, 's' => 3.0, 'r' => -20.0], ThenNowRules::normalizeAlign(9, -9, 99, -99));
		$this->assertSame(['x' => 0.0, 'y' => 0.1235, 's' => 1.0, 'r' => 0.0], ThenNowRules::normalizeAlign(NAN, 0.12345, INF, 0));
	}
}
