<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\BackgroundJob;

use OCA\Chronos\Service\OnThisDayService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Every ten minutes: send "on this day" notifications to the users whose
 * chosen hour has come. Nobody has to opt in for the job to be cheap: with no
 * subscriber it is one preference query. It only reads the metadata index (no
 * file is opened, nothing is rendered) and sends at most one notification per
 * user and local day.
 */
class OnThisDayJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private OnThisDayService $onThisDay,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(600);
		// a morning notification should arrive in the morning, not in the maintenance window
		$this->setTimeSensitivity(IJob::TIME_SENSITIVE);
		$this->setAllowParallelRuns(false);
	}

	protected function run($argument): void {
		try {
			$stats = $this->onThisDay->runDue();
		} catch (\Throwable $e) {
			$this->logger->error('Chronos: On this day job failed: ' . $e->getMessage());
			return;
		}
		if ($stats['notified'] > 0) {
			$this->logger->info('Chronos: On this day job: ' . json_encode($stats));
		}
	}
}
