<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\FilmShare\ByteRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ByteRangeTest extends TestCase {
	public static function cases(): array {
		return [
			'no header' => [null, 1000, 'full', 0, 999],
			'empty header' => ['', 1000, 'full', 0, 999],
			'whole from zero' => ['bytes=0-', 1000, 'partial', 0, 999],
			'first 100' => ['bytes=0-99', 1000, 'partial', 0, 99],
			'middle' => ['bytes=500-599', 1000, 'partial', 500, 599],
			'open end' => ['bytes=900-', 1000, 'partial', 900, 999],
			'end beyond size is cut' => ['bytes=900-5000', 1000, 'partial', 900, 999],
			'suffix' => ['bytes=-100', 1000, 'partial', 900, 999],
			'suffix longer than the file' => ['bytes=-5000', 1000, 'partial', 0, 999],
			'last byte' => ['bytes=999-999', 1000, 'partial', 999, 999],
			'start at the size' => ['bytes=1000-', 1000, 'unsatisfiable', 0, 0],
			'start behind the size' => ['bytes=2000-3000', 1000, 'unsatisfiable', 0, 0],
			'end before start' => ['bytes=500-100', 1000, 'unsatisfiable', 0, 0],
			'empty suffix' => ['bytes=-0', 1000, 'unsatisfiable', 0, 0],
			'garbage after bytes=' => ['bytes=abc', 1000, 'unsatisfiable', 0, 0],
			'dash only' => ['bytes=-', 1000, 'unsatisfiable', 0, 0],
			'negative start' => ['bytes=-5-10', 1000, 'unsatisfiable', 0, 0],
			'other unit is ignored' => ['items=0-5', 1000, 'full', 0, 999],
			'several ranges: whole file' => ['bytes=0-1,5-9', 1000, 'full', 0, 999],
			'huge number' => ['bytes=99999999999999999999-', 1000, 'unsatisfiable', 0, 0],
			'case and spaces' => ['Bytes = 10 - 19', 1000, 'partial', 10, 19],
			'empty file with a range' => ['bytes=0-', 0, 'unsatisfiable', 0, 0],
		];
	}

	#[DataProvider('cases')]
	public function testParse(?string $header, int $size, string $type, int $start, int $end): void {
		self::assertSame(['type' => $type, 'start' => $start, 'end' => $end], ByteRange::parse($header, $size));
	}
}
