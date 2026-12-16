<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\AppInfo;

use OCA\Chronos\Middleware\ExceptionMiddleware;
use OCA\Chronos\Activity\Provider as ActivityProvider;
use OCA\Chronos\Capabilities;
use OCA\Chronos\Listener\ContributionTrashListener;
use OCA\Chronos\Listener\NodeDeletedListener;
use OCA\Chronos\Listener\NodeWrittenListener;
use OCA\Chronos\Listener\UserDeletedListener;
use OCA\Chronos\Music\MusicLibrary;
use OCA\Chronos\Notification\Notifier;
use OCP\Activity\IManager as IActivityManager;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Files\Events\Node\NodeDeletedEvent;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\User\Events\UserDeletedEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'chronos';

	/** Bump when the vault format changes in an incompatible way. */
	public const VAULT_FORMAT_VERSION = 1;

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerCapability(Capabilities::class);
		$context->registerNotifierService(Notifier::class);
		$context->registerMiddleware(ExceptionMiddleware::class);

		$context->registerService(MusicLibrary::class, static function (): MusicLibrary {
			return new MusicLibrary(MusicLibrary::defaultDir());
		});

		$context->registerEventListener(NodeWrittenEvent::class, NodeWrittenListener::class);
		$context->registerEventListener(NodeDeletedEvent::class, NodeDeletedListener::class);
		$context->registerEventListener(UserDeletedEvent::class, UserDeletedListener::class);
		// Files_Trashbin is optional; the event name is just a string until it is dispatched.
		$context->registerEventListener('OCA\\Files_Trashbin\\Events\\MoveToTrashEvent', ContributionTrashListener::class);
	}

	public function boot(IBootContext $context): void {
		$context->injectFn(function (IActivityManager $activityManager): void {
			$activityManager->registerProvider(ActivityProvider::class);
		});
	}
}
