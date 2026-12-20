<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use DateTimeZone;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Service\CalendarService;
use OCA\Chronos\Service\SettingsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * Service-level check of the memory calendar: the time factory hands out an
 * integer timestamp (not a date object), which a pure-rules test cannot catch.
 */
class CalendarServiceTest extends TestCase {
	private function service(array $stats, array $rows = []): CalendarService {
		$media = $this->createMock(MediaMapper::class);
		$media->method('stats')->willReturn($stats);
		$media->method('yearHistogram')->willReturn([2024 => 3]);
		$media->method('findInRange')->willReturn($rows);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getFilmFolder')->willReturn('Chronos/Films');
		$settings->method('getMediaFolders')->willReturn(['/Photos']);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1798000000); // 2026-12-23
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturn(new DateTimeZone('Europe/Berlin'));
		return new CalendarService($media, $settings, $time, $zone);
	}

	public function testEmptyLibraryStillAnswersForTheCurrentYear(): void {
		$out = $this->service(['count' => 0, 'min' => 0, 'max' => 0])->calendar('anna');
		$this->assertSame(2026, $out['year']);
		$this->assertSame(2026, $out['currentYear']);
		$this->assertSame(0, $out['total']);
		$this->assertCount(12, $out['months']);
	}

	public function testPastYearIsClampedAndListed(): void {
		$out = $this->service(['count' => 3, 'min' => 1700000000, 'max' => 1790000000])->calendar('anna', 2099);
		$this->assertSame(2026, $out['year']);
		$this->assertContains(2023, $out['years']);
		$this->assertContains(2026, $out['years']);
	}

	public function testCountsOnlyAllowedFolders(): void {
		$rows = [
			['fileId' => 1, 'path' => '/Photos/a.jpg', 'takenAt' => 1783000000, 'kind' => 'image'],
			['fileId' => 2, 'path' => '/Elsewhere/b.jpg', 'takenAt' => 1783000000, 'kind' => 'image'],
		];
		$out = $this->service(['count' => 2, 'min' => 1783000000, 'max' => 1783000000], $rows)->calendar('anna', 2026);
		$this->assertSame(1, $out['total']);
	}
}
