<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Listener;

use OCA\Chronos\Service\ContributionStorage;
use OCA\Chronos\Service\MediaIndexService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\Node;
use Psr\Log\LoggerInterface;

/**
 * Keeps the media index fresh without a full rescan: a written photo is
 * indexed immediately, everything else is picked up by the nightly job.
 *
 * @template-implements IEventListener<NodeWrittenEvent>
 */
class NodeWrittenListener implements IEventListener {
	public function __construct(
		private MediaIndexService $indexer,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof NodeWrittenEvent) {
			return;
		}
		$node = $event->getNode();
		if (!$node instanceof Node) {
			return;
		}
		try {
			// Photos sent in by contributors wait here for review: they are not
			// the owner's own memories and must not enter the media index.
			if (str_contains($node->getPath(), '/files/' . ContributionStorage::BASE . '/')) {
				return;
			}
			$owner = $node->getOwner();
			if ($owner === null) {
				return;
			}
			$this->indexer->indexNode($owner->getUID(), $node);
		} catch (\Throwable $e) {
			$this->logger->debug('Chronos: Incremental index failed: ' . $e->getMessage());
		}
	}
}
