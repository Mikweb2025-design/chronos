<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Storyboard\StoryboardValidator;
use PHPUnit\Framework\TestCase;

class StoryboardValidatorTest extends TestCase {
	private function clip(int $start, int $duration, int $fileId = 1): array {
		return [
			'id' => 'c' . $fileId,
			'fileId' => $fileId,
			'kind' => 'image',
			'startMs' => $start,
			'durationMs' => $duration,
			'motion' => [
				'type' => 'kenburns',
				'from' => ['x' => 0.5, 'y' => 0.5, 'scale' => 1.0],
				'to' => ['x' => 0.55, 'y' => 0.45, 'scale' => 1.15],
				'ease' => 'easeInOutSine',
			],
			'focus' => ['x' => 0.5, 'y' => 0.4],
			'transitionIn' => ['type' => 'crossfade', 'durationMs' => 600],
			'video' => null,
			'alt' => 'Foto',
		];
	}

	private function storyboard(array $clips): array {
		return [
			'version' => 1,
			'canvas' => ['w' => 1920, 'h' => 1080, 'fps' => 30],
			'style' => 'cinema',
			'music' => ['trackId' => 'golden-hour', 'startMs' => 0, 'gainDb' => -3],
			'clips' => $clips,
			'overlays' => [
				['type' => 'title', 'text' => '2026', 'subtitle' => 'Unser Jahr', 'startMs' => 0, 'durationMs' => 2800, 'anim' => 'letterRise'],
			],
			'grade' => ['lut' => null, 'grain' => 0.0, 'vignette' => 0.15, 'warmth' => 0.0],
		];
	}

	public function testMinimalStoryboardIsValid(): void {
		$validator = new StoryboardValidator();
		self::assertSame([], $validator->validate($this->storyboard([$this->clip(0, 3200)])));
	}

	public function testWrongVersionIsRejected(): void {
		$storyboard = $this->storyboard([$this->clip(0, 3200)]);
		$storyboard['version'] = 2;
		self::assertContains('version must be 1', (new StoryboardValidator())->validate($storyboard));
	}

	public function testOverlappingClipsAreRejected(): void {
		$errors = (new StoryboardValidator())->validate($this->storyboard([
			$this->clip(0, 3200, 1),
			$this->clip(3000, 3200, 2),
		]));
		self::assertNotEmpty(array_filter($errors, static fn (string $e) => str_contains($e, 'overlaps')));
	}

	public function testUnknownTransitionIsRejected(): void {
		$clip = $this->clip(0, 3200);
		$clip['transitionIn'] = ['type' => 'dissolve', 'durationMs' => 600];
		$errors = (new StoryboardValidator())->validate($this->storyboard([$clip]));
		self::assertNotEmpty(array_filter($errors, static fn (string $e) => str_contains($e, 'transitionIn')));
	}

	public function testTooShortClipIsRejected(): void {
		$errors = (new StoryboardValidator())->validate($this->storyboard([$this->clip(0, 120)]));
		self::assertNotEmpty(array_filter($errors, static fn (string $e) => str_contains($e, 'durationMs')));
	}

	public function testUnknownOverlayTypeIsRejected(): void {
		$storyboard = $this->storyboard([$this->clip(0, 3200)]);
		$storyboard['overlays'][0]['type'] = 'sticker';
		$errors = (new StoryboardValidator())->validate($storyboard);
		self::assertNotEmpty(array_filter($errors, static fn (string $e) => str_contains($e, 'overlays[0].type')));
	}

	public function testTotalDuration(): void {
		$validator = new StoryboardValidator();
		self::assertSame(6400, $validator->totalDurationMs($this->storyboard([
			$this->clip(0, 3200, 1),
			$this->clip(3200, 3200, 2),
		])));
	}
}
