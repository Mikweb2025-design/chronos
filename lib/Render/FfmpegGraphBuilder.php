<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Render;

/**
 * Pure ffmpeg filter builders.
 *
 * They are pure string functions so tests can assert that browser preview and
 * server render use the same numbers without starting ffmpeg.
 */
class FfmpegGraphBuilder {
	public const FPS = 30;

	/** Loudness target (EBU R128 / streaming: -16 LUFS, true peak -1.5 dBTP). */
	public const LOUDNESS_TARGET = -16.0;
	public const TRUE_PEAK = -1.5;

	/** Resampling used everywhere a picture is scaled: sharp and bit exact. */
	public const SCALE_FLAGS = 'lanczos+accurate_rnd+full_chroma_int';

	/** Every frame is Rec.709, limited (tv) range: stated, never guessed by the player. */
	public const COLOR_TAGS = 'setparams=colorspace=bt709:color_primaries=bt709:color_trc=bt709:range=tv';

	/** Encoder flags that write the same tags into the stream (VUI). */
	public const ENCODER_COLOR_ARGS = ['-colorspace', 'bt709', '-color_primaries', 'bt709', '-color_trc', 'bt709', '-color_range', 'tv'];

	/**
	 * Filter chain for one photo.
	 *
	 * The photo is scaled once, with lanczos, to a supersampled "cover" size
	 * and held for the whole clip with the loop filter. The Ken Burns move is
	 * then a `perspective` crop whose four corners are float expressions of
	 * the frame number: the sampling is sub-pixel (cubic interpolation), so
	 * slow pans and zooms glide instead of stepping. zoompan rounds its crop
	 * window to whole pixels, which is what makes slow moves shimmer. The move
	 * itself is eased (smoothstep), starts and lands softly. A last lanczos
	 * pass brings the picture down to the canvas, then the colour grade.
	 *
	 * @param array<string, mixed> $motion from/to {x, y, scale}
	 * @param float $supersample size of the intermediate picture relative to the canvas (0 = automatic)
	 */
	public function imageClipFilter(array $motion, int $canvasW, int $canvasH, int $frames, float $durationSeconds, string $style, float $sourceAspect = 0.0, int $fps = self::FPS, float $supersample = 0.0): string {
		$from = is_array($motion['from'] ?? null) ? $motion['from'] : ['scale' => 1.0];
		$to = is_array($motion['to'] ?? null) ? $motion['to'] : ['scale' => 1.1];

		$z0 = max(1.0, (float)($from['scale'] ?? 1.0));
		$z1 = max(1.0, (float)($to['scale'] ?? 1.1));
		$cx = $this->clamp01((float)($from['x'] ?? 0.5));
		$cy = $this->clamp01((float)($from['y'] ?? 0.5));
		$tx = $this->clamp01((float)($to['x'] ?? $cx));
		$ty = $this->clamp01((float)($to['y'] ?? $cy));

		$flags = self::SCALE_FLAGS;
		$yuv = 'out_color_matrix=bt709:out_range=tv';
		$fit = $this->usesBlurFit($canvasW, $canvasH, $sourceAspect);
		if ($fit) {
			// gentler move: the whole photo should stay readable
			$z1 = 1.0 + ($z1 - 1.0) * 0.5;
			$tx = 0.5 + ($tx - 0.5) * 0.3;
			$ty = 0.5 + ($ty - 0.5) * 0.3;
			$cx = 0.5;
			$cy = 0.5;
		}

		$moving = abs($z1 - $z0) > 0.0005 || abs($tx - $cx) > 0.0005 || abs($ty - $cy) > 0.0005;
		if ($supersample <= 0.0) {
			$supersample = min(2.0, max(1.25, max($z0, $z1)));
		}
		// a still picture needs no supersampling at all
		$factor = $moving ? $supersample : 1.0;
		$pw = $this->even($canvasW * $factor);
		$ph = $this->even($canvasH * $factor);

		if ($fit) {
			// photo whose shape differs a lot from the canvas: show it whole
			// over a blurred, darkened copy of itself instead of cropping
			// heads and feet away
			$filters = [
				$this->blurFitGraph($pw, $ph, (int)round($canvasW / 4), (int)round($canvasH / 4)),
				'format=yuv420p',
			];
		} else {
			$filters = [
				sprintf('scale=%d:%d:force_original_aspect_ratio=increase:flags=%s:%s', $pw, $ph, $flags, $yuv),
				sprintf('crop=%d:%d', $pw, $ph),
				'format=yuv420p',
				self::COLOR_TAGS,
			];
		}
		$filters[] = sprintf('loop=loop=%d:size=1', max(1, $frames - 1));

		if ($moving) {
			$den = max(1, $frames - 1);
			// eased progress 0..1 (smoothstep of on/den); no commas: the
			// expressions are safe inside any filtergraph quoting level
			$e = sprintf('(((on/%1$d)*(on/%1$d))*(3-2*(on/%1$d)))', $den);
			$zoom = sprintf('(%s+(%s)*%s)', $this->num($z0), $this->num($z1 - $z0), $e);
			// crop window at this zoom, kept one pixel inside the picture
			$ww = sprintf('((%d)/%s)', $pw - 2, $zoom);
			$wh = sprintf('((%d)/%s)', $ph - 2, $zoom);
			$px = sprintf('(%s+(%s)*%s)', $this->num($cx), $this->num($tx - $cx), $e);
			$py = sprintf('(%s+(%s)*%s)', $this->num($cy), $this->num($ty - $cy), $e);
			$xo = sprintf('(1+((%d)-%s)*%s)', $pw - 2, $ww, $px);
			$yo = sprintf('(1+((%d)-%s)*%s)', $ph - 2, $wh, $py);
			$filters[] = sprintf(
				"perspective=x0='%1\$s':y0='%2\$s':x1='%1\$s+%3\$s':y1='%2\$s':x2='%1\$s':y2='%2\$s+%4\$s':x3='%1\$s+%3\$s':y3='%2\$s+%4\$s':interpolation=cubic:eval=frame:sense=source",
				$xo, $yo, $ww, $wh
			);
			$filters[] = sprintf('scale=%d:%d:flags=%s', $canvasW, $canvasH, $flags);
			// light luma sharpening: the resampling steps soften fine detail a little
			$filters[] = 'unsharp=5:5:0.3:5:5:0';
		}

		$filters = array_merge($filters, $this->gradeFilters($style));
		$filters[] = 'format=yuv420p';
		$filters[] = self::COLOR_TAGS;
		$filters[] = 'setsar=1';

		return implode(',', $filters);
	}

	/**
	 * True when a source of this shape is shown whole over a blurred copy of
	 * itself instead of being cropped to fill the canvas.
	 *
	 * Landscape canvases keep the long-standing rule (tall photos only).
	 * Portrait and square canvases (9:16, 1:1) also do it for wide photos,
	 * otherwise a landscape picture would lose most of its width.
	 */
	public function usesBlurFit(int $canvasW, int $canvasH, float $sourceAspect): bool {
		$canvasAspect = $canvasW / max(1, $canvasH);
		if ($sourceAspect <= 0) {
			return $canvasAspect < 1.2;
		}
		if ($sourceAspect < $canvasAspect * 0.8) {
			return true;
		}
		return $canvasAspect < 1.2 && $sourceAspect > $canvasAspect * 1.25;
	}

	/**
	 * Graph (one input, one output) that fits the picture inside $w x $h over
	 * a blurred, darkened copy of itself.
	 */
	private function blurFitGraph(int $w, int $h, int $blurW, int $blurH): string {
		$yuv = 'out_color_matrix=bt709:out_range=tv';
		return sprintf(
			'split[bgsrc][fgsrc];[bgsrc]scale=%1$d:%2$d:force_original_aspect_ratio=increase:flags=bicubic:%6$s,format=yuv420p,crop=%1$d:%2$d,boxblur=18:2,eq=brightness=-0.12:saturation=0.85,scale=%3$d:%4$d:flags=bicubic[bg];[fgsrc]scale=%3$d:%4$d:force_original_aspect_ratio=decrease:force_divisible_by=2:flags=%5$s:%6$s[fg];[bg][fg]overlay=(W-w)/2:(H-h)/2,setsar=1,%7$s',
			max(2, $blurW),
			max(2, $blurH),
			$w,
			$h,
			self::SCALE_FLAGS,
			$yuv,
			self::COLOR_TAGS
		);
	}

	/**
	 * Filter chain for a source video clip: cover the canvas (or, on a
	 * portrait/square canvas, fit it over a blurred backdrop), constant fps.
	 */
	public function videoClipFilter(int $canvasW, int $canvasH, string $style, int $fps = self::FPS): string {
		$yuv = 'out_color_matrix=bt709:out_range=tv';
		if ($canvasW / max(1, $canvasH) < 1.2) {
			$filters = [$this->blurFitGraph($canvasW, $canvasH, (int)round($canvasW / 4), (int)round($canvasH / 4))];
		} else {
			$filters = [
				sprintf('scale=%d:%d:force_original_aspect_ratio=increase:flags=%s:%s', $canvasW, $canvasH, self::SCALE_FLAGS, $yuv),
				sprintf('crop=%d:%d', $canvasW, $canvasH),
			];
		}
		$filters[] = 'fps=' . $fps;
		$filters[] = 'format=yuv420p';
		$filters[] = self::COLOR_TAGS;
		$filters = array_merge($filters, $this->gradeFilters($style));
		$filters[] = 'format=yuv420p';
		$filters[] = self::COLOR_TAGS;
		$filters[] = 'setsar=1';
		return implode(',', $filters);
	}

	/**
	 * Filter chain for one aligned timelapse frame.
	 *
	 * @param array<string, mixed> $transform cropX/cropY/cropW/cropH in source px
	 */
	public function timelapseFrameFilter(array $transform, int $outW, int $outH, int $srcW, int $srcH): string {
		$padW = max(1, (int)round($srcW * 1.5));
		$padH = max(1, (int)round($srcH * 1.5));
		$padX = max(0, (int)round($srcW * 0.25));
		$padY = max(0, (int)round($srcH * 0.25));

		$cropW = max(2, (int)round((float)($transform['cropW'] ?? $srcW)));
		$cropH = max(2, (int)round((float)($transform['cropH'] ?? $srcH)));
		$cropX = (int)round((float)($transform['cropX'] ?? 0)) + $padX;
		$cropY = (int)round((float)($transform['cropY'] ?? 0)) + $padY;

		$cropX = max(0, min($padW - $cropW, $cropX));
		$cropY = max(0, min($padH - $cropH, $cropY));
		$cropW = min($cropW, $padW);
		$cropH = min($cropH, $padH);

		return implode(',', [
			sprintf('pad=%d:%d:%d:%d:color=black', $padW, $padH, $padX, $padY),
			sprintf('crop=%d:%d:%d:%d', $cropW, $cropH, $cropX, $cropY),
			sprintf('scale=%d:%d:flags=%s:out_color_matrix=bt709:out_range=tv', $outW, $outH, self::SCALE_FLAGS),
			'format=yuv420p',
			self::COLOR_TAGS,
			'setsar=1',
		]);
	}

	/**
	 * Colour grade per style, applied to every clip before the dissolves.
	 *
	 * cinema    teal shadows / warm highlights, soft film contrast, lifted blacks
	 * nostalgia warm, faded, lower saturation, like an old print
	 * energy    punchy contrast and colour
	 *
	 * colorbalance and curves only exist for RGB, so those parts run between
	 * two explicit Rec.709 conversions (10 bit in between, no banding); the
	 * auto-inserted converters would guess the matrix and range.
	 *
	 * @return string[]
	 */
	public function gradeFilters(string $style): array {
		// gentle on purpose: the photo must still look like the photo, and
		// the blacks stay open (no crushed shadows)
		return match ($style) {
			'nostalgia' => array_merge(
				$this->rgbSection([
					'colorbalance=rs=0.03:bs=-0.03:rm=0.025:bm=-0.025:rh=0.02:bh=-0.03',
					"curves=all='0/0.03 0.5/0.51 1/0.97'",
				]),
				['eq=saturation=0.9']
			),
			'energy' => [
				'eq=contrast=1.04:saturation=1.12',
			],
			default => array_merge(
				$this->rgbSection([
					'colorbalance=rs=-0.025:bs=0.03:rh=0.03:bh=-0.03',
					"curves=all='0/0.012 0.25/0.245 0.75/0.77 1/0.992'",
				]),
				['eq=saturation=1.05']
			),
		};
	}

	/**
	 * yuv420p (Rec.709, tv range) -> 10 bit planar RGB. For filters that
	 * only work in RGB.
	 */
	public function toRgb(): string {
		return sprintf('scale=in_color_matrix=bt709:in_range=tv:flags=%s,format=gbrp10le', self::SCALE_FLAGS);
	}

	/**
	 * Planar RGB -> yuv420p, Rec.709, tv range, tagged.
	 */
	public function fromRgb(): string {
		return sprintf('scale=out_color_matrix=bt709:out_range=tv:flags=%s,format=yuv420p,%s', self::SCALE_FLAGS, self::COLOR_TAGS);
	}

	/**
	 * @param string[] $filters RGB-only filters
	 * @return string[]
	 */
	private function rgbSection(array $filters): array {
		return array_merge([$this->toRgb()], $filters, [$this->fromRgb()]);
	}

	/**
	 * Opening curtain: two black bars meet in the middle at t=0 and slide
	 * open to the letterbox in 1.8 s (ease-out). Graph segments from
	 * [$in] to [$out]; empty when the style has no letterbox.
	 *
	 * @return list<string>
	 */
	public function curtainGraph(string $in, string $out, string $style, int $w, int $h, int $fps = self::FPS): array {
		$bar = $this->letterboxHeight($style, $w, $h);
		if ($bar <= 0) {
			return [];
		}
		$half = (int)ceil($h / 2);
		$ease = 'pow(1-min(t/1.8\\,1)\\,3)';
		$travel = $half - $bar;
		return [
			sprintf('color=c=black:s=%dx%d:r=%d:d=2[curtainTop]', $w, $half, $fps),
			sprintf('color=c=black:s=%dx%d:r=%d:d=2[curtainBottom]', $w, $half, $fps),
			sprintf('[%s][curtainTop]overlay=x=0:y=%d+%d*%s:eval=frame:eof_action=pass[curtainHalf]', $in, $bar - $half, $travel, $ease),
			sprintf('[curtainHalf][curtainBottom]overlay=x=0:y=%d-%d*%s:eval=frame:eof_action=pass[%s]', $h - $bar, $travel, $ease, $out),
		];
	}

	/**
	 * Bloom / halation: the bright parts of the picture glow softly, like
	 * light on film. Works in RGB so the screen blend keeps the colours.
	 * Graph segments from [$in] to [$out].
	 *
	 * @return list<string>
	 */
	public function glowGraph(string $in, string $out, string $style, int $w, int $h): array {
		[$opacity, $tint, $sigma] = match ($style) {
			'nostalgia' => [0.34, 'colorchannelmixer=rr=1:gg=0.72:bb=0.48', 14],
			'energy' => [0.22, 'colorchannelmixer=rr=1:gg=0.92:bb=1', 8],
			default => [0.26, 'colorchannelmixer=rr=1:gg=0.86:bb=0.72', 11],
		};
		$sw = max(2, intdiv($w, 4) & ~1);
		$sh = max(2, intdiv($h, 4) & ~1);
		// the halo keeps its look at any resolution: sigma is tuned for 1080 lines
		$sigma = max(2, (int)round($sigma * min($w, $h * 16 / 9) / 1920));
		return [
			sprintf('[%s]%s,split=2[glowBase][glowSrc]', $in, $this->toRgb()),
			sprintf("[glowSrc]scale=%d:%d,curves=all='0/0 0.58/0 1/1',gblur=sigma=%d,%s,scale=%d:%d[glowHalo]", $sw, $sh, $sigma, $tint, $w, $h),
			sprintf('[glowBase][glowHalo]blend=all_mode=screen:all_opacity=%s,%s[%s]', $this->num($opacity), $this->fromRgb(), $out),
		];
	}

	/**
	 * Colours of the light-leak band per style: [r, g-top, g-bottom, b-top, b-bottom, max alpha].
	 *
	 * @return array{0: int, 1: int, 2: int, 3: int, 4: int, 5: float}
	 */
	public function leakPalette(string $style): array {
		return match ($style) {
			'nostalgia' => [255, 120, 175, 50, 90, 0.48],
			'energy' => [255, 120, 210, 200, 255, 0.36],
			default => [255, 150, 210, 70, 120, 0.4],
		};
	}

	/**
	 * Seconds where a light leak sweeps across the frame: the opening title
	 * and every second real transition (never on hard cuts).
	 *
	 * @param array<int, array{type: string, duration: float}> $transitions keyed by clip index
	 * @param array<int, float> $slots
	 * @return list<float>
	 */
	public function leakMoments(array $transitions, array $slots, string $style): array {
		$moments = $style === 'energy' ? [] : [1.6];
		$offset = 0.0;
		$n = 0;
		foreach ($slots as $i => $slot) {
			if ($i === 0) {
				$offset += $slot;
				continue;
			}
			$t = $transitions[$i] ?? null;
			if ($t !== null && $t['duration'] >= 0.3) {
				if ($n % 2 === 0 || $t['type'] === 'fadewhite') {
					$moments[] = round($offset + $t['duration'] / 2, 3);
				}
				$n++;
			}
			$offset += $slot;
		}
		return array_slice($moments, 0, 40);
	}

	/**
	 * overlay x expression: the leak band (width $leakW) crosses the frame
	 * in $sweep seconds centred on each moment, and waits off-screen.
	 *
	 * @param list<float> $moments
	 */
	public function leakSweepX(array $moments, int $leakW, int $w, float $sweep = 1.8): string {
		$expr = (string)$w;
		foreach (array_reverse($moments) as $centre) {
			$start = max(0.0, $centre - $sweep / 2);
			$expr = sprintf(
				'if(between(t\,%1$s\,%2$s)\,-%3$d+(t-%1$s)/%4$s*%5$d\,%6$s)',
				$this->num($start),
				$this->num($start + $sweep),
				$leakW,
				$this->num($sweep),
				$w + $leakW,
				$expr
			);
		}
		return $expr;
	}

	/**
	 * Graph segments that sweep the leak image (input [$leak]) over [$in].
	 *
	 * @param list<float> $moments
	 * @return list<string>
	 */
	public function leakGraph(string $in, string $leak, string $out, array $moments, string $style, int $leakW, int $w): array {
		if ($moments === []) {
			return [sprintf('[%s]null[%s]', $in, $out)];
		}
		$alpha = $this->leakPalette($style)[5];
		return [
			sprintf('[%s]format=rgba,colorchannelmixer=aa=%s[leakBand]', $leak, $this->num($alpha)),
			sprintf('[%s][leakBand]overlay=x=%s:y=0:eval=frame:shortest=1[%s]', $in, $this->leakSweepX($moments, $leakW, $w), $out),
		];
	}

	/**
	 * Finish after the dissolves: vignette, moving film grain, cinema
	 * letterbox, fade up from black and down to black.
	 *
	 * @return string[]
	 */
	public function finishFilters(string $style, int $w, int $h, float $totalSec, bool $grain = false): array {
		$filters = match ($style) {
			'nostalgia' => ['vignette=angle=PI/4.5', 'noise=alls=' . ($grain ? 5 : 3) . ':allf=t+u'],
			'energy' => ['vignette=angle=PI/7'],
			default => ['vignette=angle=PI/5.5'],
		};
		if ($grain && $style !== 'nostalgia') {
			// subtle, moving 35 mm style grain (off unless asked for)
			$filters[] = 'noise=alls=4:allf=t+u';
		}
		$bar = $this->letterboxHeight($style, $w, $h);
		if ($bar > 0) {
			$filters[] = sprintf('drawbox=x=0:y=0:w=iw:h=%d:color=black:t=fill', $bar);
			$filters[] = sprintf('drawbox=x=0:y=ih-%d:w=iw:h=%d:color=black:t=fill', $bar, $bar);
		}
		$in = $style === 'energy' ? 0.4 : 1.2;
		$out = min(2.5, max(1.0, $totalSec * 0.06));
		$filters[] = sprintf('fade=t=in:st=0:d=%s', $this->num($in));
		$filters[] = sprintf('fade=t=out:st=%s:d=%s', $this->num(max(0, $totalSec - $out)), $this->num($out));
		return $filters;
	}

	/**
	 * Height of each black bar for a 2.39:1 frame (0 for the energy style and
	 * for portrait/square canvases, where bars would leave a thin strip).
	 */
	public function letterboxHeight(string $style, int $w, int $h): int {
		if ($style === 'energy' || $w < $h * 1.5) {
			return 0;
		}
		$inner = (int)round($w / 2.39);
		return max(0, (int)floor(($h - $inner) / 2));
	}

	/**
	 * xfade transition for a storyboard transitionIn, never longer than
	 * 40 % of the clip it leaves.
	 *
	 * @param array<string, mixed> $transitionIn
	 * @return array{type: string, duration: float}
	 */
	public function transition(array $transitionIn, string $style, float $previousSlot, int $index = 0): array {
		$type = (string)($transitionIn['type'] ?? 'crossfade');
		$ms = (int)($transitionIn['durationMs'] ?? 0);
		$pushes = ['smoothleft', 'smoothup', 'smoothright', 'smoothdown'];
		[$xfade, $default] = match ($type) {
			'cut' => ['fade', 0.12],
			'dipToBlack' => ['fadeblack', 1.2],
			'lightLeak', 'flash' => ['fadewhite', 0.45],
			'push' => [$pushes[$index % 4], $style === 'energy' ? 0.45 : 0.9],
			'zoom' => ['zoomin', $style === 'energy' ? 0.5 : 0.9],
			'iris' => [$index % 2 === 0 ? 'circleopen' : 'radial', 0.8],
			'zoomPunch' => ['zoomin', 0.3],
			default => ['fade', $style === 'nostalgia' ? 1.4 : 1.0],
		};
		$seconds = $type === 'cut' ? $default : max($default, $ms / 1000);
		$seconds = min($seconds, max(0.08, $previousSlot * 0.4));
		return ['type' => $xfade, 'duration' => round($seconds, 3)];
	}

	/**
	 * drawtext alpha expression: fade in, hold, fade out.
	 */
	public function fadeAlpha(float $start, float $duration, float $fade): string {
		$end = $start + $duration;
		return sprintf(
			'if(lt(t,%1$s),0,if(lt(t,%2$s),(t-%1$s)/%3$s,if(lt(t,%4$s),1,if(lt(t,%5$s),(%5$s-t)/%3$s,0))))',
			$this->num($start),
			$this->num($start + $fade),
			$this->num($fade),
			$this->num($end - $fade),
			$this->num($end)
		);
	}

	/**
	 * drawtext fontsize expression: the title slowly grows by 9 % while it
	 * is on screen, like a camera pushing in.
	 */
	public function pushInSize(int $base, float $start, float $duration): string {
		return sprintf('%d*(1+0.09*min(max(t-%s,0)/%s,1))', $base, $this->num($start), $this->num(max(0.1, $duration)));
	}

	/**
	 * Reference height for text and other size-relative decoration: the
	 * canvas height on 16:9, but never more than a 16:9 frame of the same
	 * width, so a 9:16 film does not get 230 px titles.
	 */
	public function referenceHeight(int $w, int $h): int {
		return max(2, min($h, (int)round($w * 9 / 16)));
	}

	/**
	 * Music + the video clips' own sound as one stereo 48 kHz bed.
	 *
	 * Music: gain, fade in 1.2 s, fade out, looped input trimmed to the film.
	 * Clip sound: placed at its position on the timeline with short fades. While
	 * a clip is talking or playing, the music ducks (sidechain compression)
	 * and comes back afterwards. Loudness and the peak limiter come later, in
	 * a measured two-pass step.
	 *
	 * @param int|null $musicIndex ffmpeg input index of the music (null: none)
	 * @param list<array{index: int, offset: float, duration: float}> $clipAudio inputs already cut to their slice
	 * @return array{graph: list<string>, label: string}|null null when there is no sound at all
	 */
	public function audioMixGraph(?int $musicIndex, array $clipAudio, float $totalSec, float $musicGainDb = 0.0): ?array {
		$graph = [];
		$total = $this->num($totalSec);
		$layout = 'aformat=sample_fmts=fltp:sample_rates=48000:channel_layouts=stereo';
		$hasMusic = $musicIndex !== null;
		if ($hasMusic) {
			$fadeOut = min(4.0, max(1.5, $totalSec * 0.08));
			$gain = $musicGainDb < -0.01 ? sprintf(',volume=%sdB', $this->num(max(-30.0, $musicGainDb))) : '';
			$graph[] = sprintf(
				'[%d:a]aresample=48000,%s,atrim=0:%s,asetpts=PTS-STARTPTS%s,afade=t=in:st=0:d=1.2,afade=t=out:st=%s:d=%s[music]',
				$musicIndex,
				$layout,
				$total,
				$gain,
				$this->num(max(0, $totalSec - $fadeOut)),
				$this->num($fadeOut)
			);
		}
		$labels = [];
		foreach ($clipAudio as $n => $clip) {
			$label = 'ca' . $n;
			$dur = max(0.2, $clip['duration']);
			$fade = min(0.3, $dur / 3);
			$graph[] = sprintf(
				'[%d:a]aresample=48000,%s,atrim=0:%s,asetpts=PTS-STARTPTS,afade=t=in:st=0:d=%s,afade=t=out:st=%s:d=%s,adelay=%d|%d,apad=whole_dur=%s[%s]',
				$clip['index'],
				$layout,
				$this->num($dur),
				$this->num($fade),
				$this->num(max(0, $dur - $fade)),
				$this->num($fade),
				(int)round($clip['offset'] * 1000),
				(int)round($clip['offset'] * 1000),
				$total,
				$label
			);
			$labels[] = '[' . $label . ']';
		}
		if (!$hasMusic && $labels === []) {
			return null;
		}
		if ($labels === []) {
			$graph[] = sprintf('[music]atrim=0:%s[mix]', $total);
			return ['graph' => $graph, 'label' => 'mix'];
		}
		$graph[] = count($labels) === 1
			? sprintf('%sanull[clips]', $labels[0])
			: sprintf('%samix=inputs=%d:normalize=0:dropout_transition=0[clips]', implode('', $labels), count($labels));
		if (!$hasMusic) {
			$graph[] = sprintf('[clips]atrim=0:%s[mix]', $total);
			return ['graph' => $graph, 'label' => 'mix'];
		}
		$graph[] = '[clips]asplit=2[clipsMix][clipsKey]';
		$graph[] = '[music][clipsKey]sidechaincompress=threshold=0.008:ratio=6:attack=30:release=700:makeup=1[ducked]';
		$graph[] = sprintf('[ducked][clipsMix]amix=inputs=2:normalize=0:duration=first:dropout_transition=0,atrim=0:%s[mix]', $total);
		return ['graph' => $graph, 'label' => 'mix'];
	}

	/**
	 * First loudnorm pass: measures only (JSON on stderr).
	 */
	public function loudnormMeasureFilter(): string {
		return sprintf('loudnorm=I=%s:TP=%s:LRA=11:print_format=json', $this->num(self::LOUDNESS_TARGET), $this->num(self::TRUE_PEAK));
	}

	/**
	 * Second pass: linear gain from the measured values when they are usable
	 * (exact, keeps the dynamics), the dynamic one-pass mode otherwise. The
	 * resample undoes loudnorm's internal 192 kHz, the limiter is a safety
	 * net against clipping after the lossy codec.
	 *
	 * @param array{input_i: float, input_tp: float, input_lra: float, input_thresh: float, target_offset: float}|null $measured
	 */
	public function loudnormApplyFilter(?array $measured): string {
		$base = sprintf('loudnorm=I=%s:TP=%s:LRA=11', $this->num(self::LOUDNESS_TARGET), $this->num(self::TRUE_PEAK));
		if ($measured !== null) {
			$base .= sprintf(
				':measured_I=%s:measured_TP=%s:measured_LRA=%s:measured_thresh=%s:offset=%s:linear=true',
				$this->num($measured['input_i']),
				$this->num($measured['input_tp']),
				$this->num($measured['input_lra']),
				$this->num($measured['input_thresh']),
				$this->num($measured['target_offset'])
			);
		}
		return $base . ',aresample=48000,alimiter=limit=0.95:level=disabled';
	}

	/**
	 * Parse the JSON block loudnorm prints. Null when it is missing, not
	 * finite (digital silence prints -inf) or the material is silent.
	 *
	 * @return array{input_i: float, input_tp: float, input_lra: float, input_thresh: float, target_offset: float}|null
	 */
	public function parseLoudnorm(string $stderr): ?array {
		if (!preg_match('/\{[^{}]*"input_i"[^{}]*\}/s', $stderr, $m)) {
			return null;
		}
		$data = json_decode($m[0], true);
		if (!is_array($data)) {
			return null;
		}
		$out = [];
		foreach (['input_i', 'input_tp', 'input_lra', 'input_thresh', 'target_offset'] as $key) {
			if (!isset($data[$key]) || !is_numeric($data[$key]) || !is_finite((float)$data[$key])) {
				return null;
			}
			$out[$key] = (float)$data[$key];
		}
		if ($out['input_i'] < -60.0) {
			return null;
		}
		return $out;
	}

	private function even(float $value): int {
		return max(2, ((int)round($value)) & ~1);
	}

	private function clamp01(float $value): float {
		return max(0.0, min(1.0, $value));
	}

	public function num(float $value): string {
		return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.') ?: '0';
	}
}
