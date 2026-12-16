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
	public const SUBJECT_YEAR_FILM = 'year_film';
	public const SUBJECT_ON_THIS_DAY = 'on_this_day';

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
			case self::SUBJECT_YEAR_FILM:
				$year = (int)($params['year'] ?? 0);
				$state = (string)($params['state'] ?? 'ready');
				if ($state === 'failed') {
					$notification->setParsedSubject($l->t('Your %s film could not be rendered', [(string)$year]));
					$notification->setParsedMessage($l->t('Open it in Chronos to try again.'));
				} elseif ($state === 'preview') {
					$notification->setParsedSubject($l->t('Your %s film is ready to preview', [(string)$year]));
					$notification->setParsedMessage($l->t('This server cannot render videos, but you can watch the film in Chronos.'));
				} else {
					$notification->setParsedSubject($l->t('Your %s film is ready', [(string)$year]));
					$notification->setParsedMessage($l->t('Chronos made your year in review. Watch it, change it or share it.'));
				}
				$link = $this->urlGenerator->linkToRouteAbsolute('chronos.page.films') . '#/films?project=' . (int)($params['projectId'] ?? 0);
				break;
			case self::SUBJECT_ON_THIS_DAY:
				$count = max(1, (int)($params['count'] ?? 1));
				$yearCount = max(1, (int)($params['yearCount'] ?? 1));
				$yearsAgo = max(1, (int)($params['yearsAgo'] ?? 1));
				if ($yearCount === 1) {
					$notification->setParsedSubject($l->n('%n year ago today', '%n years ago today', $yearsAgo));
				} else {
					$notification->setParsedSubject($l->n('On this day: memories from %n year', 'On this day: memories from %n different years', $yearCount));
				}
				$notification->setParsedMessage($l->n('You have %n photo or video from this day. Open them and make a film.', 'You have %n photos and videos from this day. Open them and make a film.', $count));
				$date = (string)($params['date'] ?? '');
				$link = $this->urlGenerator->linkToRouteAbsolute('chronos.page.index') . '#/onthisday' . (preg_match('/^\d{2}-\d{2}$/', $date) === 1 ? '?date=' . $date : '');
				break;
			default:
				throw new UnknownNotificationException();
		}

		// the notifications app only accepts an absolute URL here
		$notification->setIcon($this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app.svg')));
		$notification->setLink($link);
		return $notification;
	}
}
