<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getType()
 * @method void setType(string $type)
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method string getTemplate()
 * @method void setTemplate(string $template)
 * @method string|null getParamsJson()
 * @method void setParamsJson(?string $paramsJson)
 * @method string|null getStoryboardJson()
 * @method void setStoryboardJson(?string $storyboardJson)
 * @method string getStatus()
 * @method void setStatus(string $status)
 * @method int getProgress()
 * @method void setProgress(int $progress)
 * @method int|null getOutputFileId()
 * @method void setOutputFileId(?int $outputFileId)
 * @method string getOutputFormat()
 * @method void setOutputFormat(string $outputFormat)
 * @method string|null getError()
 * @method void setError(?string $error)
 * @method string|null getRenderLog()
 * @method void setRenderLog(?string $renderLog)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
class Project extends Entity {
	protected string $userId = '';
	protected string $type = 'film';
	protected string $title = '';
	protected string $template = 'year';
	protected ?string $paramsJson = null;
	protected ?string $storyboardJson = null;
	protected string $status = 'draft';
	protected int $progress = 0;
	protected ?int $outputFileId = null;
	protected string $outputFormat = 'mp4';
	protected ?string $error = null;
	protected ?string $renderLog = null;
	protected int $createdAt = 0;
	protected int $updatedAt = 0;

	public function __construct() {
		$this->addType('progress', 'integer');
		$this->addType('outputFileId', 'integer');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}

	/** @return array<string, mixed> */
	public function getParams(): array {
		$decoded = json_decode((string)$this->paramsJson, true);
		return is_array($decoded) ? $decoded : [];
	}

	/** @param array<string, mixed> $params */
	public function setParams(array $params): void {
		$this->paramsJson = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$this->markFieldUpdated('paramsJson');
	}

	/** @return array<string, mixed>|null */
	public function getStoryboard(): ?array {
		$decoded = json_decode((string)$this->storyboardJson, true);
		return is_array($decoded) ? $decoded : null;
	}

	/** @param array<string, mixed> $storyboard */
	public function setStoryboard(array $storyboard): void {
		$this->storyboardJson = json_encode($storyboard, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$this->markFieldUpdated('storyboardJson');
	}

	/** @return array<string, mixed> */
	public function toClientArray(): array {
		return [
			'id' => (int)$this->id,
			'type' => $this->type,
			'title' => $this->title,
			'template' => $this->template,
			'params' => $this->getParams(),
			'storyboard' => $this->getStoryboard(),
			'status' => $this->status,
			'progress' => (int)$this->progress,
			'outputFileId' => $this->outputFileId !== null ? (int)$this->outputFileId : null,
			'outputFormat' => $this->outputFormat,
			'error' => $this->error,
			'createdAt' => (int)$this->createdAt,
			'updatedAt' => (int)$this->updatedAt,
		];
	}
}
