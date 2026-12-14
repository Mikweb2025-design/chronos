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
 * Initial Chronos schema: media index, faces, projects, capsules.
 */
class Version1000Date20260101120000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('chronos_media')) {
			$table = $schema->createTable('chronos_media');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('file_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('taken_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('mtime', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('lat', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('lon', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('width', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('height', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('duration_ms', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 8, 'default' => 'image']);
			$table->addColumn('quality', Types::FLOAT, ['notnull' => true, 'default' => 0.5]);
			$table->addColumn('sharpness', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('etag', Types::STRING, ['notnull' => true, 'length' => 64, 'default' => '']);
			$table->addColumn('path', Types::STRING, ['notnull' => true, 'length' => 4000, 'default' => '']);
			$table->addColumn('favorite', Types::BOOLEAN, ['notnull' => true, 'default' => false]);
			$table->setPrimaryKey(['id'], 'chronos_media_id');
			$table->addUniqueIndex(['user_id', 'file_id'], 'chronos_media_user_file');
			$table->addIndex(['user_id', 'taken_at'], 'chronos_media_user_taken');
			$table->addIndex(['user_id', 'kind'], 'chronos_media_user_kind');
		}

		if (!$schema->hasTable('chronos_faces')) {
			$table = $schema->createTable('chronos_faces');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('file_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('cluster_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('x', Types::FLOAT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('y', Types::FLOAT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('w', Types::FLOAT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('h', Types::FLOAT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('yaw', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('pitch', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('eye_l_x', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('eye_l_y', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('eye_r_x', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('eye_r_y', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('sharpness', Types::FLOAT, ['notnull' => true, 'default' => 0.5]);
			$table->setPrimaryKey(['id'], 'chronos_faces_id');
			$table->addIndex(['user_id', 'cluster_id'], 'chronos_faces_user_cluster');
			$table->addIndex(['user_id', 'file_id'], 'chronos_faces_user_file');
		}

		if (!$schema->hasTable('chronos_projects')) {
			$table = $schema->createTable('chronos_projects');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('type', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'film']);
			$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 255, 'default' => '']);
			$table->addColumn('template', Types::STRING, ['notnull' => true, 'length' => 32, 'default' => 'year']);
			$table->addColumn('params_json', Types::TEXT, ['notnull' => false]);
			$table->addColumn('storyboard_json', Types::TEXT, ['notnull' => false]);
			$table->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'draft']);
			$table->addColumn('progress', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('output_file_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('output_format', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'mp4']);
			$table->addColumn('error', Types::TEXT, ['notnull' => false]);
			$table->addColumn('render_log', Types::TEXT, ['notnull' => false]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id'], 'chronos_projects_id');
			$table->addIndex(['user_id', 'type'], 'chronos_projects_user_type');
			$table->addIndex(['status'], 'chronos_projects_status');
		}

		if (!$schema->hasTable('chronos_capsules')) {
			$table = $schema->createTable('chronos_capsules');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('owner_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 255, 'default' => '']);
			$table->addColumn('cover_style', Types::STRING, ['notnull' => true, 'length' => 32, 'default' => 'wax']);
			$table->addColumn('unlock_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('unlock_tz', Types::STRING, ['notnull' => true, 'length' => 64, 'default' => 'UTC']);
			$table->addColumn('unlock_rule_json', Types::TEXT, ['notnull' => false]);
			$table->addColumn('state', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'draft']);
			$table->addColumn('sealed_at', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('opened_at', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('vault_path', Types::STRING, ['notnull' => true, 'length' => 255, 'default' => '']);
			$table->addColumn('key_envelope', Types::TEXT, ['notnull' => false]);
			$table->addColumn('format_version', Types::INTEGER, ['notnull' => true, 'default' => 1]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id'], 'chronos_capsules_id');
			$table->addIndex(['owner_id', 'state'], 'chronos_capsules_owner_state');
			$table->addIndex(['state', 'unlock_at'], 'chronos_capsules_unlock');
		}

		if (!$schema->hasTable('chronos_capsule_recipients')) {
			$table = $schema->createTable('chronos_capsule_recipients');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('capsule_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('type', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'self']);
			$table->addColumn('user_id', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('email', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('label', Types::STRING, ['notnull' => true, 'length' => 255, 'default' => '']);
			$table->addColumn('token_hash', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('password_hash', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('notified_at', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('opened_at', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id'], 'chronos_recips_id');
			$table->addIndex(['capsule_id'], 'chronos_recips_capsule');
			$table->addUniqueIndex(['token_hash'], 'chronos_recips_token');
			$table->addIndex(['user_id'], 'chronos_recips_user');
		}

		if (!$schema->hasTable('chronos_capsule_items')) {
			$table = $schema->createTable('chronos_capsule_items');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('capsule_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'file']);
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255, 'default' => '']);
			$table->addColumn('mime', Types::STRING, ['notnull' => true, 'length' => 128, 'default' => 'application/octet-stream']);
			$table->addColumn('size', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('vault_name', Types::STRING, ['notnull' => true, 'length' => 128, 'default' => '']);
			$table->addColumn('checksum', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('original_file_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('sort', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id'], 'chronos_items_id');
			$table->addIndex(['capsule_id', 'sort'], 'chronos_items_capsule');
		}

		return $schema;
	}
}
