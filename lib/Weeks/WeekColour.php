<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Weeks;

/**
 * The colour of a photo, as one tile of "Life in weeks" shows it. A plain
 * average turns almost every photo into the same brown, so saturated pixels
 * weigh much more than grey ones. A grey photo stays grey.
 *
 * Pure maths apart from fromImage(), which needs GD.
 */
final class WeekColour {
	private const SIDE = 24;

	/** @return string|null 'rrggbb' of a JPEG, PNG or WebP preview */
	public static function fromImage(string $blob): ?string {
		if ($blob === '' || !function_exists('imagecreatefromstring')) {
			return null;
		}
		$image = @imagecreatefromstring($blob);
		$small = imagecreatetruecolor(self::SIDE, self::SIDE);
		if (!$image instanceof \GdImage || !$small instanceof \GdImage) {
			return null;
		}
		imagecopyresampled($small, $image, 0, 0, 0, 0, self::SIDE, self::SIDE, imagesx($image), imagesy($image));
		$pixels = [];
		for ($y = 0; $y < self::SIDE; $y++) {
			for ($x = 0; $x < self::SIDE; $x++) {
				$rgb = (int)imagecolorat($small, $x, $y);
				$pixels[] = [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
			}
		}
		return self::of($pixels);
	}

	/** @param list<array{0: int, 1: int, 2: int}> $pixels */
	public static function of(array $pixels): ?string {
		$sum = [0.0, 0.0, 0.0];
		$total = 0.0;
		foreach ($pixels as $pixel) {
			$max = max($pixel);
			$saturation = $max > 0 ? ($max - min($pixel)) / $max : 0;
			// nearly black pixels have a random hue: they barely count
			$weight = 0.05 + $saturation * $saturation * ($max / 255);
			foreach ([0, 1, 2] as $i) {
				$sum[$i] += $pixel[$i] * $weight;
			}
			$total += $weight;
		}
		if ($total <= 0) {
			return null;
		}
		return sprintf('%02x%02x%02x', (int)round($sum[0] / $total), (int)round($sum[1] / $total), (int)round($sum[2] / $total));
	}
}
