<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\Service\CapabilityService;
use OCA\Chronos\Service\SettingsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;

/**
 * Plain form posts from the Nextcloud settings pages. Keeping this out of the
 * SPA means the admin page works even when JavaScript is disabled.
 */
class SettingsController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private SettingsService $settings,
		private CapabilityService $capabilities,
		private IURLGenerator $urlGenerator,
		private IUserSession $userSession,
	) {
		parent::__construct($appName, $request);
	}

	#[AuthorizedAdminSetting(settings: \OCA\Chronos\Settings\Admin::class)]
	public function saveAdmin(
		?string $ffmpegPath = null,
		?string $filmFolder = null,
		?string $exappUrl = null,
		?string $exappToken = null,
	): RedirectResponse {
		if ($ffmpegPath !== null) {
			$this->settings->setFfmpegPath(trim($ffmpegPath));
		}
		if ($filmFolder !== null && trim($filmFolder) !== '') {
			$this->settings->setFilmFolder(trim($filmFolder));
		}
		if ($exappUrl !== null) {
			$this->settings->setExAppUrl(trim($exappUrl));
		}
		if ($exappToken !== null && trim($exappToken) !== '') {
			$this->settings->setExAppToken(trim($exappToken));
		}
		$this->capabilities->clearCache();

		return new RedirectResponse($this->urlGenerator->linkToRoute('settings.AdminSettings.index', ['section' => 'chronos']));
	}

	#[NoAdminRequired]
	public function savePersonal(
		?bool $reduceEffects = null,
		?bool $soundEnabled = null,
		?int $defaultFilmLength = null,
	): RedirectResponse {
		$user = $this->userSession->getUser();
		if ($user !== null) {
			$uid = $user->getUID();
			$this->settings->setReduceEffects($uid, (bool)$reduceEffects);
			$this->settings->setSoundEnabled($uid, (bool)$soundEnabled);
			if ($defaultFilmLength !== null) {
				$this->settings->setDefaultFilmLength($uid, $defaultFilmLength);
			}
		}
		return new RedirectResponse($this->urlGenerator->linkToRoute('settings.PersonalSettings.index', ['section' => 'chronos']));
	}
}
