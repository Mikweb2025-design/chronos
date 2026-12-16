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

		// sub-pixel move: a float-expression perspective crop over a held frame
		self::assertStringNotContainsString('zoompan', $filter);
		self::assertStringContainsString('loop=loop=95:size=1', $filter);
		self::assertStringContainsString('perspective=', $filter);
		self::assertStringContainsString('interpolation=cubic:eval=frame', $filter);
		// supersampled intermediate (1.25 x canvas), then lanczos down to the canvas
		self::assertStringContainsString('scale=2400:1350:force_original_aspect_ratio=increase', $filter);
		self::assertStringContainsString('scale=1920:1080:flags=lanczos+accurate_rnd+full_chroma_int', $filter);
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
		self::assertStringContainsString('overlay=(W-w)/2:(H-h)/2', $portrait);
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

	public function testGlowBlendsABlurredHighlightLayerInRgb(): void {
		$graph = (new FfmpegGraphBuilder())->glowGraph('in', 'out', 'cinema', 1920, 1080);
		self::assertCount(3, $graph);
		self::assertStringContainsString('format=gbrp10le,split=2', $graph[0]);
		self::assertStringContainsString('in_color_matrix=bt709:in_range=tv', $graph[0]);
		self::assertStringContainsString('out_color_matrix=bt709:out_range=tv', $graph[2]);
		self::assertStringContainsString('gblur=sigma=11', $graph[1]);
		self::assertStringContainsString('scale=480:270', $graph[1]);
		self::assertStringContainsString('blend=all_mode=screen:all_opacity=0.26', $graph[2]);
		self::assertStringEndsWith('[out]', $graph[2]);
	}

	public function testLeakSweepsAtTheTitleAndEverySecondTransitionButNotOnCuts(): void {
		$builder = new FfmpegGraphBuilder();
		$slots = [4.0, 4.0, 4.0, 4.0, 4.0];
		$transitions = [
			1 => ['type' => 'fade', 'duration' => 1.0],
			2 => ['type' => 'fade', 'duration' => 0.12],
			3 => ['type' => 'fade', 'duration' => 1.0],
			4 => ['type' => 'fadewhite', 'duration' => 0.45],
		];
		// title, transition 1 (4.5), transition 3 skipped (2nd real), flash always
		self::assertSame([1.6, 4.5, 16.225], $builder->leakMoments($transitions, $slots, 'cinema'));
		self::assertSame([4.5, 16.225], $builder->leakMoments($transitions, $slots, 'energy'));
	}

	public function testLeakWaitsOffScreenBetweenSweeps(): void {
		$x = (new FfmpegGraphBuilder())->leakSweepX([2.0], 1000, 1920, 1.8);
		self::assertSame('if(between(t\\,1.1\\,2.9)\\,-1000+(t-1.1)/1.8*2920\\,1920)', $x);
		self::assertSame(['[a]null[b]'], (new FfmpegGraphBuilder())->leakGraph('a', '3:v', 'b', [], 'cinema', 1000, 1920));
	}

	public function testTitleGrowsSlowlyWhileOnScreen(): void {
		self::assertSame('130*(1+0.09*min(max(t-0.6,0)/3.6,1))', (new FfmpegGraphBuilder())->pushInSize(130, 0.6, 3.6));
	}

	public function testKenBurnsMoveUsesTheSameEasingAsBefore(): void {
		$filter = (new FfmpegGraphBuilder())->imageClipFilter(['from' => ['scale' => 1.0], 'to' => ['scale' => 1.2]], 1920, 1080, 91, 3.0, 'cinema');
		// smoothstep of on/(frames-1): softly in, softly out
		self::assertStringContainsString('((on/90)*(on/90))*(3-2*(on/90))', $filter);
		// the crop window stays one pixel inside the picture (no edge smear)
		self::assertStringContainsString('(2398)', $filter);
		self::assertStringContainsString('(1348)', $filter);
	}

	public function testStillPhotoSkipsTheMoveAndTheSupersampling(): void {
		$filter = (new FfmpegGraphBuilder())->imageClipFilter(
			['from' => ['x' => 0.5, 'y' => 0.5, 'scale' => 1.0], 'to' => ['x' => 0.5, 'y' => 0.5, 'scale' => 1.0]],
			1280, 720, 60, 2.0, 'energy'
		);
		self::assertStringNotContainsString('perspective', $filter);
		self::assertStringContainsString('scale=1280:720:force_original_aspect_ratio=increase', $filter);
	}

	public function testSupersampleGrowsWithTheZoomButIsBounded(): void {
		$builder = new FfmpegGraphBuilder();
		$wide = $builder->imageClipFilter(['from' => ['scale' => 1.0], 'to' => ['scale' => 3.0]], 1000, 500, 60, 2.0, 'energy');
		self::assertStringContainsString('scale=2000:1000:', $wide);
		$ultra = $builder->imageClipFilter(['from' => ['scale' => 1.0], 'to' => ['scale' => 1.4]], 3840, 2160, 60, 2.0, 'energy', 0.0, 30, 1.25);
		self::assertStringContainsString('scale=4800:2700:', $ultra);
	}

	public function testClipsAreTaggedRec709LimitedRangeAndConvertedExplicitly(): void {
		$builder = new FfmpegGraphBuilder();
		$filter = $builder->imageClipFilter(['from' => ['scale' => 1.0], 'to' => ['scale' => 1.1]], 1920, 1080, 60, 2.0, 'cinema');
		self::assertStringContainsString('out_color_matrix=bt709:out_range=tv', $filter);
		self::assertStringContainsString('setparams=colorspace=bt709:color_primaries=bt709:color_trc=bt709:range=tv', $filter);
		// colorbalance/curves only run between explicit Rec.709 conversions
		self::assertMatchesRegularExpression('/in_color_matrix=bt709:in_range=tv[^,]*,format=gbrp10le,colorbalance=[^,]*,curves=[^,]*,scale=out_color_matrix=bt709:out_range=tv[^,]*,format=yuv420p/', $filter);
		self::assertStringEndsWith('format=yuv420p,setparams=colorspace=bt709:color_primaries=bt709:color_trc=bt709:range=tv,setsar=1', $filter);
		self::assertSame(['-colorspace', 'bt709', '-color_primaries', 'bt709', '-color_trc', 'bt709', '-color_range', 'tv'], FfmpegGraphBuilder::ENCODER_COLOR_ARGS);
	}

	public function testGradesKeepTheBlacksOpen(): void {
		$builder = new FfmpegGraphBuilder();
		foreach (['cinema', 'nostalgia', 'energy'] as $style) {
			$grade = implode(',', $builder->gradeFilters($style));
			// no curve darkens the shadows and mids by more than 2 % (no crushed blacks)
			if (preg_match("/curves=all='([^']+)'/", $grade, $m)) {
				foreach (explode(' ', $m[1]) as $pair) {
					[$x, $y] = array_map('floatval', explode('/', $pair));
					if ($x <= 0.5) {
						self::assertGreaterThanOrEqual($x - 0.02, $y, $style . ' at ' . $x);
					}
				}
			}
		}
		self::assertStringContainsString('0/0.012', implode(',', $builder->gradeFilters('cinema')));
		// energy needs no RGB round trip at all
		self::assertSame(['eq=contrast=1.04:saturation=1.12'], $builder->gradeFilters('energy'));
	}

	public function testFrameRateReachesEveryTimedPart(): void {
		$builder = new FfmpegGraphBuilder();
		self::assertStringContainsString('fps=60', $builder->videoClipFilter(1920, 1080, 'cinema', 60));
		self::assertStringContainsString('fps=30', $builder->videoClipFilter(1920, 1080, 'cinema'));
		$curtain = $builder->curtainGraph('a', 'b', 'cinema', 1920, 1080, 60);
		self::assertStringContainsString(':r=60:', $curtain[0]);
		self::assertStringContainsString(':r=30:', $builder->curtainGraph('a', 'b', 'cinema', 1920, 1080)[0]);
	}

	public function testBlurFitRules(): void {
		$builder = new FfmpegGraphBuilder();
		// landscape canvas: unchanged, only tall photos are shown whole
		self::assertFalse($builder->usesBlurFit(1920, 1080, 1.5));
		self::assertFalse($builder->usesBlurFit(1920, 1080, 2.4));
		self::assertTrue($builder->usesBlurFit(1920, 1080, 0.75));
		self::assertFalse($builder->usesBlurFit(1920, 1080, 0.0));
		// vertical canvas: wide photos are shown whole as well
		self::assertTrue($builder->usesBlurFit(1080, 1920, 1.5));
		self::assertFalse($builder->usesBlurFit(1080, 1920, 0.56));
		self::assertTrue($builder->usesBlurFit(1080, 1920, 0.0));
		// square
		self::assertTrue($builder->usesBlurFit(1080, 1080, 1.78));
		self::assertFalse($builder->usesBlurFit(1080, 1080, 1.0));
	}

	public function testVerticalAndSquareFilmsGetNoLetterboxAndReadableText(): void {
		$builder = new FfmpegGraphBuilder();
		self::assertSame(138, $builder->letterboxHeight('cinema', 1920, 1080));
		self::assertSame(0, $builder->letterboxHeight('cinema', 1080, 1920));
		self::assertSame(0, $builder->letterboxHeight('nostalgia', 1080, 1080));
		self::assertSame([], $builder->curtainGraph('a', 'b', 'cinema', 1080, 1920));
		self::assertStringNotContainsString('drawbox', implode(',', $builder->finishFilters('cinema', 1080, 1920, 30.0)));
		self::assertSame(1080, $builder->referenceHeight(1920, 1080));
		self::assertSame(608, $builder->referenceHeight(1080, 1920));
	}

	public function testVideoClipFitsOverABlurOnAVerticalCanvas(): void {
		$builder = new FfmpegGraphBuilder();
		$vertical = $builder->videoClipFilter(1080, 1920, 'cinema');
		self::assertStringContainsString('boxblur', $vertical);
		self::assertStringContainsString('force_original_aspect_ratio=decrease', $vertical);
		self::assertStringNotContainsString('boxblur', $builder->videoClipFilter(1920, 1080, 'cinema'));
	}

	public function testGrainIsOffUnlessAsked(): void {
		$builder = new FfmpegGraphBuilder();
		self::assertStringNotContainsString('noise=', implode(',', $builder->finishFilters('cinema', 1920, 1080, 60.0)));
		self::assertStringNotContainsString('noise=', implode(',', $builder->finishFilters('energy', 1920, 1080, 60.0)));
		self::assertStringContainsString('noise=alls=4:allf=t+u', implode(',', $builder->finishFilters('cinema', 1920, 1080, 60.0, true)));
		// the nostalgia look always had grain: unchanged by default, a little more on request
		self::assertStringContainsString('noise=alls=3:allf=t+u', implode(',', $builder->finishFilters('nostalgia', 1920, 1080, 60.0)));
		self::assertStringContainsString('noise=alls=5:allf=t+u', implode(',', $builder->finishFilters('nostalgia', 1920, 1080, 60.0, true)));
	}

	public function testFinishFiltersMatchTheOriginalFixture(): void {
		// stored films without the new options must finish exactly as before
		self::assertSame(
			['vignette=angle=PI/5.5', 'drawbox=x=0:y=0:w=iw:h=138:color=black:t=fill', 'drawbox=x=0:y=ih-138:w=iw:h=138:color=black:t=fill', 'fade=t=in:st=0:d=1.2', 'fade=t=out:st=57.5:d=2.5'],
			(new FfmpegGraphBuilder())->finishFilters('cinema', 1920, 1080, 60.0)
		);
	}

	public function testAudioMixWithMusicOnlyHasFadesAndNoDucking(): void {
		$mix = (new FfmpegGraphBuilder())->audioMixGraph(3, [], 40.0, 0.0);
		self::assertNotNull($mix);
		$text = implode(';', $mix['graph']);
		self::assertStringContainsString('[3:a]aresample=48000', $text);
		self::assertStringContainsString('atrim=0:40', $text);
		self::assertStringContainsString('afade=t=in:st=0:d=1.2', $text);
		self::assertStringContainsString('afade=t=out:st=36.8:d=3.2', $text);
		self::assertStringNotContainsString('sidechaincompress', $text);
		self::assertStringNotContainsString('volume=', $text);
		self::assertSame('mix', $mix['label']);
		self::assertStringEndsWith('[mix]', $text);
	}

	public function testAudioMixDucksTheMusicUnderClipSound(): void {
		$mix = (new FfmpegGraphBuilder())->audioMixGraph(2, [
			['index' => 0, 'offset' => 6.4, 'duration' => 5.9],
			['index' => 1, 'offset' => 20.0, 'duration' => 3.0],
		], 30.0, -8.0);
		self::assertNotNull($mix);
		$text = implode(';', $mix['graph']);
		self::assertStringContainsString('adelay=6400|6400,apad=whole_dur=30[ca0]', $text);
		self::assertStringContainsString('adelay=20000|20000,apad=whole_dur=30[ca1]', $text);
		self::assertStringContainsString('[ca0][ca1]amix=inputs=2:normalize=0', $text);
		self::assertStringContainsString('asplit=2[clipsMix][clipsKey]', $text);
		self::assertStringContainsString('[music][clipsKey]sidechaincompress=', $text);
		self::assertStringContainsString('volume=-8dB', $text);
		// the clip sound itself is never ducked: it goes straight into the final mix
		self::assertStringContainsString('[ducked][clipsMix]amix=inputs=2:normalize=0:duration=first', $text);
	}

	public function testAudioMixWithoutMusicOrClipSoundIsNull(): void {
		self::assertNull((new FfmpegGraphBuilder())->audioMixGraph(null, [], 10.0));
		$clipsOnly = (new FfmpegGraphBuilder())->audioMixGraph(null, [['index' => 0, 'offset' => 0.0, 'duration' => 4.0]], 10.0);
		self::assertNotNull($clipsOnly);
		self::assertStringNotContainsString('sidechaincompress', implode(';', $clipsOnly['graph']));
	}

	public function testLoudnormTargetsMinus16LufsWithAPeakCeiling(): void {
		$builder = new FfmpegGraphBuilder();
		self::assertStringContainsString('loudnorm=I=-16:TP=-1.5:LRA=11:print_format=json', $builder->loudnormMeasureFilter());
		$dynamic = $builder->loudnormApplyFilter(null);
		self::assertStringContainsString('loudnorm=I=-16:TP=-1.5:LRA=11,aresample=48000,alimiter=limit=0.95', $dynamic);
		self::assertStringNotContainsString('linear=true', $dynamic);
		$linear = $builder->loudnormApplyFilter(['input_i' => -23.4, 'input_tp' => -6.1, 'input_lra' => 4.2, 'input_thresh' => -33.7, 'target_offset' => 0.3]);
		self::assertStringContainsString('measured_I=-23.4:measured_TP=-6.1:measured_LRA=4.2:measured_thresh=-33.7:offset=0.3:linear=true', $linear);
		// loudnorm resamples to 192 kHz internally; the film audio is 48 kHz
		self::assertStringContainsString('aresample=48000', $linear);
	}

	public function testLoudnormOutputIsParsedAndSilenceIsRejected(): void {
		$builder = new FfmpegGraphBuilder();
		$log = "size=N/A time=00:00:04.00\n[Parsed_loudnorm_0 @ 0x1]\n{\n\t\"input_i\" : \"-27.61\",\n\t\"input_tp\" : \"-4.47\",\n\t\"input_lra\" : \"18.10\",\n\t\"input_thresh\" : \"-39.20\",\n\t\"output_i\" : \"-16.58\",\n\t\"target_offset\" : \"0.58\"\n}\n";
		self::assertSame(
			['input_i' => -27.61, 'input_tp' => -4.47, 'input_lra' => 18.1, 'input_thresh' => -39.2, 'target_offset' => 0.58],
			$builder->parseLoudnorm($log)
		);
		self::assertNull($builder->parseLoudnorm('{"input_i" : "-inf", "input_tp" : "-inf", "input_lra" : "0.00", "input_thresh" : "-70.00", "target_offset" : "inf"}'));
		self::assertNull($builder->parseLoudnorm('{"input_i" : "-70.0", "input_tp" : "-70", "input_lra" : "0", "input_thresh" : "-70", "target_offset" : "0"}'));
		self::assertNull($builder->parseLoudnorm('ffmpeg crashed'));
	}
}
