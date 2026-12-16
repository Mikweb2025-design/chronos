<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Capsule\Occasion;
use PHPUnit\Framework\TestCase;

class OccasionTest extends TestCase {
	public function testAllowedValuesPassAndAreLowercased(): void {
		foreach (Occasion::ALLOWED as $value) {
			self::assertSame($value, Occasion::normalize($value));
		}
		self::assertSame('wedding', Occasion::normalize(' Wedding '));
	}

	public function testUnknownAndNonStringValuesFallBackToClassic(): void {
		foreach ([null, '', 'party', 'wedding\"><script>', 42, ['wedding'], true] as $value) {
			self::assertSame(Occasion::CLASSIC, Occasion::normalize($value));
		}
	}
}
