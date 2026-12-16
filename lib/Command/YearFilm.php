<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Command;

use OCA\Chronos\Db\ProjectMapper;
use OCA\Chronos\Service\RenderService;
use OCA\Chronos\Service\YearFilmService;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ chronos:yearfilm [user]` — support tool for the automatic year film.
 *
 * Without a user it does what the background job does (finish and notify,
 * then make films for everyone who is due). With a user it makes that user's
 * film now, skipping the once-per-hour limit but not the minimum of photos.
 */
class YearFilm extends Command {
	public function __construct(
		private IUserManager $userManager,
		private YearFilmService $yearFilm,
		private ProjectMapper $projects,
		private RenderService $renderer,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this
			->setName('chronos:yearfilm')
			->setDescription('Make the year in review film for one user, or run what the background job does')
			->addArgument('user', InputArgument::OPTIONAL, 'User id (omit to run the due check for everyone)')
			->addOption('year', null, InputOption::VALUE_REQUIRED, 'Year of the film (default: the year the button would offer)')
			->addOption('now', null, InputOption::VALUE_NONE, 'Render in this process instead of queueing the render')
			->addOption('state', null, InputOption::VALUE_NONE, 'Only print the stored state of the user');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$user = $input->getArgument('user');
		if (!is_string($user) || $user === '') {
			$stats = $this->yearFilm->runDue();
			$output->writeln('Year film check: ' . json_encode($stats));
			return 0;
		}
		if (!$this->userManager->userExists($user)) {
			$output->writeln('<error>Unknown user: ' . $user . '</error>');
			return 1;
		}
		if ($input->getOption('state')) {
			$output->writeln((string)json_encode($this->yearFilm->state($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
			return 0;
		}

		$year = $input->getOption('year');
		$result = $this->yearFilm->generateNow($user, is_string($year) && $year !== '' ? (int)$year : null, true);
		switch ($result['status']) {
			case 'created':
				$project = $result['project'];
				$output->writeln('Created project ' . $project->getId() . ' (' . $project->getTitle() . ', status ' . $project->getStatus() . ')');
				if ($input->getOption('now') && $project->getStatus() === 'queued') {
					// the queued RenderJob finds a finished project and does nothing
					$project = $this->renderer->renderProject($project);
					$this->yearFilm->onRenderFinished((int)$project->getId());
					$output->writeln('Rendered: ' . $project->getStatus());
				}
				return 0;
			case 'too_few':
				$output->writeln('<comment>Not enough indexed photos in ' . ($result['year'] ?? '') . ': ' . ($result['count'] ?? 0) . ' (needs 12). Run occ chronos:index first.</comment>');
				return 2;
			case 'busy':
				$output->writeln('<comment>A year film of this user is still rendering.</comment>');
				return 3;
			default:
				$output->writeln('<error>Could not make the film: ' . $result['status'] . '</error>');
				return 1;
		}
	}
}
