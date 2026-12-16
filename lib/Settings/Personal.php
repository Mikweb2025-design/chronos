<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Settings;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Service\OnThisDayService;
use OCA\Chronos\Service\SettingsService;
use OCA\Chronos\Service\YearFilmService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Settings\ISettings;

class Personal implements ISettings {
	public function __construct(
		private SettingsService $settings,
		private YearFilmService $yearFilm,
		private OnThisDayService $onThisDay,
		private IURLGenerator $urlGenerator,
		private IUserSession $userSession,
		private IL10N $l10n,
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
			'yearFilm' => $uid !== '' ? $this->yearFilm->prefs($uid) : ['enabled' => false, 'month' => 12, 'day' => 15],
			'onThisDay' => $uid !== '' ? $this->onThisDay->prefs($uid) : ['card' => true, 'notify' => false, 'hour' => 8, 'excluded' => []],
			'monthNames' => $this->monthNames(),
			'saveUrl' => $this->urlGenerator->linkToRoute('chronos.settings.savePersonal'),
			'requestToken' => \OCP\Util::callRegister(),
		], 'blank');
	}

	/**
	 * Month names in the language of the user, for the date picker.
	 *
	 * @return array<int, string>
	 */
	private function monthNames(): array {
		$formatter = new \IntlDateFormatter($this->l10n->getLocaleCode(), \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN, 'LLLL');
		$names = [];
		for ($month = 1; $month <= 12; $month++) {
			$formatted = $formatter->format(gmmktime(12, 0, 0, $month, 15, 2000));
			$names[$month] = is_string($formatted) && $formatted !== '' ? $formatted : (string)$month;
		}
		return $names;
	}

	public function getSection(): string {
		return 'chronos';
	}

	public function getPriority(): int {
		return 40;
	}
}
