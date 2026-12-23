<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Weeks\WeekColour;
use OCA\Chronos\Weeks\WeekRules;
use PHPUnit\Framework\TestCase;

class WeekRulesTest extends TestCase {
	private static function photo(int $id, int $date, float $quality = 0.5, bool $favorite = false): array {
		return ['id' => $id, 'date' => $date, 'mtime' => $id * 10, 'quality' => $quality, 'favorite' => $favorite];
	}

	public function testCalendarYearsAndTheLongLastWeek(): void {
		$this->assertSame(2026 * 52, WeekRules::cell(20260101));
		$this->assertSame(2026 * 52, WeekRules::cell(20260107));
		$this->assertSame(2026 * 52 + 1, WeekRules::cell(20260108));
		$this->assertSame(2026 * 52 + 51, WeekRules::cell(20261231));
		$this->assertSame(['from' => 20241223, 'to' => 20241231], WeekRules::range(2024 * 52 + 51));
		$this->assertSame(['from' => 20261224, 'to' => 20261231], WeekRules::range(2026 * 52 + 51));
	}

	public function testRowsStartOnTheBirthday(): void {
		$birth = 19900615;
		$this->assertSame(0, WeekRules::cell($birth, $birth));
		$this->assertNull(WeekRules::cell(19900614, $birth));
		$this->assertSame(51, WeekRules::cell(19910614, $birth));
		$this->assertSame(52, WeekRules::cell(19910615, $birth));
		$this->assertSame(['from' => 19910615, 'to' => 19910621], WeekRules::range(52, $birth));
	}

	public function testLeapDayBirthday(): void {
		$birth = 20000229;
		$this->assertSame(1 * 52, WeekRules::cell(20010301, $birth));
		$this->assertSame(51, WeekRules::cell(20010228, $birth));
		$this->assertSame(4 * 52, WeekRules::cell(20040229, $birth));
	}

	public function testEveryDayHasExactlyOneCell(): void {
		foreach ([null, 19881231, 19920229] as $birth) {
			$day = new \DateTimeImmutable('2019-01-01', new \DateTimeZone('UTC'));
			for ($i = 0; $i < 1600; $i++) {
				$date = (int)$day->modify('+' . $i . ' days')->format('Ymd');
				$range = WeekRules::range((int)WeekRules::cell($date, $birth), $birth);
				$this->assertTrue($date >= $range['from'] && $date <= $range['to'], $date . ' with ' . $birth);
			}
		}
	}

	public function testBirthdayInputIsChecked(): void {
		$this->assertNull(WeekRules::parse('2001-02-29'));
		$this->assertNull(WeekRules::parse('yesterday'));
		$this->assertSame(20000229, WeekRules::parse('2000-02-29'));
		$this->assertTrue(WeekRules::birthdayOk(20261223, 20261223));
		$this->assertFalse(WeekRules::birthdayOk(20261224, 20261223));
		$this->assertFalse(WeekRules::birthdayOk(18990101, 20261223));
	}

	public function testBestPhotoCountsAndOutside(): void {
		$out = WeekRules::collect([
			self::photo(1, 20260101, 0.9),
			self::photo(2, 20260102, 0.2, true),
			self::photo(3, 20260103, 0.9, true),
			self::photo(4, 20260104, 0.9, true),
			self::photo(5, 18000101),
			self::photo(6, 20270101),
		], null, 20261223);
		$this->assertSame([2026 * 52 => [4, 3, 30]], $out['cells']);
		$this->assertSame(4, $out['photos']);
		$this->assertSame(2, $out['outside']);
		$this->assertSame(['cells' => [], 'photos' => 0, 'outside' => 0], WeekRules::collect([], null, 20261223));
	}

	public function testSilenceAndFullest(): void {
		$this->assertNull(WeekRules::silence([], 100));
		$this->assertNull(WeekRules::silence([100], 100));
		$this->assertSame(['cell' => 11, 'weeks' => 4], WeekRules::silence([10], 15));
		// a tie goes to the latest run
		$this->assertSame(['cell' => 14, 'weeks' => 2], WeekRules::silence([10, 13, 16], 17));
		$this->assertNull(WeekRules::fullest([]));
		$this->assertSame(['cell' => 9, 'count' => 3], WeekRules::fullest([2 => [3], 9 => [3], 11 => [1]]));
	}

	public function testGridRows(): void {
		$today = 20261223;
		$this->assertSame([2026, 2029], WeekRules::rows([], [], $today, null));
		$this->assertSame([2011, 2035], WeekRules::rows([2011 * 52], [2035 * 52 + 3], $today, null));
		$this->assertSame([2026, 2056], WeekRules::rows([], [2100 * 52], $today, null));
		$this->assertSame([0, 39], WeekRules::rows([], [], $today, 19900615));
	}

	public function testColour(): void {
		$this->assertNull(WeekColour::of([]));
		$this->assertSame('808080', WeekColour::of(array_fill(0, 4, [128, 128, 128])));
		// a red roof in a grey street stays red
		$hex = WeekColour::of([[200, 20, 20], [120, 120, 120], [120, 120, 120], [120, 120, 120]]);
		$this->assertGreaterThan(hexdec(substr($hex, 2, 2)) + 50, hexdec(substr($hex, 0, 2)));
	}
}
