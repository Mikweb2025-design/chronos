<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Integration;

use OCA\Chronos\Service\CapabilityService;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Read-only adapter around Recognize's internal tables.
 *
 * Confirmed against Recognize master (2026-01), table layout:
 *   recognize_face_detections: id, user_id, file_id, x, y, width, height,
 *       face_vector, cluster_id, threshold   (coordinates are relative 0..1)
 *   recognize_face_clusters:   id, title, user_id
 *
 * Recognize has no public PHP API, so every schema detail stays in this class.
 * If Recognize is missing or the tables changed, the adapter reports itself as
 * unavailable and people features simply switch off.
 */
class RecognizeFaceProvider {
	private const MAX_CLUSTERS = 500;

	public function __construct(
		private IDBConnection $db,
		private CapabilityService $capabilities,
		private LoggerInterface $logger,
	) {
	}

	public function isAvailable(): bool {
		return $this->capabilities->detectRecognize();
	}

	/**
	 * @return array<int, array{id: int, title: string, count: int, coverFileId: ?int}>
	 */
	public function clusters(string $userId): array {
		if (!$this->isAvailable()) {
			return [];
		}

		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('c.id', 'c.title')
				->selectAlias($qb->func()->count('d.id'), 'detections')
				->from('recognize_face_clusters', 'c')
				->leftJoin('c', 'recognize_face_detections', 'd', $qb->expr()->andX(
					$qb->expr()->eq('d.cluster_id', 'c.id'),
					$qb->expr()->eq('d.user_id', 'c.user_id')
				))
				->where($qb->expr()->eq('c.user_id', $qb->createNamedParameter($userId)))
				->groupBy('c.id', 'c.title')
				->orderBy('detections', 'DESC')
				->setMaxResults(self::MAX_CLUSTERS);
			$result = $qb->executeQuery();

			$clusters = [];
			while ($row = $result->fetch()) {
				$id = (int)$row['id'];
				$clusters[] = [
					'id' => $id,
					'title' => (string)$row['title'] !== '' ? (string)$row['title'] : '#' . $id,
					'count' => (int)$row['detections'],
					'coverFileId' => $this->coverFileId($userId, $id),
				];
			}
			$result->closeCursor();
			return $clusters;
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Cannot read Recognize clusters: ' . $e->getMessage());
			return [];
		}
	}

	/**
	 * @param int[] $fileIds
	 * @return array<int, array<int, array{x: float, y: float, w: float, h: float, clusterId: ?int}>>
	 */
	public function facesForFiles(string $userId, array $fileIds): array {
		if (!$this->isAvailable() || $fileIds === []) {
			return [];
		}
		$fileIds = array_values(array_map('intval', $fileIds));
		$out = [];
		foreach (array_chunk($fileIds, 500) as $chunk) {
			try {
				$qb = $this->db->getQueryBuilder();
				$qb->select('file_id', 'x', 'y', 'width', 'height', 'cluster_id')
					->from('recognize_face_detections')
					->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
					->andWhere($qb->expr()->in(
						'file_id',
						$qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)
					));
				$result = $qb->executeQuery();
				while ($row = $result->fetch()) {
					$out[(int)$row['file_id']][] = [
						'x' => (float)$row['x'],
						'y' => (float)$row['y'],
						'w' => (float)$row['width'],
						'h' => (float)$row['height'],
						'clusterId' => $row['cluster_id'] !== null ? (int)$row['cluster_id'] : null,
					];
				}
				$result->closeCursor();
			} catch (\Throwable $e) {
				$this->logger->warning('Chronos: Cannot read Recognize detections: ' . $e->getMessage());
				return $out;
			}
		}
		return $out;
	}

	/**
	 * @return int[] file ids of a cluster, chronologically unordered
	 */
	public function filesForCluster(string $userId, int $clusterId, int $limit = 2000): array {
		if (!$this->isAvailable()) {
			return [];
		}
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->selectDistinct('file_id')
				->from('recognize_face_detections')
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->eq('cluster_id', $qb->createNamedParameter($clusterId, IQueryBuilder::PARAM_INT)))
				->setMaxResults($limit);
			$result = $qb->executeQuery();
			$ids = array_map('intval', $result->fetchAll(\PDO::FETCH_COLUMN));
			$result->closeCursor();
			return $ids;
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Cannot read Recognize cluster files: ' . $e->getMessage());
			return [];
		}
	}

	/**
	 * The people with the most photos and their largest faces, for features
	 * that compare a person over the years. One query for the people and one
	 * bounded query per person.
	 *
	 * @return list<array{id: int, title: string, faces: array<int, array{x: float, y: float, w: float, h: float}>}> faces by file id
	 */
	public function peopleWithFaces(string $userId, int $maxPeople = 12, int $maxFaces = 400): array {
		if (!$this->isAvailable()) {
			return [];
		}
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('c.id', 'c.title')
				->selectAlias($qb->func()->count('d.id'), 'detections')
				->from('recognize_face_clusters', 'c')
				->innerJoin('c', 'recognize_face_detections', 'd', $qb->expr()->andX(
					$qb->expr()->eq('d.cluster_id', 'c.id'),
					$qb->expr()->eq('d.user_id', 'c.user_id')
				))
				->where($qb->expr()->eq('c.user_id', $qb->createNamedParameter($userId)))
				->groupBy('c.id', 'c.title')
				->orderBy('detections', 'DESC')
				->setMaxResults($maxPeople);
			$result = $qb->executeQuery();
			$people = [];
			while ($row = $result->fetch()) {
				$people[] = ['id' => (int)$row['id'], 'title' => (string)$row['title'], 'faces' => []];
			}
			$result->closeCursor();

			foreach ($people as &$person) {
				$qb = $this->db->getQueryBuilder();
				$qb->select('file_id', 'x', 'y', 'width', 'height')
					->from('recognize_face_detections')
					->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
					->andWhere($qb->expr()->eq('cluster_id', $qb->createNamedParameter($person['id'], IQueryBuilder::PARAM_INT)))
					->orderBy('height', 'DESC')
					->setMaxResults($maxFaces);
				$result = $qb->executeQuery();
				while ($row = $result->fetch()) {
					// the largest detection of a file comes first and stays
					$person['faces'][(int)$row['file_id']] ??= [
						'x' => (float)$row['x'],
						'y' => (float)$row['y'],
						'w' => (float)$row['width'],
						'h' => (float)$row['height'],
					];
				}
				$result->closeCursor();
			}
			unset($person);
			return $people;
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Cannot read Recognize people: ' . $e->getMessage());
			return [];
		}
	}

	private function coverFileId(string $userId, int $clusterId): ?int {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('file_id', 'width', 'height')
				->from('recognize_face_detections')
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->eq('cluster_id', $qb->createNamedParameter($clusterId, IQueryBuilder::PARAM_INT)))
				->setMaxResults(300);
			$result = $qb->executeQuery();
			$best = null;
			$bestArea = 0.0;
			while ($row = $result->fetch()) {
				$area = (float)$row['width'] * (float)$row['height'];
				if ($area > $bestArea) {
					$bestArea = $area;
					$best = (int)$row['file_id'];
				}
			}
			$result->closeCursor();
			return $best;
		} catch (\Throwable $e) {
			return null;
		}
	}
}
