<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\Service\TraditionService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * "Traditions" of the signed-in user. There is no public route to any of this.
 */
class TraditionController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private TraditionService $traditions,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		return new DataResponse($this->traditions->overview($this->userId()));
	}

	#[NoAdminRequired]
	public function hide(int $id): DataResponse {
		$this->traditions->hide($this->userId(), $id);
		return new DataResponse(['hidden' => true]);
	}

	#[NoAdminRequired]
	public function restore(): DataResponse {
		$this->traditions->restore($this->userId());
		return new DataResponse(['restored' => true]);
	}

	#[NoAdminRequired]
	public function rename(int $id, string $name = ''): DataResponse {
		return new DataResponse(['name' => $this->traditions->rename($this->userId(), $id, $name)]);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 3600)]
	public function film(int $id, string $title = '', string $locale = 'en'): DataResponse {
		return new DataResponse($this->traditions->film($this->userId(), $id, $title, $locale), Http::STATUS_CREATED);
	}

	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \RuntimeException('No user session');
		}
		return $user->getUID();
	}
}
