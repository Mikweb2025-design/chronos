<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\BackgroundJob;

use OCA\Chronos\Db\ProjectMapper;
use OCA\Chronos\Service\RenderService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

/**
 * Renders exactly one project. Queueing is the only way to start a render, so
 * a request never blocks for minutes and a crashed worker leaves a visible
 * "failed" state instead of a hanging spinner.
 */
class RenderJob extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private ProjectMapper $projects,
		private RenderService $renderer,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
	}

	protected function run($argument): void {
		$projectId = is_array($argument) ? (int)($argument['projectId'] ?? 0) : (int)$argument;
		if ($projectId <= 0) {
			return;
		}
		$project = $this->projects->findById($projectId);
		if ($project === null || $project->getStatus() === 'done') {
			return;
		}
		try {
			$this->renderer->renderProject($project);
		} catch (\Throwable $e) {
			$this->logger->error('Chronos: Render job ' . $projectId . ' failed: ' . $e->getMessage());
		}
	}
}
