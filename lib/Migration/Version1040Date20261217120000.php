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
 * "Share a film": public links to a rendered film.
 *
 * A link points at a project, never at a file: the file is looked up from the
 * project on every request, so a link can only ever serve the rendered film of
 * its own project. Nothing about a visitor is stored, only a counter.
 */
class Version1040Date20261217120000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('chronos_film_links')) {
			$table = $schema->createTable('chronos_film_links');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('project_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('owner_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			// SHA-256 of the token: the only thing the public lookup uses.
			$table->addColumn('token_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			// Token encrypted with the instance secret, so the owner can copy the
			// link again later. Never exposed to anyone but the authenticated owner.
			$table->addColumn('token_enc', Types::TEXT, ['notnull' => false]);
			$table->addColumn('password_hash', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('enabled', Types::BOOLEAN, ['notnull' => false, 'default' => true]);
			// 0 = never expires, 0 = no limit of views
			$table->addColumn('expires_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('max_views', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('views', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('last_view_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id'], 'chronos_flinks_id');
			$table->addUniqueIndex(['token_hash'], 'chronos_flinks_token');
			$table->addIndex(['project_id'], 'chronos_flinks_project');
			$table->addIndex(['owner_id'], 'chronos_flinks_owner');
		}

		return $schema;
	}
}
