<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method int getCapsuleId()
 * @method void setCapsuleId(int $capsuleId)
 * @method string getType()
 * @method void setType(string $type)
 * @method string|null getUserId()
 * @method void setUserId(?string $userId)
 * @method string|null getEmail()
 * @method void setEmail(?string $email)
 * @method string getLabel()
 * @method void setLabel(string $label)
 * @method string|null getTokenHash()
 * @method void setTokenHash(?string $tokenHash)
 * @method string|null getPasswordHash()
 * @method void setPasswordHash(?string $passwordHash)
 * @method int|null getNotifiedAt()
 * @method void setNotifiedAt(?int $notifiedAt)
 * @method int|null getOpenedAt()
 * @method void setOpenedAt(?int $openedAt)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
class CapsuleRecipient extends Entity {
	public const TYPE_SELF = 'self';
	public const TYPE_USER = 'user';
	public const TYPE_EMAIL = 'email';

	protected int $capsuleId = 0;
	protected string $type = self::TYPE_SELF;
	protected ?string $userId = null;
	protected ?string $email = null;
	protected string $label = '';
	protected ?string $tokenHash = null;
	protected ?string $passwordHash = null;
	protected ?int $notifiedAt = null;
	protected ?int $openedAt = null;
	protected int $createdAt = 0;

	public function __construct() {
		$this->addType('capsuleId', 'integer');
		$this->addType('notifiedAt', 'integer');
		$this->addType('openedAt', 'integer');
		$this->addType('createdAt', 'integer');
	}

	/** @return array<string, mixed> */
	public function toClientArray(): array {
		return [
			'id' => (int)$this->id,
			'type' => $this->type,
			'userId' => $this->userId,
			'email' => $this->email,
			'label' => $this->label,
			'notifiedAt' => $this->notifiedAt,
			'openedAt' => $this->openedAt,
			'hasPassword' => $this->passwordHash !== null,
			'hasLink' => $this->tokenHash !== null,
		];
	}
}
