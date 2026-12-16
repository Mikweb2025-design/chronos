<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Listener;

use OCA\Chronos\Service\ContributionStorage;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Pending contributions are deleted for good (reject, capsule deleted, account
 * deleted): they must not end up in the owner's trash bin. The trash bin app
 * lets other apps opt out per node through this event.
 *
 * @template-implements IEventListener<Event>
 */
class ContributionTrashListener implements IEventListener {
	public function handle(Event $event): void {
		if (!method_exists($event, 'getNode') || !method_exists($event, 'disableTrashBin')) {
			return;
		}
		try {
			$path = (string)$event->getNode()->getPath();
		} catch (\Throwable) {
			return;
		}
		if (str_contains($path, '/files/' . ContributionStorage::BASE . '/')) {
			$event->disableTrashBin();
		}
	}
}
