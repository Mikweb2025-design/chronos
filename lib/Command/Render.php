<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Command;

use OCA\Chronos\BackgroundJob\RenderJob;
use OCA\Chronos\Db\ProjectMapper;
use OCA\Chronos\Service\RenderService;
use OCP\BackgroundJob\IJobList;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ chronos:render <projectId>` — queue or run one render synchronously.
 */
class Render extends Command {
	public function __construct(
		private ProjectMapper $projects,
		private RenderService $renderer,
		private IJobList $jobList,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this
			->setName('chronos:render')
			->setDescription('Render a Chronos project')
			->addArgument('projectId', InputArgument::REQUIRED, 'Project id')
			->addOption('now', null, InputOption::VALUE_NONE, 'Run the render in this process instead of queueing it');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$projectId = (int)$input->getArgument('projectId');
		$project = $this->projects->findById($projectId);
		if ($project === null) {
			$output->writeln('<error>Project not found</error>');
			return 1;
		}

		if (!$input->getOption('now')) {
			$project->setStatus('queued');
			$this->projects->update($project);
			$this->jobList->add(RenderJob::class, ['projectId' => $projectId]);
			$output->writeln('Queued render for project ' . $projectId);
			return 0;
		}

		$this->renderer->renderProject($project, function (int $percent, string $stage) use ($output): void {
			$output->write("\r" . str_pad($stage, 30) . ' ' . $percent . '%');
		});
		$output->writeln('');
		$output->writeln('Rendered project ' . $projectId);
		return 0;
	}
}
