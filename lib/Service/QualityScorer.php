<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCP\Files\File;
use OCP\Files\FileInfo;
use OCP\IPreview;
use Psr\Log\LoggerInterface;

/**
 * Quality value in 0..1 used to pick the best photos for a film:
 *
 *   quality = 0.35·sharpness + 0.2·exposure + 0.25·faces + 0.1·resolution + 0.1·favorite
 *
 * Sharpness is the variance of the Laplacian on a 512 px preview. Imagick is
 * used when available, otherwise a pure GD implementation (still real values,
 * just slower), otherwise a neutral 0.5.
 */
class QualityScorer {
	private const PREVIEW_SIZE = 512;
	private const LAPLACIAN_SATURATION = 900.0;

	public function __construct(
		private IPreview $preview,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @param array<int, array{x: float, y: float, w: float, h: float}> $faces
	 * @return array{quality: float, sharpness: float, exposure: float, faces: float, resolution: float, favorite: float}
	 */
	public function score(File $file, array $faces = [], bool $favorite = false): array {
		$sharpness = 0.5;
		$exposure = 0.6;

		$blob = $this->previewBlob($file);
		if ($blob !== null) {
			$analysis = $this->analyzeImage($blob);
			if ($analysis !== null) {
				$sharpness = $analysis['sharpness'];
				$exposure = $analysis['exposure'];
			}
		}

		$faceArea = 0.0;
		foreach ($faces as $face) {
			$faceArea += max(0.0, (float)$face['w']) * max(0.0, (float)$face['h']);
		}
		$faceScore = $faceArea > 0.04 ? 1.0 : ($faceArea > 0.015 ? 0.6 : 0.0);

		$resolution = $this->resolutionScore($file);

		$quality = 0.35 * $sharpness
			+ 0.2 * $exposure
			+ 0.25 * $faceScore
			+ 0.1 * $resolution
			+ 0.1 * ($favorite ? 1.0 : 0.0);

		return [
			'quality' => round(max(0.0, min(1.0, $quality)), 4),
			'sharpness' => round($sharpness, 4),
			'exposure' => round($exposure, 4),
			'faces' => $faceScore,
			'resolution' => $resolution,
			'favorite' => $favorite ? 1.0 : 0.0,
		];
	}

	/**
	 * Variance of the Laplacian, normalised with a soft saturation curve.
	 *
	 * @param int[] $gray luminance values 0..255
	 */
	public static function varianceOfLaplacian(array $gray, int $width, int $height): float {
		if ($width < 3 || $height < 3) {
			return 0.0;
		}
		$sum = 0.0;
		$sumSq = 0.0;
		$n = 0;
		for ($y = 1; $y < $height - 1; $y++) {
			$row = $y * $width;
			$up = $row - $width;
			$down = $row + $width;
			for ($x = 1; $x < $width - 1; $x++) {
				$lap = $gray[$up + $x] + $gray[$down + $x] + $gray[$row + $x - 1] + $gray[$row + $x + 1] - 4 * $gray[$row + $x];
				$sum += $lap;
				$sumSq += $lap * $lap;
				$n++;
			}
		}
		if ($n === 0) {
			return 0.0;
		}
		$mean = $sum / $n;
		$variance = ($sumSq / $n) - ($mean * $mean);
		return max(0.0, $variance);
	}

	public static function normalizeSharpness(float $variance): float {
		return $variance / ($variance + self::LAPLACIAN_SATURATION);
	}

	/**
	 * @return array{sharpness: float, exposure: float}|null
	 */
	private function analyzeImage(string $blob): ?array {
		if (extension_loaded('imagick')) {
			try {
				return $this->analyzeWithImagick($blob);
			} catch (\Throwable $e) {
				$this->logger->debug('Chronos: Imagick analysis failed: ' . $e->getMessage());
			}
		}
		return $this->analyzeWithGd($blob);
	}

	/**
	 * @return array{sharpness: float, exposure: float}|null
	 */
	private function analyzeWithImagick(string $blob): ?array {
		$image = new \Imagick();
		$image->readImageBlob($blob);
		$image->setImageColorspace(\Imagick::COLORSPACE_GRAY);
		$image->resizeImage(self::PREVIEW_SIZE, self::PREVIEW_SIZE, \Imagick::FILTER_TRIANGLE, 1, true);

		$stats = $image->getImageChannelStatistics();
		$mean = $stats[\Imagick::CHANNEL_GRAY]['mean'] ?? 0.0;

		$kernel = \ImagickKernel::fromMatrix([[-1, -1, -1], [-1, 8, -1], [-1, -1, -1]]);
		$edges = clone $image;
		$edges->convolveImage($kernel);
		$edgeStats = $edges->getImageChannelStatistics();
		$stdDev = $edgeStats[\Imagick::CHANNEL_GRAY]['standardDeviation'] ?? 0.0;

		$image->clear();
		$edges->clear();

		return [
			'sharpness' => self::normalizeSharpness($stdDev * $stdDev),
			'exposure' => $this->exposureScore($mean / 255.0),
		];
	}

	/**
	 * @return array{sharpness: float, exposure: float}|null
	 */
	private function analyzeWithGd(string $blob): ?array {
		if (!function_exists('imagecreatefromstring')) {
			return null;
		}
		$img = @imagecreatefromstring($blob);
		if (!$img instanceof \GdImage) {
			return null;
		}
		$w = imagesx($img);
		$h = imagesy($img);
		if ($w < 3 || $h < 3) {
			imagedestroy($img);
			return null;
		}

		$gray = [];
		$histogram = array_fill(0, 256, 0);
		$stepX = max(1, (int)floor($w / self::PREVIEW_SIZE));
		$stepY = max(1, (int)floor($h / self::PREVIEW_SIZE));

		// Downsample on the fly into a luminance buffer.
		$outW = 0;
		$outH = 0;
		for ($y = 0; $y < $h; $y += $stepY) {
			$outW = 0;
			for ($x = 0; $x < $w; $x += $stepX) {
				$rgb = imagecolorat($img, $x, $y);
				$r = ($rgb >> 16) & 0xFF;
				$g = ($rgb >> 8) & 0xFF;
				$b = $rgb & 0xFF;
				$luma = (int)round(0.299 * $r + 0.587 * $g + 0.114 * $b);
				$gray[] = $luma;
				$histogram[$luma]++;
				$outW++;
			}
			$outH++;
		}
		imagedestroy($img);

		if ($outW < 3 || $outH < 3) {
			return null;
		}

		$variance = self::varianceOfLaplacian($gray, $outW, $outH);
		$total = array_sum($histogram);
		$mean = 0.0;
		foreach ($histogram as $luma => $count) {
			$mean += ($luma / 255.0) * ($count / $total);
		}

		$clipped = ($histogram[0] + $histogram[255]) / max(1, $total);
		$exposure = max(0.0, 1.0 - abs($mean - 0.5) * 1.8 - $clipped * 2.0);

		return [
			'sharpness' => self::normalizeSharpness($variance),
			'exposure' => round($exposure, 4),
		];
	}

	private function exposureScore(float $mean): float {
		return max(0.0, 1.0 - abs($mean - 0.5) * 1.8);
	}

	private function resolutionScore(FileInfo $file): float {
		$size = 0;
		try {
			$size = (int)$file->getSize();
		} catch (\Throwable $e) {
			$size = 0;
		}
		if ($size >= 1_500_000) {
			return 1.0;
		}
		if ($size >= 400_000) {
			return 0.7;
		}
		if ($size >= 120_000) {
			return 0.4;
		}
		return 0.2;
	}

	private function previewBlob(File $file): ?string {
		try {
			if (!$this->preview->isAvailable($file)) {
				return null;
			}
			$preview = $this->preview->getPreview($file, self::PREVIEW_SIZE, self::PREVIEW_SIZE, false, IPreview::MODE_FILL);
			$content = $preview->getContent();
			return is_string($content) && $content !== '' ? $content : null;
		} catch (\Throwable $e) {
			$this->logger->debug('Chronos: preview for quality failed: ' . $e->getMessage());
			return null;
		}
	}
}
