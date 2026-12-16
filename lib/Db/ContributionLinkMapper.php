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
 * @extends QBMapper<ContributionLink>
 */
class ContributionLinkMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'chronos_contrib_links', ContributionLink::class);
	}

	public function findByTokenHash(string $tokenHash): ?ContributionLink {
		return $this->findOneBy('token_hash', $tokenHash, false);
	}

	public function findByCapsule(int $capsuleId): ?ContributionLink {
		return $this->findOneBy('capsule_id', $capsuleId, true);
	}

	public function deleteByCapsule(int $capsuleId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('capsule_id', $qb->createNamedParameter($capsuleId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function deleteByOwner(string $ownerId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)));
		$qb->executeStatement();
	}

	private function findOneBy(string $column, string|int $value, bool $int): ?ContributionLink {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq($column, $qb->createNamedParameter($value, $int ? IQueryBuilder::PARAM_INT : IQueryBuilder::PARAM_STR)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}
}
