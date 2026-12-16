<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\BackgroundJob;

use OCA\Chronos\Service\YearFilmService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Every ten minutes: make the "year in review" film for users whose day has
 * come. When nobody is due this is one preference query and no work.
 *
 * It creates at most a few projects per run, queues at most one render
 * (through the normal RenderJob queue) and starts nothing while another
 * render is waiting or running. Time insensitive, so admins who move
 * heavy jobs into a maintenance window get the renders there.
 */
class YearFilmJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private YearFilmService $yearFilm,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
		$this->setAllowParallelRuns(false);
	}

	protected function run($argument): void {
		try {
			$stats = $this->yearFilm->runDue();
		} catch (\Throwable $e) {
			$this->logger->error('Chronos: Year film job failed: ' . $e->getMessage());
			return;
		}
		if ($stats['created'] > 0 || $stats['finalized'] > 0) {
			$this->logger->info('Chronos: Year film job: ' . json_encode($stats));
		}
	}
}
