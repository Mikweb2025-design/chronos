<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Tapestry\TapestryRules;
use PHPUnit\Framework\TestCase;

class TapestryRulesTest extends TestCase {
	private function photo(int $id, int $date, float $quality = 0.5, bool $favorite = false, ?float $lat = null): array {
		return ['id' => $id, 'date' => $date, 'mtime' => $id * 10, 'quality' => $quality, 'favorite' => $favorite, 'lat' => $lat];
	}

	private function ids(array $plan, int $cell): array {
		return array_column($plan['cells'][$cell][1], 0);
	}

	public function testNothingAtAll(): void {
		$plan = TapestryRules::plan([], 20270102);
		$this->assertSame(['cells' => [], 'photos' => 0, 'outside' => 0, 'south' => false], $plan);
		$this->assertSame([], TapestryRules::queue([], static fn (): bool => false));
	}

	public function testEveryDayComesBeforeASecondPhotoOfThePartyDay(): void {
		$plan = TapestryRules::plan([
			$this->photo(1, 20200101, 0.9), $this->photo(2, 20200101, 0.8), $this->photo(3, 20200101, 0.7),
			$this->photo(4, 20200101, 0.95), $this->photo(5, 20200101, 0.6), $this->photo(6, 20200103, 0.1),
			$this->photo(7, 20200105, 0.2, true),
		], 20270102);
		$this->assertSame([7, 4, 6, 1], $this->ids($plan, 2020 * 52));
		$this->assertSame(7, $plan['cells'][2020 * 52][0]);
		$this->assertSame([7, 70], $plan['cells'][2020 * 52][1][0]);
	}

	public function testTiesTakeTheEarlierPhotoWhateverTheOrder(): void {
		$photos = [$this->photo(3, 20200101), $this->photo(1, 20200101), $this->photo(2, 20200101)];
		$this->assertSame([1, 2, 3], $this->ids(TapestryRules::plan($photos, 20270102), 2020 * 52));
		$this->assertSame([1, 2, 3], $this->ids(TapestryRules::plan(array_reverse($photos), 20270102), 2020 * 52));
	}

	public function testYearEndsAndDatesOutsideTheCloth(): void {
		$plan = TapestryRules::plan([
			$this->photo(1, 20201231), $this->photo(2, 20210101), $this->photo(3, 20270103), $this->photo(4, 18991231),
		], 20270102);
		$this->assertSame([2020 * 52 + 51, 2021 * 52], array_keys($plan['cells']));
		$this->assertSame([2, 2], [$plan['photos'], $plan['outside']]);
	}

	public function testTheSouthernHalfOfTheWorld(): void {
		$this->assertTrue(TapestryRules::plan([$this->photo(1, 20200101, lat: -33.9), $this->photo(2, 20200101)], 20270102)['south']);
		$this->assertFalse(TapestryRules::plan([$this->photo(1, 20200101, lat: -33.9), $this->photo(2, 20200101, lat: 52.5)], 20270102)['south']);
	}

	public function testOnePhotoOfEveryWeekFirstNewestWeekFirst(): void {
		$cells = [10 => [9, [[1, 0], [2, 0]]], 11 => [1, [[3, 0]]], 12 => [5, [[4, 0], [5, 0], [6, 0]]]];
		$order = array_column(TapestryRules::queue($cells, static fn (): bool => false), 1);
		$this->assertSame([4, 3, 1, 5, 2, 6], $order);
		$left = TapestryRules::queue($cells, static fn (int $id): bool => in_array($id, [4, 3, 1], true));
		$this->assertSame([[12, 5, 0], [10, 2, 0], [12, 6, 0]], $left);
	}
}
