<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\ThenNow\FrameSignature;
use PHPUnit\Framework\TestCase;

class FrameSignatureTest extends TestCase {
	/**
	 * 48 x 48 brightness values of a small scene: a horizon with a tower on it.
	 *
	 * @return list<int>
	 */
	private static function scene(int $horizon, int $tower, int $sky = 200, int $land = 60, int $wall = 120): array {
		$out = [];
		for ($y = 0; $y < 48; $y++) {
			for ($x = 0; $x < 48; $x++) {
				$out[] = $x >= $tower && $x < $tower + 6 && $y >= $horizon - 20 && $y < $horizon ? $wall : ($y < $horizon ? $sky : $land);
			}
		}
		return $out;
	}

	public function testSamePictureIsOne(): void {
		$a = FrameSignature::shape(self::scene(30, 12));
		$this->assertEqualsWithDelta(1.0, FrameSignature::similarity($a, $a), 0.0001);
	}

	public function testDayAndNightOfTheSameViewStayAlike(): void {
		$day = FrameSignature::shape(self::scene(30, 12));
		// dark sky, snow on the ground: every contrast is turned around
		$night = FrameSignature::shape(self::scene(30, 12, 40, 220, 130));
		$this->assertGreaterThan(0.8, FrameSignature::similarity($day, $night));
	}

	public function testASmallShiftIsForgivenAnotherViewIsNot(): void {
		$a = FrameSignature::shape(self::scene(30, 12));
		$moved = FrameSignature::similarity($a, FrameSignature::shape(self::scene(34, 16)));
		$other = FrameSignature::similarity($a, FrameSignature::shape(self::scene(12, 38)));
		$this->assertGreaterThan(0.9, $moved);
		$this->assertLessThan(0.4, $other);
	}

	public function testIsSymmetric(): void {
		$a = FrameSignature::shape(self::scene(30, 12));
		$b = FrameSignature::shape(self::scene(26, 20));
		$this->assertEqualsWithDelta(FrameSignature::similarity($a, $b), FrameSignature::similarity($b, $a), 0.000001);
	}

	public function testABlankPictureMatchesNothing(): void {
		$blank = FrameSignature::shape(array_fill(0, 48 * 48, 128));
		$this->assertSame(0.0, FrameSignature::similarity($blank, $blank));
		$this->assertSame(0.0, FrameSignature::similarity($blank, FrameSignature::shape(self::scene(30, 12))));
	}

	public function testEncodingRoundTripAndBrokenInput(): void {
		$a = FrameSignature::shape(self::scene(30, 12));
		$this->assertCount(432, $a);
		$this->assertSame($a, FrameSignature::decode(FrameSignature::encode($a)));
		$this->assertNull(FrameSignature::decode(''));
		$this->assertNull(FrameSignature::decode('not base64 !'));
		$this->assertNull(FrameSignature::decode(base64_encode('short')));
	}

	public function testReadsAnImageAndRefusesGarbage(): void {
		if (!function_exists('imagecreatetruecolor')) {
			$this->markTestSkipped('GD is not available');
		}
		$image = imagecreatetruecolor(90, 60);
		imagefilledrectangle($image, 0, 30, 89, 59, (int)imagecolorallocate($image, 255, 255, 255));
		ob_start();
		imagepng($image);
		$look = FrameSignature::fromImage((string)ob_get_clean());
		$this->assertNotNull($look);
		$this->assertSame(1.5, $look['aspect']);
		$this->assertCount(432, $look['shape']);
		$this->assertNull(FrameSignature::fromImage(''));
		$this->assertNull(FrameSignature::fromImage('<svg/>'));
	}
}
