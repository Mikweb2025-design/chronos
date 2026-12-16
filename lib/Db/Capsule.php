<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method string getOwnerId()
 * @method void setOwnerId(string $ownerId)
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method string getCoverStyle()
 * @method void setCoverStyle(string $coverStyle)
 * @method string getOccasion()
 * @method void setOccasion(string $occasion)
 * @method int getUnlockAt()
 * @method void setUnlockAt(int $unlockAt)
 * @method string getUnlockTz()
 * @method void setUnlockTz(string $unlockTz)
 * @method string|null getUnlockRuleJson()
 * @method void setUnlockRuleJson(?string $unlockRuleJson)
 * @method string getState()
 * @method void setState(string $state)
 * @method int|null getSealedAt()
 * @method void setSealedAt(?int $sealedAt)
 * @method int|null getOpenedAt()
 * @method void setOpenedAt(?int $openedAt)
 * @method string getVaultPath()
 * @method void setVaultPath(string $vaultPath)
 * @method string|null getKeyEnvelope()
 * @method void setKeyEnvelope(?string $keyEnvelope)
 * @method int getFormatVersion()
 * @method void setFormatVersion(int $formatVersion)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
class Capsule extends Entity {
	public const STATE_DRAFT = 'draft';
	public const STATE_SEALED = 'sealed';
	public const STATE_OPENED = 'opened';
	public const STATE_BROKEN = 'broken';

	protected string $ownerId = '';
	protected string $title = '';
	protected string $coverStyle = 'wax';
	protected string $occasion = 'classic';
	protected int $unlockAt = 0;
	protected string $unlockTz = 'UTC';
	protected ?string $unlockRuleJson = null;
	protected string $state = self::STATE_DRAFT;
	protected ?int $sealedAt = null;
	protected ?int $openedAt = null;
	protected string $vaultPath = '';
	protected ?string $keyEnvelope = null;
	protected int $formatVersion = 1;
	protected int $createdAt = 0;
	protected int $updatedAt = 0;

	public function __construct() {
		$this->addType('unlockAt', 'integer');
		$this->addType('sealedAt', 'integer');
		$this->addType('openedAt', 'integer');
		$this->addType('formatVersion', 'integer');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}

	public function isSealed(): bool {
		return $this->state === self::STATE_SEALED;
	}

	public function isOpenable(int $now): bool {
		$contentReachable = $this->state === self::STATE_OPENED || $this->state === self::STATE_BROKEN;
		return $contentReachable && $now >= $this->unlockAt;
	}

	public function isVaulted(): bool {
		return $this->state === self::STATE_SEALED || $this->state === self::STATE_OPENED || $this->state === self::STATE_BROKEN;
	}

	/** @return array<string, mixed>|null */
	public function getUnlockRule(): ?array {
		$decoded = json_decode((string)$this->unlockRuleJson, true);
		return is_array($decoded) ? $decoded : null;
	}

	/**
	 * Public metadata. Never contains item names or the letter itself.
	 *
	 * @return array<string, mixed>
	 */
	public function toClientArray(int $now): array {
		return [
			'id' => (int)$this->id,
			'title' => $this->title,
			'coverStyle' => $this->coverStyle,
			'occasion' => $this->occasion,
			'unlockAt' => (int)$this->unlockAt,
			'unlockTz' => $this->unlockTz,
			'unlockRule' => $this->getUnlockRule(),
			'state' => $this->state,
			'sealedAt' => $this->sealedAt,
			'openedAt' => $this->openedAt,
			'createdAt' => (int)$this->createdAt,
			'formatVersion' => (int)$this->formatVersion,
			'progress' => $this->sealedAt !== null
				? \OCA\Chronos\Capsule\UnlockRule::progress((int)$this->sealedAt, (int)$this->unlockAt, $now)
				: 0.0,
			'remaining' => \OCA\Chronos\Capsule\UnlockRule::remaining((int)$this->unlockAt, $now),
			'daysUntilUnlock' => max(0, (int)ceil(($this->unlockAt - $now) / 86400)),
		];
	}
}
