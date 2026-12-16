<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Db;

use OCA\Chronos\FilmShare\ShareRules;
use OCP\AppFramework\Db\Entity;

/**
 * @method int getProjectId()
 * @method void setProjectId(int $projectId)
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
 * @method int getMaxViews()
 * @method void setMaxViews(int $maxViews)
 * @method int getViews()
 * @method void setViews(int $views)
 * @method int getLastViewAt()
 * @method void setLastViewAt(int $lastViewAt)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
class FilmLink extends Entity {
	protected int $projectId = 0;
	protected string $ownerId = '';
	protected string $tokenHash = '';
	protected ?string $tokenEnc = null;
	protected ?string $passwordHash = null;
	protected ?bool $enabled = true;
	protected int $expiresAt = 0;
	protected int $maxViews = 0;
	protected int $views = 0;
	protected int $lastViewAt = 0;
	protected int $createdAt = 0;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('enabled', 'boolean');
		$this->addType('expiresAt', 'integer');
		$this->addType('maxViews', 'integer');
		$this->addType('views', 'integer');
		$this->addType('lastViewAt', 'integer');
		$this->addType('createdAt', 'integer');
	}

	public function isActive(int $now): bool {
		return ShareRules::isActive($this->getEnabled() === true, $this->getExpiresAt(), $this->getMaxViews(), $this->getViews(), $now);
	}

	public function state(int $now): string {
		return ShareRules::stateOf($this->getEnabled() === true, $this->getExpiresAt(), $this->getMaxViews(), $this->getViews(), $now);
	}
}
