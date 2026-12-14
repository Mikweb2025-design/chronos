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
 * @method int|null getClusterId()
 * @method void setClusterId(?int $clusterId)
 * @method float getX()
 * @method void setX(float $x)
 * @method float getY()
 * @method void setY(float $y)
 * @method float getW()
 * @method void setW(float $w)
 * @method float getH()
 * @method void setH(float $h)
 * @method float|null getYaw()
 * @method void setYaw(?float $yaw)
 * @method float|null getPitch()
 * @method void setPitch(?float $pitch)
 * @method float|null getEyeLX()
 * @method void setEyeLX(?float $eyeLX)
 * @method float|null getEyeLY()
 * @method void setEyeLY(?float $eyeLY)
 * @method float|null getEyeRX()
 * @method void setEyeRX(?float $eyeRX)
 * @method float|null getEyeRY()
 * @method void setEyeRY(?float $eyeRY)
 * @method float getSharpness()
 * @method void setSharpness(float $sharpness)
 */
class Face extends Entity {
	protected string $userId = '';
	protected int $fileId = 0;
	protected ?int $clusterId = null;
	protected float $x = 0.0;
	protected float $y = 0.0;
	protected float $w = 0.0;
	protected float $h = 0.0;
	protected ?float $yaw = null;
	protected ?float $pitch = null;
	protected ?float $eyeLX = null;
	protected ?float $eyeLY = null;
	protected ?float $eyeRX = null;
	protected ?float $eyeRY = null;
	protected float $sharpness = 0.5;

	public function __construct() {
		$this->addType('fileId', 'integer');
		$this->addType('clusterId', 'integer');
		$this->addType('x', 'float');
		$this->addType('y', 'float');
		$this->addType('w', 'float');
		$this->addType('h', 'float');
		$this->addType('yaw', 'float');
		$this->addType('pitch', 'float');
		$this->addType('eyeLX', 'float');
		$this->addType('eyeLY', 'float');
		$this->addType('eyeRX', 'float');
		$this->addType('eyeRY', 'float');
		$this->addType('sharpness', 'float');
	}

	/** Face area as a fraction of the image. */
	public function area(): float {
		return max(0.0, $this->w) * max(0.0, $this->h);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toClientArray(): array {
		return [
			'fileId' => (int)$this->fileId,
			'clusterId' => $this->clusterId,
			'x' => round($this->x, 4),
			'y' => round($this->y, 4),
			'w' => round($this->w, 4),
			'h' => round($this->h, 4),
			'eyes' => $this->eyeLX !== null && $this->eyeRX !== null
				? [['x' => $this->eyeLX, 'y' => $this->eyeLY], ['x' => $this->eyeRX, 'y' => $this->eyeRY]]
				: null,
		];
	}
}
