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
 * "Collect memories": one contribution link per draft capsule and the pending
 * contributions sent through it.
 *
 * Nothing identifying is stored about a contributor beyond what they typed
 * (display name, text); no IP address, no user agent.
 */
class Version1010Date20261216120000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('chronos_contrib_links')) {
			$table = $schema->createTable('chronos_contrib_links');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('capsule_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('owner_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			// SHA-256 of the token: the only thing the public lookup uses.
			$table->addColumn('token_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			// Token encrypted with the instance secret, so the owner can copy the
			// link again later. Never exposed to anyone but the authenticated owner.
			$table->addColumn('token_enc', Types::TEXT, ['notnull' => false]);
			$table->addColumn('password_hash', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('enabled', Types::BOOLEAN, ['notnull' => false, 'default' => true]);
			$table->addColumn('expires_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('max_pending', Types::INTEGER, ['notnull' => true, 'default' => 50]);
			$table->addColumn('last_notified_at', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id'], 'chronos_clinks_id');
			$table->addUniqueIndex(['capsule_id'], 'chronos_clinks_capsule');
			$table->addUniqueIndex(['token_hash'], 'chronos_clinks_token');
			$table->addIndex(['owner_id'], 'chronos_clinks_owner');
		}

		if (!$schema->hasTable('chronos_contribs')) {
			$table = $schema->createTable('chronos_contribs');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('capsule_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('owner_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('display_name', Types::STRING, ['notnull' => true, 'length' => 64, 'default' => '']);
			$table->addColumn('body', Types::TEXT, ['notnull' => false]);
			// JSON list of {name, mime, size} for files in the owner's storage.
			$table->addColumn('files_json', Types::TEXT, ['notnull' => false]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id'], 'chronos_contribs_id');
			$table->addIndex(['capsule_id', 'created_at'], 'chronos_contribs_capsule');
			$table->addIndex(['owner_id'], 'chronos_contribs_owner');
		}

		return $schema;
	}
}
