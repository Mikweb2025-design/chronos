<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use DateTimeZone;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Db\ProjectMapper;
use OCA\Chronos\Service\CapsuleService;
use OCA\Chronos\Service\SettingsService;
use OCA\Chronos\Service\StoryboardService;
use OCA\Chronos\Service\WeekService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IRootFolder;
use OCP\IDateTimeZone;
use OCP\IPreview;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class WeekServiceTest extends TestCase {
	public function testOnlySealedAndOpenedCapsulesAreShown(): void {
		$capsules = $this->createMock(CapsuleService::class);
		$at = 1830000000; // 2027-12-28
		$capsules->method('listOwn')->willReturn([
			['id' => 1, 'title' => 'draft', 'unlockAt' => $at, 'state' => 'draft', 'role' => 'owner'],
			['id' => 2, 'title' => 'sealed', 'unlockAt' => $at, 'state' => 'sealed', 'role' => 'owner'],
			['id' => 3, 'title' => 'broken', 'unlockAt' => $at, 'state' => 'broken', 'role' => 'owner'],
		]);
		$capsules->method('listIncoming')->willReturn([]);
		$media = $this->createMock(MediaMapper::class);
		$media->method('photoFingerprint')->willReturn(['photos' => 0, 'located' => 0, 'last' => 0]);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1798000000);
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturn(new DateTimeZone('Europe/Rome'));
		$config = $this->createMock(IUserConfig::class);
		$config->method('getValueString')->willReturn('');

		$service = new WeekService(
			$media,
			$this->createMock(SettingsService::class),
			$capsules,
			$this->createMock(StoryboardService::class),
			$this->createMock(ProjectMapper::class),
			$config,
			$this->createMock(IAppDataFactory::class),
			$this->createMock(IRootFolder::class),
			$this->createMock(IPreview::class),
			$zone,
			$time,
			$this->createMock(LoggerInterface::class),
		);
		$out = $service->overview('anna');

		$this->assertSame([2], array_column($out['capsules'], 'id'));
		$this->assertSame(0, $out['photos']);
		$this->assertNull($out['silence']);
		$this->assertNull($out['fullest']);
		$this->assertSame(1, $out['weeksSoFar']);
	}
}
