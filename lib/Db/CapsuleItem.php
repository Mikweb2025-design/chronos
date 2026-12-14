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
 * @method string getKind()
 * @method void setKind(string $kind)
 * @method string getName()
 * @method void setName(string $name)
 * @method string getMime()
 * @method void setMime(string $mime)
 * @method int getSize()
 * @method void setSize(int $size)
 * @method string getVaultName()
 * @method void setVaultName(string $vaultName)
 * @method string|null getChecksum()
 * @method void setChecksum(?string $checksum)
 * @method int|null getOriginalFileId()
 * @method void setOriginalFileId(?int $originalFileId)
 * @method int getSort()
 * @method void setSort(int $sort)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
class CapsuleItem extends Entity {
	public const KIND_LETTER = 'letter';
	public const KIND_FILE = 'file';
	public const KIND_AUDIO = 'audio';
	public const KIND_VIDEO = 'video';
	public const KIND_FILM = 'film';

	protected int $capsuleId = 0;
	protected string $kind = self::KIND_FILE;
	protected string $name = '';
	protected string $mime = 'application/octet-stream';
	protected int $size = 0;
	protected string $vaultName = '';
	protected ?string $checksum = null;
	protected ?int $originalFileId = null;
	protected int $sort = 0;
	protected int $createdAt = 0;

	public function __construct() {
		$this->addType('capsuleId', 'integer');
		$this->addType('size', 'integer');
		$this->addType('originalFileId', 'integer');
		$this->addType('sort', 'integer');
		$this->addType('createdAt', 'integer');
	}

	/** @return array<string, mixed> */
	public function toClientArray(): array {
		return [
			'id' => (int)$this->id,
			'kind' => $this->kind,
			'name' => $this->name,
			'mime' => $this->mime,
			'size' => (int)$this->size,
			'originalFileId' => $this->originalFileId,
			'sort' => (int)$this->sort,
		];
	}
}
