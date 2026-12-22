<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\BackgroundJob;

use OCA\Chronos\Service\ThenNowService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Looks at the framing of the photos "Then & now" wants to compare. Queued
 * only after a user opened that page; same budget as the index job, and the
 * service queues the next run itself while photos are left.
 */
class ThenNowJob extends QueuedJob {
	private const BUDGET_SECONDS = 50;

	public function __construct(
		ITimeFactory $time,
		private ThenNowService $thenNow,
		private IUserManager $userManager,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
	}

	protected function run($argument): void {
		$userId = is_array($argument) ? (string)($argument['userId'] ?? '') : '';
		if ($userId === '' || !$this->userManager->userExists($userId)) {
			return;
		}
		try {
			$this->thenNow->look($userId, self::BUDGET_SECONDS);
		} catch (\Throwable $e) {
			$this->logger->error('Chronos: Then and now job failed for ' . $userId . ': ' . $e->getMessage());
		}
	}
}
