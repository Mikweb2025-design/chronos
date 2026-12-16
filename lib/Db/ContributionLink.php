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
 * @method string getOwnerId()
 * @method void setOwnerId(string $ownerId)
 * @method string getTokenHash()
 * @method void setTokenHash(string $tokenHash)
 * @method string|null getTokenEnc()
 * @method void setTokenEnc(?string $tokenEnc)
 * @method string|null getPasswordHash()
 * @method void setPasswordHash(?string $passwordHash)
 * @method bool|null getEnabled()
 * @method void setEnabled(?bool $enabled)
 * @method int getExpiresAt()
 * @method void setExpiresAt(int $expiresAt)
 * @method int getMaxPending()
 * @method void setMaxPending(int $maxPending)
 * @method int|null getLastNotifiedAt()
 * @method void setLastNotifiedAt(?int $lastNotifiedAt)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
class ContributionLink extends Entity {
	protected int $capsuleId = 0;
	protected string $ownerId = '';
	protected string $tokenHash = '';
	protected ?string $tokenEnc = null;
	protected ?string $passwordHash = null;
	protected ?bool $enabled = true;
	protected int $expiresAt = 0;
	protected int $maxPending = 50;
	protected ?int $lastNotifiedAt = null;
	protected int $createdAt = 0;
	protected int $updatedAt = 0;

	public function __construct() {
		$this->addType('capsuleId', 'integer');
		$this->addType('enabled', 'boolean');
		$this->addType('expiresAt', 'integer');
		$this->addType('maxPending', 'integer');
		$this->addType('lastNotifiedAt', 'integer');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}

	public function isActive(int $now): bool {
		return $this->getEnabled() === true && $this->getExpiresAt() > $now;
	}
}
