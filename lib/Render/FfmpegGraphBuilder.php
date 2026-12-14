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
	 * Filter chain for one image clip with Ken Burns / punch motion.
	 *
	 * @param array<string, mixed> $motion
	 * @return string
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

		$filters = [
			sprintf('scale=%d:%d:force_original_aspect_ratio=increase', $w2, $h2),
			sprintf('crop=%d:%d', $w2, $h2),
			sprintf(
				"zoompan=z='%s+(%s-%s)*on/%d':x='(iw-iw/zoom)*(%s+(%s-%s)*on/%d)':y='(ih-ih/zoom)*(%s+(%s-%s)*on/%d)':d=%d:s=%dx%d:fps=%d",
				$this->num($z0),
				$this->num($z1),
				$this->num($z0),
				$den,
				$this->num($cx),
				$this->num($tx),
				$this->num($cx),
				$den,
				$this->num($cy),
				$this->num($ty),
				$this->num($cy),
				$den,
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
	 * @return string[]
	 */
	private function gradeFilters(string $style): array {
		return match ($style) {
			'nostalgia' => ['eq=contrast=0.98:saturation=0.86:gamma=1.02', 'vignette=PI/4', 'noise=alls=6:allf=t'],
			'energy' => ['eq=contrast=1.08:saturation=1.12', 'vignette=PI/6'],
			default => ['eq=contrast=1.03:saturation=1.02', 'vignette=PI/5', 'noise=alls=2:allf=t'],
		};
	}

	private function clamp01(float $value): float {
		return max(0.0, min(1.0, $value));
	}

	private function num(float $value): string {
		return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.') ?: '0';
	}
}
