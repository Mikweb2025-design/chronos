<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Listener;

use OCA\Chronos\Db\CapsuleMapper;
use OCA\Chronos\Db\CapsuleRecipientMapper;
use OCA\Chronos\Db\ContributionLinkMapper;
use OCA\Chronos\Db\ContributionMapper;
use OCA\Chronos\Db\FilmLinkMapper;
use OCA\Chronos\Service\ContributionStorage;
use OCA\Chronos\Service\MediaIndexService;
use OCA\Chronos\Service\OnThisDayService;
use OCA\Chronos\Service\ThenNowService;
use OCA\Chronos\Service\TraditionService;
use OCA\Chronos\Service\YearFilmService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;
use Psr\Log\LoggerInterface;

/**
 * Account deletion must not leave media index rows or recipient links behind.
 * Sealed capsules owned by the deleted user are kept: recipients may still be
 * waiting for them, and the vault key stays wrapped with the instance key.
 *
 * @template-implements IEventListener<UserDeletedEvent>
 */
class UserDeletedListener implements IEventListener {
	public function __construct(
		private MediaIndexService $indexer,
		private CapsuleRecipientMapper $recipients,
		private CapsuleMapper $capsules,
		private ContributionMapper $contributions,
		private ContributionLinkMapper $contributionLinks,
		private ContributionStorage $contributionStorage,
		private YearFilmService $yearFilm,
		private OnThisDayService $onThisDay,
		private FilmLinkMapper $filmLinks,
		private ThenNowService $thenNow,
		private TraditionService $traditions,
		private \OCA\Chronos\Service\WeekService $weeks,
		private \OCA\Chronos\Service\TapestryService $tapestry,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof UserDeletedEvent) {
			return;
		}
		$userId = $event->getUser()->getUID();
		try {
			$this->indexer->reset($userId);
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not clear media index of deleted user: ' . $e->getMessage());
		}

		// Public film links go before the films they point to, and on their own:
		// a failure elsewhere must never leave a link to a deleted account behind
		try {
			$this->filmLinks->deleteByOwner($userId);
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not remove the film links of a deleted user: ' . $e->getMessage());
		}

		try {
			$this->onThisDay->forgetUser($userId);
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not clear the on this day settings of a deleted user: ' . $e->getMessage());
		}

		try {
			$this->thenNow->forgetUser($userId);
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not clear the then and now data of a deleted user: ' . $e->getMessage());
		}

		try {
			$this->traditions->forgetUser($userId);
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not clear the traditions of a deleted user: ' . $e->getMessage());
		}

		try {
			$this->weeks->forgetUser($userId);
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not clear the life in weeks data of a deleted user: ' . $e->getMessage());
		}

		try {
			$this->tapestry->forgetUser($userId);
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not clear the tapestry of a deleted user: ' . $e->getMessage());
		}

		// Year film setting, the auto films and their rendered files
		try {
			$this->yearFilm->forgetUser($userId);
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not clear the year film data of a deleted user: ' . $e->getMessage());
		}

		// Pending contributions of the account: rows first (what matters for the
		// database), then the photos in the owner's storage as far as it still exists.
		try {
			$capsuleIds = [];
			foreach ($this->contributions->findByOwner($userId) as $contribution) {
				$capsuleIds[(int)$contribution->getCapsuleId()] = true;
			}
			$this->contributions->deleteByOwner($userId);
			$this->contributionLinks->deleteByOwner($userId);
			foreach (array_keys($capsuleIds) as $capsuleId) {
				$this->contributionStorage->discardCapsule($userId, $capsuleId);
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not clear contributions of deleted user: ' . $e->getMessage());
		}

		foreach ($this->capsules->findByOwner($userId) as $capsule) {
			if ($capsule->isSealed()) {
				continue;
			}
			try {
				$this->capsules->delete($capsule);
			} catch (\Throwable $e) {
				$this->logger->warning('Chronos: Could not delete capsule of removed user: ' . $e->getMessage());
			}
		}

		foreach ($this->recipients->orphanedCapsuleIds($userId) as $capsuleId) {
			try {
				$this->recipients->deleteByCapsuleAndType($capsuleId, 'self');
			} catch (\Throwable $e) {
				$this->logger->debug('Chronos: Could not clean recipient rows: ' . $e->getMessage());
			}
		}
	}
}
