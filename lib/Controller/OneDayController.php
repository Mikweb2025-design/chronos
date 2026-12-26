<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\Service\OneDayService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * "One day" of the signed-in user. There is no public route to any of this.
 */
class OneDayController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private OneDayService $oneDay,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function index(int $seed = 0): DataResponse {
		return new DataResponse($this->oneDay->overview($this->userId(), $seed));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 3600)]
	public function film(int $seed = 0, string $title = '', string $locale = 'en'): DataResponse {
		return new DataResponse($this->oneDay->film($this->userId(), $seed, $title, $locale), Http::STATUS_CREATED);
	}

	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \RuntimeException('No user session');
		}
		return $user->getUID();
	}
}
