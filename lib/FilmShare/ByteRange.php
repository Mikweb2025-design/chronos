<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\FilmShare;

/**
 * The HTTP `Range` header for one file of a known size (RFC 9110, bytes only).
 *
 *  - no header, a unit other than bytes or several ranges: the whole file (200)
 *  - a satisfiable single range: partial content (206)
 *  - a range that starts behind the end of the file or is malformed: 416
 */
final class ByteRange {
	public const FULL = 'full';
	public const PARTIAL = 'partial';
	public const UNSATISFIABLE = 'unsatisfiable';

	/**
	 * @return array{type: string, start: int, end: int}
	 */
	public static function parse(?string $header, int $size): array {
		$full = ['type' => self::FULL, 'start' => 0, 'end' => max(0, $size - 1)];
		if ($header === null || trim($header) === '') {
			return $full;
		}
		$header = trim($header);
		if (preg_match('/^bytes\s*=\s*(.+)$/i', $header, $m) !== 1) {
			return $full;
		}
		$spec = trim($m[1]);
		if (str_contains($spec, ',')) {
			// multipart ranges are not needed by any player: send everything
			return $full;
		}
		if (preg_match('/^(\d*)\s*-\s*(\d*)$/', $spec, $r) !== 1 || ($r[1] === '' && $r[2] === '')) {
			return ['type' => self::UNSATISFIABLE, 'start' => 0, 'end' => 0];
		}
		if ($size <= 0) {
			return ['type' => self::UNSATISFIABLE, 'start' => 0, 'end' => 0];
		}
		if ($r[1] === '') {
			// suffix: the last N bytes
			$length = (int)$r[2];
			if ($length <= 0) {
				return ['type' => self::UNSATISFIABLE, 'start' => 0, 'end' => 0];
			}
			$start = max(0, $size - $length);
			return ['type' => self::PARTIAL, 'start' => $start, 'end' => $size - 1];
		}
		if (strlen($r[1]) > 15 || strlen($r[2]) > 15) {
			return ['type' => self::UNSATISFIABLE, 'start' => 0, 'end' => 0];
		}
		$start = (int)$r[1];
		$end = $r[2] === '' ? $size - 1 : (int)$r[2];
		if ($start >= $size || ($r[2] !== '' && $end < $start)) {
			return ['type' => self::UNSATISFIABLE, 'start' => 0, 'end' => 0];
		}
		return ['type' => self::PARTIAL, 'start' => $start, 'end' => min($end, $size - 1)];
	}
}
