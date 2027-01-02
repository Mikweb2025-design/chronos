<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use DateTimeZone;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Service\SettingsService;
use OCA\Chronos\Service\TapestryService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IAppData;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IDateTimeZone;
use OCP\IPreview;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class TapestryServiceTest extends TestCase {
	private ?string $stored = null;
	private int $now = 1798900000; // 2027-01-02
	/** @var list<int> */
	private array $read = [];

	/** @param array<int, bool> $files id => readable */
	private function service(array $files): TapestryService {
		$rows = [];
		foreach ([1 => '2020-06-01', 2 => '2020-06-02', 3 => '2021-06-01', 4 => '2021-06-02'] as $id => $day) {
			$rows[] = ['id' => $id, 'takenAt' => (int)strtotime($day . ' 12:00 UTC'), 'mtime' => 5, 'lat' => null, 'lon' => null,
				'quality' => 1 - $id / 10, 'favorite' => false, 'path' => '/Photos/' . $id . '.jpg'];
		}
		$media = $this->createMock(MediaMapper::class);
		$media->method('photoFingerprint')->willReturn(['photos' => 4, 'located' => 0, 'last' => 4]);
		$media->method('findDated')->willReturn($rows);

		$file = $this->createMock(ISimpleFile::class);
		$file->method('getContent')->willReturnCallback(fn (): string => (string)$this->stored);
		$file->method('putContent')->willReturnCallback(function ($json): void {
			$this->stored = $json;
		});
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('fileExists')->willReturnCallback(fn (): bool => $this->stored !== null);
		$folder->method('getFile')->willReturnCallback(fn () => $this->stored !== null ? $file : throw new NotFoundException());
		$folder->method('newFile')->willReturnCallback(function ($name, $json) use ($file) {
			$this->stored = $json;
			return $file;
		});
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willReturn($folder);
		$factory = $this->createMock(IAppDataFactory::class);
		$factory->method('get')->willReturn($appData);

		$home = $this->createMock(Folder::class);
		$home->method('getFirstNodeById')->willReturnCallback(function (int $id) use ($files) {
			if (!isset($files[$id])) {
				return null;
			}
			$node = $this->createMock(File::class);
			$node->method('isReadable')->willReturn($files[$id]);
			$node->method('getId')->willReturn($id);
			return $node;
		});
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($home);

		$image = imagecreatetruecolor(8, 8);
		imagefill($image, 0, 0, 0x2060C0);
		ob_start();
		imagepng($image);
		$picture = $this->createMock(ISimpleFile::class);
		$picture->method('getContent')->willReturn((string)ob_get_clean());
		$preview = $this->createMock(IPreview::class);
		$preview->method('isAvailable')->willReturn(true);
		$preview->method('getPreview')->willReturnCallback(function (File $node) use ($picture) {
			$this->read[] = $node->getId();
			return $picture;
		});

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn (): int => $this->now);
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturn(new DateTimeZone('Europe/Rome'));
		return new TapestryService(
			$media, $this->createMock(SettingsService::class), $factory, $root, $preview, $zone, $time, $this->createMock(LoggerInterface::class),
		);
	}

	public function testOpeningReadsNothingAndBatchesResume(): void {
		$service = $this->service([1 => true, 2 => true, 3 => true, 4 => true]);
		$page = $service->overview('anna');
		$this->assertSame([], $this->read);
		$this->assertSame([2020, 2027, 4, 4, 0], [$page['firstYear'], $page['lastYear'], $page['total'], $page['pending'], $page['skipped']]);
		$this->assertSame([], $page['weeks'][0][2]);

		// no time at all: still one photo per call, never the same twice
		for ($left = 3; $left >= 0; $left--) {
			$this->assertSame($left, $service->weave('anna', 0.0)['pending']);
		}
		$this->assertSame([3, 1, 4, 2], $this->read);
		$this->assertSame(['weeks' => [], 'total' => 4, 'pending' => 0, 'skipped' => 0], $service->weave('anna', 0.0));
		$this->assertSame([['2060c0', 1000]], $service->overview('anna')['weeks'][1][2]);
		$this->assertCount(4, $this->read);
	}

	public function testFilesTheUserCannotReadAreSkippedAndNotListed(): void {
		$service = $this->service([1 => true, 2 => false, 3 => true]);
		$done = $service->weave('anna', 5.0);
		$this->assertSame([0, 2], [$done['pending'], $done['skipped']]);
		$this->assertSame([3, 1], $this->read);
		$cell = $service->overview('anna')['weeks'][0][0];
		$week = $service->week('anna', $cell);
		$this->assertSame(2, $week['count']);
		$this->assertSame([['fileId' => 1, 'colours' => [['2060c0', 1000]]]], $week['photos']);
		$this->assertSame([], $service->week('anna', $cell + 1)['photos']);

		$this->now += 31 * 86400;
		$this->assertSame(2, $service->overview('anna')['pending'], 'skipped photos get another chance');
	}

	public function testAWeekThatCannotExist(): void {
		$this->expectException(\OCA\Chronos\Exception\CapsuleNotFoundException::class);
		$this->service([])->week('anna', 12);
	}
}
