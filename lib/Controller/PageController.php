<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Service\CapabilityService;
use OCA\Chronos\Service\SettingsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IInitialStateService;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Util;

/**
 * The four SPA entry points share one bundle; the router decides the view.
 */
class PageController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private IInitialStateService $initialState,
		private CapabilityService $capabilities,
		private SettingsService $settings,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		return $this->render('home');
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function films(): TemplateResponse {
		return $this->render('films');
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function timelapse(): TemplateResponse {
		return $this->render('timelapse');
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function capsules(): TemplateResponse {
		return $this->render('capsules');
	}

	private function render(string $view): TemplateResponse {
		$user = $this->userSession->getUser();
		$uid = $user?->getUID() ?? '';

		$this->initialState->provideInitialState(Application::APP_ID, 'settings', $this->settings->getAllForUser($uid));
		$this->initialState->provideInitialState(Application::APP_ID, 'capabilities', $this->capabilities->getCapabilities());
		$this->initialState->provideInitialState(Application::APP_ID, 'view', $view);

		Util::addScript(Application::APP_ID, 'main');
		Util::addStyle(Application::APP_ID, 'main');

		return new TemplateResponse(Application::APP_ID, 'main', [], 'user');
	}
}
