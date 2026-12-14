<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Integration;

use OCP\Files\File;

/**
 * Reads capture date, GPS coordinates and dimensions from EXIF.
 *
 * Nextcloud storage can be object storage, so we only touch the local file
 * when the storage exposes one; otherwise the caller falls back to Memories
 * or the file mtime. No exception ever escapes: indexing must not stall on a
 * broken JPEG from 2004.
 */
class ExifReader {
	/**
	 * @return array{takenAt: ?int, lat: ?float, lon: ?float, width: ?int, height: ?int, orientation: ?int}
	 */
	public function read(File $file): array {
		$result = ['takenAt' => null, 'lat' => null, 'lon' => null, 'width' => null, 'height' => null, 'orientation' => null];

		$localPath = $this->localPath($file);
		if ($localPath === null) {
			return $result;
		}

		try {
			$size = @getimagesize($localPath);
			if (is_array($size)) {
				$result['width'] = (int)$size[0];
				$result['height'] = (int)$size[1];
			}
		} catch (\Throwable $e) {
			// ignore
		}

		try {
			$exif = @exif_read_data($localPath, 'EXIF,GPS', true);
		} catch (\Throwable $e) {
			$exif = false;
		}
		if (!is_array($exif)) {
			return $result;
		}

		$dateCandidates = [
			$exif['EXIF']['DateTimeOriginal'] ?? null,
			$exif['EXIF']['DateTimeDigitized'] ?? null,
			$exif['IFD0']['DateTime'] ?? null,
		];
		foreach ($dateCandidates as $raw) {
			if (!is_string($raw) || trim($raw) === '') {
				continue;
			}
			$ts = $this->parseExifDate($raw);
			if ($ts !== null) {
				$result['takenAt'] = $ts;
				break;
			}
		}

		$gps = $exif['GPS'] ?? null;
		if (is_array($gps) && isset($gps['GPSLatitude'], $gps['GPSLongitude'])) {
			$lat = $this->gpsToDecimal($gps['GPSLatitude'], $gps['GPSLatitudeRef'] ?? 'N');
			$lon = $this->gpsToDecimal($gps['GPSLongitude'], $gps['GPSLongitudeRef'] ?? 'E');
			if ($lat !== null && $lon !== null) {
				$result['lat'] = $lat;
				$result['lon'] = $lon;
			}
		}

		if (isset($exif['IFD0']['Orientation'])) {
			$result['orientation'] = (int)$exif['IFD0']['Orientation'];
			// Orientation 6/8 rotate by 90 degrees.
			if (in_array($result['orientation'], [6, 8], true) && $result['width'] !== null && $result['height'] !== null) {
				[$result['width'], $result['height']] = [$result['height'], $result['width']];
			}
		}

		return $result;
	}

	private function localPath(File $file): ?string {
		try {
			$storage = $file->getStorage();
			if (!$storage->isLocal()) {
				return null;
			}
			$path = $storage->getLocalFile($file->getInternalPath());
			return is_string($path) && is_file($path) ? $path : null;
		} catch (\Throwable $e) {
			return null;
		}
	}

	private function parseExifDate(string $raw): ?int {
		$raw = trim($raw);
		foreach (['Y:m:d H:i:s', 'Y-m-d H:i:s', 'Y:m:d', 'Y-m-d'] as $format) {
			$date = \DateTimeImmutable::createFromFormat($format, $raw, new \DateTimeZone('UTC'));
			if ($date !== false) {
				$errors = \DateTimeImmutable::getLastErrors();
				if ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) {
					return $date->getTimestamp();
				}
			}
		}
		return null;
	}

	private function gpsToDecimal(array $value, string $ref): ?float {
		if (count($value) < 3) {
			return null;
		}
		$parts = [];
		foreach (array_slice($value, 0, 3) as $part) {
			$parts[] = $this->fractionToFloat($part);
		}
		$decimal = $parts[0] + $parts[1] / 60 + $parts[2] / 3600;
		if (in_array(strtoupper($ref), ['S', 'W'], true)) {
			$decimal *= -1;
		}
		return round($decimal, 7);
	}

	private function fractionToFloat(mixed $value): float {
		if (is_string($value) && str_contains($value, '/')) {
			[$num, $den] = array_map('floatval', explode('/', $value, 2));
			return $den == 0.0 ? 0.0 : $num / $den;
		}
		return (float)$value;
	}
}
