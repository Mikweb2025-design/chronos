<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// Composer's autoloader, plus the Nextcloud public API (OCP, NCU) from the dev
// dependency nextcloud/ocp, so tests can load classes that extend OCP classes
// (mappers) even when the shipped vendor/ was optimised without it.
require __DIR__ . '/../../vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
	foreach (['OCP\\' => 'OCP', 'NCU\\' => 'NCU'] as $prefix => $dir) {
		if (str_starts_with($class, $prefix)) {
			$file = __DIR__ . '/../../vendor/nextcloud/ocp/' . $dir . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
			if (is_file($file)) {
				require $file;
			}
			return;
		}
	}
});
