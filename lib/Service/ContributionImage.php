<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\Exception\ContributionException;

/**
 * Looks at the bytes of an upload from a stranger.
 *
 * The client supplied file name and MIME type are never used. The type is
 * decided from the content (getimagesizefromstring + finfo must agree), the
 * file extension is derived from that type, and JPEG/PNG/WebP are decoded and
 * re-encoded with GD. Re-encoding drops EXIF (GPS, camera serial, thumbnails),
 * XMP, ICC oddities and anything appended after the image data, which also
 * removes polyglot payloads. GIF (no EXIF structure, GD would lose the
 * animation) and HEIC (no decoder in GD) are stored as sniffed, see $stripped.
 */
class ContributionImage {
	public const TYPES = [
		'image/jpeg' => 'jpg',
		'image/png' => 'png',
		'image/webp' => 'webp',
		'image/gif' => 'gif',
		'image/heic' => 'heic',
	];

	/** Decoded pixel budget: 4 bytes per pixel, a few copies alive at once. */
	public const MAX_PIXELS = 40_000_000;

	private const HEIC_BRANDS = ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'hevm', 'hevs', 'mif1', 'msf1'];

	/**
	 * @return array{mime: string, ext: string, width: int, height: int}
	 * @throws ContributionException
	 */
	public static function inspect(string $bytes): array {
		if ($bytes === '') {
			throw new ContributionException(ContributionException::NOT_IMAGE, 'Only photos and videos can be added');
		}

		if (self::isHeic($bytes)) {
			return ['mime' => 'image/heic', 'ext' => 'heic', 'width' => 0, 'height' => 0];
		}

		$info = @getimagesizefromstring($bytes);
		if ($info === false) {
			throw new ContributionException(ContributionException::NOT_IMAGE, 'Only photos and videos can be added');
		}
		$mime = match ($info[2]) {
			IMAGETYPE_JPEG => 'image/jpeg',
			IMAGETYPE_PNG => 'image/png',
			IMAGETYPE_WEBP => 'image/webp',
			IMAGETYPE_GIF => 'image/gif',
			default => null,
		};
		if ($mime === null) {
			throw new ContributionException(ContributionException::NOT_IMAGE, 'Only photos and videos can be added');
		}

		// Second opinion from libmagic: a file that only looks like an image to
		// one of the two parsers is not accepted.
		if (class_exists(\finfo::class)) {
			$sniffed = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
			if ($sniffed !== $mime) {
				throw new ContributionException(ContributionException::NOT_IMAGE, 'Only photos and videos can be added');
			}
		}

		$width = (int)$info[0];
		$height = (int)$info[1];
		if ($width < 1 || $height < 1) {
			throw new ContributionException(ContributionException::NOT_IMAGE, 'Only photos and videos can be added');
		}
		if ($width * $height > self::MAX_PIXELS) {
			throw new ContributionException(ContributionException::IMAGE_TOO_BIG, 'This photo has too many pixels');
		}

		return ['mime' => $mime, 'ext' => self::TYPES[$mime], 'width' => $width, 'height' => $height];
	}

	public static function isHeic(string $bytes): bool {
		return strlen($bytes) > 16
			&& substr($bytes, 4, 4) === 'ftyp'
			&& in_array(substr($bytes, 8, 4), self::HEIC_BRANDS, true);
	}

	public static function canReencode(): bool {
		return function_exists('imagecreatefromstring') && function_exists('imagejpeg') && function_exists('imagepng');
	}

	/**
	 * Returns the bytes to store and whether metadata was stripped.
	 *
	 * @param array{mime: string, ext: string, width: int, height: int} $info
	 * @return array{bytes: string, stripped: bool}
	 * @throws ContributionException
	 */
	public static function sanitize(string $bytes, array $info): array {
		if (!in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) || !self::canReencode()) {
			return ['bytes' => $bytes, 'stripped' => false];
		}
		if ($info['mime'] === 'image/webp' && !function_exists('imagewebp')) {
			return ['bytes' => $bytes, 'stripped' => false];
		}

		// Refuse instead of dying with a fatal "memory exhausted" on a pixel bomb.
		$limit = self::memoryLimit();
		if ($limit > 0 && $info['width'] * $info['height'] * 6 + memory_get_usage() > $limit * 0.9) {
			throw new ContributionException(ContributionException::IMAGE_TOO_BIG, 'This photo has too many pixels');
		}

		$orientation = $info['mime'] === 'image/jpeg' ? self::exifOrientation($bytes) : 1;

		$image = @imagecreatefromstring($bytes);
		if ($image === false) {
			throw new ContributionException(ContributionException::NOT_IMAGE, 'Only photos and videos can be added');
		}
		try {
			$image = self::applyOrientation($image, $orientation);
			ob_start();
			try {
				$ok = match ($info['mime']) {
					'image/jpeg' => imagejpeg($image, null, 90),
					'image/png' => self::writePng($image),
					default => imagewebp($image, null, 88),
				};
			} finally {
				$out = (string)ob_get_clean();
			}
		} finally {
			unset($image);
		}
		if (!$ok || $out === '') {
			throw new ContributionException(ContributionException::NOT_IMAGE, 'Only photos and videos can be added');
		}
		return ['bytes' => $out, 'stripped' => true];
	}

	/** @param \GdImage $image */
	private static function writePng($image): bool {
		imagesavealpha($image, true);
		return imagepng($image, null, 6);
	}

	private static function exifOrientation(string $bytes): int {
		if (!function_exists('exif_read_data')) {
			return 1;
		}
		$exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes), 'IFD0');
		$value = is_array($exif) ? (int)($exif['Orientation'] ?? 1) : 1;
		return $value >= 1 && $value <= 8 ? $value : 1;
	}

	/**
	 * @param \GdImage $image
	 * @return \GdImage
	 */
	private static function applyOrientation($image, int $orientation) {
		if ($orientation === 1) {
			return $image;
		}
		$angle = match ($orientation) {
			3 => 180,
			5, 6 => -90,
			7, 8 => 90,
			default => 0,
		};
		if ($angle !== 0) {
			$rotated = imagerotate($image, $angle, 0);
			if ($rotated !== false) {
				$image = $rotated;
			}
		}
		if (in_array($orientation, [2, 5, 7], true)) {
			imageflip($image, IMG_FLIP_HORIZONTAL);
		} elseif ($orientation === 4) {
			imageflip($image, IMG_FLIP_VERTICAL);
		}
		return $image;
	}

	private static function memoryLimit(): int {
		$raw = trim((string)ini_get('memory_limit'));
		if ($raw === '' || $raw === '-1') {
			return 0;
		}
		$number = (int)$raw;
		return match (strtolower(substr($raw, -1))) {
			'g' => $number * 1024 ** 3,
			'm' => $number * 1024 ** 2,
			'k' => $number * 1024,
			default => $number,
		};
	}
}
