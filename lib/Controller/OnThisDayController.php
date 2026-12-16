<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\Service\OnThisDayService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * "On this day": the memories of a calendar day, the settings and the film.
 * Always about the signed-in user's own data.
 */
class OnThisDayController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private OnThisDayService $onThisDay,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function show(?string $date = null, int $perYear = 24): DataResponse {
		try {
			return new DataResponse($this->onThisDay->memories($this->userId(), $date, max(1, min(60, $perYear))));
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function save(?bool $card = null, ?bool $notify = null, ?int $hour = null): DataResponse {
		return new DataResponse($this->onThisDay->saveSettings($this->userId(), $card, $notify, $hour));
	}

	#[NoAdminRequired]
	public function exclude(string $date, bool $undo = false): DataResponse {
		try {
			$list = $this->onThisDay->setExcluded($this->userId(), $date, !$undo);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		return new DataResponse(['excluded' => $list]);
	}

	#[NoAdminRequired]
	public function film(?string $date = null): DataResponse {
		$uid = $this->userId();
		try {
			$result = $this->onThisDay->createFilm($uid, $date);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		switch ($result['status']) {
			case 'created':
				return new DataResponse($result['project']->toClientArray(), Http::STATUS_CREATED);
			case 'rate_limited':
				return new DataResponse(['error' => 'You can make a film once an hour. Please try again later.', 'retryAfter' => $result['retryAfter'] ?? 3600], Http::STATUS_TOO_MANY_REQUESTS);
			case 'busy':
				return new DataResponse(['error' => 'Another film of yours is still being made.'], Http::STATUS_CONFLICT);
			case 'too_few':
				return new DataResponse(['error' => 'There are not enough memories of this day yet.', 'count' => $result['count'] ?? 0], Http::STATUS_UNPROCESSABLE_ENTITY);
			default:
				return new DataResponse(['error' => 'The film could not be made. Please try again later.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \RuntimeException('No user session');
		}
		return $user->getUID();
	}
}
