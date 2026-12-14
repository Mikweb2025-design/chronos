<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Listener;

use OCA\Chronos\Service\MediaIndexService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\NodeDeletedEvent;
use OCP\Files\Node;
use Psr\Log\LoggerInterface;

/**
 * @template-implements IEventListener<NodeDeletedEvent>
 */
class NodeDeletedListener implements IEventListener {
	public function __construct(
		private MediaIndexService $indexer,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof NodeDeletedEvent) {
			return;
		}
		$node = $event->getNode();
		if (!$node instanceof Node) {
			return;
		}
		try {
			$fileId = (int)$node->getId();
			if ($fileId > 0) {
				$this->indexer->removeFile($fileId);
			}
		} catch (\Throwable $e) {
			$this->logger->debug('Chronos: Could not remove media index entry: ' . $e->getMessage());
		}
	}
}
