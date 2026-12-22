<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\ThenNow;

/**
 * A tiny fingerprint of how a photo is framed: for each of 12 x 12 cells, in
 * which direction the edges run and how strong they are, plus the aspect ratio.
 *
 * Two photos of the same corner of the world, years apart, share neither light
 * nor colours: there is snow, dusk, another camera. The lines stay: a ridge, a
 * shore, a wall. So only the lines are compared, no matter which side of them
 * is the brighter one, and a small shift is forgiven, because nobody stands on
 * exactly the same spot twice.
 *
 * Pure maths apart from fromImage(), which needs GD.
 */
final class FrameSignature {
	public const GRID = 12;
	/** Pixels per cell side while reading the preview. */
	private const CELL = 4;
	/** Two values for the direction, one for the strength. */
	private const CHANNELS = 3;
	/** Cells a frame may be shifted against the other one, both axes together. */
	private const MAX_SHIFT = 2;
	private const SHIFT_COST = 0.01;

	/**
	 * @param string $blob a JPEG, PNG or WebP preview
	 * @return array{aspect: float, shape: list<int>}|null
	 */
	public static function fromImage(string $blob): ?array {
		if ($blob === '' || !function_exists('imagecreatefromstring')) {
			return null;
		}
		$image = @imagecreatefromstring($blob);
		if (!$image instanceof \GdImage) {
			return null;
		}
		$width = imagesx($image);
		$height = imagesy($image);
		$side = self::GRID * self::CELL;
		$small = imagecreatetruecolor($side, $side);
		if ($width < 2 || $height < 2 || !$small instanceof \GdImage) {
			return null;
		}
		imagecopyresampled($small, $image, 0, 0, 0, 0, $side, $side, $width, $height);
		$luma = [];
		for ($y = 0; $y < $side; $y++) {
			for ($x = 0; $x < $side; $x++) {
				$rgb = (int)imagecolorat($small, $x, $y);
				$luma[] = 0.299 * (($rgb >> 16) & 0xFF) + 0.587 * (($rgb >> 8) & 0xFF) + 0.114 * ($rgb & 0xFF);
			}
		}
		return ['aspect' => round($width / $height, 4), 'shape' => self::shape($luma)];
	}

	/**
	 * The lines of a picture given as 48 x 48 brightness values.
	 *
	 * @param list<float|int> $luma
	 * @return list<int> GRID x GRID x CHANNELS values, -127..127
	 */
	public static function shape(array $luma): array {
		$side = self::GRID * self::CELL;
		$cells = array_fill(0, self::GRID * self::GRID * self::CHANNELS, 0.0);
		for ($y = 0; $y < $side; $y++) {
			for ($x = 0; $x < $side; $x++) {
				$i = $y * $side + $x;
				$gx = $luma[$x + 1 < $side ? $i + 1 : $i] - $luma[$x > 0 ? $i - 1 : $i];
				$gy = $luma[$y + 1 < $side ? $i + $side : $i] - $luma[$y > 0 ? $i - $side : $i];
				$strength = sqrt($gx * $gx + $gy * $gy);
				if ($strength < 0.001) {
					continue;
				}
				// doubled angle: a line is the same line from either side; the
				// square root keeps one hard edge from drowning all the others
				$scale = $strength ** 1.5;
				$at = (intdiv($y, self::CELL) * self::GRID + intdiv($x, self::CELL)) * self::CHANNELS;
				$cells[$at] += ($gx * $gx - $gy * $gy) / $scale;
				$cells[$at + 1] += 2 * $gx * $gy / $scale;
				$cells[$at + 2] += sqrt($strength);
			}
		}
		$peak = max(0.001, max($cells), -min($cells));
		return array_map(static fn (float $v): int => (int)round($v / $peak * 127), $cells);
	}

	/** @param list<int> $shape */
	public static function encode(array $shape): string {
		return base64_encode(pack('c*', ...$shape));
	}

	/** @return list<int>|null */
	public static function decode(string $encoded): ?array {
		$raw = base64_decode($encoded, true);
		if ($raw === false || strlen($raw) !== self::GRID * self::GRID * self::CHANNELS) {
			return null;
		}
		return array_values(unpack('c*', $raw) ?: []);
	}

	/**
	 * How alike two frames are: 0 = nothing in common, 1 = the same lines.
	 *
	 * @param list<int> $a
	 * @param list<int> $b
	 */
	public static function similarity(array $a, array $b): float {
		$best = 0.0;
		for ($dy = -self::MAX_SHIFT; $dy <= self::MAX_SHIFT; $dy++) {
			$room = self::MAX_SHIFT - abs($dy);
			for ($dx = -$room; $dx <= $room; $dx++) {
				$best = max($best, self::correlation($a, $b, $dx, $dy) - self::SHIFT_COST * (abs($dx) + abs($dy)));
			}
		}
		return min(1.0, $best);
	}

	/**
	 * Correlation of the overlap when $b is shifted by ($dx, $dy), all three
	 * channels together. A blank picture correlates with nothing: 0.
	 *
	 * @param list<int> $a
	 * @param list<int> $b
	 */
	private static function correlation(array $a, array $b, int $dx, int $dy): float {
		$grid = self::GRID;
		$n = ($grid - abs($dx)) * ($grid - abs($dy));
		$covariance = $varianceA = $varianceB = 0.0;
		for ($c = 0; $c < self::CHANNELS; $c++) {
			$sumA = $sumB = $sumAA = $sumBB = $sumAB = 0;
			for ($y = max(0, $dy), $yEnd = min($grid, $grid + $dy); $y < $yEnd; $y++) {
				$i = ($y * $grid + max(0, $dx)) * self::CHANNELS + $c;
				$j = (($y - $dy) * $grid + max(0, -$dx)) * self::CHANNELS + $c;
				$end = ($y * $grid + min($grid, $grid + $dx)) * self::CHANNELS;
				for (; $i < $end; $i += self::CHANNELS, $j += self::CHANNELS) {
					$va = $a[$i];
					$vb = $b[$j];
					$sumA += $va;
					$sumB += $vb;
					$sumAA += $va * $va;
					$sumBB += $vb * $vb;
					$sumAB += $va * $vb;
				}
			}
			$covariance += $sumAB - $sumA * $sumB / $n;
			$varianceA += $sumAA - $sumA * $sumA / $n;
			$varianceB += $sumBB - $sumB * $sumB / $n;
		}
		if ($varianceA < 1 || $varianceB < 1) {
			return 0.0;
		}
		return $covariance / sqrt($varianceA * $varianceB);
	}
}
