<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Render\FfmpegGraphBuilder;
use PHPUnit\Framework\TestCase;

class FfmpegGraphBuilderTest extends TestCase {
	public function testImageFilterContainsZoomPanWithClipDuration(): void {
		$builder = new FfmpegGraphBuilder();
		$filter = $builder->imageClipFilter([
			'from' => ['x' => 0.5, 'y' => 0.5, 'scale' => 1.0],
			'to' => ['x' => 0.6, 'y' => 0.4, 'scale' => 1.2],
		], 1920, 1080, 96, 3.2, 'cinema');

		self::assertStringContainsString('zoompan=', $filter);
		self::assertStringContainsString('s=1920x1080', $filter);
		self::assertStringContainsString('d=96', $filter);
		self::assertStringContainsString('fps=30', $filter);
		self::assertStringContainsString('format=yuv420p', $filter);
	}

	public function testStylesChangeTheGrade(): void {
		$builder = new FfmpegGraphBuilder();
		$motion = ['from' => ['scale' => 1.0], 'to' => ['scale' => 1.1]];
		$cinema = $builder->imageClipFilter($motion, 1280, 720, 60, 2.0, 'cinema');
		$nostalgia = $builder->imageClipFilter($motion, 1280, 720, 60, 2.0, 'nostalgia');
		$energy = $builder->imageClipFilter($motion, 1280, 720, 60, 2.0, 'energy');

		self::assertNotSame($cinema, $nostalgia);
		self::assertNotSame($cinema, $energy);
		self::assertStringContainsString('saturation=0.86', $nostalgia);
		self::assertStringContainsString('saturation=1.12', $energy);
	}

	public function testVideoFilterCoversCanvas(): void {
		$filter = (new FfmpegGraphBuilder())->videoClipFilter(1920, 1080, 'cinema');
		self::assertStringContainsString('force_original_aspect_ratio=increase', $filter);
		self::assertStringContainsString('crop=1920:1080', $filter);
	}

	public function testTimelapseFilterKeepsCropInsidePaddedCanvas(): void {
		$filter = (new FfmpegGraphBuilder())->timelapseFrameFilter([
			'cropX' => -500,
			'cropY' => 99999,
			'cropW' => 100,
			'cropH' => 100,
		], 1080, 1350, 4000, 3000);

		self::assertStringContainsString('pad=6000:4500:1000:750', $filter);
		self::assertStringContainsString('scale=1080:1350', $filter);
	}
}
