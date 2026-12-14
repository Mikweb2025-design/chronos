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
	public function imageClipFilter(array $motion, int $canvasW, int $canvasH, int $frames, float $durationSeconds, string $style): string {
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

		$filters = [
			sprintf('scale=%d:%d:force_original_aspect_ratio=increase:flags=lanczos', $w2, $h2),
			sprintf('crop=%d:%d', $w2, $h2),
			sprintf(
				"zoompan=z='%s+(%s)*%s':x='(iw-iw/zoom)*(%s+(%s)*%s)':y='(ih-ih/zoom)*(%s+(%s)*%s)':d=%d:s=%dx%d:fps=%d",
				$this->num($z0), $this->num($z1 - $z0), $e,
				$this->num($cx), $this->num($tx - $cx), $e,
				$this->num($cy), $this->num($ty - $cy), $e,
				$frames,
				$canvasW,
				$canvasH,
				self::FPS
			),
		];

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
		return match ($style) {
			'nostalgia' => [
				'colorbalance=rs=0.05:gs=0.01:bs=-0.05:rm=0.04:bm=-0.04:rh=0.03:bh=-0.05',
				"curves=all='0/0.07 0.3/0.31 0.7/0.72 1/0.93'",
				'eq=saturation=0.8:gamma=1.03',
			],
			'energy' => [
				"curves=all='0/0 0.25/0.2 0.75/0.82 1/1'",
				'eq=contrast=1.05:saturation=1.22',
				'colorbalance=rh=0.03:bh=-0.02:bs=0.03',
			],
			default => [
				'colorbalance=rs=-0.05:gs=-0.01:bs=0.06:rm=0.02:bm=-0.01:rh=0.06:gh=0.01:bh=-0.06',
				"curves=all='0/0.035 0.25/0.21 0.5/0.5 0.75/0.8 1/0.97'",
				'eq=saturation=1.06',
			],
		};
	}

	/**
	 * Finish after the dissolves: vignette, moving film grain, cinema
	 * letterbox, fade up from black and down to black.
	 *
	 * @return string[]
	 */
	public function finishFilters(string $style, int $w, int $h, float $totalSec): array {
		$filters = match ($style) {
			'nostalgia' => ['vignette=angle=PI/3.6', 'noise=alls=7:allf=t+u'],
			'energy' => ['vignette=angle=PI/6', 'noise=alls=3:allf=t+u'],
			default => ['vignette=angle=PI/4.5', 'noise=alls=4:allf=t+u'],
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
	public function transition(array $transitionIn, string $style, float $previousSlot): array {
		$type = (string)($transitionIn['type'] ?? 'crossfade');
		$ms = (int)($transitionIn['durationMs'] ?? 0);
		[$xfade, $default] = match ($type) {
			'cut' => ['fade', 0.12],
			'dipToBlack' => ['fadeblack', 1.2],
			'lightLeak' => ['fadewhite', 0.4],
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

	private function clamp01(float $value): float {
		return max(0.0, min(1.0, $value));
	}

	public function num(float $value): string {
		return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.') ?: '0';
	}
}
