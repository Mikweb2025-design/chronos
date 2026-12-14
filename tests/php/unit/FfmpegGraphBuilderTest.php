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
		self::assertStringContainsString('saturation=0.9', $nostalgia);
		self::assertStringContainsString('saturation=1.12', $energy);
		self::assertStringContainsString('colorbalance=rs=-0.025', $cinema);
	}

	public function testMotionIsEased(): void {
		$filter = (new FfmpegGraphBuilder())->imageClipFilter(['from' => ['scale' => 1.0], 'to' => ['scale' => 1.2]], 1920, 1080, 90, 3.0, 'cinema');
		self::assertStringContainsString('(3-2*(on/89))', $filter);
	}

	public function testFinishHasLetterboxAndFadesExceptEnergy(): void {
		$builder = new FfmpegGraphBuilder();
		$cinema = implode(',', $builder->finishFilters('cinema', 1920, 1080, 60.0));
		self::assertStringContainsString('drawbox=x=0:y=0:w=iw:h=138', $cinema);
		self::assertStringContainsString('fade=t=in:st=0', $cinema);
		self::assertStringContainsString('fade=t=out:st=57.5:d=2.5', $cinema);
		self::assertStringNotContainsString('drawbox', implode(',', $builder->finishFilters('energy', 1920, 1080, 60.0)));
	}

	public function testTransitionsMapAndAreCappedByClipLength(): void {
		$builder = new FfmpegGraphBuilder();
		self::assertSame(['type' => 'fade', 'duration' => 1.0], $builder->transition(['type' => 'crossfade', 'durationMs' => 1000], 'cinema', 4.0));
		self::assertSame(['type' => 'fadeblack', 'duration' => 1.2], $builder->transition(['type' => 'dipToBlack'], 'cinema', 4.0));
		self::assertSame(['type' => 'fade', 'duration' => 0.8], $builder->transition(['type' => 'crossfade', 'durationMs' => 1000], 'cinema', 2.0));
		self::assertSame('fadewhite', $builder->transition(['type' => 'lightLeak'], 'energy', 3.0)['type']);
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

	public function testPortraitPhotosKeepTheWholeFrameOverABlurredBackdrop(): void {
		$builder = new FfmpegGraphBuilder();
		$motion = ['zoomStart' => 1.0, 'zoomEnd' => 1.12, 'panStart' => [0.5, 0.5], 'panEnd' => [0.6, 0.4]];
		$portrait = $builder->imageClipFilter($motion, 1920, 1080, 60, 2.0, 'cinema', 0.75);
		self::assertStringContainsString('boxblur', $portrait);
		self::assertStringContainsString('overlay=(W-w)/2:0', $portrait);
		$landscape = $builder->imageClipFilter($motion, 1920, 1080, 60, 2.0, 'cinema', 1.5);
		self::assertStringNotContainsString('boxblur', $landscape);
		self::assertStringContainsString('unsharp', $landscape);
	}

	public function testMovementTransitionsMapToXfadeEffects(): void {
		$builder = new FfmpegGraphBuilder();
		self::assertSame('smoothleft', $builder->transition(['type' => 'push'], 'cinema', 4.0, 0)['type']);
		self::assertSame('smoothup', $builder->transition(['type' => 'push'], 'cinema', 4.0, 1)['type']);
		self::assertSame('zoomin', $builder->transition(['type' => 'zoom'], 'cinema', 4.0)['type']);
		self::assertSame('circleopen', $builder->transition(['type' => 'iris'], 'cinema', 4.0, 0)['type']);
		self::assertSame('fadewhite', $builder->transition(['type' => 'flash'], 'energy', 4.0)['type']);
	}

	public function testCurtainOpensFromTheMiddleExceptEnergy(): void {
		$builder = new FfmpegGraphBuilder();
		$graph = $builder->curtainGraph('a', 'b', 'cinema', 1920, 1080);
		self::assertCount(4, $graph);
		self::assertStringContainsString('eval=frame', $graph[2]);
		self::assertStringEndsWith('[b]', $graph[3]);
		self::assertSame([], $builder->curtainGraph('a', 'b', 'energy', 1920, 1080));
	}
}
