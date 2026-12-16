<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Db\Capsule;
use OCA\Chronos\Db\CapsuleItemMapper;
use OCA\Chronos\Db\CapsuleMapper;
use OCA\Chronos\Db\Contribution;
use OCA\Chronos\Db\ContributionLink;
use OCA\Chronos\Db\ContributionLinkMapper;
use OCA\Chronos\Db\ContributionMapper;
use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\Exception\ContributionException;
use OCA\Chronos\Exception\SealedException;
use OCA\Chronos\Notification\Notifier;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Notification\IManager as INotificationManager;
use OCP\Security\ICrypto;
use Psr\Log\LoggerInterface;

/**
 * "Collect memories": a draft capsule can expose one public contribution link.
 *
 * Trust model
 *  - The token (256 bit, base64url) is the only credential of a contributor.
 *    Only its SHA-256 is used for lookup; a copy encrypted with the instance
 *    secret lets the owner (and only the owner) copy the link again.
 *  - A link only ever *adds pending rows*. It can read nothing and change
 *    nothing of the capsule. Content becomes part of the capsule only when the
 *    owner approves it, and is then sealed like every other item.
 *  - Every way a link can be unusable (unknown, disabled, expired, capsule
 *    sealed or deleted, owner mismatch) raises the same CapsuleNotFoundException
 *    so the public side cannot tell them apart.
 */
class ContributionService {
	public const MAX_NAME = 60;
	public const MAX_TEXT = 2000;
	public const MAX_FILES = 5;
	public const MAX_VIDEOS = 2;
	public const MAX_FILE_BYTES = 15 * 1024 * 1024;
	public const MAX_VIDEO_BYTES = 100 * 1024 * 1024;
	/** Pending photos and videos per capsule, so one link cannot fill an owner's disk. */
	public const MAX_PENDING_BYTES = 1024 * 1024 * 1024;
	public const DEFAULT_DAYS = 30;
	public const MAX_DAYS = 365;
	public const DEFAULT_MAX_PENDING = 50;
	public const MAX_MAX_PENDING = 200;
	public const NOTIFY_INTERVAL = 86400;

	public function __construct(
		private ContributionLinkMapper $links,
		private ContributionMapper $contributions,
		private ContributionStorage $storage,
		private CapsuleMapper $capsules,
		private CapsuleItemMapper $items,
		private CapsuleService $capsuleService,
		private ITimeFactory $time,
		private ICrypto $crypto,
		private IURLGenerator $urlGenerator,
		private IUserManager $userManager,
		private INotificationManager $notifications,
		private LoggerInterface $logger,
	) {
	}

	// ---------------------------------------------------------------- owner

	/**
	 * @return array<string, mixed>
	 */
	public function status(string $userId, int $capsuleId): array {
		$capsule = $this->capsuleService->getOwned($userId, $capsuleId);
		$now = $this->time->getTime();
		$link = $this->links->findByCapsule($capsuleId);
		$draft = $capsule->getState() === Capsule::STATE_DRAFT;
		$active = $link !== null && $draft && $link->isActive($now);

		$pending = [];
		foreach ($this->contributions->findByCapsule($capsuleId) as $contribution) {
			$pending[] = $this->clientArray($contribution);
		}

		return [
			'available' => $draft,
			'occasion' => $capsule->getOccasion(),
			'enabled' => $active,
			'expired' => $link !== null && $link->getEnabled() === true && $link->getExpiresAt() <= $now,
			'url' => $active ? $this->urlFor($link) : null,
			'expiresAt' => $link?->getExpiresAt(),
			'maxPending' => $link?->getMaxPending() ?? self::DEFAULT_MAX_PENDING,
			'hasPassword' => $link?->getPasswordHash() !== null,
			'pending' => $pending,
			'pendingCount' => count($pending),
			'limits' => [
				'name' => self::MAX_NAME,
				'text' => self::MAX_TEXT,
				'files' => self::MAX_FILES,
				'fileBytes' => self::MAX_FILE_BYTES,
				'videos' => self::MAX_VIDEOS,
				'videoBytes' => self::MAX_VIDEO_BYTES,
				'defaultDays' => self::DEFAULT_DAYS,
				'maxDays' => self::MAX_DAYS,
				'defaultMaxPending' => self::DEFAULT_MAX_PENDING,
				'maxMaxPending' => self::MAX_MAX_PENDING,
			],
		];
	}

	/**
	 * Turns the link on, or updates an active one. Turning it on after it was
	 * off or expired always issues a fresh token, so an old leaked link stays dead.
	 *
	 * @param string|null $password null keeps the current one, '' removes it
	 * @return array<string, mixed>
	 */
	public function enable(string $userId, int $capsuleId, ?string $password = null, ?int $days = null, ?int $maxPending = null): array {
		$capsule = $this->capsuleService->getOwned($userId, $capsuleId);
		if ($capsule->getState() !== Capsule::STATE_DRAFT) {
			throw new SealedException('Memories can only be collected for a draft capsule');
		}
		if ($password !== null && $password !== '' && mb_strlen($password) < 4) {
			throw new \InvalidArgumentException('The password must have at least 4 characters');
		}
		if ($password !== null && mb_strlen($password) > 200) {
			throw new \InvalidArgumentException('The password is too long');
		}

		$now = $this->time->getTime();
		$link = $this->links->findByCapsule($capsuleId);
		$fresh = $link === null || !$link->isActive($now);

		if ($link === null) {
			$link = new ContributionLink();
			$link->setCapsuleId($capsuleId);
			$link->setCreatedAt($now);
		}
		$link->setOwnerId($userId);

		if ($fresh) {
			$token = self::newToken();
			$link->setTokenHash(self::hashToken($token));
			$link->setTokenEnc($this->crypto->encrypt($token));
			$link->setEnabled(true);
			$link->setLastNotifiedAt(null);
			if ($password === null) {
				$link->setPasswordHash(null);
			}
		}
		if ($fresh || $days !== null) {
			$link->setExpiresAt($now + self::clamp($days ?? self::DEFAULT_DAYS, 1, self::MAX_DAYS) * 86400);
		}
		if ($fresh || $maxPending !== null) {
			$link->setMaxPending(self::clamp($maxPending ?? self::DEFAULT_MAX_PENDING, 1, self::MAX_MAX_PENDING));
		}
		if ($password !== null) {
			$link->setPasswordHash($password === '' ? null : password_hash($password, PASSWORD_ARGON2ID));
		}
		$link->setUpdatedAt($now);

		if ($link->getId() === null) {
			$this->links->insert($link);
		} else {
			$this->links->update($link);
		}
		return $this->status($userId, $capsuleId);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function disable(string $userId, int $capsuleId): array {
		$this->capsuleService->getOwned($userId, $capsuleId);
		$link = $this->links->findByCapsule($capsuleId);
		if ($link !== null && $link->getEnabled() === true) {
			$link->setEnabled(false);
			$link->setUpdatedAt($this->time->getTime());
			$this->links->update($link);
		}
		return $this->status($userId, $capsuleId);
	}

	/**
	 * Approved text is appended to the capsule's letter under the contributor's
	 * name; photos become normal image items named after the contributor. Both
	 * are ordinary capsule content from here on, encrypted when the capsule is
	 * sealed. The pending copy is deleted afterwards.
	 *
	 * @return array{photos: int, letter: bool}
	 */
	public function approve(string $userId, int $capsuleId, int $contributionId): array {
		$capsule = $this->capsuleService->getOwned($userId, $capsuleId);
		if ($capsule->getState() !== Capsule::STATE_DRAFT) {
			throw new SealedException('A sealed capsule is sealed');
		}
		$contribution = $this->contributions->findOne($capsuleId, $contributionId);
		if ($contribution === null) {
			throw new CapsuleNotFoundException('Contribution not found');
		}

		$files = $contribution->files();
		if ($this->items->countByCapsule($capsuleId) + count($files) > CapsuleService::MAX_ITEMS) {
			throw new ContributionException(ContributionException::CAPACITY, 'A capsule holds at most ' . CapsuleService::MAX_ITEMS . ' items');
		}

		$created = [];
		$letter = false;
		try {
			$number = 0;
			foreach ($files as $file) {
				$node = $this->storage->find($userId, $capsuleId, $file['name']);
				if ($node === null) {
					continue;
				}
				$stream = $node->fopen('r');
				if (!is_resource($stream)) {
					continue;
				}
				$number++;
				try {
					$item = $this->capsuleService->addStreamItem($userId, $capsuleId, [
						'name' => self::itemName($contribution->getDisplayName(), $number, $file['mime']),
						'mime' => $file['mime'],
						'kind' => ContributionMedia::isVideoMime($file['mime']) ? 'video' : 'file',
						'size' => $file['size'],
					], $stream);
				} finally {
					if (is_resource($stream)) {
						fclose($stream);
					}
				}
				$created[] = (int)$item->getId();
			}

			$body = trim((string)$contribution->getBody());
			if ($body !== '') {
				$this->capsuleService->appendToLetter($userId, $capsuleId, '— ' . $contribution->getDisplayName() . "\n" . $body);
				$letter = true;
			}
		} catch (\Throwable $e) {
			foreach ($created as $itemId) {
				try {
					$this->capsuleService->deleteItem($userId, $capsuleId, $itemId);
				} catch (\Throwable) {
					// best effort rollback
				}
			}
			throw $e;
		}

		$this->contributions->delete($contribution);
		foreach ($files as $file) {
			$this->storage->discard($userId, $capsuleId, $file['name']);
		}
		return ['photos' => count($created), 'letter' => $letter];
	}

	/**
	 * Deletes the contribution and its files for good.
	 */
	public function reject(string $userId, int $capsuleId, int $contributionId): void {
		$this->capsuleService->getOwned($userId, $capsuleId);
		$contribution = $this->contributions->findOne($capsuleId, $contributionId);
		if ($contribution === null) {
			throw new CapsuleNotFoundException('Contribution not found');
		}
		foreach ($contribution->files() as $file) {
			$this->storage->discard($userId, $capsuleId, $file['name']);
		}
		$this->contributions->delete($contribution);
	}

	/**
	 * Owner-side lookup of one pending photo (for the review list).
	 */
	public function pendingFile(string $userId, int $capsuleId, int $contributionId, int $index): array {
		$this->capsuleService->getOwned($userId, $capsuleId);
		$contribution = $this->contributions->findOne($capsuleId, $contributionId);
		$files = $contribution?->files() ?? [];
		if ($contribution === null || !isset($files[$index])) {
			throw new CapsuleNotFoundException('Photo not found');
		}
		$node = $this->storage->find($userId, $capsuleId, $files[$index]['name']);
		if ($node === null) {
			throw new CapsuleNotFoundException('Photo not found');
		}
		return ['file' => $node, 'mime' => $files[$index]['mime']];
	}

	// --------------------------------------------------------------- public

	/**
	 * @return array{link: ContributionLink, capsule: Capsule}
	 * @throws CapsuleNotFoundException for every unusable link, without saying why
	 */
	public function resolve(string $token): array {
		$unavailable = new CapsuleNotFoundException('Not available');
		$token = trim($token);
		if ($token === '' || strlen($token) > 128 || preg_match('/^[A-Za-z0-9_-]+$/', $token) !== 1) {
			throw $unavailable;
		}
		$link = $this->links->findByTokenHash(self::hashToken($token));
		if ($link === null || !$link->isActive($this->time->getTime())) {
			throw $unavailable;
		}
		$capsule = $this->capsules->findById($link->getCapsuleId());
		if ($capsule === null
			|| $capsule->getState() !== Capsule::STATE_DRAFT
			|| $capsule->getOwnerId() !== $link->getOwnerId()) {
			throw $unavailable;
		}
		return ['link' => $link, 'capsule' => $capsule];
	}

	/**
	 * What the contributor page may know: whom the capsule is for and the limits.
	 *
	 * @return array<string, mixed>
	 */
	public function publicInfo(string $token): array {
		['link' => $link, 'capsule' => $capsule] = $this->resolve($token);
		$owner = $this->userManager->get($capsule->getOwnerId());
		return [
			'title' => $capsule->getTitle(),
			'owner' => $owner !== null ? $owner->getDisplayName() : $capsule->getOwnerId(),
			'occasion' => $capsule->getOccasion(),
			'requiresPassword' => $link->getPasswordHash() !== null,
			'expiresAt' => $link->getExpiresAt(),
			'limits' => [
				'name' => self::MAX_NAME,
				'text' => self::MAX_TEXT,
				'files' => self::MAX_FILES,
				'fileBytes' => self::MAX_FILE_BYTES,
				'videos' => self::MAX_VIDEOS,
				'videoBytes' => self::MAX_VIDEO_BYTES,
			],
		];
	}

	/**
	 * @param list<string|array{path: string, size?: int}> $photos raw bytes or temp file paths of every uploaded photo or video
	 * @throws CapsuleNotFoundException when the link is not usable
	 * @throws ContributionException when the contribution is refused
	 */
	public function submit(string $token, ?string $password, string $name, string $text, array $photos): Contribution {
		['link' => $link, 'capsule' => $capsule] = $this->resolve($token);

		$hash = $link->getPasswordHash();
		if ($hash !== null && ($password === null || $password === '' || !password_verify($password, $hash))) {
			throw new ContributionException(ContributionException::PASSWORD, 'Wrong password');
		}

		$name = self::normalizeName($name);
		if ($name === '') {
			throw new ContributionException(ContributionException::NAME_REQUIRED, 'Please tell us your name');
		}
		if (mb_strlen($name) > self::MAX_NAME) {
			throw new ContributionException(ContributionException::NAME_TOO_LONG, 'The name is too long');
		}
		$text = self::normalizeText($text);
		if (mb_strlen($text) > self::MAX_TEXT) {
			throw new ContributionException(ContributionException::TEXT_TOO_LONG, 'The message is too long');
		}
		$entries = array_values($photos);
		if (count($entries) > self::MAX_FILES + self::MAX_VIDEOS) {
			throw new ContributionException(ContributionException::TOO_MANY_FILES, 'Too many photos or videos');
		}
		if ($text === '' && $entries === []) {
			throw new ContributionException(ContributionException::EMPTY, 'Write a message or add a photo or video');
		}

		$capsuleId = (int)$capsule->getId();
		$existing = $this->contributions->findByCapsule($capsuleId);
		if (count($existing) >= $link->getMaxPending()) {
			throw new ContributionException(ContributionException::FULL, 'This memory box is full for now');
		}
		$pendingBytes = 0;
		foreach ($existing as $row) {
			foreach ($row->files() as $file) {
				$pendingBytes += $file['size'];
			}
		}

		// Inspect and clean everything before anything is written.
		$prepared = [];
		$images = 0;
		$videos = 0;
		foreach ($entries as $entry) {
			if (is_array($entry) && isset($entry['path']) && is_string($entry['path'])) {
				$path = $entry['path'];
				if (!is_file($path)) {
					throw new ContributionException(ContributionException::UPLOAD, 'The upload failed');
				}
				$size = (int)filesize($path);
				if (ContributionMedia::looksLikeVideoFile($path)) {
					if ($size > self::MAX_VIDEO_BYTES) {
						throw new ContributionException(ContributionException::VIDEO_TOO_LARGE, 'A video is larger than 100 MB');
					}
					$info = ContributionMedia::inspectPath($path, $size);
					$videos++;
					$pendingBytes += $size;
					$prepared[] = ['source' => 'path', 'path' => $path, 'size' => $size, 'bytes' => '', 'info' => $info];
					continue;
				}
				if ($size > self::MAX_FILE_BYTES) {
					throw new ContributionException(ContributionException::FILE_TOO_LARGE, 'A photo is larger than 15 MB');
				}
				$bytes = file_get_contents($path);
				if ($bytes === false) {
					throw new ContributionException(ContributionException::UPLOAD, 'The upload failed');
				}
			} elseif (is_string($entry)) {
				$bytes = $entry;
			} else {
				throw new ContributionException(ContributionException::UPLOAD, 'The upload failed');
			}
			$looksVideo = ContributionMedia::looksLikeVideoBytes($bytes);
			if (!$looksVideo && strlen($bytes) > self::MAX_FILE_BYTES) {
				throw new ContributionException(ContributionException::FILE_TOO_LARGE, 'A photo is larger than 15 MB');
			}
			$info = ContributionMedia::inspect($bytes);
			if ($info['kind'] === 'video') {
				if (strlen($bytes) > self::MAX_VIDEO_BYTES) {
					throw new ContributionException(ContributionException::VIDEO_TOO_LARGE, 'A video is larger than 100 MB');
				}
				$videos++;
				$clean = ['bytes' => $bytes];
			} else {
				if (strlen($bytes) > self::MAX_FILE_BYTES) {
					throw new ContributionException(ContributionException::FILE_TOO_LARGE, 'A photo is larger than 15 MB');
				}
				$images++;
				$clean = ContributionMedia::sanitize($bytes, $info);
			}
			$pendingBytes += strlen($clean['bytes']);
			$prepared[] = ['source' => 'bytes', 'bytes' => $clean['bytes'], 'size' => strlen($clean['bytes']), 'info' => $info];
		}
		if ($images > self::MAX_FILES) {
			throw new ContributionException(ContributionException::TOO_MANY_FILES, 'Too many photos');
		}
		if ($videos > self::MAX_VIDEOS) {
			throw new ContributionException(ContributionException::TOO_MANY_VIDEOS, 'Too many videos');
		}
		if ($pendingBytes > self::MAX_PENDING_BYTES) {
			throw new ContributionException(ContributionException::FULL, 'This memory box is full for now');
		}

		$ownerId = $link->getOwnerId();
		$stored = [];
		try {
			foreach ($prepared as $photo) {
				if ($photo['source'] === 'path') {
					$stream = @fopen($photo['path'], 'rb');
					if (!is_resource($stream)) {
						throw new ContributionException(ContributionException::UPLOAD, 'The upload failed');
					}
					$fileName = $this->storage->writeStream($ownerId, $capsuleId, $stream, $photo['size'], $photo['info']['ext']);
					$stored[] = ['name' => $fileName, 'mime' => $photo['info']['mime'], 'size' => $photo['size']];
					continue;
				}
				$fileName = $this->storage->write($ownerId, $capsuleId, $photo['bytes'], $photo['info']['ext']);
				$stored[] = ['name' => $fileName, 'mime' => $photo['info']['mime'], 'size' => strlen($photo['bytes'])];
			}
			$contribution = new Contribution();
			$contribution->setCapsuleId($capsuleId);
			$contribution->setOwnerId($ownerId);
			$contribution->setDisplayName($name);
			$contribution->setBody($text === '' ? null : $text);
			$contribution->setFiles($stored);
			$contribution->setCreatedAt($this->time->getTime());
			$contribution = $this->contributions->insert($contribution);
		} catch (\Throwable $e) {
			foreach ($stored as $file) {
				$this->storage->discard($ownerId, $capsuleId, $file['name']);
			}
			throw $e;
		}

		$this->notifyOwner($link, $capsule);
		return $contribution;
	}

	// --------------------------------------------------------------- helpers

	public static function newToken(): string {
		return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
	}

	public static function hashToken(string $token): string {
		return hash('sha256', $token);
	}

	/**
	 * Names are one line of plain text: no control characters, no bidi
	 * overrides (they could make a name read backwards in the review list).
	 */
	public static function normalizeName(string $name): string {
		$name = self::cleanUtf8($name);
		$name = preg_replace('/[\r\n\t]+/u', ' ', $name) ?? '';
		$name = preg_replace('/\s{2,}/u', ' ', $name) ?? '';
		return trim($name);
	}

	public static function normalizeText(string $text): string {
		$text = self::cleanUtf8(str_replace(["\r\n", "\r"], "\n", $text));
		$text = preg_replace("/\n{4,}/u", "\n\n\n", $text) ?? '';
		return trim($text);
	}

	private static function cleanUtf8(string $value): string {
		if (!mb_check_encoding($value, 'UTF-8')) {
			$value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
		}
		// C0/C1 controls except \n and \t, bidi embeddings/overrides/isolates,
		// zero width space and byte order mark.
		$value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{0080}-\x{009F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{200B}\x{FEFF}]/u', '', $value) ?? '';
		return $value;
	}

	public static function itemName(string $contributor, int $number, string $mime): string {
		$ext = ContributionMedia::TYPES[$mime] ?? 'jpg';
		$who = trim(str_replace(['/', '\\', '"', '..'], '-', $contributor));
		return mb_substr($who !== '' ? $who : 'Guest', 0, 120) . ' - ' . $number . '.' . $ext;
	}

	public static function clamp(int $value, int $min, int $max): int {
		return max($min, min($max, $value));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function clientArray(Contribution $contribution): array {
		$photos = [];
		foreach ($contribution->files() as $index => $file) {
			$photos[] = [
				'index' => $index,
				'kind' => ContributionMedia::isVideoMime($file['mime']) ? 'video' : 'photo',
				'mime' => $file['mime'],
				'size' => $file['size'],
				'url' => $this->urlGenerator->linkToRoute('chronos.contribution.photo', [
					'id' => $contribution->getCapsuleId(),
					'contribId' => (int)$contribution->getId(),
					'index' => $index,
				]),
			];
		}
		return [
			'id' => (int)$contribution->getId(),
			'name' => $contribution->getDisplayName(),
			'text' => (string)$contribution->getBody(),
			'createdAt' => $contribution->getCreatedAt(),
			'photos' => $photos,
		];
	}

	private function urlFor(ContributionLink $link): ?string {
		$enc = $link->getTokenEnc();
		if ($enc === null || $enc === '') {
			return null;
		}
		try {
			$token = $this->crypto->decrypt($enc);
		} catch (\Throwable) {
			return null;
		}
		return $this->urlGenerator->linkToRouteAbsolute('chronos.publicContribute.page', ['token' => $token]);
	}

	/**
	 * At most one notification per capsule per day, whatever the traffic.
	 */
	private function notifyOwner(ContributionLink $link, Capsule $capsule): void {
		$now = $this->time->getTime();
		$last = $link->getLastNotifiedAt();
		if ($last !== null && $now - $last < self::NOTIFY_INTERVAL) {
			return;
		}
		try {
			$notification = $this->notifications->createNotification();
			$notification->setApp(Application::APP_ID)
				->setUser($link->getOwnerId())
				->setDateTime(new \DateTime('@' . $now))
				->setObject('contribution', (string)$capsule->getId())
				->setSubject(Notifier::SUBJECT_CONTRIBUTION, [
					'id' => (int)$capsule->getId(),
					'title' => $capsule->getTitle(),
				]);
			$this->notifications->notify($notification);
			$link->setLastNotifiedAt($now);
			$this->links->update($link);
		} catch (\Throwable $e) {
			$this->logger->debug('Chronos: Could not notify about a contribution: ' . $e->getMessage(), ['app' => Application::APP_ID]);
		}
	}
}
