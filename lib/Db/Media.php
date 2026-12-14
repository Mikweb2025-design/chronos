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
 * @method int getFileId()
 * @method void setFileId(int $fileId)
 * @method int getTakenAt()
 * @method void setTakenAt(int $takenAt)
 * @method int getMtime()
 * @method void setMtime(int $mtime)
 * @method float|null getLat()
 * @method void setLat(?float $lat)
 * @method float|null getLon()
 * @method void setLon(?float $lon)
 * @method int getWidth()
 * @method void setWidth(int $width)
 * @method int getHeight()
 * @method void setHeight(int $height)
 * @method int getDurationMs()
 * @method void setDurationMs(int $durationMs)
 * @method string getKind()
 * @method void setKind(string $kind)
 * @method float getQuality()
 * @method void setQuality(float $quality)
 * @method float|null getSharpness()
 * @method void setSharpness(?float $sharpness)
 * @method string getEtag()
 * @method void setEtag(string $etag)
 * @method string getPath()
 * @method void setPath(string $path)
 * @method bool getFavorite()
 * @method void setFavorite(bool $favorite)
 */
class Media extends Entity {
	protected string $userId = '';
	protected int $fileId = 0;
	protected int $takenAt = 0;
	protected int $mtime = 0;
	protected ?float $lat = null;
	protected ?float $lon = null;
	protected int $width = 0;
	protected int $height = 0;
	protected int $durationMs = 0;
	protected string $kind = 'image';
	protected float $quality = 0.5;
	protected ?float $sharpness = null;
	protected string $etag = '';
	protected string $path = '';
	protected bool $favorite = false;

	public function __construct() {
		$this->addType('fileId', 'integer');
		$this->addType('takenAt', 'integer');
		$this->addType('mtime', 'integer');
		$this->addType('lat', 'float');
		$this->addType('lon', 'float');
		$this->addType('width', 'integer');
		$this->addType('height', 'integer');
		$this->addType('durationMs', 'integer');
		$this->addType('quality', 'float');
		$this->addType('sharpness', 'float');
		$this->addType('favorite', 'boolean');
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toClientArray(): array {
		return [
			'fileId' => (int)$this->fileId,
			'kind' => $this->kind,
			'takenAt' => (int)$this->takenAt,
			'width' => (int)$this->width,
			'height' => (int)$this->height,
			'durationMs' => (int)$this->durationMs,
			'quality' => round((float)$this->quality, 4),
			'path' => $this->path,
			'favorite' => (bool)$this->favorite,
			'lat' => $this->lat,
			'lon' => $this->lon,
		];
	}
}
