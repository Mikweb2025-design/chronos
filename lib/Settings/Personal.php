<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Settings;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Service\SettingsService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Settings\ISettings;

class Personal implements ISettings {
	public function __construct(
		private SettingsService $settings,
		private IURLGenerator $urlGenerator,
		private IUserSession $userSession,
	) {
	}

	public function getForm(): TemplateResponse {
		$user = $this->userSession->getUser();
		$uid = $user?->getUID() ?? '';
		return new TemplateResponse(Application::APP_ID, 'settings/personal', [
			'reduceEffects' => $this->settings->getReduceEffects($uid),
			'soundEnabled' => $this->settings->getSoundEnabled($uid),
			'defaultFilmLength' => $this->settings->getDefaultFilmLength($uid),
			'filmFolder' => $this->settings->getFilmFolder(),
			'saveUrl' => $this->urlGenerator->linkToRoute('chronos.settings.savePersonal'),
			'requestToken' => \OCP\Util::callRegister(),
		], 'blank');
	}

	public function getSection(): string {
		return 'chronos';
	}

	public function getPriority(): int {
		return 40;
	}
}
