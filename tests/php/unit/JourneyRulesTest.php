<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\unit;

use OCA\Chronos\Journeys\JourneyRules;
use PHPUnit\Framework\TestCase;

class JourneyRulesTest extends TestCase {
	private const BERLIN = [52.52, 13.405];
	private const ROME = [41.9, 12.5];
	private const FLORENCE = [43.77, 11.25];
	private const MUNICH = [48.14, 11.58];

	private int $id = 0;

	/** @return list<array<string, mixed>> $n photos of one day */
	private function day(string $date, ?array $at, int $n = 1, string $folder = 'Photos'): array {
		$out = [];
		for ($i = 0; $i < $n; $i++) {
			$id = ++$this->id;
			$out[] = [
				'id' => $id,
				'date' => (int)str_replace('-', '', $date),
				'takenAt' => (int)strtotime($date . ' 12:00:00 UTC') + $i,
				'lat' => $at[0] ?? null,
				'lon' => $at[1] ?? null,
				'favorite' => false,
				'quality' => 0.5,
				'path' => "/$folder/$id.jpg",
			];
		}
		return $out;
	}

	/** @return list<array<string, mixed>> twelve days at home in one year */
	private function home(int $year, array $at = self::BERLIN, int $days = 12): array {
		$out = [];
		for ($i = 1; $i <= $days; $i++) {
			$date = (new \DateTimeImmutable("$year-02-01"))->modify('+' . (9 * $i) . ' days')->format('Y-m-d');
			array_push($out, ...$this->day($date, $at));
		}
		return $out;
	}

	public function testNothingAndTooLittle(): void {
		$none = JourneyRules::find([]);
		$this->assertFalse($none['home']);
		$this->assertSame([], $none['journeys']);
		$one = JourneyRules::find($this->day('2020-01-01', self::ROME, 9));
		$this->assertFalse($one['home']);
		$this->assertSame(9, $one['located']);
		$unplaced = JourneyRules::find($this->day('2020-01-01', null, 3));
		$this->assertSame(0, $unplaced['located']);
		// zero island is a missing position, not a place
		$this->assertSame(0, JourneyRules::find($this->day('2020-01-01', [0.0, 0.0], 3))['located']);
	}

	public function testHomeButNeverAway(): void {
		$result = JourneyRules::find($this->home(2020));
		$this->assertTrue($result['home']);
		$this->assertSame(0, $result['total']);
		$this->assertNull($result['farthest']);
	}

	public function testOneJourneyWithStopsAndAFolderName(): void {
		$result = JourneyRules::find([
			...$this->home(2020),
			...$this->day('2020-07-01', self::FLORENCE, 2, 'Italy'),
			...$this->day('2020-07-03', self::ROME, 3, 'Italy'),
		]);
		$this->assertSame(1, $result['total']);
		$trip = $result['journeys'][0];
		$this->assertSame('Italy', $trip['name']);
		$this->assertSame(['2020-07-01', '2020-07-03', 3, 5], [$trip['from'], $trip['to'], $trip['days'], $trip['count']]);
		$this->assertEqualsWithDelta(1184, $trip['far'], 10);
		$this->assertEqualsWithDelta(184, $trip['bearing'], 4);
		$this->assertCount(2, $trip['stops']);
		// there, on to Rome and back
		$this->assertEqualsWithDelta(985 + 231 + 1184, $trip['km'], 30);
		$this->assertSame($trip['km'], $result['km']);
		$this->assertArrayNotHasKey('lat', $trip);
		$this->assertSame($trip['id'], $result['farthest']);
	}

	public function testADayAtHomeOrALongSilenceEndsAJourney(): void {
		$result = JourneyRules::find([
			...$this->home(2020),
			...$this->day('2020-07-01', self::ROME, 3),
			...$this->day('2020-07-02', self::BERLIN),
			...$this->day('2020-07-03', self::ROME, 3),
			...$this->day('2020-07-07', self::ROME, 3),
			...$this->day('2020-07-12', self::ROME, 3),
		]);
		$this->assertSame(['2020-07-12', '2020-07-03', '2020-07-01'], array_column($result['journeys'], 'from'));
		$this->assertSame([1, 5, 1], array_column($result['journeys'], 'days'));
		$this->assertSame('', $result['journeys'][0]['name']);
	}

	public function testSnapshotsAndWholeSeasonsAreNoJourneys(): void {
		$stay = [];
		for ($i = 0; $i < 100; $i += 2) {
			array_push($stay, ...$this->day((new \DateTimeImmutable('2021-05-01'))->modify("+$i days")->format('Y-m-d'), self::ROME));
		}
		$result = JourneyRules::find([...$this->home(2020, self::BERLIN, 40), ...$this->day('2020-07-01', self::ROME, 2), ...$stay]);
		// in 2021 Rome is where the photos of the whole year are: that is home, not a journey
		$this->assertSame(0, $result['total']);
	}

	public function testAMoveGivesTheYearItsOwnHome(): void {
		$result = JourneyRules::find([
			...$this->home(2019, self::BERLIN, 30),
			...$this->home(2021, self::MUNICH, 25),
			...$this->day('2021-10-10', self::BERLIN, 4),
		]);
		$this->assertSame(1, $result['total']);
		$this->assertEqualsWithDelta(504, $result['journeys'][0]['far'], 10);
	}

	public function testNewYearsEveIsOneJourney(): void {
		$result = JourneyRules::find([
			...$this->home(2020),
			...$this->home(2021),
			...$this->day('2020-12-30', self::ROME, 2),
			...$this->day('2021-01-02', self::ROME, 2),
		]);
		$this->assertSame(1, $result['total']);
		$this->assertSame(4, $result['journeys'][0]['days']);
	}

	public function testPhotosComeFromEveryDayAndStayWithinTheLimits(): void {
		$trip = [];
		for ($d = 1; $d <= 20; $d++) {
			array_push($trip, ...$this->day(sprintf('2020-07-%02d', $d), self::ROME, 5));
		}
		$journey = JourneyRules::find([...$this->home(2020, self::BERLIN, 30), ...$trip])['journeys'][0];
		$this->assertCount(JourneyRules::SHOWN_PHOTOS, $journey['photos']);
		$this->assertCount(JourneyRules::FILM_PHOTOS, $journey['film']);
		$this->assertSame($trip[0]['id'], $journey['id']);
		$this->assertContains($trip[0]['id'], $journey['photos']);
		$this->assertGreaterThan($trip[94]['id'], $journey['photos'][8]);
	}

	public function testDistanceAndDirection(): void {
		$this->assertSame(0.0, JourneyRules::km(52.0, 13.0, 52.0, 13.0));
		$this->assertEqualsWithDelta(111.2, JourneyRules::km(0.0, 179.5, 0.0, -179.5), 0.5);
		$this->assertSame(90, JourneyRules::bearing(0.0, 179.5, 0.0, -179.5));
		$this->assertSame(0, JourneyRules::bearing(10.0, 0.0, 20.0, 0.0));
		$this->assertSame(270, JourneyRules::bearing(0.0, 10.0, 0.0, 5.0));
	}
}
