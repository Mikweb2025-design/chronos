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
 * @extends QBMapper<Media>
 */
class MediaMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'chronos_media', Media::class);
	}

	public function findByUserAndFile(string $userId, int $fileId): ?Media {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));

		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}

	public function deleteByUserAndFile(string $userId, int $fileId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function deleteByFileId(int $fileId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function deleteByUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$qb->executeStatement();
	}

	public function countByUser(string $userId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id'))
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/**
	 * Indexed photos and videos of one user taken inside [from, to] (UTC seconds),
	 * not counting what lives under $excludeFolder (the folder Chronos writes its films to).
	 */
	public function countInRange(string $userId, int $from, int $to, ?string $excludeFolder = null): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id'))
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->gte('taken_at', $qb->createNamedParameter($from, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->lte('taken_at', $qb->createNamedParameter($to, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('kind', $qb->createNamedParameter(['image', 'video'], IQueryBuilder::PARAM_STR_ARRAY)));
		if ($excludeFolder !== null && $excludeFolder !== '') {
			$qb->andWhere($qb->expr()->notLike('path', $qb->createNamedParameter($qb->escapeLikeParameter('/' . trim($excludeFolder, '/')) . '/%')));
		}
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/**
	 * Compact map for incremental indexing: fileId => ['etag', 'mtime', 'favorite'].
	 *
	 * @return array<int, array{etag: string, mtime: int, favorite: bool}>
	 */
	public function etagMap(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('file_id', 'etag', 'mtime', 'favorite')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));

		$result = $qb->executeQuery();
		$map = [];
		while ($row = $result->fetch()) {
			$map[(int)$row['file_id']] = [
				'etag' => (string)$row['etag'],
				'mtime' => (int)$row['mtime'],
				'favorite' => (bool)$row['favorite'],
			];
		}
		$result->closeCursor();
		return $map;
	}

	/** @return int[] */
	public function fileIdsOfUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('file_id')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		$ids = array_map('intval', $result->fetchAll(\PDO::FETCH_COLUMN));
		$result->closeCursor();
		return $ids;
	}

	/**
	 * Candidates for a film template.
	 *
	 * @param array{from?: int, to?: int, folder?: string, kinds?: string[], limit?: int, offset?: int, favorite?: bool, search?: string, fileIds?: int[]} $filters
	 * @return Media[]
	 */
	public function findCandidates(string $userId, array $filters = []): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));

		if (isset($filters['from'])) {
			$qb->andWhere($qb->expr()->gte('taken_at', $qb->createNamedParameter((int)$filters['from'], IQueryBuilder::PARAM_INT)));
		}
		if (isset($filters['to'])) {
			$qb->andWhere($qb->expr()->lte('taken_at', $qb->createNamedParameter((int)$filters['to'], IQueryBuilder::PARAM_INT)));
		}
		if (isset($filters['folder']) && $filters['folder'] !== '') {
			$qb->andWhere($qb->expr()->like(
				'path',
				$qb->createNamedParameter(rtrim((string)$filters['folder'], '/') . '/%')
			));
		}
		if (!empty($filters['kinds'])) {
			$qb->andWhere($qb->expr()->in(
				'kind',
				$qb->createNamedParameter($filters['kinds'], IQueryBuilder::PARAM_STR_ARRAY)
			));
		}
		if (!empty($filters['fileIds'])) {
			$qb->andWhere($qb->expr()->in(
				'file_id',
				$qb->createNamedParameter(array_map('intval', $filters['fileIds']), IQueryBuilder::PARAM_INT_ARRAY)
			));
		}
		if (!empty($filters['favorite'])) {
			$qb->andWhere($qb->expr()->eq('favorite', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)));
		}
		if (isset($filters['search']) && trim((string)$filters['search']) !== '') {
			$qb->andWhere($qb->expr()->like(
				'path',
				$qb->createNamedParameter('%' . $qb->escapeLikeParameter(trim((string)$filters['search'])) . '%')
			));
		}
		$qb->orderBy('taken_at', 'ASC');
		if (isset($filters['offset']) && (int)$filters['offset'] > 0) {
			$qb->setFirstResult((int)$filters['offset']);
		}
		if (isset($filters['limit'])) {
			$qb->setMaxResults(max(1, (int)$filters['limit']));
		}

		return $this->findEntities($qb);
	}

	/**
	 * @param int[] $fileIds
	 * @return array<int, Media>
	 */
	public function findByFileIds(string $userId, array $fileIds): array {
		if ($fileIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->in(
				'file_id',
				$qb->createNamedParameter(array_map('intval', $fileIds), IQueryBuilder::PARAM_INT_ARRAY)
			));

		$out = [];
		foreach ($this->findEntities($qb) as $media) {
			$out[(int)$media->getFileId()] = $media;
		}
		return $out;
	}

	/**
	 * Media around a geo point, using a bounding box (cheap and portable).
	 *
	 * @return Media[]
	 */
	public function findNear(string $userId, float $lat, float $lon, float $radiusKm, int $limit = 5000): array {
		$latDelta = $radiusKm / 111.0;
		$lonDelta = $radiusKm / max(1.0, 111.0 * cos(deg2rad($lat)));

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->gte('lat', $qb->createNamedParameter($lat - $latDelta)))
			->andWhere($qb->expr()->lte('lat', $qb->createNamedParameter($lat + $latDelta)))
			->andWhere($qb->expr()->gte('lon', $qb->createNamedParameter($lon - $lonDelta)))
			->andWhere($qb->expr()->lte('lon', $qb->createNamedParameter($lon + $lonDelta)))
			->orderBy('taken_at', 'ASC')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}

	/**
	 * @return array{count: int, min: int, max: int}
	 */
	public function stats(string $userId): array {		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->count('id'), 'cnt')
			->selectAlias($qb->func()->min('taken_at'), 'min_taken')
			->selectAlias($qb->func()->max('taken_at'), 'max_taken')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return [
			'count' => (int)($row['cnt'] ?? 0),
			'min' => (int)($row['min_taken'] ?? 0),
			'max' => (int)($row['max_taken'] ?? 0),
		];
	}

	/**
	 * Distinct year/month buckets for the home timeline.
	 *
	 * @return array<int, int>
	 */
	public function yearHistogram(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		// Years are derived in PHP to stay portable across MySQL, PostgreSQL and SQLite.
		$qb->select('taken_at')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('taken_at', 'ASC');
		$result = $qb->executeQuery();
		$years = [];
		while ($row = $result->fetch()) {
			$year = (int)gmdate('Y', (int)$row['taken_at']);
			$years[$year] = ($years[$year] ?? 0) + 1;
		}
		$result->closeCursor();
		return $years;
	}

	/**
	 * Best looking landscape photos for the home screen backdrop: favourites
	 * and high quality first, spread over the whole library.
	 *
	 * @return list<Media>
	 */
	public function findHighlights(string $userId, int $limit = 24): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter('image')))
			->andWhere($qb->expr()->gt('width', 'height'))
			->andWhere($qb->expr()->gte('width', $qb->createNamedParameter(1200, IQueryBuilder::PARAM_INT)))
			->orderBy('favorite', 'DESC')
			->addOrderBy('quality', 'DESC')
			->setMaxResults(400);
		$pool = $this->findEntities($qb);
		if (count($pool) <= $limit) {
			return $pool;
		}
		// keep the best half, then pick evenly across time for variety
		usort($pool, static fn (Media $a, Media $b) => $a->getTakenAt() <=> $b->getTakenAt());
		$step = count($pool) / $limit;
		$out = [];
		for ($i = 0; $i < $limit; $i++) {
			$out[] = $pool[(int)floor($i * $step + random_int(0, max(0, (int)$step - 1)))];
		}
		return $out;
	}

	/**
	 * Photos taken on this calendar day (±1 day) in earlier years.
	 *
	 * @return list<Media>
	 */
	public function findOnThisDay(string $userId, \DateTimeImmutable $today, int $limit = 12): array {
		$year = (int)$today->format('Y');
		$found = [];
		for ($back = 1; $back <= 30 && count($found) < $limit; $back++) {
			$day = $today->setDate($year - $back, (int)$today->format('m'), (int)$today->format('d'))->setTime(0, 0);
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($this->tableName)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter('image')))
				->andWhere($qb->expr()->gte('taken_at', $qb->createNamedParameter($day->getTimestamp() - 86400, IQueryBuilder::PARAM_INT)))
				->andWhere($qb->expr()->lt('taken_at', $qb->createNamedParameter($day->getTimestamp() + 2 * 86400, IQueryBuilder::PARAM_INT)))
				->orderBy('quality', 'DESC')
				->setMaxResults(3);
			foreach ($this->findEntities($qb) as $media) {
				$found[] = $media;
			}
		}
		return array_slice($found, 0, $limit);
	}

	/**
	 * Index rows (no entities, no pixels) inside any of the UTC windows. One
	 * query for all years; the caller groups and filters.
	 *
	 * @param list<array{year: int, from: int, to: int}> $windows
	 * @return list<array{fileId: int, kind: string, takenAt: int, quality: float, favorite: bool, path: string}>
	 */
	public function findInWindows(string $userId, array $windows, int $limit = 4000): array {
		if ($windows === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$ranges = [];
		foreach ($windows as $window) {
			$ranges[] = $qb->expr()->andX(
				$qb->expr()->gte('taken_at', $qb->createNamedParameter($window['from'], IQueryBuilder::PARAM_INT)),
				$qb->expr()->lte('taken_at', $qb->createNamedParameter($window['to'], IQueryBuilder::PARAM_INT)),
			);
		}
		$qb->select('file_id', 'kind', 'taken_at', 'quality', 'favorite', 'path')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->in('kind', $qb->createNamedParameter(['image', 'video'], IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->orX(...$ranges))
			->orderBy('taken_at', 'ASC')
			->setMaxResults($limit);
		$result = $qb->executeQuery();
		$rows = [];
		while ($row = $result->fetch()) {
			$rows[] = [
				'fileId' => (int)$row['file_id'],
				'kind' => (string)$row['kind'],
				'takenAt' => (int)$row['taken_at'],
				'quality' => (float)$row['quality'],
				'favorite' => (bool)$row['favorite'],
				'path' => (string)$row['path'],
			];
		}
		$result->closeCursor();
		return $rows;
	}

	/**
	 * Index rows (no entities) of a time range, oldest first.
	 *
	 * @return list<array{fileId: int, kind: string, takenAt: int, quality: float, favorite: bool, path: string}>
	 */
	public function findInRange(string $userId, int $from, int $to, int $limit = 20000): array {
		if ($to < $from || $limit < 1) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('file_id', 'kind', 'taken_at', 'quality', 'favorite', 'path')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->in('kind', $qb->createNamedParameter(['image', 'video'], IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->gte('taken_at', $qb->createNamedParameter($from, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->lte('taken_at', $qb->createNamedParameter($to, IQueryBuilder::PARAM_INT)))
			->orderBy('taken_at', 'ASC')
			->setMaxResults($limit);
		$result = $qb->executeQuery();
		$rows = [];
		while ($row = $result->fetch()) {
			$rows[] = [
				'fileId' => (int)$row['file_id'],
				'kind' => (string)$row['kind'],
				'takenAt' => (int)$row['taken_at'],
				'quality' => (float)$row['quality'],
				'favorite' => (bool)$row['favorite'],
				'path' => (string)$row['path'],
			];
		}
		$result->closeCursor();
		return $rows;
	}

	/**
	 * Photos of one user that carry a position, as light arrays, oldest first.
	 * The positions stay on the server: callers group by them, nothing more.
	 *
	 * @param callable(string): bool $allowed decides by path; rejected rows are not kept in memory
	 * @return list<array{id: int, takenAt: int, mtime: int, lat: float, lon: float, width: int, height: int, favorite: bool, etag: string}>
	 */
	public function findLocated(string $userId, callable $allowed, int $limit = 50000): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('file_id', 'taken_at', 'mtime', 'lat', 'lon', 'width', 'height', 'favorite', 'etag', 'path')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter('image')))
			->andWhere($qb->expr()->isNotNull('lat'))
			->andWhere($qb->expr()->isNotNull('lon'))
			->orderBy('taken_at', 'ASC')
			->addOrderBy('file_id', 'ASC')
			->setMaxResults($limit);
		$result = $qb->executeQuery();
		$rows = [];
		while ($row = $result->fetch()) {
			if (!$allowed((string)$row['path'])) {
				continue;
			}
			$rows[] = [
				'id' => (int)$row['file_id'],
				'takenAt' => (int)$row['taken_at'],
				'mtime' => (int)$row['mtime'],
				'lat' => (float)$row['lat'],
				'lon' => (float)$row['lon'],
				'width' => (int)$row['width'],
				'height' => (int)$row['height'],
				'favorite' => (bool)$row['favorite'],
				'etag' => substr((string)$row['etag'], 0, 10),
			];
		}
		$result->closeCursor();
		return $rows;
	}

	/**
	 * Every photo of one user as light arrays, oldest first; when there are
	 * more than $limit the newest ones are kept. Positions stay on the server.
	 *
	 * @param callable(string): bool $allowed decides by path; rejected rows are not kept in memory
	 * @return list<array{id: int, takenAt: int, mtime: int, lat: ?float, lon: ?float, quality: float, favorite: bool, path: string}>
	 */
	public function findDated(string $userId, callable $allowed, int $limit = 50000): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('file_id', 'taken_at', 'mtime', 'lat', 'lon', 'quality', 'favorite', 'path')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter('image')))
			->orderBy('taken_at', 'DESC')
			->addOrderBy('file_id', 'DESC')
			->setMaxResults($limit);
		$result = $qb->executeQuery();
		$rows = [];
		while ($row = $result->fetch()) {
			if (!$allowed((string)$row['path'])) {
				continue;
			}
			$rows[] = [
				'id' => (int)$row['file_id'],
				'takenAt' => (int)$row['taken_at'],
				'mtime' => (int)$row['mtime'],
				'lat' => $row['lat'] === null || $row['lon'] === null ? null : (float)$row['lat'],
				'lon' => $row['lat'] === null || $row['lon'] === null ? null : (float)$row['lon'],
				'quality' => (float)$row['quality'],
				'favorite' => (bool)$row['favorite'],
				'path' => (string)$row['path'],
			];
		}
		$result->closeCursor();
		return array_reverse($rows);
	}

	/**
	 * Cheap answer to "did the photos change?": every index update inserts a
	 * new row, so the highest id moves; a removal changes the count.
	 *
	 * @return array{photos: int, located: int, last: int}
	 */
	public function photoFingerprint(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->count('id'), 'photos')
			->selectAlias($qb->func()->count('lat'), 'located')
			->selectAlias($qb->func()->max('id'), 'last_id')
			->from($this->tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter('image')));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return [
			'photos' => (int)($row['photos'] ?? 0),
			'located' => (int)($row['located'] ?? 0),
			'last' => (int)($row['last_id'] ?? 0),
		];
	}
}
