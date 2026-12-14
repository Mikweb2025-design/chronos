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
 * @extends QBMapper<Capsule>
 */
class CapsuleMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'chronos_capsules', Capsule::class);
	}

	public function findByIdAndOwner(int $id, string $ownerId): ?Capsule {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}

	public function findById(int $id): ?Capsule {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}

	/** @return Capsule[] */
	public function findByOwner(string $ownerId, int $limit = 200): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)))
			->orderBy('unlock_at', 'ASC')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}

	/**
	 * Due capsules: sealed and past their unlock date.
	 *
	 * @return Capsule[]
	 */
	public function findDue(int $now, int $limit = 100): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('state', $qb->createNamedParameter(Capsule::STATE_SEALED)))
			->andWhere($qb->expr()->lte('unlock_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)))
			->orderBy('unlock_at', 'ASC')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}

	/**
	 * @return Capsule[]
	 */
	public function findSealed(int $offset = 0, int $limit = 500): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('state', $qb->createNamedParameter(Capsule::STATE_SEALED)))
			->orderBy('id', 'ASC')
			->setFirstResult(max(0, $offset))
			->setMaxResults(max(1, $limit));
		return $this->findEntities($qb);
	}

	/**
	 * @return Capsule[]
	 */
	public function findAll(int $offset = 0, int $limit = 500): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->orderBy('id', 'ASC')
			->setFirstResult(max(0, $offset))
			->setMaxResults(max(1, $limit));
		return $this->findEntities($qb);
	}

	public function deleteByOwner(string $ownerId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)));
		$qb->executeStatement();
	}

	/**
	 * Capsules where the given user is a recipient (but not the owner).
	 *
	 * @return Capsule[]
	 */
	public function findIncoming(string $userId, int $limit = 200): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.*')
			->from($this->tableName, 'c')
			->innerJoin('c', 'chronos_capsule_recipients', 'r', $qb->expr()->eq('r.capsule_id', 'c.id'))
			->where($qb->expr()->eq('r.user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->neq('c.owner_id', $qb->createNamedParameter($userId)))
			->orderBy('c.unlock_at', 'ASC')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}
}
