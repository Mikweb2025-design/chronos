<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\Service\TapestryService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * "Tapestry" of the signed-in user. There is no public route to any of this.
 */
class TapestryController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private TapestryService $tapestry,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		return new DataResponse($this->tapestry->overview($this->userId()));
	}

	#[NoAdminRequired]
	public function weave(): DataResponse {
		return new DataResponse($this->tapestry->weave($this->userId(), 2.5));
	}

	#[NoAdminRequired]
	public function show(int $cell): DataResponse {
		return new DataResponse($this->tapestry->week($this->userId(), $cell));
	}

	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \RuntimeException('No user session');
		}
		return $user->getUID();
	}
}
