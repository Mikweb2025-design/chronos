<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\Service\WeekService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * "Life in weeks" of the signed-in user. There is no public route to any of this.
 */
class WeekController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private WeekService $weeks,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		return new DataResponse($this->weeks->overview($this->userId()));
	}

	#[NoAdminRequired]
	public function paint(): DataResponse {
		return new DataResponse($this->weeks->paint($this->userId(), 4.0));
	}

	#[NoAdminRequired]
	public function show(int $cell): DataResponse {
		return new DataResponse($this->weeks->week($this->userId(), $cell));
	}

	#[NoAdminRequired]
	public function birthday(string $date = ''): DataResponse {
		try {
			return new DataResponse(['birthday' => $this->weeks->saveBirthday($this->userId(), $date)]);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 3600)]
	public function film(int $cell, string $title = '', string $locale = 'en'): DataResponse {
		return new DataResponse($this->weeks->film($this->userId(), $cell, $title, $locale), Http::STATUS_CREATED);
	}

	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \RuntimeException('No user session');
		}
		return $user->getUID();
	}
}
