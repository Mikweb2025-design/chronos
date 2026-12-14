<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Storyboard\BeatGrid;
use OCA\Chronos\Storyboard\FilmSelector;
use OCA\Chronos\Timelapse\Alignment;
use OCA\Chronos\Timelapse\TimelapsePlanner;
use PHPUnit\Framework\TestCase;

class StoryboardSelectionTest extends TestCase {
	private function candidate(int $fileId, int $takenAt, float $quality = 0.7, float $faceRatio = 0.0): array {
		return [
			'fileId' => $fileId,
			'kind' => 'image',
			'takenAt' => $takenAt,
			'quality' => $quality,
			'faceRatio' => $faceRatio,
			'faces' => $faceRatio > 0 ? [['x' => 0.4, 'y' => 0.3, 'w' => 0.2, 'h' => 0.2]] : [],
			'width' => 4032,
			'height' => 3024,
			'favorite' => false,
			'durationMs' => 0,
			'path' => '/Photos/2026/' . $fileId . '.jpg',
			'perceptualHash' => (string)$fileId,
		];
	}

	public function testBeatGridSyntheticIsEven(): void {
		$grid = new BeatGrid(BeatGrid::synthetic(10000, 60));
		$beats = $grid->all();
		self::assertSame(0, $beats[0]);
		self::assertSame(1000, $beats[1] - $beats[0]);
		self::assertNotEmpty($grid->between(2000, 4000));
		self::assertSame([], $grid->between(20000, 30000));
	}

	public function testCinemaCutsEveryFourthBeat(): void {
		$grid = new BeatGrid(BeatGrid::synthetic(20000, 60));
		$cuts = $grid->cutsForStyle('cinema');
		self::assertSame(0, $cuts[0]);
		self::assertSame(4000, $cuts[1]);
	}

	public function testSelectorProducesValidClipsWithMinimumDuration(): void {
		$candidates = [];
		for ($i = 0; $i < 60; $i++) {
			$candidates[] = $this->candidate($i + 1, 1700000000 + $i * 86400, 0.4 + ($i % 10) / 20, $i % 3 === 0 ? 0.12 : 0.0);
		}

		$selector = new FilmSelector();
		$built = $selector->build($candidates, [
			'durationMs' => 30000,
			'style' => 'cinema',
			'locale' => 'de',
		], new BeatGrid(BeatGrid::synthetic(30000)));

		self::assertNotEmpty($built['clips']);
		self::assertLessThanOrEqual(14, count($built['clips']));
		foreach ($built['clips'] as $clip) {
			self::assertGreaterThanOrEqual(1200, $clip['durationMs']);
			self::assertContains($clip['kind'], ['image', 'video']);
		}
		self::assertNotEmpty($built['overlays']);
	}

	/**
	 * Regression: the first cut used to be preceded by cuts at -6000/-2000 ms,
	 * so every film built on the server was rejected with HTTP 400.
	 */
	public function testCutsStartAtZeroAndNeverGoNegative(): void {
		$selector = new FilmSelector();
		foreach (['cinema', 'energetic', 'calm', 'documentary'] as $style) {
			foreach ([new BeatGrid([]), new BeatGrid(BeatGrid::synthetic(60000))] as $grid) {
				$cuts = $selector->clipStarts($grid, $style, 60000);
				self::assertSame(0, $cuts[0], $style);
				$previous = -1;
				foreach ($cuts as $cut) {
					self::assertGreaterThan($previous, $cut);
					self::assertLessThanOrEqual(6000, $previous < 0 ? 0 : $cut - $previous, $style);
					$previous = $cut;
				}
			}
		}
	}

	public function testBuiltClipsPassTheValidatorTimeline(): void {
		$candidates = [];
		for ($i = 0; $i < 80; $i++) {
			$candidates[] = $this->candidate($i + 1, 1700000000 + $i * 86400, 0.5, 0.0);
		}
		$built = (new FilmSelector())->build($candidates, ['durationMs' => 60000, 'style' => 'cinema', 'locale' => 'de'], new BeatGrid([]));
		$errors = (new \OCA\Chronos\Storyboard\StoryboardValidator())->validate([
			'version' => 1,
			'canvas' => ['w' => 1920, 'h' => 1080, 'fps' => 30],
			'style' => 'cinema',
			'clips' => $built['clips'],
			'overlays' => $built['overlays'],
		]);
		self::assertSame([], array_values(array_filter($errors, static fn (string $e) => str_starts_with($e, 'clips'))));
		self::assertSame(0, $built['clips'][0]['startMs']);
	}

	public function testBurstPhotosAreDeduplicated(): void {
		$candidates = [];
		for ($i = 0; $i < 8; $i++) {
			$candidates[] = $this->candidate($i + 1, 1700000000 + $i, 0.5 + $i / 100);
		}
		$built = (new FilmSelector())->build($candidates, [
			'durationMs' => 30000,
			'style' => 'cinema',
			'locale' => 'de',
		], new BeatGrid(BeatGrid::synthetic(30000)));

		self::assertLessThanOrEqual(1, count($built['clips']));
	}

	public function testEmptyCandidatesProduceEmptyStoryboard(): void {
		$built = (new FilmSelector())->build([], [
			'durationMs' => 30000,
			'style' => 'cinema',
			'locale' => 'de',
		], new BeatGrid(BeatGrid::synthetic(30000)));
		self::assertSame([], $built['clips']);
	}

	public function testAlignmentCentresEyesOnTarget(): void {
		$transform = Alignment::fromEyes(
			['w' => 4000, 'h' => 3000],
			[[0.3, 0.4], [0.7, 0.4]],
			1080,
			1350
		);
		self::assertArrayHasKey('cropX', $transform);
		self::assertGreaterThan(0, $transform['cropW']);
		self::assertGreaterThan(0, $transform['cropH']);
	}

	public function testTimelapseKeepsOneFramePerMonth(): void {
		$frames = [];
		for ($month = 0; $month < 6; $month++) {
			for ($shot = 0; $shot < 3; $shot++) {
				$frames[] = [
					'fileId' => $month * 10 + $shot + 1,
					'takenAt' => (new \DateTimeImmutable(sprintf('2020-%02d-%02d 12:00:00', $month + 1, 5 + $shot)))->getTimestamp(),
					'width' => 4000,
					'height' => 3000,
					'sharpness' => 0.4 + $shot / 10,
					'yaw' => 5.0,
					'face' => ['x' => 0.3, 'y' => 0.2, 'w' => 0.3, 'h' => 0.4],
					'eyes' => [[0.35, 0.3], [0.55, 0.3]],
				];
			}
		}

		$plan = (new TimelapsePlanner())->plan($frames, ['interval' => 'month', 'maxFrames' => 240]);
		self::assertCount(6, $plan['frames']);
		self::assertSame(0, $plan['skipped']);
		foreach ($plan['frames'] as $frame) {
			self::assertArrayHasKey('transform', $frame);
		}
	}

	public function testTimelapseSkipsTinyFaces(): void {
		$frames = [[
			'fileId' => 1,
			'takenAt' => 1700000000,
			'width' => 4000,
			'height' => 3000,
			'sharpness' => 0.8,
			'face' => ['x' => 0.4, 'y' => 0.4, 'w' => 0.01, 'h' => 0.01],
		]];
		$plan = (new TimelapsePlanner())->plan($frames);
		self::assertSame([], $plan['frames']);
		self::assertSame(1, $plan['skipped']);
	}
}
