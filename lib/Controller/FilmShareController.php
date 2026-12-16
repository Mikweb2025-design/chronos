<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\Exception\ShareUnavailableException;
use OCA\Chronos\Service\FilmShareService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The owner's side of "Share a film": list, create and revoke the links of
 * one of the signed-in user's own films. Another user's project and another
 * user's link answer 404, exactly like one that does not exist.
 */
class FilmShareController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private FilmShareService $shares,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function index(int $id): DataResponse {
		try {
			return new DataResponse($this->shares->list($this->userId(), $id));
		} catch (ShareUnavailableException) {
			return new DataResponse(['error' => 'Film not found'], Http::STATUS_NOT_FOUND);
		}
	}

	#[NoAdminRequired]
	public function create(int $id, ?int $days = null, ?string $password = null, ?int $maxViews = null): DataResponse {
		try {
			return new DataResponse($this->shares->create($this->userId(), $id, $days, $password, $maxViews), Http::STATUS_CREATED);
		} catch (ShareUnavailableException) {
			return new DataResponse(['error' => 'Film not found'], Http::STATUS_NOT_FOUND);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function revoke(int $id, int $linkId): DataResponse {
		try {
			$this->shares->revoke($this->userId(), $id, $linkId);
		} catch (ShareUnavailableException) {
			return new DataResponse(['error' => 'Link not found'], Http::STATUS_NOT_FOUND);
		}
		return new DataResponse(['revoked' => true]);
	}

	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \RuntimeException('No user session');
		}
		return $user->getUID();
	}
}
