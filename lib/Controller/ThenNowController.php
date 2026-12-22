<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\Service\ThenNowService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * "Then & now": pairs of the signed-in user's own photos. There is no public
 * route to any of this.
 */
class ThenNowController extends OCSController {
	/** Seconds one request may spend on looking at previews. */
	private const LOOK_BUDGET = 4.0;

	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private ThenNowService $thenNow,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		return new DataResponse($this->thenNow->overview($this->userId()));
	}

	#[NoAdminRequired]
	public function look(): DataResponse {
		return new DataResponse($this->thenNow->look($this->userId(), self::LOOK_BUDGET));
	}

	#[NoAdminRequired]
	public function add(int $a, int $b): DataResponse {
		return new DataResponse($this->thenNow->addOwn($this->userId(), $a, $b), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function dismiss(string $scope, int $a, int $b, int $person = 0): DataResponse {
		$this->thenNow->dismiss($this->userId(), $scope, $a, $b, $person);
		return new DataResponse(['dismissed' => true]);
	}

	#[NoAdminRequired]
	public function restore(string $scope = 'all', int $a = 0, int $b = 0, int $person = 0): DataResponse {
		if ($scope === 'all') {
			$this->thenNow->restoreAll($this->userId());
		} else {
			$this->thenNow->undoDismiss($this->userId(), $scope, $a, $b, $person);
		}
		return new DataResponse(['restored' => true]);
	}

	#[NoAdminRequired]
	public function align(int $then, int $now, ?float $x = null, ?float $y = null, ?float $s = null, ?float $r = null): DataResponse {
		return new DataResponse(['align' => $this->thenNow->setAlign($this->userId(), $then, $now, $x, $y, $s, $r)]);
	}

	#[NoAdminRequired]
	public function save(int $then, int $now): DataResponse {
		$upload = $this->request->getUploadedFile('image');
		if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
			throw new \InvalidArgumentException('The picture could not be saved.');
		}
		return new DataResponse($this->thenNow->saveImage($this->userId(), (string)$upload['tmp_name'], $then, $now), Http::STATUS_CREATED);
	}

	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \RuntimeException('No user session');
		}
		return $user->getUID();
	}
}
