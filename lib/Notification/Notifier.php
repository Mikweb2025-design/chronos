<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Notification;

use OCA\Chronos\AppInfo\Application;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

/**
 * Capsule notifications: "your capsule can be opened" and "someone sent you a
 * capsule that opens on ...". No content is ever put into the notification.
 */
class Notifier implements INotifier {
	public const SUBJECT_UNLOCKED = 'capsule_unlocked';
	public const SUBJECT_INCOMING = 'capsule_incoming';
	public const SUBJECT_OPENED = 'capsule_opened';
	public const SUBJECT_CONTRIBUTION = 'contribution_received';

	public function __construct(
		private IFactory $l10nFactory,
		private IURLGenerator $urlGenerator,
	) {
	}

	public function getID(): string {
		return Application::APP_ID;
	}

	public function getName(): string {
		return 'Chronos';
	}

	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID) {
			throw new UnknownNotificationException();
		}

		$l = $this->l10nFactory->get(Application::APP_ID, $languageCode);
		$params = $notification->getSubjectParameters();
		$title = (string)($params['title'] ?? '');

		switch ($notification->getSubject()) {
			case self::SUBJECT_UNLOCKED:
				$notification->setParsedSubject($l->t('Your time capsule “%s” can be opened', [$title]));
				$notification->setParsedMessage($l->t('The waiting time is over. Everything inside is exactly as you left it.'));
				$link = $this->urlGenerator->linkToRouteAbsolute('chronos.capsule.show', ['id' => (int)($params['id'] ?? 0)]);
				break;
			case self::SUBJECT_INCOMING:
				$notification->setParsedSubject($l->t('A time capsule for you: “%s”', [$title]));
				$notification->setParsedMessage($l->t('It opens on %s.', [(string)($params['unlockText'] ?? '')]));
				$link = $this->urlGenerator->linkToRouteAbsolute('chronos.page.capsules');
				break;
			case self::SUBJECT_OPENED:
				$notification->setParsedSubject($l->t('“%s” was opened', [$title]));
				$notification->setParsedMessage($l->t('Someone opened the capsule you sent.'));
				$link = $this->urlGenerator->linkToRouteAbsolute('chronos.capsule.show', ['id' => (int)($params['id'] ?? 0)]);
				break;
			case self::SUBJECT_CONTRIBUTION:
				$notification->setParsedSubject($l->t('New memory for “%s”', [$title]));
				$notification->setParsedMessage($l->t('Someone left a memory. Review it in the capsule before you seal it.'));
				$link = $this->urlGenerator->linkToRouteAbsolute('chronos.page.capsules') . '#/capsules/' . (int)($params['id'] ?? 0);
				break;
			default:
				throw new UnknownNotificationException();
		}

		$notification->setIcon($this->urlGenerator->imagePath(Application::APP_ID, 'app.svg'));
		$notification->setLink($link);
		return $notification;
	}
}
