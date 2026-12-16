<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Occasion templates for capsules (wedding, baptism, anniversary, birthday,
 * graduation). Existing capsules keep the neutral "classic" theme.
 */
class Version1050Date20261218120000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('chronos_capsules')) {
			$table = $schema->getTable('chronos_capsules');
			if (!$table->hasColumn('occasion')) {
				$table->addColumn('occasion', Types::STRING, [
					'notnull' => true,
					'length' => 32,
					'default' => 'classic',
				]);
			}
		}

		return $schema;
	}
}
