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
 * @extends QBMapper<FilmLink>
 */
class FilmLinkMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'chronos_film_links', FilmLink::class);
	}

	public function findByTokenHash(string $tokenHash): ?FilmLink {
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

	/** Only the owner's own link: the id alone is never enough. */
	public function findOwned(int $id, string $ownerId, int $projectId): ?FilmLink {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)))
			->andWhere($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}

	/** @return list<FilmLink> */
	public function findByProject(int $projectId, string $ownerId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)))
			->orderBy('created_at', 'DESC')
			->setMaxResults(100);
		return array_values($this->findEntities($qb));
	}

	/** Links of the owner that can still be opened right now. */
	public function countActiveByOwner(string $ownerId, int $now): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id'))
			->from($this->tableName)
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)))
			->andWhere($qb->expr()->eq('enabled', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->eq('expires_at', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)),
				$qb->expr()->gt('expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)),
			))
			->andWhere($qb->expr()->orX(
				$qb->expr()->eq('max_views', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)),
				$qb->expr()->lt('views', $qb->createFunction('max_views')),
			));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/** Total rows of the owner (active or not): the hard ceiling against clutter. */
	public function countByOwner(string $ownerId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id'))
			->from($this->tableName)
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/**
	 * One view, counted atomically. The WHERE clause is the limit itself, so two
	 * visitors opening the last allowed view at the same moment cannot both get it.
	 *
	 * @return bool true when the view was granted
	 */
	public function registerView(int $id, int $now): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->tableName)
			->set('views', $qb->createFunction('views + 1'))
			->set('last_view_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('enabled', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->eq('expires_at', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)),
				$qb->expr()->gt('expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)),
			))
			->andWhere($qb->expr()->orX(
				$qb->expr()->eq('max_views', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)),
				$qb->expr()->lt('views', $qb->createFunction('max_views')),
			));
		return $qb->executeStatement() === 1;
	}

	public function deleteByProject(int $projectId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function deleteByOwner(string $ownerId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)));
		$qb->executeStatement();
	}

	/** Housekeeping: the oldest dead links of one owner, so revoked/expired rows never pile up. */
	public function deleteDeadByOwner(string $ownerId, int $now, int $keep): void {
		$rows = $this->findDeadIds($ownerId, $now);
		foreach (array_slice($rows, $keep) as $id) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete($this->tableName)->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
			$qb->executeStatement();
		}
	}

	/** @return list<int> newest first */
	private function findDeadIds(string $ownerId, int $now): array {
		$ids = [];
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)))
			->orderBy('created_at', 'DESC')
			->setMaxResults(500);
		foreach ($this->findEntities($qb) as $link) {
			if (!$link->isActive($now)) {
				$ids[] = (int)$link->getId();
			}
		}
		return $ids;
	}
}
