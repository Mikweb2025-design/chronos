<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<CapsuleRecipient>
 */
class CapsuleRecipientMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'chronos_capsule_recipients', CapsuleRecipient::class);
	}

	/** @return CapsuleRecipient[] */
	public function findByCapsule(int $capsuleId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('capsule_id', $qb->createNamedParameter($capsuleId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	public function findByTokenHash(string $tokenHash): ?CapsuleRecipient {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('token_hash', $qb->createNamedParameter($tokenHash)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}

	public function findForUser(int $capsuleId, string $userId): ?CapsuleRecipient {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('capsule_id', $qb->createNamedParameter($capsuleId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}

	public function deleteByCapsule(int $capsuleId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('capsule_id', $qb->createNamedParameter($capsuleId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function deleteByCapsuleAndType(int $capsuleId, string $type): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('capsule_id', $qb->createNamedParameter($capsuleId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('type', $qb->createNamedParameter($type)));
		$qb->executeStatement();
	}

	/**
	 * Owners whose account was deleted keep capsules if there are recipients
	 * left. This returns capsule ids that only had this user as recipient.
	 *
	 * @return int[]
	 */
	public function orphanedCapsuleIds(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('capsule_id')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		$ids = array_map('intval', $result->fetchAll(\PDO::FETCH_COLUMN));
		$result->closeCursor();
		return $ids;
	}
}
