<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Settings;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Service\CapabilityService;
use OCA\Chronos\Service\SettingsService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IURLGenerator;
use OCP\Settings\ISettings;

class Admin implements ISettings {
	public function __construct(
		private SettingsService $settings,
		private IURLGenerator $urlGenerator,
		private CapabilityService $capabilities,
	) {
	}

	public function getForm(): TemplateResponse {
		return new TemplateResponse(Application::APP_ID, 'settings/admin', [
			'ffmpegPath' => $this->settings->getFfmpegPath(),
			'filmFolder' => $this->settings->getFilmFolder(),
			'exappUrl' => $this->settings->getExAppUrl(),
			'capabilities' => $this->capabilities->getCapabilities(),
			'hasExappToken' => $this->settings->getExAppToken() !== '',
			'saveUrl' => $this->urlGenerator->linkToRoute('chronos.settings.saveAdmin'),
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
