<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tapestry;

/**
 * The colours a photo is really made of, and how the photos of a week become
 * one thread.
 *
 * Everything happens in OKLab, where distances match what the eye sees: only
 * colours that look alike are ever averaged, so a red coat in the snow stays
 * red and white instead of turning pink. The same pixels always give the same
 * colours.
 *
 * A palette is a list of ['rrggbb', share], shares in per mille adding up to
 * 1000, largest first. Pure maths apart from fromImage(), which needs GD.
 */
final class Palette {
	public const PHOTO_COLOURS = 5;
	public const THREAD_COLOURS = 5;
	private const SIDE = 32;
	/** Two seeds of one photo are at least this far apart. */
	private const SEED_DISTANCE = 0.11;
	/** Closer than this, two colours are one. */
	private const SAME = 0.055;
	/** Farther than this, two colours are never mixed. */
	private const MIXABLE = 0.10;

	/** @return list<array{0: string, 1: int}>|null of a JPEG, PNG or WebP preview; null when it cannot be read */
	public static function fromImage(string $blob): ?array {
		if ($blob === '' || !function_exists('imagecreatefromstring')) {
			return null;
		}
		$image = @imagecreatefromstring($blob);
		$small = imagecreatetruecolor(self::SIDE, self::SIDE);
		if (!$image instanceof \GdImage || !$small instanceof \GdImage) {
			return null;
		}
		imagealphablending($small, false);
		imagecopyresampled($small, $image, 0, 0, 0, 0, self::SIDE, self::SIDE, imagesx($image), imagesy($image));
		$pixels = [];
		for ($y = 0; $y < self::SIDE; $y++) {
			for ($x = 0; $x < self::SIDE; $x++) {
				$rgb = (int)imagecolorat($small, $x, $y);
				// what is transparent has no colour
				if ((($rgb >> 24) & 0x7F) < 64) {
					$pixels[] = [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
				}
			}
		}
		$palette = self::ofPixels($pixels);
		return $palette === [] ? null : $palette;
	}

	/**
	 * @param list<array{0: int, 1: int, 2: int}> $pixels
	 * @return list<array{0: string, 1: int}>
	 */
	public static function ofPixels(array $pixels): array {
		if ($pixels === []) {
			return [];
		}
		$points = [];
		$bins = [];
		foreach ($pixels as [$r, $g, $b]) {
			$lab = self::lab($r, $g, $b);
			$points[] = $lab;
			$key = (int)floor($lab[0] * 10) . '/' . (int)floor($lab[1] * 20) . '/' . (int)floor($lab[2] * 20);
			$bins[$key] ??= [0, 0.0, 0.0, 0.0];
			$bins[$key][0]++;
			foreach ([0, 1, 2] as $i) {
				$bins[$key][$i + 1] += $lab[$i];
			}
		}

		// seeds: the fullest corners of the colour space, vivid ones first among equals
		$corners = [];
		foreach ($bins as [$count, $l, $a, $b]) {
			$lab = [$l / $count, $a / $count, $b / $count];
			$corners[] = ['lab' => $lab, 'weight' => self::salience($lab, $count)];
		}
		usort($corners, static fn (array $x, array $y): int => [$y['weight'], $y['lab']] <=> [$x['weight'], $x['lab']]);
		$centres = [];
		foreach ($corners as $corner) {
			if (self::nearest($corner['lab'], $centres)[1] >= self::SEED_DISTANCE) {
				$centres[] = $corner['lab'];
				if (count($centres) === self::PHOTO_COLOURS + 1) {
					break;
				}
			}
		}

		$clusters = [];
		for ($round = 0; $round < 6; $round++) {
			$sums = array_fill(0, count($centres), [0, 0.0, 0.0, 0.0]);
			foreach ($points as $lab) {
				$k = self::nearest($lab, $centres)[0];
				$sums[$k][0]++;
				$sums[$k][1] += $lab[0];
				$sums[$k][2] += $lab[1];
				$sums[$k][3] += $lab[2];
			}
			$clusters = [];
			foreach ($sums as [$count, $l, $a, $b]) {
				if ($count > 0) {
					$clusters[] = [[$l / $count, $a / $count, $b / $count], (float)$count];
				}
			}
			$centres = array_column($clusters, 0);
		}

		// a few stray pixels are noise, unless they glow
		$all = count($points);
		$kept = array_values(array_filter(
			$clusters,
			static fn (array $c): bool => $c[1] / $all >= (self::chroma($c[0]) > 0.1 ? 0.015 : 0.04),
		));
		return self::pack(self::reduce($kept, self::PHOTO_COLOURS));
	}

	/**
	 * The thread of a week: every photo counts the same, whatever its size.
	 *
	 * @param list<list<array{0: string, 1: int}>> $palettes
	 * @return list<array{0: string, 1: int}>
	 */
	public static function weave(array $palettes): array {
		$clusters = [];
		foreach ($palettes as $palette) {
			foreach ($palette as [$hex, $share]) {
				$clusters[] = [self::fromHex($hex), (float)$share];
			}
		}
		return self::pack(self::reduce($clusters, self::THREAD_COLOURS));
	}

	/** @return array{0: float, 1: float, 2: float} OKLab of an sRGB colour */
	public static function lab(int $r, int $g, int $b): array {
		[$r, $g, $b] = [self::linear($r), self::linear($g), self::linear($b)];
		$l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
		$m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
		$s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);
		return [
			0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
			1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
			0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
		];
	}

	/** @param array{0: float, 1: float, 2: float} $lab */
	public static function hex(array $lab): string {
		[$lightness, $a, $b] = $lab;
		$l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
		$m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
		$s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
		return sprintf(
			'%02x%02x%02x',
			self::gamma(4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s),
			self::gamma(-1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s),
			self::gamma(-0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s),
		);
	}

	/** @return array{0: float, 1: float, 2: float} */
	private static function fromHex(string $hex): array {
		return self::lab((int)hexdec(substr($hex, 0, 2)), (int)hexdec(substr($hex, 2, 2)), (int)hexdec(substr($hex, 4, 2)));
	}

	/**
	 * Joins colours that look the same. When there are still too many, alike
	 * ones are joined and the least noticeable of the rest gives way: colours
	 * that differ are never stirred into mud.
	 *
	 * @param list<array{0: array{0: float, 1: float, 2: float}, 1: float}> $clusters
	 * @return list<array{0: array{0: float, 1: float, 2: float}, 1: float}>
	 */
	private static function reduce(array $clusters, int $limit): array {
		while (($count = count($clusters)) > 1) {
			$closest = [INF, 0, 0];
			for ($i = 0; $i < $count; $i++) {
				for ($j = $i + 1; $j < $count; $j++) {
					$distance = self::distance($clusters[$i][0], $clusters[$j][0]);
					if ($distance < $closest[0]) {
						$closest = [$distance, $i, $j];
					}
				}
			}
			[$distance, $i, $j] = $closest;
			if ($distance < ($count > $limit ? self::MIXABLE : self::SAME)) {
				[[$one, $w1], [$two, $w2]] = [$clusters[$i], $clusters[$j]];
				$mix = static fn (int $c): float => ($one[$c] * $w1 + $two[$c] * $w2) / ($w1 + $w2);
				$clusters[$i] = [[$mix(0), $mix(1), $mix(2)], $w1 + $w2];
				array_splice($clusters, $j, 1);
			} elseif ($count > $limit) {
				$least = 0;
				foreach ($clusters as $k => [$lab, $weight]) {
					if (self::salience($lab, $weight) < self::salience(...$clusters[$least])) {
						$least = $k;
					}
				}
				array_splice($clusters, $least, 1);
			} else {
				break;
			}
		}
		return $clusters;
	}

	/**
	 * @param list<array{0: array{0: float, 1: float, 2: float}, 1: float}> $clusters
	 * @return list<array{0: string, 1: int}>
	 */
	private static function pack(array $clusters): array {
		$total = array_sum(array_column($clusters, 1));
		if ($total <= 0) {
			return [];
		}
		$out = [];
		foreach ($clusters as [$lab, $weight]) {
			$out[] = [self::hex($lab), (int)round($weight / $total * 1000)];
		}
		usort($out, static fn (array $x, array $y): int => [$y[1], $x[0]] <=> [$x[1], $y[0]]);
		// rounding must not add or lose a thousandth
		$out[0][1] += 1000 - array_sum(array_column($out, 1));
		return $out;
	}

	/** How much a colour is noticed: its area, more when it is vivid. */
	private static function salience(array $lab, float $weight): float {
		return $weight * (1 + 8 * self::chroma($lab));
	}

	private static function chroma(array $lab): float {
		return hypot($lab[1], $lab[2]);
	}

	private static function distance(array $one, array $two): float {
		return sqrt(($one[0] - $two[0]) ** 2 + ($one[1] - $two[1]) ** 2 + ($one[2] - $two[2]) ** 2);
	}

	/** @return array{0: int, 1: float} index and distance of the nearest centre */
	private static function nearest(array $lab, array $centres): array {
		$best = 0;
		$least = INF;
		foreach ($centres as $k => $centre) {
			$d = ($lab[0] - $centre[0]) ** 2 + ($lab[1] - $centre[1]) ** 2 + ($lab[2] - $centre[2]) ** 2;
			if ($d < $least) {
				$least = $d;
				$best = $k;
			}
		}
		return [$best, sqrt($least)];
	}

	private static function linear(int $value): float {
		$v = $value / 255;
		return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
	}

	private static function gamma(float $value): int {
		$v = max(0.0, min(1.0, $value));
		return (int)round(255 * ($v <= 0.0031308 ? 12.92 * $v : 1.055 * $v ** (1 / 2.4) - 0.055));
	}
}
