<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Activity;

use OCA\Chronos\AppInfo\Application;
use OCP\Activity\IEvent;
use OCP\Activity\IProvider;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * Activity entries describe lifecycle events, never capsule content.
 */
class Provider implements IProvider {
	public const TYPE_CAPSULE_SEALED = 'capsule_sealed';
	public const TYPE_CAPSULE_OPENED = 'capsule_opened';
	public const TYPE_CAPSULE_BROKEN = 'capsule_broken';
	public const TYPE_FILM_RENDERED = 'film_rendered';
	public const TYPE_TIMELAPSE_RENDERED = 'timelapse_rendered';

	public function __construct(
		private IL10N $l10n,
		private IURLGenerator $urlGenerator,
	) {
	}

	public function parse($language, IEvent $event, ?IEvent $previousEvent = null): IEvent {
		if ($event->getApp() !== Application::APP_ID) {
			throw new \InvalidArgumentException('Wrong app');
		}

		$params = $event->getSubjectParameters();
		$title = (string)($params['title'] ?? '');

		switch ($event->getSubject()) {
			case self::TYPE_CAPSULE_SEALED:
				$event->setParsedSubject($this->l10n->t('Sealed the time capsule “%s”', [$title]));
				$event->setIcon($this->urlGenerator->imagePath(Application::APP_ID, 'app.svg'));
				break;
			case self::TYPE_CAPSULE_OPENED:
				$event->setParsedSubject($this->l10n->t('Opened the time capsule “%s”', [$title]));
				$event->setIcon($this->urlGenerator->imagePath(Application::APP_ID, 'app.svg'));
				break;
			case self::TYPE_CAPSULE_BROKEN:
				$event->setParsedSubject($this->l10n->t('Broke the seal of “%s”', [$title]));
				$event->setIcon($this->urlGenerator->imagePath(Application::APP_ID, 'app.svg'));
				$event->setType('chronos_alert');
				break;
			case self::TYPE_FILM_RENDERED:
				$event->setParsedSubject($this->l10n->t('Rendered the film “%s”', [$title]));
				$event->setIcon($this->urlGenerator->imagePath(Application::APP_ID, 'app.svg'));
				break;
			case self::TYPE_TIMELAPSE_RENDERED:
				$event->setParsedSubject($this->l10n->t('Rendered the timelapse “%s”', [$title]));
				$event->setIcon($this->urlGenerator->imagePath(Application::APP_ID, 'app.svg'));
				break;
			default:
				throw new \InvalidArgumentException('Unknown subject');
		}

		if (!empty($params['id'])) {
			$event->setLink($this->urlGenerator->linkToRouteAbsolute('chronos.capsule.show', ['id' => (int)$params['id']]));
		}

		return $event;
	}
}
