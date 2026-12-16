<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use InvalidArgumentException;
use OCA\Chronos\Storyboard\StoryboardSanitizer;
use OCA\Chronos\Storyboard\StoryboardValidator;
use PHPUnit\Framework\TestCase;

class StoryboardSanitizerTest extends TestCase {
	private function clip(string $id, int $fileId, int $start, int $duration = 3000): array {
		return [
			'id' => $id,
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

	private function current(): array {
		return [
			'version' => 1,
			'canvas' => ['w' => 1920, 'h' => 1080, 'fps' => 30],
			'style' => 'cinema',
			'music' => ['trackId' => 'golden-hour', 'startMs' => 0, 'gainDb' => -3],
			'clips' => [$this->clip('c0', 11, 0), $this->clip('c1', 12, 3000), $this->clip('c2', 13, 6000)],
			'overlays' => [],
			'grade' => ['lut' => null, 'grain' => 0.0, 'vignette' => 0.15, 'warmth' => 0.0],
			'meta' => ['template' => 'year'],
		];
	}

	private function sut(): StoryboardSanitizer {
		return new StoryboardSanitizer(new StoryboardValidator());
	}

	private function clean(array $incoming, ?callable $access = null, ?callable $track = null): array {
		return $this->sut()->sanitize(
			$incoming,
			$this->current(),
			$access ?? static fn (int $id): bool => in_array($id, [11, 12, 13, 14], true),
			$track ?? static fn (string $id): bool => $id === 'golden-hour' || $id === 'horizon',
		);
	}

	public function testReorderRecomputesStartTimes(): void {
		$in = $this->current();
		$in['clips'] = [$in['clips'][2], $in['clips'][0], $in['clips'][1]];
		$out = $this->clean($in);
		self::assertSame([13, 11, 12], array_column($out['clips'], 'fileId'));
		self::assertSame([0, 3000, 6000], array_column($out['clips'], 'startMs'));
		self::assertSame('cut', $out['clips'][0]['transitionIn']['type']);
		self::assertSame(0, $out['clips'][0]['transitionIn']['durationMs']);
	}

	public function testRemovingAClipAndChangingDuration(): void {
		$in = $this->current();
		unset($in['clips'][1]);
		$in['clips'] = array_values($in['clips']);
		$in['clips'][1]['durationMs'] = 5000;
		$out = $this->clean($in);
		self::assertCount(2, $out['clips']);
		self::assertSame(3000, $out['clips'][1]['startMs']);
		self::assertSame(5000, $out['clips'][1]['durationMs']);
	}

	public function testDurationIsClamped(): void {
		$in = $this->current();
		$in['clips'][0]['durationMs'] = 5;
		$in['clips'][1]['durationMs'] = 9999999;
		$out = $this->clean($in);
		self::assertSame(StoryboardSanitizer::MIN_CLIP_MS, $out['clips'][0]['durationMs']);
		self::assertSame(StoryboardSanitizer::MAX_CLIP_MS, $out['clips'][1]['durationMs']);
	}

	public function testUnknownFileIdIsRejected(): void {
		$in = $this->current();
		$in['clips'][] = $this->clip('x', 999, 9000);
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown file');
		$this->clean($in);
	}

	public function testClientPathsAndExtraKeysAreDropped(): void {
		$in = $this->current();
		$in['clips'][0]['path'] = '/etc/passwd';
		$in['clips'][0]['src'] = 'file:///etc/passwd';
		$in['canvas'] = ['w' => 99999, 'h' => 1, 'fps' => 1];
		$in['style'] = 'energy';
		$out = $this->clean($in);
		self::assertArrayNotHasKey('path', $out['clips'][0]);
		self::assertArrayNotHasKey('src', $out['clips'][0]);
		self::assertSame(1920, $out['canvas']['w']);
		self::assertSame('cinema', $out['style']);
		self::assertStringNotContainsString('passwd', json_encode($out));
	}

	public function testEmptyAndOversizedClipListsAreRejected(): void {
		$in = $this->current();
		$in['clips'] = [];
		try {
			$this->clean($in);
			self::fail('empty clips accepted');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString('at least one clip', $e->getMessage());
		}
		$in['clips'] = array_fill(0, StoryboardSanitizer::MAX_CLIPS + 1, $this->clip('a', 11, 0));
		$this->expectException(InvalidArgumentException::class);
		$this->clean($in);
	}

	public function testDuplicateAndBadIdsAreRepaired(): void {
		$in = $this->current();
		$in['clips'][1]['id'] = 'c0';
		$in['clips'][2]['id'] = '../../x';
		$out = $this->clean($in);
		self::assertCount(3, array_unique(array_column($out['clips'], 'id')));
	}

	public function testUnknownMusicIsRejectedButStoredTrackSurvives(): void {
		$in = $this->current();
		$in['music'] = ['trackId' => 'nope', 'startMs' => 0, 'gainDb' => -3];
		try {
			$this->clean($in);
			self::fail('unknown track accepted');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString('music', strtolower($e->getMessage()));
		}
		// the stored track stays valid even if the library lookup no longer knows it
		$in['music'] = ['trackId' => 'golden-hour', 'startMs' => 0, 'gainDb' => -3];
		$out = $this->clean($in, null, static fn (string $id): bool => false);
		self::assertSame('golden-hour', $out['music']['trackId']);
	}

	public function testMusicCanBeSwappedMutedAndGainClamped(): void {
		$in = $this->current();
		$in['music'] = ['trackId' => 'horizon', 'startMs' => 0, 'gainDb' => 12];
		self::assertSame(0.0, $this->clean($in)['music']['gainDb']);
		$in['music'] = null;
		self::assertNull($this->clean($in)['music']);
	}

	public function testOverlayTextIsTrimmedAndLimited(): void {
		$in = $this->current();
		$in['overlays'] = [
			['type' => 'title', 'text' => str_repeat('ä', 500), 'startMs' => 0, 'durationMs' => 2800, 'anim' => 'letterRise'],
			['type' => 'chapter', 'text' => '', 'startMs' => 10, 'durationMs' => 100],
		];
		$out = $this->clean($in);
		self::assertCount(1, $out['overlays']);
		self::assertSame(StoryboardSanitizer::MAX_TEXT, mb_strlen($out['overlays'][0]['text']));
	}

	public function testUnsupportedOverlayTypeIsRejected(): void {
		$in = $this->current();
		$in['overlays'] = [['type' => 'sticker', 'text' => 'x', 'startMs' => 0, 'durationMs' => 1000]];
		$this->expectException(InvalidArgumentException::class);
		$this->clean($in);
	}

	public function testResultAlwaysPassesTheValidator(): void {
		$in = $this->current();
		$in['clips'] = array_reverse($in['clips']);
		$out = $this->clean($in);
		self::assertSame([], (new StoryboardValidator())->validate($out));
	}
}
