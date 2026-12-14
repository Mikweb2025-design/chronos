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
 * Reads already indexed photo metadata from Memories.
 *
 * Confirmed against Memories master (2026-01), table `memories`:
 *   id, datetaken, fileid, dayid, isvideo, mtime, w, h, exif, lat, lon, epoch, orphan
 *
 * `datetaken` is a DATETIME in UTC, lat/lon are floats. We only read; Memories
 * keeps being the owner of its own index.
 */
class MemoriesMetadataProvider {
	public function __construct(
		private IDBConnection $db,
		private CapabilityService $capabilities,
		private LoggerInterface $logger,
	) {
	}

	public function isAvailable(): bool {
		return $this->capabilities->detectMemories();
	}

	/**
	 * @param int[] $fileIds
	 * @return array<int, array{takenAt: ?int, lat: ?float, lon: ?float, width: ?int, height: ?int, isVideo: bool}>
	 */
	public function metadataForFiles(array $fileIds): array {
		if (!$this->isAvailable() || $fileIds === []) {
			return [];
		}

		$out = [];
		foreach (array_chunk(array_values(array_map('intval', $fileIds)), 500) as $chunk) {
			try {
				$qb = $this->db->getQueryBuilder();
				$qb->select('fileid', 'datetaken', 'lat', 'lon', 'w', 'h', 'isvideo')
					->from('memories')
					->where($qb->expr()->in(
						'fileid',
						$qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)
					));
				$result = $qb->executeQuery();
				while ($row = $result->fetch()) {
					$taken = null;
					if (!empty($row['datetaken'])) {
						try {
							$taken = (new \DateTimeImmutable((string)$row['datetaken'], new \DateTimeZone('UTC')))->getTimestamp();
						} catch (\Throwable $e) {
							$taken = null;
						}
					}
					$out[(int)$row['fileid']] = [
						'takenAt' => $taken,
						'lat' => $row['lat'] !== null ? (float)$row['lat'] : null,
						'lon' => $row['lon'] !== null ? (float)$row['lon'] : null,
						'width' => $row['w'] !== null ? (int)$row['w'] : null,
						'height' => $row['h'] !== null ? (int)$row['h'] : null,
						'isVideo' => (bool)$row['isvideo'],
					];
				}
				$result->closeCursor();
			} catch (\Throwable $e) {
				$this->logger->warning('Chronos: Cannot read Memories metadata: ' . $e->getMessage());
				return $out;
			}
		}
		return $out;
	}
}
