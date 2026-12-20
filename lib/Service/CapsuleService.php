<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Capsule\Occasion;
use OCA\Chronos\Capsule\UnlockRule;
use OCA\Chronos\Db\Capsule;
use OCA\Chronos\Db\CapsuleItem;
use OCA\Chronos\Db\CapsuleItemMapper;
use OCA\Chronos\Db\CapsuleMapper;
use OCA\Chronos\Db\CapsuleRecipient;
use OCA\Chronos\Db\CapsuleRecipientMapper;
use OCA\Chronos\Db\ContributionLinkMapper;
use OCA\Chronos\Db\ContributionMapper;
use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\Exception\ForbiddenException;
use OCA\Chronos\Exception\SealedException;
use OCP\DB\Exception as DbException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException as FileNotFoundException;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

/**
 * Capsule lifecycle: draft → sealed → opened (or broken).
 *
 * Invariants enforced here (not in controllers):
 *  - content of a sealed capsule is unreachable until unlock_at, for everyone
 *  - only the owner may edit drafts, seal, or break a seal
 *  - breaking a seal is possible, recorded, and visibly marked
 *  - the server clock decides whether a capsule is open
 */
class CapsuleService {
	public const MAX_ITEMS = 200;
	public const MAX_ITEM_BYTES = 2 * 1024 * 1024 * 1024;

	public function __construct(
		private CapsuleMapper $capsules,
		private CapsuleItemMapper $items,
		private CapsuleRecipientMapper $recipients,
		private CapsuleVault $vault,
		private IRootFolder $rootFolder,
		private IURLGenerator $urlGenerator,
		private IUserManager $userManager,
		private ITimeFactory $time,
		private LoggerInterface $logger,
		private ContributionMapper $contributions,
		private ContributionLinkMapper $contributionLinks,
		private ContributionStorage $contributionStorage,
	) {
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function create(string $userId, array $data): Capsule {
		$now = $this->time->getTime();
		$capsule = new Capsule();
		$capsule->setOwnerId($userId);
		$capsule->setTitle($this->title($data['title'] ?? ''));
		$capsule->setCoverStyle((string)($data['coverStyle'] ?? 'wax'));
		$capsule->setOccasion(Occasion::normalize($data['occasion'] ?? null));
		$capsule->setState(Capsule::STATE_DRAFT);
		$capsule->setFormatVersion(Application::VAULT_FORMAT_VERSION);
		$capsule->setCreatedAt($now);
		$capsule->setUpdatedAt($now);

		$rule = $this->normalizeRule($data);
		$capsule->setUnlockRuleJson(json_encode($rule, JSON_UNESCAPED_UNICODE));
		$capsule->setUnlockAt(UnlockRule::toTimestamp($rule));
		$capsule->setUnlockTz((string)($rule['tz'] ?? 'UTC'));

		[$key, $envelope] = $this->vault->createKeyEnvelope();
		$capsule->setKeyEnvelope($envelope);

		$capsule = $this->capsules->insert($capsule);

		$this->replaceRecipients($capsule, $data['recipients'] ?? null);
		return $capsule;
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function update(string $userId, int $capsuleId, array $data): Capsule {
		$capsule = $this->getOwned($userId, $capsuleId);
		if ($capsule->getState() !== Capsule::STATE_DRAFT) {
			throw new SealedException('A sealed capsule is sealed: title, date and recipients cannot change anymore');
		}

		$now = $this->time->getTime();
		if (isset($data['title'])) {
			$capsule->setTitle($this->title($data['title']));
		}
		if (isset($data['coverStyle'])) {
			$capsule->setCoverStyle((string)$data['coverStyle']);
		}
		if (isset($data['occasion'])) {
			$capsule->setOccasion(Occasion::normalize($data['occasion']));
		}
		if (isset($data['unlockAt']) || isset($data['unlockRule']) || isset($data['tz'])) {
			$rule = $this->normalizeRule($data);
			$capsule->setUnlockRuleJson(json_encode($rule, JSON_UNESCAPED_UNICODE));
			$capsule->setUnlockAt(UnlockRule::toTimestamp($rule));
			$capsule->setUnlockTz((string)($rule['tz'] ?? 'UTC'));
		}
		if (array_key_exists('recipients', $data)) {
			$this->replaceRecipients($capsule, $data['recipients']);
		}

		$capsule->setUpdatedAt($now);
		return $this->capsules->update($capsule);
	}

	public function delete(string $userId, int $capsuleId): void {
		$capsule = $this->getOwned($userId, $capsuleId);
		$this->items->deleteByCapsule($capsuleId);
		$this->recipients->deleteByCapsule($capsuleId);
		// Pending contributions (and their photos in the owner's storage) go with the capsule.
		$this->contributionStorage->discardCapsule($userId, $capsuleId);
		$this->contributions->deleteByCapsule($capsuleId);
		$this->contributionLinks->deleteByCapsule($capsuleId);
		$this->vault->deleteCapsule($capsuleId);
		$this->capsules->delete($capsule);
		$this->logger->info('Chronos: Capsule {id} deleted by owner', ['id' => $capsuleId, 'app' => Application::APP_ID]);
	}

	public function getOwned(string $userId, int $capsuleId): Capsule {
		$capsule = $this->capsules->findByIdAndOwner($capsuleId, $userId);
		if ($capsule === null) {
			throw new CapsuleNotFoundException('Capsule not found');
		}
		return $capsule;
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	public function getDraft(string $userId, int $capsuleId, array $data): array {
		$capsule = $this->getOwned($userId, $capsuleId);
		$isDraft = $capsule->getState() === Capsule::STATE_DRAFT;

		return [
			'capsule' => array_merge($capsule->toClientArray($this->time->getTime()), ['role' => 'owner']),
			'items' => array_map(
				fn (CapsuleItem $item) => $this->itemPayload($capsule, $item, $isDraft),
				$this->items->findByCapsule($capsuleId)
			),
			'recipients' => array_map(static fn (CapsuleRecipient $r) => $r->toClientArray(), $this->recipients->findByCapsule($capsuleId)),
			'editable' => $isDraft,
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getOwnedDetail(string $userId, int $capsuleId): array {
		return $this->getDraft($userId, $capsuleId, []);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function listOwn(string $userId): array {
		$now = $this->time->getTime();
		return array_map(function (Capsule $capsule) use ($now): array {
			$data = $capsule->toClientArray($now);
			$data['role'] = 'owner';
			$data['itemCount'] = $this->items->countByCapsule($capsule->getId());
			$data['recipients'] = array_map(
				static fn (CapsuleRecipient $r) => $r->toClientArray(),
				$this->recipients->findByCapsule($capsule->getId())
			);
			return $data;
		}, $this->capsules->findByOwner($userId));
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function listIncoming(string $userId): array {
		$now = $this->time->getTime();
		return array_map(static function (Capsule $capsule) use ($now): array {
			$data = $capsule->toClientArray($now);
			$data['role'] = 'recipient';
			return $data;
		}, $this->capsules->findIncoming($userId));
	}

	/**
	 * @return array<string, mixed>
	 */
	public function itemPayload(Capsule $capsule, CapsuleItem $item, bool $unlocked): array {
		$payload = $item->toClientArray();
		$payload['downloadUrl'] = $this->urlGenerator->linkToRoute('chronos.capsule.downloadFile', [
			'id' => $capsule->getId(),
			'itemId' => $item->getId(),
		]);
		$payload['isLetter'] = $item->getKind() === CapsuleItem::KIND_LETTER;

		if ($unlocked && $item->getKind() === CapsuleItem::KIND_LETTER) {
			$payload['text'] = $this->vault->readString($capsule, $item->getVaultName());
		}
		return $payload;
	}

	public function addFileItem(string $userId, int $capsuleId, int $fileId, ?string $kind = null): CapsuleItem {
		$capsule = $this->getOwned($userId, $capsuleId);
		$this->assertDraft($capsule);
		$this->assertCapacity($capsuleId);

		$folder = $this->rootFolder->getUserFolder($userId);
		$node = $folder->getFirstNodeById($fileId);
		if (!$node instanceof File) {
			throw new CapsuleNotFoundException('File not found');
		}

		$stored = $this->vault->storeFile($capsuleId, $this->vault->getKey($capsule), $node);

		$item = new CapsuleItem();
		$item->setCapsuleId($capsuleId);
		$item->setKind($kind !== null ? $this->itemKind($kind) : $this->guessKind($node->getMimeType()));
		$item->setName($node->getName());
		$item->setMime($node->getMimeType());
		$item->setSize($stored['size']);
		$item->setVaultName($stored['vaultName']);
		$item->setChecksum($stored['checksum']);
		$item->setOriginalFileId($fileId);
		$item->setSort($this->items->nextSort($capsuleId));
		$item->setCreatedAt($this->time->getTime());

		$this->touch($capsule);
		return $this->items->insert($item);
	}

	/**
	 * Adds a letter (Markdown/plain text) or a browser recording.
	 *
	 * @param array<string, mixed> $data
	 */
	public function addContentItem(string $userId, int $capsuleId, array $data): CapsuleItem {
		$capsule = $this->getOwned($userId, $capsuleId);
		$this->assertDraft($capsule);
		$this->assertCapacity($capsuleId);

		$kind = $this->itemKind((string)($data['kind'] ?? 'letter'));
		$name = $this->title($data['name'] ?? ($kind === CapsuleItem::KIND_LETTER ? 'letter.md' : 'attachment.bin'));
		$mime = (string)($data['mime'] ?? ($kind === CapsuleItem::KIND_LETTER ? 'text/markdown' : 'application/octet-stream'));

		$content = $data['content'] ?? '';
		if (!is_string($content)) {
			throw new \InvalidArgumentException('content must be a string');
		}
		if (strlen($content) > self::MAX_ITEM_BYTES) {
			throw new \InvalidArgumentException('Attachment is too large');
		}

		if ($kind === CapsuleItem::KIND_LETTER) {
			$existing = null;
			foreach ($this->items->findByCapsule($capsuleId) as $item) {
				if ($item->getKind() === CapsuleItem::KIND_LETTER) {
					$existing = $item;
					break;
				}
			}
			if ($existing !== null) {
				$stored = $this->vault->storeString($capsuleId, $this->vault->getKey($capsule), $content, $existing->getVaultName());
				$existing->setSize($stored['size']);
				$existing->setChecksum($stored['checksum']);
				$existing->setName($name);
				$existing->setMime($mime);
				$this->touch($capsule);
				return $this->items->update($existing);
			}
		}

		$stored = $this->vault->storeString($capsuleId, $this->vault->getKey($capsule), $content);

		$item = new CapsuleItem();
		$item->setCapsuleId($capsuleId);
		$item->setKind($kind);
		$item->setName($name);
		$item->setMime($mime);
		$item->setSize(strlen($content));
		$item->setVaultName($stored['vaultName']);
		$item->setChecksum($stored['checksum']);
		$item->setSort($this->items->nextSort($capsuleId));
		$item->setCreatedAt($this->time->getTime());

		$this->touch($capsule);
		return $this->items->insert($item);
	}

	/**
	 * Adds a block of text to the end of the capsule's letter (creating the
	 * letter when there is none). Used when a contributed memory is approved.
	 */
	public function appendToLetter(string $userId, int $capsuleId, string $block): CapsuleItem {
		$capsule = $this->getOwned($userId, $capsuleId);
		$this->assertDraft($capsule);
		$existing = null;
		foreach ($this->items->findByCapsule($capsuleId) as $item) {
			if ($item->getKind() === CapsuleItem::KIND_LETTER) {
				$existing = $item;
				break;
			}
		}
		$current = $existing !== null ? $this->vault->readString($capsule, $existing->getVaultName()) : '';
		return $this->addContentItem($userId, $capsuleId, [
			'kind' => CapsuleItem::KIND_LETTER,
			'name' => $existing?->getName() ?? 'letter.md',
			'mime' => 'text/markdown',
			'content' => trim($current) === '' ? $block : rtrim($current) . "\n\n" . $block,
		]);
	}

	public function deleteItem(string $userId, int $capsuleId, int $itemId): void {
		$capsule = $this->getOwned($userId, $capsuleId);
		$this->assertDraft($capsule);
		$item = $this->items->findOne($capsuleId, $itemId);
		if ($item === null) {
			throw new CapsuleNotFoundException('Item not found');
		}
		$this->items->delete($item);
		$this->touch($capsule);
	}

	/**
	 * Stores an uploaded stream (browser recording, audio note, attachment).
	 *
	 * @param resource $stream
	 */
	public function addStreamItem(string $userId, int $capsuleId, array $data, $stream): CapsuleItem {
		$capsule = $this->getOwned($userId, $capsuleId);
		$this->assertDraft($capsule);
		$this->assertCapacity($capsuleId);

		$name = $this->title($data['name'] ?? 'attachment.bin');
		$stored = $this->vault->storeStream($capsuleId, $this->vault->getKey($capsule), $stream);

		$item = new CapsuleItem();
		$item->setCapsuleId($capsuleId);
		$item->setKind($this->itemKind((string)($data['kind'] ?? 'file')));
		$item->setName($name);
		$item->setMime((string)($data['mime'] ?? 'application/octet-stream'));
		$item->setSize((int)($data['size'] ?? 0) ?: (int)$stored['size']);
		$item->setVaultName($stored['vaultName']);
		$item->setChecksum($stored['checksum']);
		$item->setSort($this->items->nextSort($capsuleId));
		$item->setCreatedAt($this->time->getTime());

		$this->touch($capsule);
		return $this->items->insert($item);
	}

	public function findItem(Capsule $capsule, int $itemId): CapsuleItem {
		$item = $this->items->findOne((int)$capsule->getId(), $itemId);
		if ($item === null) {
			throw new CapsuleNotFoundException('Item not found');
		}
		return $item;
	}

	public function seal(string $userId, int $capsuleId, bool $confirm): Capsule {
		$capsule = $this->getOwned($userId, $capsuleId);
		if (!$confirm) {
			throw new \InvalidArgumentException('Sealing needs explicit confirmation');
		}
		if ($capsule->getState() !== Capsule::STATE_DRAFT) {
			throw new SealedException('Capsule is already sealed');
		}
		if ($this->contributions->countByCapsule($capsuleId) > 0) {
			throw new \InvalidArgumentException('Approve or reject the pending memories before sealing the capsule');
		}
		$items = $this->items->findByCapsule($capsuleId);
		if ($items === []) {
			throw new \InvalidArgumentException('A capsule needs at least one item before it can be sealed');
		}
		$now = $this->time->getTime();
		if ($capsule->getUnlockAt() <= $now) {
			throw new \InvalidArgumentException('The unlock date must be in the future');
		}

		// Vault completeness check before flipping the state: a capsule that
		// cannot be opened in 2043 is worse than a failed seal today.
		$key = $this->vault->getKey($capsule);
		foreach ($items as $item) {
			if ($item->getVaultName() === '' || !$this->vault->exists($capsuleId, $item->getVaultName())) {
				$this->logger->error('Chronos: Item {item} missing in vault for capsule {id}', ['item' => $item->getId(), 'id' => $capsuleId, 'app' => Application::APP_ID]);
				throw new SealedException('Capsule content is incomplete, cannot seal');
			}
		}

		$capsule->setState(Capsule::STATE_SEALED);
		$capsule->setSealedAt($now);
		$capsule->setUpdatedAt($now);
		$capsule->setVaultPath('vault/c' . $capsuleId);
		$capsule = $this->capsules->update($capsule);
		// The contribution link only works while the capsule is a draft.
		$this->contributionLinks->deleteByCapsule($capsuleId);

		$this->logger->info('Chronos: Capsule {id} sealed until {unlock}', [
			'id' => $capsuleId,
			'unlock' => gmdate('c', $capsule->getUnlockAt()),
			'app' => Application::APP_ID,
		]);
		unset($key);

		return $capsule;
	}

	/**
	 * Deliberately breaking a seal. Requires password confirmation at the
	 * controller level; logged with the acting user.
	 */
	public function breakSeal(string $userId, int $capsuleId): Capsule {
		$capsule = $this->getOwned($userId, $capsuleId);
		if ($capsule->getState() !== Capsule::STATE_SEALED) {
			throw new SealedException('Only a sealed capsule can be broken');
		}
		$now = $this->time->getTime();
		$capsule->setState(Capsule::STATE_BROKEN);
		$capsule->setOpenedAt($now);
		$capsule->setUpdatedAt($now);
		$capsule = $this->capsules->update($capsule);

		$this->logger->warning('Chronos: Seal broken on capsule {id} by {user}', [
			'id' => $capsuleId,
			'user' => $userId,
			'app' => Application::APP_ID,
		]);

		return $capsule;
	}

	/**
	 * Opens capsule contents for an internal user (owner or recipient).
	 *
	 * @return array<string, mixed>
	 */
	public function openForUser(string $userId, int $capsuleId): array {
		$capsule = $this->capsules->findById($capsuleId);
		if ($capsule === null) {
			throw new CapsuleNotFoundException('Capsule not found');
		}

		$isOwner = $capsule->getOwnerId() === $userId;
		$recipient = $this->recipients->findForUser($capsuleId, $userId);
		if (!$isOwner && $recipient === null) {
			throw new ForbiddenException('You are not a recipient of this capsule');
		}

		$now = $this->time->getTime();
		if ($capsule->getState() === Capsule::STATE_DRAFT) {
			if (!$isOwner) {
				throw new ForbiddenException('Draft capsules are private');
			}
		} elseif ($capsule->getState() === Capsule::STATE_SEALED) {
			if ($now < $capsule->getUnlockAt()) {
				throw new SealedException('This capsule is still sealed');
			}
			$capsule = $this->markOpened($capsule);
		} elseif ($capsule->getState() === Capsule::STATE_OPENED) {
			if ($now < $capsule->getUnlockAt()) {
				throw new SealedException('This capsule is still sealed');
			}
		}

		if ($recipient !== null && $recipient->getOpenedAt() === null) {
			$recipient->setOpenedAt($now);
			$this->recipients->update($recipient);
		}

		$payload = $this->contentPayload($capsule, true);
		$payload['capsule']['role'] = $isOwner ? 'owner' : 'recipient';
		return $payload;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function contentPayload(Capsule $capsule, bool $unlocked): array {
		$items = $this->items->findByCapsule($capsule->getId());
		$letter = null;
		$media = [];
		foreach ($items as $item) {
			if ($item->getKind() === CapsuleItem::KIND_LETTER) {
				$letter = [
					'id' => (int)$item->getId(),
					'name' => $item->getName(),
					'text' => $unlocked ? $this->vault->readString($capsule, $item->getVaultName()) : null,
				];
				continue;
			}
			$payload = $this->itemPayload($capsule, $item, $unlocked);
			$payload['url'] = $this->urlGenerator->linkToRoute('chronos.capsule.downloadFile', [
				'id' => $capsule->getId(),
				'itemId' => $item->getId(),
			]);
			$media[] = $payload;
		}

		return [
			'capsule' => $capsule->toClientArray($this->time->getTime()),
			'letter' => $letter,
			'items' => $media,
			'recipients' => array_map(static fn (CapsuleRecipient $r) => $r->toClientArray(), $this->recipients->findByCapsule($capsule->getId())),
		];
	}

	/**
	 * Copies decrypted items into the recipient's own files.
	 *
	 * @return array{path: string, files: int}
	 */
	public function adopt(string $userId, int $capsuleId): array {
		$capsule = $this->capsules->findById($capsuleId);
		if ($capsule === null) {
			throw new CapsuleNotFoundException('Capsule not found');
		}
		$this->assertMayOpen($userId, $capsule);
		if ($this->time->getTime() < $capsule->getUnlockAt()) {
			throw new SealedException('This capsule is still sealed');
		}

		$userFolder = $this->rootFolder->getUserFolder($userId);
		$base = $this->settingsFolder($userFolder, $capsule->getTitle());
		$files = 0;

		foreach ($this->items->findByCapsule($capsuleId) as $item) {
			if ($item->getKind() === CapsuleItem::KIND_LETTER) {
				$text = $this->vault->readString($capsule, $item->getVaultName());
				$target = $base->newFile($this->safeName($item->getName() !== '' ? $item->getName() : 'Brief.md'));
				$target->putContent($text);
				$files++;
				continue;
			}
			$targetName = $this->safeName($item->getName());
			$target = $base->nodeExists($targetName)
				? $base->newFile($base->getNonExistingName($targetName))
				: $base->newFile($targetName);
			$stream = $target->fopen('w');
			if (!is_resource($stream)) {
				continue;
			}
			try {
				$this->vault->decryptToStream($capsule, $item->getVaultName(), $stream);
			} finally {
				fclose($stream);
			}
			$files++;
		}

		return ['path' => $base->getPath(), 'files' => $files];
	}

	public function markOpened(Capsule $capsule): Capsule {
		$now = $this->time->getTime();
		$capsule->setState(Capsule::STATE_OPENED);
		if ($capsule->getOpenedAt() === null) {
			$capsule->setOpenedAt($now);
		}
		$capsule->setUpdatedAt($now);
		return $this->capsules->update($capsule);
	}

	/**
	 * @return CapsuleRecipient[]
	 */
	public function recipientsOf(int $capsuleId): array {
		return $this->recipients->findByCapsule($capsuleId);
	}

	public function findById(int $capsuleId): ?Capsule {
		return $this->capsules->findById($capsuleId);
	}

	/**
	 * @return Capsule[]
	 */
	public function dueCapsules(int $now): array {
		return $this->capsules->findDue($now);
	}

	/**
	 * Creates (or refreshes) a public link for external recipients.
	 *
	 * @return array{token: string, url: string, recipientId: int}
	 */
	public function createPublicLink(string $userId, int $capsuleId, ?string $password = null, ?string $email = null, ?string $label = null): array {
		$capsule = $this->getOwned($userId, $capsuleId);
		if ($capsule->getState() === Capsule::STATE_DRAFT) {
			throw new SealedException('Seal the capsule before creating a link');
		}

		$token = $this->newToken();
		$recipient = new CapsuleRecipient();
		$recipient->setCapsuleId($capsuleId);
		$recipient->setType($email !== null ? CapsuleRecipient::TYPE_EMAIL : CapsuleRecipient::TYPE_SELF);
		$recipient->setEmail($email);
		$recipient->setLabel($label ?? ($email ?? $this->l10nLinkLabel()));
		$recipient->setTokenHash(hash('sha256', $token));
		if ($password !== null && $password !== '') {
			$recipient->setPasswordHash(password_hash($password, PASSWORD_ARGON2ID));
		}
		$recipient->setCreatedAt($this->time->getTime());
		$recipient = $this->recipients->insert($recipient);

		return [
			'token' => $token,
			'url' => $this->urlGenerator->linkToRouteAbsolute('chronos.publicCapsule.page', ['token' => $token]),
			'recipientId' => (int)$recipient->getId(),
		];
	}

	public function revokePublicLink(string $userId, int $capsuleId, int $recipientId): void {
		$capsule = $this->getOwned($userId, $capsuleId);
		foreach ($this->recipients->findByCapsule($capsuleId) as $recipient) {
			if ((int)$recipient->getId() === $recipientId) {
				if ($recipient->getType() === CapsuleRecipient::TYPE_USER || $recipient->getType() === CapsuleRecipient::TYPE_SELF) {
					throw new ForbiddenException('Internal recipients cannot be removed this way');
				}
				$this->recipients->delete($recipient);
				return;
			}
		}
		throw new CapsuleNotFoundException('Recipient not found');
	}

	public function newToken(): string {
		return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
	}

	/**
	 * @param mixed $raw
	 */
	private function replaceRecipients(Capsule $capsule, mixed $raw): void {
		if (!is_array($raw)) {
			return;
		}
		$capsuleId = (int)$capsule->getId();
		$this->recipients->deleteByCapsule($capsuleId);

		$seen = [];
		$rows = [];
		foreach ($raw as $entry) {
			if (!is_array($entry)) {
				continue;
			}
			$type = (string)($entry['type'] ?? CapsuleRecipient::TYPE_SELF);
			$userId = isset($entry['userId']) ? (string)$entry['userId'] : null;
			$email = isset($entry['email']) ? trim((string)$entry['email']) : null;

			if ($type === CapsuleRecipient::TYPE_SELF) {
				$userId = $capsule->getOwnerId();
			}
			if ($type === CapsuleRecipient::TYPE_USER && ($userId === null || !$this->userManager->userExists($userId))) {
				continue;
			}
			if ($type === CapsuleRecipient::TYPE_EMAIL && ($email === null || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
				continue;
			}

			$key = $type . ':' . ($userId ?? $email ?? '');
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;

			$recipient = new CapsuleRecipient();
			$recipient->setCapsuleId($capsuleId);
			$recipient->setType($type);
			$recipient->setUserId($type === CapsuleRecipient::TYPE_EMAIL ? null : $userId);
			$recipient->setEmail($type === CapsuleRecipient::TYPE_EMAIL ? $email : null);
			$recipient->setLabel((string)($entry['label'] ?? ($userId ?? $email ?? '')));
			$recipient->setCreatedAt($this->time->getTime());
			$rows[] = $recipient;
		}

		if (!isset($seen['self:' . $capsule->getOwnerId()])) {
			$self = new CapsuleRecipient();
			$self->setCapsuleId($capsuleId);
			$self->setType(CapsuleRecipient::TYPE_SELF);
			$self->setUserId($capsule->getOwnerId());
			$self->setLabel($capsule->getOwnerId());
			$self->setCreatedAt($this->time->getTime());
			$rows[] = $self;
		}

		foreach ($rows as $row) {
			try {
				$this->recipients->insert($row);
			} catch (DbException $e) {
				$this->logger->warning('Chronos: Could not add recipient: ' . $e->getMessage());
			}
		}
	}

	private function assertMayOpen(string $userId, Capsule $capsule): void {
		if ($capsule->getOwnerId() === $userId) {
			return;
		}
		if ($this->recipients->findForUser($capsule->getId(), $userId) === null) {
			throw new ForbiddenException('You are not a recipient of this capsule');
		}
	}

	private function assertDraft(Capsule $capsule): void {
		if ($capsule->getState() !== Capsule::STATE_DRAFT) {
			throw new SealedException('A sealed capsule is sealed');
		}
	}

	private function assertCapacity(int $capsuleId): void {
		if ($this->items->countByCapsule($capsuleId) >= self::MAX_ITEMS) {
			throw new \InvalidArgumentException('A capsule holds at most ' . self::MAX_ITEMS . ' items');
		}
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	private function normalizeRule(array $data): array {
		if (isset($data['unlockRule']) && is_array($data['unlockRule'])) {
			$rule = $data['unlockRule'];
			$rule['tz'] = (string)($rule['tz'] ?? ($data['tz'] ?? 'UTC'));
			return $rule;
		}

		$tz = (string)($data['tz'] ?? 'UTC');
		if (isset($data['unlockAt'])) {
			$at = $data['unlockAt'];
			if (is_int($at)) {
				$at = gmdate('Y-m-d\TH:i:s', $at);
			}
			return ['type' => 'fixed', 'at' => (string)$at, 'tz' => $tz];
		}

		// Sensible default: one year from now, 9:00 local time.
		return [
			'type' => 'fixed',
			'at' => (new \DateTimeImmutable('+1 year 09:00', new \DateTimeZone($tz)))->format('Y-m-d\TH:i:s'),
			'tz' => $tz,
		];
	}

	private function itemKind(string $kind): string {
		$allowed = [
			CapsuleItem::KIND_LETTER,
			CapsuleItem::KIND_FILE,
			CapsuleItem::KIND_AUDIO,
			CapsuleItem::KIND_VIDEO,
			CapsuleItem::KIND_FILM,
		];
		return in_array($kind, $allowed, true) ? $kind : CapsuleItem::KIND_FILE;
	}

	private function guessKind(string $mime): string {
		if (str_starts_with($mime, 'audio/')) {
			return CapsuleItem::KIND_AUDIO;
		}
		if (str_starts_with($mime, 'video/')) {
			return CapsuleItem::KIND_VIDEO;
		}
		return CapsuleItem::KIND_FILE;
	}

	private function title(mixed $raw): string {
		$title = trim((string)$raw);
		if ($title === '') {
			return 'Kapsel';
		}
		return mb_substr($title, 0, 200);
	}

	private function safeName(string $name): string {
		$name = str_replace(['/', '\\', '..'], '-', $name);
		$name = trim($name);
		return $name === '' ? 'Datei' : mb_substr($name, 0, 180);
	}

	private function settingsFolder(Folder $userFolder, string $capsuleTitle): Folder {
		$path = '/Chronos/Kapseln/' . $this->safeName($capsuleTitle);
		if (!$userFolder->nodeExists($path)) {
			return $userFolder->newFolder($path);
		}
		return $userFolder->get($path);
	}

	private function touch(Capsule $capsule): void {
		$capsule->setUpdatedAt($this->time->getTime());
		$this->capsules->update($capsule);
	}

	private function l10nLinkLabel(): string {
		return 'Chronos';
	}
}
