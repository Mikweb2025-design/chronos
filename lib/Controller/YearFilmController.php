<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\Service\YearFilmService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The automatic year film: state, settings, "not this year" and "generate now".
 * Always about the signed-in user's own data.
 */
class YearFilmController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private YearFilmService $yearFilm,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function state(): DataResponse {
		return new DataResponse($this->yearFilm->state($this->userId()));
	}

	#[NoAdminRequired]
	public function save(?bool $enabled = null, ?int $month = null, ?int $day = null): DataResponse {
		$uid = $this->userId();
		$this->yearFilm->saveSettings($uid, $enabled, $month, $day);
		return new DataResponse($this->yearFilm->state($uid));
	}

	#[NoAdminRequired]
	public function skip(bool $undo = false): DataResponse {
		$uid = $this->userId();
		$this->yearFilm->skipNext($uid, $undo);
		return new DataResponse($this->yearFilm->state($uid));
	}

	#[NoAdminRequired]
	public function generate(?int $year = null): DataResponse {
		$uid = $this->userId();
		$result = $this->yearFilm->generateNow($uid, $year);
		switch ($result['status']) {
			case 'created':
				return new DataResponse($this->yearFilm->state($uid), Http::STATUS_CREATED);
			case 'rate_limited':
				return new DataResponse(['error' => 'You can make a film once an hour. Please try again later.', 'retryAfter' => $result['retryAfter'] ?? 3600], Http::STATUS_TOO_MANY_REQUESTS);
			case 'busy':
				return new DataResponse(['error' => 'Your year film is still being made.'], Http::STATUS_CONFLICT);
			case 'too_few':
				return new DataResponse(['error' => 'There are not enough photos from that year yet.', 'count' => $result['count'] ?? 0], Http::STATUS_UNPROCESSABLE_ENTITY);
			case 'invalid_year':
				return new DataResponse(['error' => 'This year is not possible.'], Http::STATUS_BAD_REQUEST);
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
