<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Command;

use OCA\Chronos\BackgroundJob\IndexJob;
use OCA\Chronos\Service\MediaIndexService;
use OCP\BackgroundJob\IJobList;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ chronos:index [user]` — rebuild the media index now instead of waiting
 * for cron, useful after a restore or when Memories was installed later.
 */
class Index extends Command {
	public function __construct(
		private IUserManager $userManager,
		private MediaIndexService $indexer,
		private IJobList $jobList,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this
			->setName('chronos:index')
			->setDescription('Index photos and videos for Chronos (all users when no user is given)')
			->addArgument('user', InputArgument::OPTIONAL, 'User id');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$user = $input->getArgument('user');
		if (is_string($user) && $user !== '') {
			if (!$this->userManager->userExists($user)) {
				$output->writeln('<error>Unknown user: ' . $user . '</error>');
				return 1;
			}
			$this->jobList->add(IndexJob::class, ['userId' => $user]);
			$output->writeln('Queued indexing for ' . $user);
			return 0;
		}

		$count = 0;
		$this->userManager->callForAllUsers(function ($user) use (&$count): void {
			$this->jobList->add(IndexJob::class, ['userId' => $user->getUID()]);
			$count++;
		});
		$output->writeln('Queued indexing for ' . $count . ' user(s)');
		return 0;
	}
}
