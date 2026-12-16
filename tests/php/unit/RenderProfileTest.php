<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Render\RenderException;
use OCA\Chronos\Render\RenderProfile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RenderProfileTest extends TestCase {
	private const CANVAS = ['w' => 1920, 'h' => 1080, 'fps' => 30];

	public function testNoOptionsIsExactlyTheClassicFilm(): void {
		$p = RenderProfile::fromOptions([], self::CANVAS, 60.0);
		self::assertSame('high', $p->quality);
		self::assertSame([1920, 1080, 30], [$p->width, $p->height, $p->fps]);
		self::assertFalse($p->grain);
		// the settings that shipped before the presets existed
		self::assertSame(['veryfast', 14, 'slow', 17, '20M', '40M'], [$p->clipPreset, $p->clipCrf, $p->finalPreset, $p->finalCrf, $p->maxRate, $p->bufSize]);
		self::assertSame('', $p->note);
	}

	public function testStoredStoryboardCanvasIsRespectedWithoutOptions(): void {
		$p = RenderProfile::fromOptions([], ['w' => 1280, 'h' => 720, 'fps' => 25]);
		self::assertSame([1280, 720, 25], [$p->width, $p->height, $p->fps]);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: int, 2: int, 3: int}>
	 */
	public static function sizes(): array {
		return [
			'standard' => [['quality' => 'standard'], 1280, 720, 30],
			'high' => [['quality' => 'high'], 1920, 1080, 30],
			'ultra' => [['quality' => 'ultra'], 3840, 2160, 30],
			'vertical high' => [['aspect' => '9:16'], 1080, 1920, 30],
			'vertical standard' => [['quality' => 'standard', 'aspect' => '9:16'], 720, 1280, 30],
			'vertical ultra' => [['quality' => 'ultra', 'aspect' => '9:16'], 2160, 3840, 30],
			'square high' => [['aspect' => '1:1'], 1080, 1080, 30],
			'square standard' => [['quality' => 'standard', 'aspect' => '1:1'], 720, 720, 30],
			'landscape explicit' => [['aspect' => '16:9'], 1920, 1080, 30],
			'60 fps' => [['fps' => 60], 1920, 1080, 60],
			'60 fps as string' => [['fps' => '60'], 1920, 1080, 60],
		];
	}

	/**
	 * @param array<string, mixed> $options
	 */
	#[DataProvider('sizes')]
	public function testPresetsResolveToTheExpectedSize(array $options, int $w, int $h, int $fps): void {
		$p = RenderProfile::fromOptions($options, self::CANVAS, 60.0, 4000);
		self::assertSame([$w, $h, $fps], [$p->width, $p->height, $p->fps]);
		self::assertSame(0, $p->width % 2);
		self::assertSame(0, $p->height % 2);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function unknownValues(): array {
		return [
			'unknown quality' => [['quality' => 'insane']],
			'unknown aspect' => [['aspect' => '21:9']],
			'odd fps' => [['fps' => 24]],
			'huge fps' => [['fps' => 240]],
			'text fps' => [['fps' => 'fast']],
			'wrong types' => [['quality' => 3, 'aspect' => ['x'], 'fps' => null, 'grain' => 'maybe']],
			'null everything' => [['quality' => null, 'aspect' => null, 'fps' => null, 'grain' => null]],
		];
	}

	/**
	 * @param array<string, mixed> $options
	 */
	#[DataProvider('unknownValues')]
	public function testUnknownValuesFallBackToTheCurrentBehaviour(array $options): void {
		$p = RenderProfile::fromOptions($options, self::CANVAS, 60.0);
		$classic = RenderProfile::fromOptions([], self::CANVAS, 60.0);
		self::assertEquals($classic, $p);
	}

	public function testStandardIsFasterAndHighKeepsToday(): void {
		$standard = RenderProfile::fromOptions(['quality' => 'standard'], self::CANVAS);
		$high = RenderProfile::fromOptions(['quality' => 'high'], self::CANVAS);
		self::assertSame('fast', $standard->finalPreset);
		self::assertGreaterThan($high->finalCrf, $standard->finalCrf);
		self::assertSame('slow', $high->finalPreset);
		self::assertSame(17, $high->finalCrf);
	}

	public function testUltraIsBoundedByLengthAndSourceSize(): void {
		$ok = RenderProfile::fromOptions(['quality' => 'ultra'], self::CANVAS, 90.0, 4000);
		self::assertSame('ultra', $ok->quality);
		self::assertSame('medium', $ok->finalPreset);

		$long = RenderProfile::fromOptions(['quality' => 'ultra'], self::CANVAS, 90.5, 4000);
		self::assertSame('high', $long->quality);
		self::assertSame(1920, $long->width);
		self::assertNotSame('', $long->note);

		$small = RenderProfile::fromOptions(['quality' => 'ultra'], self::CANVAS, 60.0, 1600);
		self::assertSame('high', $small->quality);
		self::assertSame(1080, $small->height);

		// source size unknown: do not refuse
		self::assertSame('ultra', RenderProfile::fromOptions(['quality' => 'ultra'], self::CANVAS, 60.0, 0)->quality);
	}

	public function testUltraNeverDoubles4kFrameRate(): void {
		$p = RenderProfile::fromOptions(['quality' => 'ultra', 'fps' => 60], self::CANVAS, 60.0, 4000);
		self::assertSame(30, $p->fps);
		self::assertNotSame('', $p->note);
		self::assertSame(60, RenderProfile::fromOptions(['quality' => 'high', 'fps' => 60], self::CANVAS, 60.0, 4000)->fps);
	}

	public function testGrainIsAnExplicitBooleanOptIn(): void {
		self::assertTrue(RenderProfile::fromOptions(['grain' => true], self::CANVAS)->grain);
		self::assertFalse(RenderProfile::fromOptions(['grain' => false], self::CANVAS)->grain);
		self::assertFalse(RenderProfile::fromOptions(['grain' => 'yes please'], self::CANVAS)->grain);
		self::assertFalse(RenderProfile::fromOptions([], self::CANVAS)->grain);
	}

	public function testOptionsAreFoundInParamsRenderAndTheStoryboardMeta(): void {
		self::assertSame([], RenderProfile::extractOptions([], null));
		self::assertSame([], RenderProfile::extractOptions(['template' => 'x', 'range' => 'year'], ['clips' => []]));
		self::assertSame(['quality' => 'ultra'], RenderProfile::extractOptions(['quality' => 'ultra', 'title' => 'x'], null));
		self::assertSame(['aspect' => '9:16', 'grain' => true], RenderProfile::extractOptions(['render' => ['aspect' => '9:16', 'grain' => true, 'junk' => 1]], null));
		// params.render beats the storyboard meta, which beats flat params
		self::assertEquals(
			['quality' => 'standard', 'aspect' => '1:1', 'fps' => 60],
			RenderProfile::extractOptions(
				['quality' => 'ultra', 'fps' => 60, 'render' => ['quality' => 'standard']],
				['meta' => ['render' => ['quality' => 'high', 'aspect' => '1:1']]]
			)
		);
	}

	public function testErrorMessagesDoNotLeakPaths(): void {
		$raw = '[in#0 @ 0x55] Error opening input: /var/www/html/data/alice/files/Familie/IMG_0001.jpg: Invalid data found when processing input';
		$clean = RenderException::scrub($raw);
		self::assertStringNotContainsString('/var/www', $clean);
		self::assertStringNotContainsString('alice', $clean);
		self::assertStringContainsString('Invalid data found', $clean);
		self::assertStringNotContainsString('/tmp/chronos-render-42/clip-1.mp4', RenderException::scrub('Impossible to open /tmp/chronos-render-42/clip-1.mp4'));
		self::assertSame('Storyboard has no clips', RenderException::scrub("Storyboard has no clips\n"));

		$e = new RenderException('ffmpeg failed', 'raw stderr with /home/bob/x.jpg');
		self::assertSame('ffmpeg failed', $e->getMessage());
		self::assertStringContainsString('/home/bob', $e->detail());
	}
}
