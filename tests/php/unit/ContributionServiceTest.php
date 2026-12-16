<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Db\Capsule;
use OCA\Chronos\Db\CapsuleItem;
use OCA\Chronos\Db\CapsuleItemMapper;
use OCA\Chronos\Db\CapsuleMapper;
use OCA\Chronos\Db\Contribution;
use OCA\Chronos\Db\ContributionLink;
use OCA\Chronos\Db\ContributionLinkMapper;
use OCA\Chronos\Db\ContributionMapper;
use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\Exception\ContributionException;
use OCA\Chronos\Exception\SealedException;
use OCA\Chronos\Service\CapsuleService;
use OCA\Chronos\Service\ContributionService;
use OCA\Chronos\Service\ContributionStorage;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use OCP\Security\ICrypto;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class FakeLinkMapper extends ContributionLinkMapper {
	/** @var array<int, ContributionLink> */
	public array $rows = [];
	private int $next = 1;

	public function __construct() {
	}

	public function insert(Entity $entity): Entity {
		$entity->setId($this->next++);
		$this->rows[(int)$entity->getId()] = $entity;
		return $entity;
	}

	public function update(Entity $entity): Entity {
		return $entity;
	}

	public function findByTokenHash(string $tokenHash): ?ContributionLink {
		foreach ($this->rows as $row) {
			if ($row->getTokenHash() === $tokenHash) {
				return $row;
			}
		}
		return null;
	}

	public function findByCapsule(int $capsuleId): ?ContributionLink {
		foreach ($this->rows as $row) {
			if ($row->getCapsuleId() === $capsuleId) {
				return $row;
			}
		}
		return null;
	}
}

class FakeContributionMapper extends ContributionMapper {
	/** @var array<int, Contribution> */
	public array $rows = [];
	private int $next = 1;

	public function __construct() {
	}

	public function insert(Entity $entity): Entity {
		$entity->setId($this->next++);
		$this->rows[(int)$entity->getId()] = $entity;
		return $entity;
	}

	public function delete(Entity $entity): Entity {
		unset($this->rows[(int)$entity->getId()]);
		return $entity;
	}

	public function findByCapsule(int $capsuleId): array {
		return array_values(array_filter($this->rows, static fn (Contribution $c) => $c->getCapsuleId() === $capsuleId));
	}

	public function findOne(int $capsuleId, int $id): ?Contribution {
		$row = $this->rows[$id] ?? null;
		return $row !== null && $row->getCapsuleId() === $capsuleId ? $row : null;
	}
}

class FakeCapsuleMapper extends CapsuleMapper {
	/** @var array<int, Capsule> */
	public array $rows = [];

	public function __construct() {
	}

	public function findById(int $id): ?Capsule {
		return $this->rows[$id] ?? null;
	}
}

class FakeItemMapper extends CapsuleItemMapper {
	public int $count = 0;

	public function __construct() {
	}

	public function countByCapsule(int $capsuleId): int {
		return $this->count;
	}
}

class FakeStorage extends ContributionStorage {
	/** @var array<string, string> */
	public array $files = [];
	/** @var list<string> */
	public array $discarded = [];
	/** @var \Closure(string): File */
	public \Closure $fileFactory;
	public ?string $failOnWrite = null;
	public int $writes = 0;

	public function __construct() {
	}

	public function write(string $ownerId, int $capsuleId, string $bytes, string $ext): string {
		$this->writes++;
		if ($this->failOnWrite !== null && $this->writes >= (int)$this->failOnWrite) {
			throw new ContributionException(ContributionException::QUOTA, 'The memory box is full right now');
		}
		$name = bin2hex(random_bytes(16)) . '.' . $ext;
		$this->files[$name] = $bytes;
		return $name;
	}

	public function writeStream(string $ownerId, int $capsuleId, $stream, int $size, string $ext): string {
		$this->writes++;
		if ($this->failOnWrite !== null && $this->writes >= (int)$this->failOnWrite) {
			if (is_resource($stream)) {
				fclose($stream);
			}
			throw new ContributionException(ContributionException::QUOTA, 'The memory box is full right now');
		}
		$bytes = stream_get_contents($stream);
		if (is_resource($stream)) {
			fclose($stream);
		}
		if ($bytes === false || strlen($bytes) !== $size) {
			throw new ContributionException(ContributionException::UPLOAD, 'The upload could not be saved');
		}
		$name = bin2hex(random_bytes(16)) . '.' . $ext;
		$this->files[$name] = $bytes;
		return $name;
	}

	public function find(string $ownerId, int $capsuleId, string $name): ?File {
		if (!isset($this->files[$name])) {
			return null;
		}
		return ($this->fileFactory)($this->files[$name]);
	}

	public function discard(string $ownerId, int $capsuleId, string $name): void {
		$this->discarded[] = $name;
		unset($this->files[$name]);
	}
}

class ContributionServiceTest extends TestCase {
	private FakeLinkMapper $links;
	private FakeContributionMapper $contribs;
	private FakeCapsuleMapper $capsules;
	private FakeItemMapper $items;
	private FakeStorage $storage;
	private CapsuleService $capsuleService;
	private int $now = 1_800_000_000;
	private int $notifications = 0;
	private ContributionService $service;

	protected function setUp(): void {
		$this->links = new FakeLinkMapper();
		$this->contribs = new FakeContributionMapper();
		$this->capsules = new FakeCapsuleMapper();
		$this->items = new FakeItemMapper();
		$this->storage = new FakeStorage();
		$this->storage->fileFactory = function (string $bytes): File {
			$file = $this->createStub(File::class);
			$file->method('fopen')->willReturnCallback(static function () use ($bytes) {
				$h = fopen('php://memory', 'w+b');
				fwrite($h, $bytes);
				rewind($h);
				return $h;
			});
			return $file;
		};
		$this->now = 1_800_000_000;
		$this->notifications = 0;

		$capsule = new Capsule();
		$capsule->setId(7);
		$capsule->setOwnerId('alice');
		$capsule->setTitle('Wedding');
		$capsule->setState(Capsule::STATE_DRAFT);
		$this->capsules->rows[7] = $capsule;

		$this->capsuleService = $this->createMock(CapsuleService::class);
		$this->capsuleService->method('getOwned')->willReturnCallback(function (string $user, int $id): Capsule {
			$c = $this->capsules->rows[$id] ?? null;
			if ($c === null || $c->getOwnerId() !== $user) {
				throw new CapsuleNotFoundException('Capsule not found');
			}
			return $c;
		});

		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn () => $this->now);

		$crypto = $this->createStub(ICrypto::class);
		$crypto->method('encrypt')->willReturnCallback(static fn (string $v) => 'enc:' . strrev($v));
		$crypto->method('decrypt')->willReturnCallback(static fn (string $v) => strrev(substr($v, 4)));

		$urls = $this->createStub(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(static fn (string $r, array $p) => 'https://nc/contribute/' . ($p['token'] ?? ''));
		$urls->method('linkToRoute')->willReturn('/photo');

		$notifier = $this->createStub(INotification::class);
		foreach (['setApp', 'setUser', 'setDateTime', 'setObject', 'setSubject'] as $m) {
			$notifier->method($m)->willReturnSelf();
		}
		$manager = $this->createStub(INotificationManager::class);
		$manager->method('createNotification')->willReturn($notifier);
		$manager->method('notify')->willReturnCallback(function (): void {
			$this->notifications++;
		});

		$this->service = new ContributionService(
			$this->links, $this->contribs, $this->storage, $this->capsules, $this->items,
			$this->capsuleService, $time, $crypto, $urls, $this->createStub(IUserManager::class),
			$manager, new NullLogger(),
		);
	}

	// ------------------------------------------------------------- helpers

	/** @return array{token: string, status: array<string, mixed>} */
	private function enabled(?string $password = null, ?int $days = null, ?int $max = null): array {
		$status = $this->service->enable('alice', 7, $password, $days, $max);
		$token = basename((string)$status['url']);
		return ['token' => $token, 'status' => $status];
	}

	private function png(int $w = 4, int $h = 3): string {
		$img = imagecreatetruecolor($w, $h);
		ob_start();
		imagepng($img);
		return (string)ob_get_clean();
	}

	private function mp4(): string {
		return "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat("\0", 32);
	}

	private function jpegWithGps(): string {
		$img = imagecreatetruecolor(8, 8);
		ob_start();
		imagejpeg($img);
		$jpeg = (string)ob_get_clean();
		$payload = "Exif\0\0GPSLatitude=48.137 GPSLongitude=11.575 SerialNumber=SECRET123";
		$app1 = "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;
		return substr($jpeg, 0, 2) . $app1 . substr($jpeg, 2);
	}

	// --------------------------------------------------------------- tokens

	public function testTokenHasAtLeast256BitsAndIsBase64Url(): void {
		$a = ContributionService::newToken();
		$b = ContributionService::newToken();
		self::assertNotSame($a, $b);
		self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43,}$/', $a);
		self::assertSame(hash('sha256', $a), ContributionService::hashToken($a));
	}

	public function testOnlyTheHashIsUsedForLookup(): void {
		['token' => $token] = $this->enabled();
		$row = $this->links->findByCapsule(7);
		self::assertNotNull($row);
		self::assertSame(hash('sha256', $token), $row->getTokenHash());
		self::assertStringNotContainsString($token, (string)$row->getTokenHash());
		self::assertStringNotContainsString($token, (string)json_encode($row->getPasswordHash()));
	}

	// -------------------------------------------------------------- resolve

	public function testEveryUnusableLinkLooksTheSame(): void {
		['token' => $token] = $this->enabled();
		$messages = [];
		$attempt = function (string $t) use (&$messages): void {
			try {
				$this->service->resolve($t);
				self::fail('resolve() should have refused');
			} catch (CapsuleNotFoundException $e) {
				$messages[] = $e->getMessage();
			}
		};

		$attempt('');
		$attempt(str_repeat('a', 129));
		$attempt('not a token!');
		$attempt(ContributionService::newToken()); // unknown

		$this->service->disable('alice', 7);
		$attempt($token); // disabled

		$this->service->enable('alice', 7, null, 1);
		$fresh = basename((string)$this->service->status('alice', 7)['url']);
		$this->now += 2 * 86400;
		$attempt($fresh); // expired

		$this->now -= 2 * 86400;
		$this->capsules->rows[7]->setState(Capsule::STATE_SEALED);
		$attempt($fresh); // sealed

		$this->capsules->rows[7]->setState(Capsule::STATE_DRAFT);
		unset($this->capsules->rows[7]);
		$attempt($fresh); // capsule deleted

		self::assertCount(1, array_unique($messages), 'no oracle: one message for every reason');
	}

	public function testLinkOfAnotherOwnerIsRejected(): void {
		['token' => $token] = $this->enabled();
		$this->capsules->rows[7]->setOwnerId('mallory');
		$this->expectException(CapsuleNotFoundException::class);
		$this->service->resolve($token);
	}

	// ---------------------------------------------------------- enable/off

	public function testDefaultsAndClamping(): void {
		['status' => $s] = $this->enabled();
		self::assertSame($this->now + 30 * 86400, $s['expiresAt']);
		self::assertSame(50, $s['maxPending']);

		$s = $this->service->enable('alice', 7, null, 9999, 9999);
		self::assertSame($this->now + 365 * 86400, $s['expiresAt']);
		self::assertSame(200, $s['maxPending']);

		$s = $this->service->enable('alice', 7, null, 0, 0);
		self::assertSame($this->now + 86400, $s['expiresAt']);
		self::assertSame(1, $s['maxPending']);
	}

	public function testUpdatingAnActiveLinkKeepsTheTokenButReenablingIssuesANewOne(): void {
		['token' => $t1] = $this->enabled();
		$t2 = basename((string)$this->service->enable('alice', 7, 'secret', 10)['url']);
		self::assertSame($t1, $t2);

		$this->service->disable('alice', 7);
		self::assertFalse($this->service->status('alice', 7)['enabled']);
		self::assertNull($this->service->status('alice', 7)['url']);

		$t3 = basename((string)$this->service->enable('alice', 7)['url']);
		self::assertNotSame($t1, $t3);
		$this->expectException(CapsuleNotFoundException::class);
		$this->service->resolve($t1);
	}

	public function testPasswordRules(): void {
		$s = $this->service->enable('alice', 7, 'abcd');
		self::assertTrue($s['hasPassword']);
		$s = $this->service->enable('alice', 7, null);
		self::assertTrue($s['hasPassword'], 'null keeps the password');
		$s = $this->service->enable('alice', 7, '');
		self::assertFalse($s['hasPassword'], 'empty string removes it');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->enable('alice', 7, 'abc');
	}

	public function testOnlyDraftsAndOnlyTheOwner(): void {
		try {
			$this->service->enable('bob', 7);
			self::fail('bob does not own the capsule');
		} catch (CapsuleNotFoundException) {
			self::assertTrue(true);
		}
		$this->capsules->rows[7]->setState(Capsule::STATE_SEALED);
		$this->expectException(SealedException::class);
		$this->service->enable('alice', 7);
	}

	// --------------------------------------------------------------- submit

	public function testValidContributionIsStoredAsPending(): void {
		['token' => $token] = $this->enabled();
		$c = $this->service->submit($token, null, "  Anna\n  Rossi ", "Hello\r\nworld", [$this->png()]);
		self::assertSame('Anna Rossi', $c->getDisplayName());
		self::assertSame("Hello\nworld", $c->getBody());
		self::assertCount(1, $c->files());
		self::assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $c->files()[0]['name']);
		self::assertSame('image/png', $c->files()[0]['mime']);
		self::assertCount(1, $this->contribs->rows);
		self::assertCount(1, $this->storage->files);
	}

	public function testPasswordProtectedLink(): void {
		['token' => $token] = $this->enabled('letmein');
		foreach ([null, '', 'wrong'] as $pw) {
			try {
				$this->service->submit($token, $pw, 'Anna', 'hi', []);
				self::fail('should require the password');
			} catch (ContributionException $e) {
				self::assertSame(ContributionException::PASSWORD, $e->reason);
			}
		}
		$this->service->submit($token, 'letmein', 'Anna', 'hi', []);
		self::assertCount(1, $this->contribs->rows);
	}

	/** @return array<string, array{0: string, 1: string, 2: int, 3: string}> */
	public static function invalidInputs(): array {
		return [
			'no name' => ['  ', 'hi', 0, ContributionException::NAME_REQUIRED],
			'name too long' => [str_repeat('a', 61), 'hi', 0, ContributionException::NAME_TOO_LONG],
			'text too long' => ['Anna', str_repeat('x', 2001), 0, ContributionException::TEXT_TOO_LONG],
			'nothing' => ['Anna', '   ', 0, ContributionException::EMPTY],
		];
	}

	#[DataProvider('invalidInputs')]
	public function testRejectsInvalidInput(string $name, string $text, int $photos, string $reason): void {
		['token' => $token] = $this->enabled();
		try {
			$this->service->submit($token, null, $name, $text, array_fill(0, $photos, $this->png()));
			self::fail('should be refused');
		} catch (ContributionException $e) {
			self::assertSame($reason, $e->reason);
		}
		self::assertCount(0, $this->contribs->rows);
	}

	public function testLimitsAreInclusive(): void {
		['token' => $token] = $this->enabled();
		$this->service->submit($token, null, str_repeat('n', 60), str_repeat('é', 2000), array_fill(0, 5, $this->png()));
		self::assertCount(1, $this->contribs->rows);
		self::assertCount(5, $this->storage->files);
	}

	public function testTooManyPhotos(): void {
		['token' => $token] = $this->enabled();
		$this->expectException(ContributionException::class);
		$this->expectExceptionMessage('Too many photos');
		$this->service->submit($token, null, 'Anna', 'hi', array_fill(0, 6, $this->png()));
	}

	public function testOversizedVideoIsRefusedBeforeAnythingIsWritten(): void {
		['token' => $token] = $this->enabled();
		$path = tempnam(sys_get_temp_dir(), 'chronos-video-');
		self::assertIsString($path);
		try {
			$handle = fopen($path, 'wb');
			self::assertIsResource($handle);
			fwrite($handle, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom");
			ftruncate($handle, ContributionService::MAX_VIDEO_BYTES + 1);
			fclose($handle);
			try {
				$this->service->submit($token, null, 'Anna', 'hi', [['path' => $path, 'size' => filesize($path)]]);
				self::fail('should be refused');
			} catch (ContributionException $e) {
				self::assertSame(ContributionException::VIDEO_TOO_LARGE, $e->reason);
			}
		} finally {
			@unlink($path);
		}
		self::assertSame(0, $this->storage->writes);
	}

	public function testVideoBytesAndStreamedUploadsAreKeptAndApprovedAsVideos(): void {
		['token' => $token] = $this->enabled();
		$bytes = $this->mp4();
		$path = tempnam(sys_get_temp_dir(), 'chronos-video-');
		self::assertIsString($path);
		file_put_contents($path, $bytes);
		try {
			$c = $this->service->submit($token, null, 'Anna', 'Auguri!', [
				$bytes,
				['path' => $path, 'size' => strlen($bytes)],
				$this->png(),
			]);
		} finally {
			@unlink($path);
		}
		$files = $c->files();
		self::assertCount(3, $files);
		self::assertSame('video/mp4', $files[0]['mime']);
		self::assertSame('video/mp4', $files[1]['mime']);
		self::assertSame('image/png', $files[2]['mime']);
		self::assertStringEndsWith('.mp4', $files[0]['name']);
		self::assertSame($bytes, $this->storage->files[$files[0]['name']], 'video is stored untouched');
		self::assertSame($bytes, $this->storage->files[$files[1]['name']], 'streamed video is stored untouched');

		$status = $this->service->status('alice', 7);
		self::assertSame('video', $status['pending'][0]['photos'][0]['kind']);
		self::assertSame('video', $status['pending'][0]['photos'][1]['kind']);
		self::assertSame('photo', $status['pending'][0]['photos'][2]['kind']);

		$kinds = [];
		$mimes = [];
		$this->capsuleService->expects(self::exactly(3))->method('addStreamItem')
			->willReturnCallback(function (string $u, int $id, array $data, $stream) use (&$kinds, &$mimes): CapsuleItem {
				$kinds[] = $data['kind'];
				$mimes[] = $data['mime'];
				self::assertNotSame('', stream_get_contents($stream));
				$item = new CapsuleItem();
				$item->setId(count($kinds));
				return $item;
			});
		$this->capsuleService->expects(self::once())->method('appendToLetter')->willReturn(new CapsuleItem());
		$result = $this->service->approve('alice', 7, (int)$c->getId());
		self::assertSame(['video', 'video', 'file'], $kinds);
		self::assertSame(['video/mp4', 'video/mp4', 'image/png'], $mimes);
		self::assertSame(['photos' => 3, 'letter' => true], $result);
	}

	public function testAtMostTwoVideosAndFivePhotos(): void {
		['token' => $token] = $this->enabled();
		$videos = array_fill(0, 3, $this->mp4());
		try {
			$this->service->submit($token, null, 'Anna', 'hi', $videos);
			self::fail('should be refused');
		} catch (ContributionException $e) {
			self::assertSame(ContributionException::TOO_MANY_VIDEOS, $e->reason);
		}
		self::assertSame(0, $this->storage->writes);
	}

	public function testOversizedPhotoIsRefusedBeforeAnythingIsWritten(): void {
		['token' => $token] = $this->enabled();
		try {
			$this->service->submit($token, null, 'Anna', 'hi', [$this->png(), str_repeat('A', ContributionService::MAX_FILE_BYTES + 1)]);
			self::fail('should be refused');
		} catch (ContributionException $e) {
			self::assertSame(ContributionException::FILE_TOO_LARGE, $e->reason);
		}
		self::assertSame(0, $this->storage->writes);
	}

	/** @return array<string, array{0: string}> */
	public static function notImages(): array {
		return [
			'plain text' => ['hello world'],
			'html as jpg' => ["<html><script>alert(1)</script></html>"],
			'php' => ['<?php system($_GET["c"]); ?>'],
			'svg' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
			'png header then garbage' => ["\x89PNG\r\n\x1a\n" . str_repeat("\0", 40)],
			'empty' => [''],
			'pdf' => ["%PDF-1.4\n1 0 obj\n<<>>\nendobj\n"],
		];
	}

	#[DataProvider('notImages')]
	public function testNonImagesAreRefused(string $bytes): void {
		['token' => $token] = $this->enabled();
		try {
			$this->service->submit($token, null, 'Anna', 'hi', [$bytes]);
			self::fail('should be refused');
		} catch (ContributionException $e) {
			self::assertContains($e->reason, [ContributionException::NOT_IMAGE, ContributionException::IMAGE_TOO_BIG]);
		}
		self::assertSame(0, $this->storage->writes);
	}

	public function testExifIsStrippedByReencoding(): void {
		['token' => $token] = $this->enabled();
		$original = $this->jpegWithGps();
		self::assertStringContainsString('GPSLatitude', $original);
		$c = $this->service->submit($token, null, 'Anna', '', [$original]);
		$stored = $this->storage->files[$c->files()[0]['name']];
		self::assertStringNotContainsString('GPSLatitude', $stored);
		self::assertStringNotContainsString('SECRET123', $stored);
		self::assertStringNotContainsString('Exif', $stored);
		self::assertSame(IMAGETYPE_JPEG, getimagesizefromstring($stored)[2]);
	}

	public function testTrailingPayloadIsDroppedByReencoding(): void {
		['token' => $token] = $this->enabled();
		$c = $this->service->submit($token, null, 'Anna', '', [$this->png() . '<?php evil(); ?>']);
		self::assertStringNotContainsString('evil', $this->storage->files[$c->files()[0]['name']]);
	}

	public function testPendingLimit(): void {
		['token' => $token] = $this->enabled(null, null, 2);
		$this->service->submit($token, null, 'A', 'one', []);
		$this->service->submit($token, null, 'B', 'two', []);
		try {
			$this->service->submit($token, null, 'C', 'three', []);
			self::fail('limit reached');
		} catch (ContributionException $e) {
			self::assertSame(ContributionException::FULL, $e->reason);
		}
		self::assertCount(2, $this->contribs->rows);
	}

	public function testStorageFailureRollsBackAlreadyWrittenPhotos(): void {
		['token' => $token] = $this->enabled();
		$this->storage->failOnWrite = '2';
		try {
			$this->service->submit($token, null, 'Anna', 'hi', [$this->png(), $this->png(5, 5)]);
			self::fail('quota');
		} catch (ContributionException $e) {
			self::assertSame(ContributionException::QUOTA, $e->reason);
		}
		self::assertCount(0, $this->storage->files, 'no orphan files');
		self::assertCount(0, $this->contribs->rows);
	}

	public function testSubmitAfterSealOrExpiryIsNotAvailable(): void {
		['token' => $token] = $this->enabled();
		$this->capsules->rows[7]->setState(Capsule::STATE_SEALED);
		$this->expectException(CapsuleNotFoundException::class);
		$this->service->submit($token, null, 'Anna', 'hi', []);
	}

	public function testOwnerGetsAtMostOneNotificationPerDay(): void {
		['token' => $token] = $this->enabled();
		$this->service->submit($token, null, 'A', 'one', []);
		$this->service->submit($token, null, 'B', 'two', []);
		$this->now += 3600;
		$this->service->submit($token, null, 'C', 'three', []);
		self::assertSame(1, $this->notifications);
		$this->now += 86400;
		$this->service->submit($token, null, 'D', 'four', []);
		self::assertSame(2, $this->notifications);
	}

	// ------------------------------------------------------ approve/reject

	public function testApproveTurnsContributionIntoCapsuleItems(): void {
		['token' => $token] = $this->enabled();
		$c = $this->service->submit($token, null, 'Anna', 'Auguri!', [$this->png(), $this->png(5, 5)]);
		$fileNames = array_column($c->files(), 'name');

		$names = [];
		$this->capsuleService->expects(self::exactly(2))->method('addStreamItem')
			->willReturnCallback(function (string $u, int $id, array $data, $stream) use (&$names): CapsuleItem {
				self::assertSame('alice', $u);
				self::assertSame('file', $data['kind']);
				self::assertSame('image/png', $data['mime']);
				self::assertNotSame('', stream_get_contents($stream));
				$names[] = $data['name'];
				$item = new CapsuleItem();
				$item->setId(count($names));
				return $item;
			});
		$this->capsuleService->expects(self::once())->method('appendToLetter')
			->with('alice', 7, "— Anna\nAuguri!")->willReturn(new CapsuleItem());

		$result = $this->service->approve('alice', 7, (int)$c->getId());

		self::assertSame(['Anna - 1.png', 'Anna - 2.png'], $names);
		self::assertSame(['photos' => 2, 'letter' => true], $result);
		self::assertCount(0, $this->contribs->rows, 'pending row is gone');
		self::assertSame($fileNames, $this->storage->discarded, 'pending files are gone');
	}

	public function testFailedApproveLeavesEverythingPendingAndRollsBackItems(): void {
		['token' => $token] = $this->enabled();
		$c = $this->service->submit($token, null, 'Anna', 'text', [$this->png()]);
		$item = new CapsuleItem();
		$item->setId(55);
		$this->capsuleService->method('addStreamItem')->willReturn($item);
		$this->capsuleService->method('appendToLetter')->willThrowException(new \RuntimeException('vault down'));
		$this->capsuleService->expects(self::once())->method('deleteItem')->with('alice', 7, 55);

		try {
			$this->service->approve('alice', 7, (int)$c->getId());
			self::fail('should bubble up');
		} catch (\RuntimeException) {
			self::assertTrue(true);
		}
		self::assertCount(1, $this->contribs->rows);
		self::assertSame([], $this->storage->discarded);
	}

	public function testApproveRefusesWhenCapsuleWouldOverflow(): void {
		['token' => $token] = $this->enabled();
		$c = $this->service->submit($token, null, 'Anna', '', [$this->png()]);
		$this->items->count = CapsuleService::MAX_ITEMS;
		$this->expectException(ContributionException::class);
		$this->service->approve('alice', 7, (int)$c->getId());
	}

	public function testApproveAfterSealingIsRefused(): void {
		['token' => $token] = $this->enabled();
		$c = $this->service->submit($token, null, 'Anna', 'hi', []);
		$this->capsules->rows[7]->setState(Capsule::STATE_SEALED);
		$this->expectException(SealedException::class);
		$this->service->approve('alice', 7, (int)$c->getId());
	}

	public function testRejectDeletesRowAndFiles(): void {
		['token' => $token] = $this->enabled();
		$c = $this->service->submit($token, null, 'Anna', 'hi', [$this->png()]);
		$name = $c->files()[0]['name'];
		$this->service->reject('alice', 7, (int)$c->getId());
		self::assertCount(0, $this->contribs->rows);
		self::assertSame([$name], $this->storage->discarded);
		self::assertArrayNotHasKey($name, $this->storage->files);
	}

	public function testOtherUsersCannotReviewAndUnknownIdsAre404(): void {
		['token' => $token] = $this->enabled();
		$c = $this->service->submit($token, null, 'Anna', 'hi', []);
		foreach ([['bob', 7, (int)$c->getId()], ['alice', 7, 999], ['alice', 8, (int)$c->getId()]] as [$u, $cap, $id]) {
			try {
				$this->service->reject($u, $cap, $id);
				self::fail('must be refused');
			} catch (CapsuleNotFoundException) {
				self::assertTrue(true);
			}
		}
		self::assertCount(1, $this->contribs->rows);
	}

	// ---------------------------------------------------------- text rules

	public function testNameAndTextNormalisation(): void {
		self::assertSame('Anna Rossi', ContributionService::normalizeName("Anna\u{202E}\n\tRossi\0"));
		self::assertSame("a\nb", ContributionService::normalizeText("a\r\nb\u{200B}"));
		self::assertSame("a\n\n\nb", ContributionService::normalizeText("a\n\n\n\n\n\nb"));
		self::assertSame('<b>x</b>', ContributionService::normalizeText('<b>x</b>'), 'stored verbatim, escaped on output');
		self::assertTrue(mb_check_encoding(ContributionService::normalizeName("\xC3\x28"), 'UTF-8'), 'invalid utf-8 never reaches the database');
	}

	public function testOccasionIsExposedToOwnerAndPublicPage(): void {
		$this->capsules->rows[7]->setOccasion('wedding');
		['token' => $token] = $this->enabled();
		self::assertSame('wedding', $this->service->status('alice', 7)['occasion']);
		self::assertSame('wedding', $this->service->publicInfo($token)['occasion']);
	}

	public function testItemNamesCannotEscapeAFolder(): void {
		self::assertSame('x---y - 1.jpg', ContributionService::itemName('x/../y', 1, 'image/jpeg'));
		self::assertSame('Guest - 2.webp', ContributionService::itemName('', 2, 'image/webp'));
	}
}
