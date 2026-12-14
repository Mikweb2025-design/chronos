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

	/**
	 * Filter chain for one photo: cover the canvas at twice the resolution,
	 * then an eased Ken Burns move (smoothstep: starts and lands softly, no
	 * linear "slide show" drift), then the colour grade.
	 *
	 * @param array<string, mixed> $motion from/to {x, y, scale}
	 */
	public function imageClipFilter(array $motion, int $canvasW, int $canvasH, int $frames, float $durationSeconds, string $style, float $sourceAspect = 0.0): string {
		$from = is_array($motion['from'] ?? null) ? $motion['from'] : ['scale' => 1.0];
		$to = is_array($motion['to'] ?? null) ? $motion['to'] : ['scale' => 1.1];

		$z0 = max(1.0, (float)($from['scale'] ?? 1.0));
		$z1 = max(1.0, (float)($to['scale'] ?? 1.1));
		$cx = $this->clamp01((float)($from['x'] ?? 0.5));
		$cy = $this->clamp01((float)($from['y'] ?? 0.5));
		$tx = $this->clamp01((float)($to['x'] ?? $cx));
		$ty = $this->clamp01((float)($to['y'] ?? $cy));

		$w2 = $canvasW * 2;
		$h2 = $canvasH * 2;
		$den = max(1, $frames - 1);
		// eased progress 0..1 (smoothstep of on/den)
		$e = sprintf('(((on/%1$d)*(on/%1$d))*(3-2*(on/%1$d)))', $den);

		$canvasAspect = $canvasW / max(1, $canvasH);
		if ($sourceAspect > 0 && $sourceAspect < $canvasAspect * 0.8) {
			// portrait / square photo: show it whole over a blurred, darkened
			// copy of itself instead of cropping heads and feet away
			$filters = [
				sprintf(
					'split[bgsrc][fgsrc];[bgsrc]scale=%1$d:%2$d:force_original_aspect_ratio=increase,crop=%1$d:%2$d,boxblur=18:2,eq=brightness=-0.12:saturation=0.85,scale=%3$d:%4$d:flags=bicubic[bg];[fgsrc]scale=-2:%4$d:flags=lanczos[fg];[bg][fg]overlay=(W-w)/2:0',
					(int)round($canvasW / 4),
					(int)round($canvasH / 4),
					$w2,
					$h2
				),
				'setsar=1',
			];
			// gentler move: the whole photo should stay readable
			$z1 = 1.0 + ($z1 - 1.0) * 0.5;
			$tx = 0.5 + ($tx - 0.5) * 0.3;
			$ty = 0.5 + ($ty - 0.5) * 0.3;
			$cx = 0.5;
			$cy = 0.5;
		} else {
			$filters = [
				sprintf('scale=%d:%d:force_original_aspect_ratio=increase:flags=lanczos', $w2, $h2),
				sprintf('crop=%d:%d', $w2, $h2),
			];
		}
		$filters[] =
			sprintf(
				"zoompan=z='%s+(%s)*%s':x='(iw-iw/zoom)*(%s+(%s)*%s)':y='(ih-ih/zoom)*(%s+(%s)*%s)':d=%d:s=%dx%d:fps=%d",
				$this->num($z0), $this->num($z1 - $z0), $e,
				$this->num($cx), $this->num($tx - $cx), $e,
				$this->num($cy), $this->num($ty - $cy), $e,
				$frames,
				$canvasW,
				$canvasH,
				self::FPS
			);
		// zoompan scales with bilinear; a light unsharp brings the detail back
		$filters[] = 'unsharp=5:5:0.45:5:5:0';

		$filters = array_merge($filters, $this->gradeFilters($style));
		$filters[] = 'format=yuv420p';
		$filters[] = 'setsar=1';

		return implode(',', $filters);
	}

	/**
	 * Filter chain for a source video clip: cover the canvas, keep aspect.
	 */
	public function videoClipFilter(int $canvasW, int $canvasH, string $style): string {
		$filters = [
			sprintf('scale=%d:%d:force_original_aspect_ratio=increase', $canvasW, $canvasH),
			sprintf('crop=%d:%d', $canvasW, $canvasH),
			'fps=' . self::FPS,
		];
		$filters = array_merge($filters, $this->gradeFilters($style));
		$filters[] = 'format=yuv420p';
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
			sprintf('scale=%d:%d:flags=lanczos', $outW, $outH),
			'format=yuv420p',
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
	 * @return string[]
	 */
	public function gradeFilters(string $style): array {
		// gentle on purpose: the photo must still look like the photo
		return match ($style) {
			'nostalgia' => [
				'colorbalance=rs=0.03:bs=-0.03:rm=0.025:bm=-0.025:rh=0.02:bh=-0.03',
				"curves=all='0/0.03 0.5/0.51 1/0.97'",
				'eq=saturation=0.9',
			],
			'energy' => [
				'eq=contrast=1.04:saturation=1.12',
			],
			default => [
				'colorbalance=rs=-0.025:bs=0.03:rh=0.03:bh=-0.03',
				"curves=all='0/0 0.25/0.235 0.75/0.77 1/1'",
				'eq=saturation=1.05',
			],
		};
	}

	/**
	 * Opening curtain: two black bars meet in the middle at t=0 and slide
	 * open to the letterbox in 1.8 s (ease-out). Graph segments from
	 * [$in] to [$out]; empty when the style has no letterbox.
	 *
	 * @return list<string>
	 */
	public function curtainGraph(string $in, string $out, string $style, int $w, int $h): array {
		$bar = $this->letterboxHeight($style, $w, $h);
		if ($bar <= 0) {
			return [];
		}
		$half = (int)ceil($h / 2);
		$ease = 'pow(1-min(t/1.8\\,1)\\,3)';
		$travel = $half - $bar;
		return [
			sprintf('color=c=black:s=%dx%d:r=%d:d=2[curtainTop]', $w, $half, self::FPS),
			sprintf('color=c=black:s=%dx%d:r=%d:d=2[curtainBottom]', $w, $half, self::FPS),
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
		return [
			sprintf('[%s]format=gbrp,split=2[glowBase][glowSrc]', $in),
			sprintf("[glowSrc]scale=%d:%d,curves=all='0/0 0.58/0 1/1',gblur=sigma=%d,%s,scale=%d:%d[glowHalo]", $sw, $sh, $sigma, $tint, $w, $h),
			sprintf('[glowBase][glowHalo]blend=all_mode=screen:all_opacity=%s,format=yuv420p[%s]', $this->num($opacity), $out),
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
	public function finishFilters(string $style, int $w, int $h, float $totalSec): array {
		$filters = match ($style) {
			'nostalgia' => ['vignette=angle=PI/4.5', 'noise=alls=3:allf=t+u'],
			'energy' => ['vignette=angle=PI/7'],
			default => ['vignette=angle=PI/5.5'],
		};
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
	 * Height of each black bar for a 2.39:1 frame (0 for the energy style).
	 */
	public function letterboxHeight(string $style, int $w, int $h): int {
		if ($style === 'energy') {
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

	private function clamp01(float $value): float {
		return max(0.0, min(1.0, $value));
	}

	public function num(float $value): string {
		return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.') ?: '0';
	}
}
