<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Service\CapabilityService;
use OCA\Chronos\Service\MediaIndexService;
use OCA\Chronos\Service\SettingsService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Everything the SPA needs to adapt itself: feature flags, index state and the
 * user's personal preferences.
 */
class CapabilitiesController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private CapabilityService $capabilities,
		private MediaIndexService $indexer,
		private MediaMapper $media,
		private SettingsService $settings,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		$uid = $this->userId();
		$caps = $this->capabilities->getCapabilities();
		$caps['index'] = $this->indexer->getState($uid);
		$caps['mediaCount'] = $this->media->countByUser($uid);
		$caps['app'] = [
			'id' => Application::APP_ID,
			'version' => $this->capabilities->getCapabilities()['version'] ?? '1.0.0',
		];
		return new DataResponse($caps);
	}

	#[NoAdminRequired]
	public function settings(): DataResponse {
		$uid = $this->userId();
		return new DataResponse([
			'user' => $this->settings->getAllForUser($uid),
			'admin' => [
				'ffmpegPath' => $this->settings->getFfmpegPath(),
				'filmFolder' => $this->settings->getFilmFolder(),
				'exappUrl' => $this->settings->getExAppUrl(),
				'exappConfigured' => $this->settings->getExAppUrl() !== '',
			],
		]);
	}

	#[NoAdminRequired]
	public function saveSettings(
		?bool $reduceEffects = null,
		?bool $soundEnabled = null,
		?int $defaultFilmLength = null,
	): DataResponse {
		$uid = $this->userId();
		if ($reduceEffects !== null) {
			$this->settings->setReduceEffects($uid, $reduceEffects);
		}
		if ($soundEnabled !== null) {
			$this->settings->setSoundEnabled($uid, $soundEnabled);
		}
		if ($defaultFilmLength !== null) {
			$this->settings->setDefaultFilmLength($uid, $defaultFilmLength);
		}
		return new DataResponse($this->settings->getAllForUser($uid));
	}

	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \RuntimeException('No user session');
		}
		return $user->getUID();
	}
}
