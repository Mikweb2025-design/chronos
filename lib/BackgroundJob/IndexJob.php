<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\BackgroundJob;

use OCA\Chronos\Service\MediaIndexService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

/**
 * Incremental index of one user's media library.
 *
 * The job budget is 50 seconds. If the walk did not finish, a new job is
 * queued with the same user, so a 200k photo library is indexed over several
 * cron runs instead of hitting the PHP memory limit.
 */
class IndexJob extends QueuedJob {
	public const BUDGET_SECONDS = 50;

	public function __construct(
		ITimeFactory $time,
		private MediaIndexService $indexer,
		private IJobList $jobList,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
	}

	protected function run($argument): void {
		$userId = is_array($argument) ? (string)($argument['userId'] ?? '') : (string)$argument;
		if ($userId === '') {
			return;
		}

		try {
			$state = $this->indexer->indexUser($userId, self::BUDGET_SECONDS);
		} catch (\Throwable $e) {
			$this->logger->error('Chronos: Index job failed for ' . $userId . ': ' . $e->getMessage());
			return;
		}

		if (($state['phase'] ?? '') === 'partial') {
			$this->jobList->add(self::class, ['userId' => $userId]);
		}
	}
}
