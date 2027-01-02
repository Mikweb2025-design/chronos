<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Tapestry\Palette;
use PHPUnit\Framework\TestCase;

class PaletteTest extends TestCase {
	/** @param array<string, int> $areas 'rrggbb' => pixels */
	private function pixels(array $areas): array {
		$out = [];
		foreach ($areas as $hex => $count) {
			$hex = (string)$hex;
			array_push($out, ...array_fill(0, $count, array_map('hexdec', str_split($hex, 2))));
		}
		return $out;
	}

	public function testOklabThereAndBack(): void {
		foreach (['000000', 'ffffff', 'ff0000', '00ff00', '0000ff', '336699', '808080', 'f2a541'] as $hex) {
			$this->assertSame($hex, Palette::hex(Palette::lab(...array_map('hexdec', str_split($hex, 2)))));
		}
		$this->assertEqualsWithDelta(1.0, Palette::lab(255, 255, 255)[0], 0.0001);
	}

	public function testOppositeColoursAreNeverStirredIntoMud(): void {
		$this->assertSame([['d02020', 500], ['2040d0', 500]], $this->sorted(Palette::ofPixels($this->pixels(['d02020' => 512, '2040d0' => 512]))));
	}

	public function testShadesOfOneColourBecomeOne(): void {
		$palette = Palette::ofPixels($this->pixels(['3a70b0' => 300, '3c72b2' => 300, '3e74b4' => 300]));
		$this->assertCount(1, $palette);
		$this->assertSame(1000, $palette[0][1]);
		$this->assertSame('3c72b2', $palette[0][0]);
	}

	public function testNoiseIsDroppedButASmallVividSpotStays(): void {
		$palette = array_column(Palette::ofPixels($this->pixels(['909090' => 970, '202020' => 20, 'e01010' => 30])), 1, 0);
		$this->assertArrayHasKey('e01010', $palette);
		$this->assertArrayNotHasKey('202020', $palette);
		$this->assertSame(1000, array_sum($palette));
	}

	public function testEmptyAndUnreadable(): void {
		$this->assertSame([], Palette::ofPixels([]));
		$this->assertNull(Palette::fromImage(''));
		$this->assertNull(Palette::fromImage('not a picture'));
		$this->assertSame([], Palette::weave([]));
		$this->assertSame([], Palette::weave([[], []]));
	}

	public function testAThreadKeepsTheColoursOfItsPhotos(): void {
		$thread = Palette::weave([[['d02020', 600], ['f0f0f0', 400]], [['2040d0', 600], ['f0f0f0', 400]]]);
		$this->assertSame(['f0f0f0' => 400, 'd02020' => 300, '2040d0' => 300], array_replace(['f0f0f0' => 0, 'd02020' => 0, '2040d0' => 0], array_column($thread, 1, 0)));
		// order of the photos does not matter for what is in it
		$many = Palette::weave([
			[['ff0000', 400], ['00ff00', 300], ['0000ff', 300]],
			[['ffff00', 400], ['ff00ff', 300], ['00ffff', 300]],
			[['000000', 500], ['ffffff', 500]],
		]);
		$this->assertCount(Palette::THREAD_COLOURS, $many);
		$this->assertSame(1000, array_sum(array_column($many, 1)));
		foreach ($many as [$hex]) {
			$this->assertContains($hex, ['ff0000', '00ff00', '0000ff', 'ffff00', 'ff00ff', '00ffff', '000000', 'ffffff']);
		}
	}

	public function testTransparentPartsHaveNoColour(): void {
		if (!function_exists('imagecreatetruecolor')) {
			$this->markTestSkipped('GD is missing');
		}
		$image = imagecreatetruecolor(64, 64);
		imagealphablending($image, false);
		imagesavealpha($image, true);
		imagefill($image, 0, 0, (int)imagecolorallocatealpha($image, 0, 0, 0, 127));
		imagefilledrectangle($image, 0, 0, 31, 63, (int)imagecolorallocatealpha($image, 32, 160, 64, 0));
		ob_start();
		imagepng($image);
		$this->assertSame([['20a040', 1000]], Palette::fromImage((string)ob_get_clean()));
	}

	private function sorted(array $palette): array {
		usort($palette, static fn (array $a, array $b): int => $b[0] <=> $a[0]);
		return $palette;
	}
}
