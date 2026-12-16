<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Render\FfmpegBinary;
use PHPUnit\Framework\TestCase;

class FfmpegBinaryTest extends TestCase {
	private string $dir = '';

	protected function setUp(): void {
		if (PHP_OS_FAMILY === 'Windows' || !is_executable('/bin/sh')) {
			self::markTestSkipped('needs a POSIX shell');
		}
		$this->dir = sys_get_temp_dir() . '/chronos-ffbin-' . bin2hex(random_bytes(4));
		mkdir($this->dir, 0700, true);
	}

	protected function tearDown(): void {
		foreach (glob($this->dir . '/*') ?: [] as $file) {
			@unlink($file);
		}
		@rmdir($this->dir);
	}

	private function fake(string $name, string $versionLine, string $filters = ''): FfmpegBinary {
		$path = $this->dir . '/' . $name;
		$script = "#!/bin/sh\n"
			. "case \"\$1\" in\n"
			. "  -version) echo '" . $versionLine . "'; exit 0;;\n"
			. "  -hide_banner) printf '%s\\n' '" . $filters . "'; exit 0;;\n"
			. "esac\n";
		file_put_contents($path, $script);
		chmod($path, 0700);
		return new FfmpegBinary($path, 'ffprobe');
	}

	public function testOldFfmpegGetsTheScriptOptionNewOnesTheSlashSpelling(): void {
		self::assertSame(['-filter_complex_script', 'g.txt'], $this->fake('old6', 'ffmpeg version 6.1.1-3ubuntu5 Copyright')->filterGraphArgs('g.txt'));
		self::assertSame(['-filter_complex_script', 'g.txt'], $this->fake('old5', 'ffmpeg version 5.1.6-0+deb12u1')->filterGraphArgs('g.txt'));
		self::assertSame(['-filter_complex_script', 'g.txt'], $this->fake('tagged', 'ffmpeg version n4.4.2')->filterGraphArgs('g.txt'));
		self::assertSame(['-/filter_complex', 'g.txt'], $this->fake('new7', 'ffmpeg version 7.0.2')->filterGraphArgs('g.txt'));
		self::assertSame(['-/filter_complex', 'g.txt'], $this->fake('new8', 'ffmpeg version 8.1.3 Copyright')->filterGraphArgs('g.txt'));
		self::assertSame(['-/filter_complex', 'g.txt'], $this->fake('new9', 'ffmpeg version 9.1 Copyright')->filterGraphArgs('g.txt'));
		// a git snapshot has no number: assume it is recent
		self::assertSame(['-/filter_complex', 'g.txt'], $this->fake('git', 'ffmpeg version N-118000-gabcdef Copyright')->filterGraphArgs('g.txt'));
	}

	public function testMajorVersionIsParsed(): void {
		self::assertSame(8, $this->fake('v8', 'ffmpeg version 8.1.3-static')->majorVersion());
		self::assertSame(0, $this->fake('v0', 'something else')->majorVersion());
	}

	public function testFilterAvailabilityIsReadFromTheFilterList(): void {
		$ff = $this->fake('filters', 'ffmpeg version 7.1', " T.. drawbox V->V Draw a box\n ... scale V->V Scale");
		self::assertTrue($ff->hasFilter('drawbox'));
		self::assertTrue($ff->hasFilter('scale'));
		// drawtext is a different word than drawbox and must not match by prefix
		self::assertFalse($ff->hasFilter('drawtext'));
		self::assertFalse($this->fake('nofilters', 'ffmpeg version 7.1')->hasFilter('drawtext'));
	}

	public function testStdoutIsStreamedToTheCallback(): void {
		$path = $this->dir . '/chatty';
		file_put_contents($path, "#!/bin/sh\necho out_time_us=1000000\necho out_time_us=2000000\n");
		chmod($path, 0700);
		$seen = '';
		(new FfmpegBinary($path, 'ffprobe'))->run([$path], 10, function (string $chunk) use (&$seen): void {
			$seen .= $chunk;
		});
		self::assertStringContainsString('out_time_us=2000000', $seen);
	}
}
