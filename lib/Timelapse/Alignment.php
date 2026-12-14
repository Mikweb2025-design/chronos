<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Timelapse;

/**
 * Similarity transformation used to align a face across a timelapse.
 *
 * The maths lives here (pure PHP, unit tested) and is mirrored 1:1 in
 * `src/engines/TimelapseScrubber/alignment.ts` so the browser preview and the
 * ffmpeg render agree. The source of truth for the numbers is
 * docs/motion-spec.md.
 */
class Alignment {
	public const TARGET_EYE_LEFT = [0.38, 0.42];
	public const TARGET_EYE_RIGHT = [0.62, 0.42];

	/**
	 * Eye based (precise) alignment. Works in source pixel coordinates.
	 *
	 * @param array{w: int|float, h: int|float} $size source image size
	 * @param array{0: array{0: float, 1: float}, 1: array{0: float, 1: float}} $eyesLeftRight
	 *        left and right eye centres, normalised 0..1
	 * @param int $outW
	 * @param int $outH
	 * @return array{cropX: float, cropY: float, cropW: float, cropH: float, angleDeg: float, scale: float}
	 */
	public static function fromEyes(array $size, array $eyesLeftRight, int $outW = 1080, int $outH = 1350): array {
		[$left, $right] = $eyesLeftRight;
		$w = (float)$size['w'];
		$h = (float)$size['h'];

		$lx = $left[0] * $w;
		$ly = $left[1] * $h;
		$rx = $right[0] * $w;
		$ry = $right[1] * $h;

		$dx = $rx - $lx;
		$dy = $ry - $ly;
		$eyeDist = max(1.0, sqrt($dx * $dx + $dy * $dy));
		$angle = atan2($dy, $dx) * 180 / M_PI;

		$targetDist = (self::TARGET_EYE_RIGHT[0] - self::TARGET_EYE_LEFT[0]) * $outW;
		$scale = $targetDist / $eyeDist;

		$cropW = $outW / $scale;
		$cropH = $outH / $scale;

		$midX = ($lx + $rx) / 2;
		$midY = ($ly + $ry) / 2;

		$cropX = $midX - 0.5 * $cropW;
		$cropY = $midY - 0.42 * $cropH;

		return [
			'cropX' => round($cropX, 2),
			'cropY' => round($cropY, 2),
			'cropW' => round($cropW, 2),
			'cropH' => round($cropH, 2),
			'angleDeg' => round($angle, 3),
			'scale' => round($scale, 6),
		];
	}

	/**
	 * Coarse alignment from a face bounding box (Recognize, no landmarks).
	 *
	 * @param array{w: int|float, h: int|float} $size
	 * @param array{x: float, y: float, w: float, h: float} $face normalised box
	 * @return array{cropX: float, cropY: float, cropW: float, cropH: float, angleDeg: float, scale: float}
	 */
	public static function fromFaceBox(array $size, array $face, int $outW = 1080, int $outH = 1350): array {
		$w = (float)$size['w'];
		$h = (float)$size['h'];

		$faceH = max(0.02, (float)$face['h']) * $h;
		// A face should occupy roughly 52% of the output height.
		$scale = ($outH * 0.52) / $faceH;
		$cropW = $outW / $scale;
		$cropH = $outH / $scale;

		$cx = ((float)$face['x'] + (float)$face['w'] / 2) * $w;
		$cy = ((float)$face['y'] + (float)$face['h'] / 2) * $h;

		return [
			'cropX' => round($cx - 0.5 * $cropW, 2),
			'cropY' => round($cy - 0.45 * $cropH, 2),
			'cropW' => round($cropW, 2),
			'cropH' => round($cropH, 2),
			'angleDeg' => 0.0,
			'scale' => round($scale, 6),
		];
	}

	/**
	 * Clamps a crop rectangle to the image, allowing small negative/overflow
	 * margins that the renderer fills with a blurred copy of the image.
	 *
	 * @return array{cropX: float, cropY: float, cropW: float, cropH: float, angleDeg: float, scale: float}
	 */
	public static function clamp(array $transform, array $size, float $maxMargin = 0.25): array {
		$w = (float)$size['w'];
		$h = (float)$size['h'];
		$mX = $w * $maxMargin;
		$mY = $h * $maxMargin;

		$transform['cropX'] = round(max(-$mX, min($w - $transform['cropW'] + $mX, $transform['cropX'])), 2);
		$transform['cropY'] = round(max(-$mY, min($h - $transform['cropH'] + $mY, $transform['cropY'])), 2);
		return $transform;
	}

	/**
	 * Human readable age at a given date, e.g. "3 Jahre 2 Monate".
	 */
	public static function age(int $birthTs, int $atTs, string $locale = 'de'): string {
		if ($birthTs <= 0 || $atTs <= $birthTs) {
			return '';
		}
		$birth = new \DateTimeImmutable('@' . $birthTs);
		$at = new \DateTimeImmutable('@' . $atTs);
		$diff = $birth->diff($at);

		$years = $diff->y;
		$months = $diff->m;

		$labels = [
			'de' => ['Jahr', 'Jahre', 'Monat', 'Monate'],
			'en' => ['year', 'years', 'month', 'months'],
			'it' => ['anno', 'anni', 'mese', 'mesi'],
		];
		[$y1, $yN, $m1, $mN] = $labels[$locale] ?? $labels['en'];

		$parts = [];
		if ($years > 0) {
			$parts[] = $years . ' ' . ($years === 1 ? $y1 : $yN);
		}
		if ($months > 0 || $years === 0) {
			$parts[] = $months . ' ' . ($months === 1 ? $m1 : $mN);
		}
		return implode(' ', $parts);
	}
}
