<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Command;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Db\CapsuleItem;
use OCA\Chronos\Db\CapsuleItemMapper;
use OCA\Chronos\Db\CapsuleMapper;
use OCA\Chronos\Service\CapsuleVault;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ chronos:capsules:verify`
 *
 * Proves that every sealed capsule can still be decrypted, byte for byte,
 * without writing plaintext to disk. Run it before a backup and after a
 * restore: it is the only way to know that a capsule will open in ten years.
 */
class VerifyCapsules extends Command {
	public function __construct(
		private CapsuleMapper $capsules,
		private CapsuleItemMapper $items,
		private CapsuleVault $vault,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this
			->setName('chronos:capsules:verify')
			->setDescription('Verify that every sealed capsule can be decrypted')
			->addOption('capsule', 'c', InputOption::VALUE_REQUIRED, 'Only verify one capsule id')
			->addOption('all', 'a', InputOption::VALUE_NONE, 'Include drafts and opened capsules');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$only = $input->getOption('capsule');
		$all = (bool)$input->getOption('all');

		$rows = [];
		$broken = 0;
		$checked = 0;
		$offset = 0;
		do {
			$batch = $only !== null
				? array_values(array_filter([$this->capsules->findById((int)$only)]))
				: ($all ? $this->capsules->findAll($offset, 200) : $this->capsules->findSealed($offset, 200));
			foreach ($batch as $capsule) {
				if ($capsule === null) {
					continue;
				}
				$checked++;
				$problems = [];
				$capsuleItems = $this->items->findByCapsule((int)$capsule->getId());
				if ($capsuleItems === []) {
					$problems[] = 'no items';
				}
				foreach ($capsuleItems as $item) {
					/** @var CapsuleItem $item */
					$name = $item->getName();
					if ($item->getVaultName() === '' || !$this->vault->exists((int)$capsule->getId(), $item->getVaultName())) {
						$problems[] = $name . ': missing';
						continue;
					}
					if (!$this->vault->verify($capsule, $item->getVaultName())) {
						$problems[] = $name . ': checksum mismatch';
					}
				}

				$rows[] = [
					(string)$capsule->getId(),
					(string)$capsule->getState(),
					(string)$capsule->getTitle(),
					count($capsuleItems) . ' item(s)',
					$problems === [] ? 'ok' : 'BROKEN',
				];
				if ($problems !== []) {
					$broken++;
					$output->writeln(sprintf(
						'<error>Capsule %d (%s) is broken: %s</error>',
						$capsule->getId(),
						$capsule->getTitle(),
						implode('; ', $problems)
					));
				}
			}
			$offset += 200;
		} while ($only === null && count($batch) === 200);

		$table = new Table($output);
		$table->setHeaders(['ID', 'State', 'Title', 'Items', 'Vault']);
		$table->setRows($rows);
		$table->render();

		$output->writeln(sprintf(
			'%d capsule(s) checked, %d broken. Vault format version %d.',
			$checked,
			$broken,
			Application::VAULT_FORMAT_VERSION
		));

		return $broken === 0 ? 0 : 1;
	}
}
