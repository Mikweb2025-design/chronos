<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos;

use OCA\Chronos\Service\CapabilityService;
use OCP\Capabilities\ICapability;

/**
 * Exposes Chronos capabilities through the standard cloud capabilities
 * endpoint (`/ocs/v1.php/cloud/capabilities`).
 */
class Capabilities implements ICapability {
	public function __construct(
		private CapabilityService $capabilityService,
	) {
	}

	public function getCapabilities(): array {
		return [
			'chronos' => $this->capabilityService->getCapabilities(),
		];
	}
}
