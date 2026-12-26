<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\OneDay\OneDayRules;
use OCA\Chronos\Storyboard\BeatGrid;
use OCA\Chronos\Storyboard\FilmSelector;
use PHPUnit\Framework\TestCase;

class OneDayRulesTest extends TestCase {
	private static function photo(int $id, string $at, bool $favorite = false, bool $fileTime = false): array {
		$t = strtotime($at . ' UTC');
		return ['id' => $id, 'takenAt' => $t, 'mtime' => $fileTime ? $t : $t + 3600, 'quality' => 0.5, 'favorite' => $favorite];
	}

	public function testEmpty(): void {
		$day = OneDayRules::collect([], 20261226);
		$this->assertSame([], $day['slots']);
		$this->assertSame(0, $day['photos']);
		$this->assertNull($day['busiest']);
		$this->assertNull($day['earliest']);
		$this->assertNull($day['latest']);
		$this->assertNull($day['quiet']);
	}

	public function testOnePhoto(): void {
		$day = OneDayRules::collect([self::photo(1, '2019-07-14 07:14:59')], 20261226);
		$this->assertSame([28], array_keys($day['slots']));
		$this->assertSame(['hour' => 7, 'count' => 1], $day['busiest']);
		$this->assertSame($day['earliest'], $day['latest']);
		$this->assertSame(434, $day['earliest']['minute']);
		$this->assertSame(['from' => 8, 'hours' => 23], $day['quiet']);
	}

	public function testClockEdgesAndYearEnd(): void {
		$day = OneDayRules::collect([
			self::photo(1, '2025-12-31 23:59:59'),
			self::photo(2, '2026-01-01 00:00:00'),
			self::photo(3, '1968-05-02 03:59:00'),
			self::photo(4, '2020-03-29 04:00:00'),
		], 20261226);
		$this->assertSame([0, 15, 16, 95], array_keys($day['slots']));
		// the night belongs to the day before: 03:59 is the latest, 04:00 the earliest
		$this->assertSame(4, $day['earliest']['id']);
		$this->assertSame(3, $day['latest']['id']);
		$this->assertSame(1968, $day['first']);
		$this->assertSame(2026, $day['last']);
		$this->assertSame(4, $day['years']);
		$this->assertSame(20251231, $day['slots'][95]['photos'][0]['date']);
	}

	public function testFileTimesAndFutureDatesDoNotCount(): void {
		$day = OneDayRules::collect([
			self::photo(1, '2020-01-01 10:00:00', false, true),
			self::photo(2, '2031-01-01 10:00:00'),
		], 20261226);
		$this->assertSame(0, $day['photos']);
		$this->assertSame(2, $day['untimed']);
	}

	public function testSlotKeepsTheBestAndAFavouriteLeads(): void {
		$photos = [];
		for ($i = 1; $i <= 20; $i++) {
			$photos[] = self::photo($i, sprintf('20%02d-06-01 12:01:00', $i), $i === 13);
		}
		$day = OneDayRules::collect($photos, 20261226, 7);
		$this->assertSame(20, $day['slots'][48]['count']);
		$this->assertSame(20, $day['slots'][48]['years']);
		$this->assertCount(OneDayRules::PER_SLOT, $day['slots'][48]['photos']);
		$this->assertSame(13, $day['slots'][48]['photos'][0]['id']);
		$this->assertSame($day, OneDayRules::collect($photos, 20261226, 7));
		$this->assertNotSame($day['slots'][48]['photos'], OneDayRules::collect($photos, 20261226, 8)['slots'][48]['photos']);
	}

	public function testQuietStretchAndTies(): void {
		$hours = array_fill(0, 24, 1);
		$hours[1] = $hours[2] = $hours[14] = $hours[15] = 0;
		$this->assertSame(['from' => 14, 'hours' => 2], OneDayRules::quiet($hours));
		$this->assertNull(OneDayRules::quiet(array_fill(0, 24, 1)));
		$this->assertSame(['hour' => 21, 'count' => 1], OneDayRules::collect([
			self::photo(1, '2020-01-01 21:00:00'), self::photo(2, '2020-01-02 09:00:00'),
		], 20261226)['busiest']);
	}

	public function testSequenceRunsFromMorningToNightAndThinsEvenly(): void {
		$slots = [];
		foreach ([2 => 10, 20 => 11, 50 => 12, 90 => 13] as $slot => $id) {
			$slots[$slot] = ['photos' => [['id' => $id]]];
		}
		$this->assertSame([11, 12, 13, 10], OneDayRules::sequence($slots, 10));
		$this->assertSame([11, 10], OneDayRules::sequence($slots, 2));
		$this->assertSame([11, 13, 10], OneDayRules::sequence($slots, 3));
		$this->assertSame([], OneDayRules::sequence([], 5));
	}

	public function testADayFilmKeepsTheClockOrderAndNamesTheHours(): void {
		$candidate = static fn (int $id, string $at): array => [
			'fileId' => $id, 'kind' => 'image', 'takenAt' => strtotime($at . ' UTC'), 'quality' => 0.5,
			'faceRatio' => 0.0, 'faces' => [], 'width' => 2000, 'height' => 1500, 'favorite' => false, 'durationMs' => 0, 'path' => '/a.jpg',
		];
		$built = (new FilmSelector())->build(
			[$candidate(1, '2010-01-01 21:00:00'), $candidate(2, '2024-01-01 06:00:00'), $candidate(3, '2018-01-01 13:00:00')],
			['durationMs' => 20000, 'order' => 'clock', 'fileIds' => [2, 3, 1], 'title' => 'One day'],
			new BeatGrid(BeatGrid::synthetic(20000)),
		);
		$this->assertSame([2, 3, 1], array_column($built['clips'], 'fileId'));
		$chapters = array_values(array_filter($built['overlays'], static fn (array $o): bool => $o['type'] === 'chapter'));
		$this->assertSame(['13:00', '21:00'], array_column($chapters, 'text'));
	}
}
