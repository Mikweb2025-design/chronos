<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use DateTimeZone;
use OCA\Chronos\Db\Media;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\Integration\RecognizeFaceProvider;
use OCA\Chronos\Service\SettingsService;
use OCA\Chronos\Service\ThenNowService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\Config\IUserConfig;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IAppData;
use OCP\Files\IRootFolder;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IDateTimeZone;
use OCP\IPreview;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The promises of the service: no position in any answer or stored file, only
 * files the user can read, decisions that stick, work that is bounded.
 */
class ThenNowServiceTest extends TestCase {
	private string $cache = '';
	private string $state = '';
	/** @var array<int, string> file id => mime type of readable files */
	private array $files = [1 => 'image/jpeg', 2 => 'image/jpeg', 3 => 'image/jpeg', 4 => 'image/jpeg', 9 => 'application/pdf'];
	private int $located = 0;

	/** @param list<array<string, mixed>> $people */
	private function service(array $people = []): ThenNowService {
		$row = static fn (int $id, string $day, float $lat): array => [
			'id' => $id, 'takenAt' => (int)strtotime($day . ' 12:00 UTC'), 'mtime' => 5, 'lat' => $lat, 'lon' => 10.9861,
			'width' => 4000, 'height' => 3000, 'favorite' => false, 'etag' => 'e' . $id,
		];
		$rows = [$row(1, '2010-06-01', 47.4212), $row(2, '2015-06-01', 47.4212), $row(3, '2024-06-01', 47.4212)];

		$media = $this->createMock(MediaMapper::class);
		$media->method('photoFingerprint')->willReturn(['photos' => 4, 'located' => 3, 'last' => 77]);
		$media->method('findLocated')->willReturnCallback(function () use ($rows): array {
			$this->located++;
			return $rows;
		});
		$media->method('findByFileIds')->willReturnCallback(static function (string $user, array $ids) use ($rows): array {
			$out = [];
			foreach ($rows as $r) {
				if (in_array($r['id'], $ids, true)) {
					$m = new Media();
					$m->setFileId($r['id']);
					$m->setTakenAt($r['takenAt']);
					$m->setMtime(5);
					$m->setWidth(4000);
					$m->setHeight(3000);
					$m->setPath('/Photos/' . $r['id'] . '.jpg');
					$m->setLat($r['lat']);
					$out[$r['id']] = $m;
				}
			}
			return $out;
		});

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getFilmFolder')->willReturn('/Chronos/Films');
		$settings->method('getMediaFolders')->willReturn([]);
		$faces = $this->createMock(RecognizeFaceProvider::class);
		$faces->method('peopleWithFaces')->willReturn($people);

		$config = $this->createMock(IUserConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (): string => $this->state);
		$config->method('setValueString')->willReturnCallback(function (string $u, string $a, string $k, string $value): bool {
			$this->state = $value;
			return true;
		});

		$home = $this->createMock(Folder::class);
		$home->method('getFirstNodeById')->willReturnCallback(function (int $id): ?File {
			if (!isset($this->files[$id])) {
				return null;
			}
			$file = $this->createMock(File::class);
			$file->method('isReadable')->willReturn(true);
			$file->method('getMimeType')->willReturn($this->files[$id]);
			$file->method('getMTime')->willReturn((int)strtotime('2020-02-02 12:00 UTC'));
			return $file;
		});
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($home);

		$stored = $this->createMock(ISimpleFile::class);
		$stored->method('getContent')->willReturnCallback(fn (): string => $this->cache);
		$stored->method('putContent')->willReturnCallback(function (string $data): void {
			$this->cache = $data;
		});
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('fileExists')->willReturn(true);
		$folder->method('getFile')->willReturn($stored);
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willReturn($folder);
		$appDataFactory = $this->createMock(IAppDataFactory::class);
		$appDataFactory->method('get')->willReturn($appData);

		$preview = $this->createMock(IPreview::class);
		$preview->method('isAvailable')->willReturn(false);
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturn(new DateTimeZone('Europe/Berlin'));
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1798000000);

		return new ThenNowService(
			$media, $settings, $faces, $config, $this->createMock(IUserManager::class), $appDataFactory, $root, $preview,
			$zone, $time, $this->createMock(IJobList::class), $this->createMock(IFactory::class), $this->createMock(LoggerInterface::class),
		);
	}

	public function testFindsThePlaceWithoutTellingWhereItIs(): void {
		$out = $this->service()->overview('anna');
		$this->assertCount(1, $out['items']);
		$this->assertSame(['2010-06-01', '2015-06-01', '2024-06-01'], array_column($out['items'][0]['stops'], 'date'));
		$this->assertSame(3, $out['pending']);
		foreach ([(string)json_encode($out), $this->cache] as $text) {
			$this->assertStringNotContainsString('47.42', $text);
			$this->assertStringNotContainsString('10.98', $text);
			$this->assertStringNotContainsString('"lat"', $text);
		}
	}

	public function testThePlanIsReusedUntilADecisionChangesIt(): void {
		$service = $this->service();
		$service->overview('anna');
		$service->overview('anna');
		$this->assertSame(1, $this->located);
		$service->dismiss('anna', 'pair', 1, 3);
		$out = $service->overview('anna');
		$this->assertSame(2, $this->located);
		$this->assertNotSame([1, 3], [$out['items'][0]['then'], $out['items'][0]['now']]);
		$this->assertSame(1, $out['dismissed']);
		$service->undoDismiss('anna', 'pair', 1, 3);
		$this->assertSame([1, 3], [$service->overview('anna')['items'][0]['then'], $service->overview('anna')['items'][0]['now']]);
	}

	public function testHiddenPlaceComesBackOnRequest(): void {
		$service = $this->service();
		$service->dismiss('anna', 'place', 1, 3);
		$this->assertSame([], $service->overview('anna')['items']);
		$service->restoreAll('anna');
		$this->assertCount(1, $service->overview('anna')['items']);
	}

	public function testAFileTheUserLostIsNotShown(): void {
		unset($this->files[2]);
		$out = $this->service()->overview('anna');
		$this->assertSame([1, 3], array_column($out['items'][0]['stops'], 'fileId'));
		unset($this->files[3]);
		$this->assertSame([], $this->service()->overview('anna')['items']);
	}

	public function testPhotosWithoutAPreviewAreTriedOnce(): void {
		$service = $this->service();
		$this->assertSame(['looked' => 3, 'pending' => 0], $service->look('anna', 5.0));
		$this->assertSame(['looked' => 0, 'pending' => 0], $service->look('anna', 5.0));
		$this->assertCount(1, $service->overview('anna')['items']);
	}

	public function testOwnPairIsSortedByDateAndNeedsReadablePhotos(): void {
		$service = $this->service();
		$item = $service->addOwn('anna', 4, 1); // 4 is not in the index: its file date counts
		$this->assertSame([1, 4], [$item['then'], $item['now']]);
		$this->assertTrue($item['stops'][1]['fileDated']);
		$service->addOwn('anna', 1, 4);
		$this->assertSame('own', $service->overview('anna')['items'][0]['kind']);
		$this->assertCount(2, $service->overview('anna')['items']);
		$service->dismiss('anna', 'own', 4, 1);
		$this->assertCount(1, $service->overview('anna')['items']);
		foreach ([[1, 1, \InvalidArgumentException::class], [1, 5, CapsuleNotFoundException::class], [1, 9, CapsuleNotFoundException::class]] as [$a, $b, $class]) {
			try {
				$service->addOwn('anna', $a, $b);
				$this->fail('accepted ' . $a . '/' . $b);
			} catch (\Exception $e) {
				$this->assertInstanceOf($class, $e);
			}
		}
	}

	public function testAlignmentIsStoredClampedAndForgotten(): void {
		$service = $this->service();
		$service->setAlign('anna', 1, 3, 0.1, 9.0, 1.2, 2.0);
		$align = (array)$service->overview('anna')['align'];
		$this->assertEquals(['x' => 0.1, 'y' => 0.5, 's' => 1.2, 'r' => 2.0], $align['1-3']);
		$this->assertNull($service->setAlign('anna', 1, 3, null, null, null, null));
		$this->assertSame([], (array)$service->overview('anna')['align']);
		$this->expectException(CapsuleNotFoundException::class);
		$service->setAlign('anna', 1, 5, 0, 0, 1, 0);
	}

	public function testPersonIsOfferedAndCanBeHidden(): void {
		$face = ['x' => 0.4, 'y' => 0.3, 'w' => 0.2, 'h' => 0.3];
		$service = $this->service([['id' => 8, 'title' => 'Mia', 'faces' => [1 => $face, 3 => $face]]]);
		$items = $service->overview('anna')['items'];
		$this->assertSame(['place', 'person'], array_column($items, 'kind'));
		$this->assertSame(['id' => 8, 'name' => 'Mia'], $items[1]['person']);
		$this->assertSame($face, $items[1]['stops'][0]['face']);
		$service->dismiss('anna', 'person', 1, 3, 8);
		$this->assertSame(['place'], array_column($service->overview('anna')['items'], 'kind'));
	}

	public function testUnknownScopeIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->dismiss('anna', 'everything', 1, 2);
	}
}
