<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Db;

use OCP\AppFramework\Db\Entity;

/**
 * A pending memory. Approved and rejected contributions are deleted, so every
 * row in the table is pending by definition.
 *
 * @method int getCapsuleId()
 * @method void setCapsuleId(int $capsuleId)
 * @method string getOwnerId()
 * @method void setOwnerId(string $ownerId)
 * @method string getDisplayName()
 * @method void setDisplayName(string $displayName)
 * @method string|null getBody()
 * @method void setBody(?string $body)
 * @method string|null getFilesJson()
 * @method void setFilesJson(?string $filesJson)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
class Contribution extends Entity {
	protected int $capsuleId = 0;
	protected string $ownerId = '';
	protected string $displayName = '';
	protected ?string $body = null;
	protected ?string $filesJson = null;
	protected int $createdAt = 0;

	public function __construct() {
		$this->addType('capsuleId', 'integer');
		$this->addType('createdAt', 'integer');
	}

	/** @return list<array{name: string, mime: string, size: int}> */
	public function files(): array {
		$decoded = json_decode((string)$this->filesJson, true);
		if (!is_array($decoded)) {
			return [];
		}
		$files = [];
		foreach ($decoded as $file) {
			if (is_array($file) && isset($file['name'], $file['mime'])) {
				$files[] = ['name' => (string)$file['name'], 'mime' => (string)$file['mime'], 'size' => (int)($file['size'] ?? 0)];
			}
		}
		return $files;
	}

	/** @param list<array{name: string, mime: string, size: int}> $files */
	public function setFiles(array $files): void {
		$this->setFilesJson(json_encode(array_values($files)));
	}
}
