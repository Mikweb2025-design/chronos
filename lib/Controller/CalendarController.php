<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\Service\CalendarService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * "Memory calendar": one year of the signed-in user's memories by day.
 */
class CalendarController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private CalendarService $calendar,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function show(?int $year = null, int $perDay = 8): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['error' => 'No user session'], 401);
		}
		return new DataResponse($this->calendar->calendar($user->getUID(), $year, max(1, min(24, $perDay))));
	}
}
