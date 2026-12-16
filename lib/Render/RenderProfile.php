<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Render;

/**
 * The resolved render settings of one film: output size, frame rate and
 * encoder effort.
 *
 * The user-facing knobs are `quality` (standard | high | ultra), `aspect`
 * (16:9 | 9:16 | 1:1), `fps` (30 | 60) and `grain` (bool). Anything missing
 * or unknown falls back to the behaviour before these options existed: the
 * storyboard canvas, its frame rate, "high" encoder settings, no extra grain.
 * So a stored storyboard without the options renders exactly as it always did.
 */
final class RenderProfile {
	public const QUALITIES = ['standard', 'high', 'ultra'];
	public const ASPECTS = ['16:9', '9:16', '1:1'];
	public const FPS_CHOICES = [30, 60];

	/**
	 * Ultra (4K) is refused for films longer than this many seconds: encoder
	 * time must stay bounded. Measured on a 12 core desktop, a 4K film takes
	 * about 12 times its running time; slower servers need several times that.
	 */
	public const ULTRA_MAX_SECONDS = 90.0;
	/** Ultra only pays off when at least one photo is wide enough to carry the extra pixels. */
	public const ULTRA_MIN_SOURCE_PX = 2560;

	public function __construct(
		public readonly string $quality,
		public readonly string $aspect,
		public readonly int $width,
		public readonly int $height,
		public readonly int $fps,
		public readonly bool $grain,
		public readonly string $clipPreset,
		public readonly int $clipCrf,
		public readonly string $finalPreset,
		public readonly int $finalCrf,
		public readonly string $maxRate,
		public readonly string $bufSize,
		/** @var string reason the requested quality was lowered, '' when nothing was */
		public readonly string $note = '',
	) {
	}

	/**
	 * @param array<string, mixed> $options render options (quality, aspect, fps, grain)
	 * @param array<string, mixed>|null $canvas storyboard canvas {w, h, fps}
	 * @param float $totalSeconds film length, used to bound the ultra preset
	 * @param int $maxSourceWidth widest source photo in px (0 = unknown, ultra allowed)
	 */
	public static function fromOptions(array $options, ?array $canvas, float $totalSeconds = 0.0, int $maxSourceWidth = 0): self {
		$canvasW = max(16, (int)($canvas['w'] ?? 1920));
		$canvasH = max(16, (int)($canvas['h'] ?? 1080));
		$canvasFps = max(1, (int)($canvas['fps'] ?? FfmpegGraphBuilder::FPS));

		$quality = is_string($options['quality'] ?? null) ? $options['quality'] : '';
		if (!in_array($quality, self::QUALITIES, true)) {
			$quality = 'high';
		}
		$aspect = is_string($options['aspect'] ?? null) ? $options['aspect'] : '';
		if (!in_array($aspect, self::ASPECTS, true)) {
			$aspect = '';
		}
		$note = '';

		if ($quality === 'ultra') {
			if ($totalSeconds > self::ULTRA_MAX_SECONDS) {
				$quality = 'high';
				$note = 'ultra limited to films up to ' . (int)self::ULTRA_MAX_SECONDS . ' s, rendering high';
			} elseif ($maxSourceWidth > 0 && $maxSourceWidth < self::ULTRA_MIN_SOURCE_PX) {
				$quality = 'high';
				$note = 'sources too small for ultra, rendering high';
			}
		}

		// target size: the shorter side is fixed by the quality
		$short = match ($quality) {
			'standard' => 720,
			'ultra' => 2160,
			default => 0, // high: the storyboard canvas as it is
		};
		if ($aspect !== '') {
			[$rw, $rh] = match ($aspect) {
				'9:16' => [9, 16],
				'1:1' => [1, 1],
				default => [16, 9],
			};
			$short = $short > 0 ? $short : 1080;
			$width = $rw >= $rh ? (int)round($short * $rw / $rh) : $short;
			$height = $rw >= $rh ? $short : (int)round($short * $rh / $rw);
		} elseif ($short > 0) {
			$scale = $short / min($canvasW, $canvasH);
			$width = (int)round($canvasW * $scale);
			$height = (int)round($canvasH * $scale);
		} else {
			$width = $canvasW;
			$height = $canvasH;
		}
		// even sizes only (yuv420p)
		$width = max(2, $width & ~1);
		$height = max(2, $height & ~1);

		$fps = $canvasFps;
		$fpsOption = $options['fps'] ?? null;
		if (is_numeric($fpsOption) && in_array((int)$fpsOption, self::FPS_CHOICES, true)) {
			$fps = (int)$fpsOption;
			if ($fps > 30 && $quality === 'ultra') {
				// 4K at 60 fps would double an already heavy encode
				$fps = 30;
				$note = $note !== '' ? $note : 'ultra renders at 30 fps';
			}
		}

		$grain = ($options['grain'] ?? false) === true || ($options['grain'] ?? null) === 1 || ($options['grain'] ?? null) === '1';

		[$clipPreset, $clipCrf, $finalPreset, $finalCrf, $maxRate, $bufSize] = match ($quality) {
			'standard' => ['veryfast', 20, 'fast', 21, '8M', '16M'],
			'ultra' => ['veryfast', 15, 'medium', 18, '60M', '120M'],
			// high keeps the settings that shipped before the presets
			default => ['veryfast', 14, 'slow', 17, '20M', '40M'],
		};

		return new self($quality, $aspect, $width, $height, $fps, $grain, $clipPreset, $clipCrf, $finalPreset, $finalCrf, $maxRate, $bufSize, $note);
	}

	/**
	 * Pick the render options out of a project: `params.render` (or flat
	 * params) first, then `storyboard.meta.render`.
	 *
	 * @param array<string, mixed> $params project params
	 * @param array<string, mixed>|null $storyboard
	 * @return array{quality?: string, aspect?: string, fps?: int, grain?: bool}
	 */
	public static function extractOptions(array $params, ?array $storyboard): array {
		$sources = [$params];
		if (is_array($storyboard['meta']['render'] ?? null)) {
			$sources[] = $storyboard['meta']['render'];
		}
		if (is_array($params['render'] ?? null)) {
			$sources[] = $params['render'];
		}

		$out = [];
		foreach ($sources as $source) {
			foreach (['quality', 'aspect', 'fps', 'grain'] as $key) {
				if (array_key_exists($key, $source)) {
					$out[$key] = $source[$key];
				}
			}
		}
		return $out;
	}

	public function isLandscape(): bool {
		return $this->width >= $this->height * 1.2;
	}
}
