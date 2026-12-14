<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<CapsuleItem>
 */
class CapsuleItemMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'chronos_capsule_items', CapsuleItem::class);
	}

	/** @return CapsuleItem[] */
	public function findByCapsule(int $capsuleId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('capsule_id', $qb->createNamedParameter($capsuleId, IQueryBuilder::PARAM_INT)))
			->orderBy('sort', 'ASC')
			->addOrderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	public function findOne(int $capsuleId, int $itemId): ?CapsuleItem {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($itemId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('capsule_id', $qb->createNamedParameter($capsuleId, IQueryBuilder::PARAM_INT)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	public function deleteByCapsule(int $capsuleId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('capsule_id', $qb->createNamedParameter($capsuleId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function countByCapsule(int $capsuleId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id'))
			->from($this->tableName)
			->where($qb->expr()->eq('capsule_id', $qb->createNamedParameter($capsuleId, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	public function nextSort(int $capsuleId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->max('sort'))
			->from($this->tableName)
			->where($qb->expr()->eq('capsule_id', $qb->createNamedParameter($capsuleId, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$max = $result->fetchOne();
		$result->closeCursor();
		return (int)$max + 1;
	}
}
