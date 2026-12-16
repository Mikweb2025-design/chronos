<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\Db\Capsule;
use OCA\Chronos\Db\CapsuleItem;
use OCA\Chronos\Db\CapsuleItemMapper;
use OCA\Chronos\Db\CapsuleMapper;
use OCA\Chronos\Db\CapsuleRecipient;
use OCA\Chronos\Db\CapsuleRecipientMapper;
use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\Exception\ForbiddenException;
use OCA\Chronos\Exception\SealedException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;

/**
 * Public capsule links.
 *
 * A link carries a 192 bit random token; only its SHA-256 hash is stored. The
 * token grants exactly one thing: permission to look at one capsule once the
 * unlock date has passed. It never grants access to the owner's files.
 */
class PublicCapsuleService {
	public const SESSION_PREFIX = 'chronos_public_';

	public function __construct(
		private CapsuleMapper $capsules,
		private CapsuleRecipientMapper $recipients,
		private CapsuleItemMapper $items,
		private CapsuleVault $vault,
		private CapsuleService $capsuleService,
		private ITimeFactory $time,
		private IURLGenerator $urlGenerator,
		private IUserManager $userManager,
		private ISecureRandom $random,
	) {
	}

	private function hashToken(string $token): string {
		return hash('sha256', $token);
	}

	public function findByToken(string $token): CapsuleRecipient {
		$token = trim($token);
		if ($token === '' || strlen($token) > 128) {
			throw new CapsuleNotFoundException('Unknown link');
		}
		$recipient = $this->recipients->findByTokenHash($this->hashToken($token));
		if ($recipient === null) {
			throw new CapsuleNotFoundException('Unknown link');
		}
		return $recipient;
	}

	/**
	 * Public card shown before unlocking: title, date, whether it is open.
	 *
	 * @return array<string, mixed>
	 */
	public function info(string $token): array {
		$recipient = $this->findByToken($token);
		$capsule = $this->capsules->findById((int)$recipient->getCapsuleId());
		if ($capsule === null) {
			throw new CapsuleNotFoundException('Unknown link');
		}

		$now = $this->time->getTime();
		$state = $capsule->getState();
		$openable = in_array($state, [Capsule::STATE_SEALED, Capsule::STATE_OPENED], true) && $now >= $capsule->getUnlockAt();

		return [
			'title' => $capsule->getTitle(),
			'coverStyle' => $capsule->getCoverStyle(),
			'occasion' => $capsule->getOccasion(),
			'owner' => $this->displayName($capsule->getOwnerId()),
			'unlockAt' => $capsule->getUnlockAt(),
			'state' => $state,
			'openable' => $openable,
			'opened' => $recipient->getOpenedAt() !== null,
			'requiresPassword' => $recipient->getPasswordHash() !== null,
			'label' => $recipient->getLabel(),
			'itemCount' => $this->items->countByCapsule((int)$capsule->getId()),
		];
	}

	/**
	 * @return array<string, mixed> decrypted capsule payload with public URLs
	 */
	public function unlock(string $token, ?string $password): array {
		$recipient = $this->findByToken($token);
		$capsule = $this->capsules->findById((int)$recipient->getCapsuleId());
		if ($capsule === null) {
			throw new CapsuleNotFoundException('Unknown link');
		}
		$this->assertPassword($recipient, $password);

		$now = $this->time->getTime();
		if ($capsule->getState() === Capsule::STATE_BROKEN) {
			throw new SealedException('This capsule was opened early by its owner');
		}
		if ($capsule->getState() === Capsule::STATE_DRAFT) {
			throw new SealedException('This capsule is not sealed yet');
		}
		if ($now < $capsule->getUnlockAt()) {
			throw new SealedException('This capsule is still sealed');
		}

		if ($capsule->getState() === Capsule::STATE_SEALED) {
			$capsule = $this->capsuleService->markOpened($capsule);
		}
		if ($recipient->getOpenedAt() === null) {
			$recipient->setOpenedAt($now);
			$this->recipients->update($recipient);
		}

		$payload = $this->capsuleService->contentPayload($capsule, true);
		foreach ($payload['items'] as &$item) {
			$item['url'] = $this->urlGenerator->linkToRoute('chronos.publicCapsule.downloadFile', [
				'token' => $token,
				'itemId' => $item['id'],
			]);
		}
		unset($item);
		$payload['capsule']['role'] = 'public';
		$payload['public'] = true;

		return $payload;
	}

	public function assertPassword(CapsuleRecipient $recipient, ?string $password): void {
		$hash = $recipient->getPasswordHash();
		if ($hash === null) {
			return;
		}
		if ($password === null || $password === '' || !password_verify($password, $hash)) {
			throw new ForbiddenException('Wrong password');
		}
		// Transparent rehash keeps old links working after PHP defaults change.
		if (password_needs_rehash($hash, PASSWORD_ARGON2ID)) {
			$recipient->setPasswordHash(password_hash($password, PASSWORD_ARGON2ID));
			$this->recipients->update($recipient);
		}
	}

	public function item(string $token, int $itemId): CapsuleItem {
		$recipient = $this->findByToken($token);
		$capsule = $this->capsules->findById((int)$recipient->getCapsuleId());
		if ($capsule === null) {
			throw new CapsuleNotFoundException('Unknown link');
		}
		if ($capsule->getState() === Capsule::STATE_BROKEN) {
			throw new SealedException('This capsule was opened early by its owner');
		}
		if ($this->time->getTime() < $capsule->getUnlockAt()) {
			throw new SealedException('This capsule is still sealed');
		}
		$item = $this->items->findOne((int)$capsule->getId(), $itemId);
		if ($item === null) {
			throw new CapsuleNotFoundException('Item not found');
		}
		return $item;
	}

	public function capsuleOf(CapsuleItem $item): Capsule {
		$capsule = $this->capsules->findById((int)$item->getCapsuleId());
		if ($capsule === null) {
			throw new CapsuleNotFoundException('Capsule not found');
		}
		return $capsule;
	}

	public function streamItem(CapsuleItem $item, $out): void {
		$capsule = $this->capsuleOf($item);
		$this->vault->decryptToStream($capsule, $item->getVaultName(), $out);
	}

	public function verify(Capsule $capsule, CapsuleItem $item): bool {
		return $this->vault->verify($capsule, $item->getVaultName());
	}

	private function displayName(string $userId): string {
		$user = $this->userManager->get($userId);
		return $user !== null ? $user->getDisplayName() : $userId;
	}
}
