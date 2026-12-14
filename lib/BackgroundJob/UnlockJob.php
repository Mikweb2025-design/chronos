<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\BackgroundJob;

use OCA\Chronos\Activity\Provider as ActivityProvider;
use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Capsule\UnlockRule;
use OCA\Chronos\Db\Capsule;
use OCA\Chronos\Db\CapsuleRecipient;
use OCA\Chronos\Db\CapsuleRecipientMapper;
use OCA\Chronos\Notification\Notifier;
use OCA\Chronos\Service\CapsuleService;
use OCP\Activity\IManager as IActivityManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IURLGenerator;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;

/**
 * Every five minutes: announce capsules whose unlock date has passed.
 *
 * The server clock is the only clock that matters here. Notifications are
 * idempotent because `notified_at` is written after a successful send.
 */
class UnlockJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private CapsuleService $capsules,
		private CapsuleRecipientMapper $recipients,
		private INotificationManager $notifications,
		private IActivityManager $activityManager,
		private IURLGenerator $urlGenerator,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(300);
	}

	protected function run($argument): void {
		$now = $this->time->getTime();
		foreach ($this->capsules->dueCapsules($now) as $capsule) {
			$this->announce($capsule, $now);
		}
	}

	private function announce(Capsule $capsule, int $now): void {
		$recipients = $this->recipients->findByCapsule((int)$capsule->getId());
		$targets = [];
		foreach ($recipients as $recipient) {
			if ($recipient->getType() === CapsuleRecipient::TYPE_USER && $recipient->getNotifiedAt() === null) {
				$targets[$recipient->getUserId()][] = $recipient;
			}
		}
		// The owner always gets the "it can be opened" note.
		$targets[$capsule->getOwnerId()][] = null;

		foreach ($targets as $userId => $rows) {
			if ($userId === null || $userId === '') {
				continue;
			}
			$this->notify($userId, Notifier::SUBJECT_UNLOCKED, [
				'id' => (int)$capsule->getId(),
				'title' => $capsule->getTitle(),
			]);
			foreach ($rows as $row) {
				if ($row instanceof CapsuleRecipient) {
					$row->setNotifiedAt($now);
					try {
						$this->recipients->update($row);
					} catch (\Throwable $e) {
						$this->logger->debug('Chronos: Could not mark recipient notified: ' . $e->getMessage());
					}
				}
			}
		}

		$event = $this->activityManager->generateEvent();
		$event->setApp(Application::APP_ID)
			->setType(ActivityProvider::TYPE_CAPSULE_OPENED)
			->setAffectedUser($capsule->getOwnerId())
			->setAuthor('')
			->setTimestamp($now)
			->setSubject(ActivityProvider::TYPE_CAPSULE_OPENED, [
				'id' => (int)$capsule->getId(),
				'title' => $capsule->getTitle(),
			]);
		try {
			$this->activityManager->publish($event);
		} catch (\Throwable $e) {
			$this->logger->debug('Chronos: Could not publish unlock activity: ' . $e->getMessage());
		}
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function notify(string $userId, string $subject, array $params): void {
		$notification = $this->notifications->createNotification();
		$notification->setApp(Application::APP_ID)
			->setUser($userId)
			->setDateTime(new \DateTime())
			->setObject('capsule', (string)($params['id'] ?? 0))
			->setSubject($subject, $params)
			->setLink($this->urlGenerator->linkToRouteAbsolute('chronos.page.capsules'));
		try {
			$this->notifications->notify($notification);
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not send unlock notification: ' . $e->getMessage());
		}
	}
}
