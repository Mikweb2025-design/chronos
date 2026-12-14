<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Db\Media;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Integration\ExifReader;
use OCA\Chronos\Integration\MemoriesMetadataProvider;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IAppConfig;
use OCP\ITagManager;
use Psr\Log\LoggerInterface;

/**
 * Incremental media index.
 *
 * The index never loads the whole file tree into memory: directories are
 * walked with an explicit stack and files are processed in batches of 200.
 * Each batch asks Memories for metadata first (fast, already indexed), falls
 * back to EXIF and finally to the file mtime.
 */
class MediaIndexService {
	private const BATCH_SIZE = 200;
	private const LOCK_TTL = 900;
	/** A folder holding one of these files is skipped (same convention as Memories). */
	private const SKIP_MARKERS = ['.nomedia', '.noimage'];

	public function __construct(
		private MediaMapper $mediaMapper,
		private IRootFolder $rootFolder,
		private IAppConfig $appConfig,
		private MemoriesMetadataProvider $memories,
		private ExifReader $exif,
		private ITagManager $tagManager,
		private LoggerInterface $logger,
		private SettingsService $settings,
	) {
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getState(string $userId): array {
		$raw = $this->appConfig->getValueString(Application::APP_ID, $this->stateKey($userId), '');
		$state = $raw !== '' ? json_decode($raw, true) : [];
		if (!is_array($state)) {
			$state = [];
		}
		$stats = $this->mediaMapper->stats($userId);
		return array_merge([
			'running' => false,
			'phase' => 'idle',
			'processed' => 0,
			'indexed' => 0,
			'removed' => 0,
			'startedAt' => null,
			'finishedAt' => null,
			'lastError' => null,
		], $state, [
			'media' => $stats['count'],
			'earliest' => $stats['min'],
			'latest' => $stats['max'],
			'years' => $this->mediaMapper->yearHistogram($userId),
			'lock' => $this->lockRemaining($userId),
			'folders' => $this->settings->getMediaFolders($userId),
		]);
	}

	public function isRunning(string $userId): bool {
		$raw = $this->appConfig->getValueString(Application::APP_ID, $this->stateKey($userId), '');
		$state = json_decode($raw, true);
		return is_array($state) && !empty($state['running']) && (int)($state['startedAt'] ?? 0) > time() - 1800;
	}

	/**
	 * Walk the user's files and update the index.
	 *
	 * @return array<string, mixed>
	 */
	public function indexUser(string $userId, int $budgetSeconds = 50): array {
		$lockKey = 'index_lock_' . substr(sha1($userId), 0, 12);
		if ($this->lockRemaining($userId) > 0) {
			return $this->getState($userId);
		}
		$this->appConfig->setValueInt(Application::APP_ID, $lockKey, time());

		$startedAt = time();
		$start = microtime(true);
		$processed = 0;
		$indexed = 0;
		$removed = 0;
		$seen = [];
		$phase = 'walking';

		$this->writeState($userId, [
			'running' => true,
			'phase' => 'walking',
			'processed' => 0,
			'indexed' => 0,
			'removed' => 0,
			'startedAt' => $startedAt,
			'finishedAt' => null,
			'lastError' => null,
		]);

		try {
			$folder = $this->rootFolder->getUserFolder($userId);
			$etags = $this->mediaMapper->etagMap($userId);
			$favorites = $this->favoriteFileIds($userId);

			$batch = [];
			$stack = $this->roots($folder, $this->settings->getMediaFolders($userId));
			$dirsSeen = 0;

			while ($stack !== []) {
				if (microtime(true) - $start > $budgetSeconds) {
					$phase = 'partial';
					break;
				}
				/** @var Folder $dir */
				$dir = array_pop($stack);
				$children = [];
				try {
					$children = $dir->getDirectoryListing();
				} catch (NotFoundException $e) {
					continue;
				} catch (\Throwable $e) {
					$this->logger->warning('Chronos: Cannot list ' . $dir->getPath() . ': ' . $e->getMessage());
					continue;
				}
				$dirsSeen++;
				if ($this->hasSkipMarker($children)) {
					continue;
				}

				foreach ($children as $node) {
					if ($node instanceof Folder) {
						$stack[] = $node;
						continue;
					}
					if (!$node instanceof File) {
						continue;
					}
					$mime = '';
					try {
						$mime = $node->getMimeType();
					} catch (\Throwable $e) {
						continue;
					}
					if (!str_starts_with($mime, 'image/') && !str_starts_with($mime, 'video/')) {
						continue;
					}
					$batch[] = $node;
					$seen[(int)$node->getId()] = true;
					if (count($batch) >= self::BATCH_SIZE) {
						$result = $this->processBatch($userId, $batch, $etags, $favorites);
						$indexed += $result['indexed'];
						$processed += count($batch);
						$batch = [];
						$this->appConfig->setValueInt(Application::APP_ID, $lockKey, time());
						if (microtime(true) - $start > $budgetSeconds) {
							// a huge folder must not overrun the budget; the next
							// run skips everything already indexed (etag match)
							$phase = 'partial';
							break 2;
						}
					}
				}

				foreach ($batch as $node) {
					$seen[(int)$node->getId()] = true;
				}
				if ($processed > 0) {
					$this->writeState($userId, [
						'running' => true,
						'phase' => 'walking',
						'processed' => $processed,
						'indexed' => $indexed,
						'removed' => 0,
						'startedAt' => $startedAt,
						'finishedAt' => null,
						'lastError' => null,
					]);
				}
			}

			if ($batch !== []) {
				$result = $this->processBatch($userId, $batch, $etags, $favorites);
				$indexed += $result['indexed'];
				$processed += count($batch);
			}

			if ($phase === 'walking') {
				$removed = $this->removeMissing($userId, $seen);
			}

			$this->writeState($userId, [
				'running' => false,
				'phase' => $phase === 'walking' ? 'done' : 'partial',
				'processed' => $processed,
				'indexed' => $indexed,
				'removed' => $removed,
				'startedAt' => $startedAt,
				'finishedAt' => time(),
				'durationMs' => (int)((microtime(true) - $start) * 1000),
				'lastError' => null,
			]);
		} catch (\Throwable $e) {
			$this->logger->error('Chronos: Media index failed for ' . $userId . ': ' . $e->getMessage());
			$this->writeState($userId, [
				'running' => false,
				'phase' => 'failed',
				'processed' => $processed,
				'indexed' => $indexed,
				'removed' => $removed,
				'startedAt' => $startedAt,
				'finishedAt' => time(),
				'lastError' => $e->getMessage(),
			]);
		} finally {
			$this->appConfig->deleteKey(Application::APP_ID, $lockKey);
		}

		return $this->getState($userId);
	}

	/**
	 * Index a single node (called from file write events).
	 */
	public function indexNode(string $userId, Node $node): void {
		if (!$node instanceof File) {
			return;
		}
		try {
			$mime = $node->getMimeType();
		} catch (\Throwable $e) {
			return;
		}
		if (!str_starts_with($mime, 'image/') && !str_starts_with($mime, 'video/')) {
			return;
		}
		if (!$this->isInChosenFolders($this->relativePath($node, $userId), $this->settings->getMediaFolders($userId))) {
			return;
		}

		$existing = $this->mediaMapper->findByUserAndFile($userId, (int)$node->getId());
		if ($existing !== null && $existing->getEtag() === md5((string)$node->getEtag() . '|' . $node->getMTime())) {
			return;
		}

		$media = $this->buildMedia($userId, $node, $this->memories->metadataForFiles([(int)$node->getId()]), $this->favoriteFileIds($userId));
		if ($media === null) {
			return;
		}
		$this->upsert($userId, $media);
	}

	/**
	 * The folders to walk: the chosen ones that still exist, or the whole
	 * home folder when none is chosen. A chosen folder that vanished is
	 * skipped, so its media leave the index on the next full run.
	 *
	 * @param list<string> $paths
	 * @return list<Folder>
	 */
	private function roots(Folder $home, array $paths): array {
		if ($paths === []) {
			return [$home];
		}
		$roots = [];
		foreach ($paths as $path) {
			try {
				$node = $home->get(ltrim($path, '/'));
			} catch (NotFoundException $e) {
				continue;
			}
			if ($node instanceof Folder) {
				$roots[] = $node;
			}
		}
		return array_reverse($roots);
	}

	/**
	 * @param list<string> $folders
	 */
	public function isInChosenFolders(string $relativePath, array $folders): bool {
		if ($folders === []) {
			return true;
		}
		foreach ($folders as $folder) {
			if (str_starts_with($relativePath, rtrim($folder, '/') . '/')) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param Node[] $children
	 */
	private function hasSkipMarker(array $children): bool {
		foreach ($children as $child) {
			if ($child instanceof File && in_array($child->getName(), self::SKIP_MARKERS, true)) {
				return true;
			}
		}
		return false;
	}

	public function removeFile(int $fileId): void {
		$this->mediaMapper->deleteByFileId($fileId);
	}

	public function reset(string $userId): void {
		$this->mediaMapper->deleteByUser($userId);
		$this->appConfig->deleteKey(Application::APP_ID, $this->stateKey($userId));
	}

	/**
	 * @param File[] $files
	 * @param array<int, array{etag: string, mtime: int, favorite: bool}> $etags
	 * @param array<int, true> $favorites
	 * @return array{indexed: int}
	 */
	private function processBatch(string $userId, array $files, array &$etags, array $favorites): array {
		$fileIds = array_map(static fn (File $f) => (int)$f->getId(), $files);
		$memories = $this->memories->metadataForFiles($fileIds);
		$indexed = 0;

		foreach ($files as $file) {
			$fileId = (int)$file->getId();
			$etag = md5((string)$file->getEtag() . '|' . $file->getMTime());
			$known = $etags[$fileId] ?? null;
			$isFavorite = isset($favorites[$fileId]);
			if ($known !== null && $known['etag'] === $etag && $known['favorite'] === $isFavorite) {
				continue;
			}
			try {
				$media = $this->buildMedia($userId, $file, $memories, $favorites, $etag);
			} catch (\Throwable $e) {
				$this->logger->debug('Chronos: Skipping file ' . $fileId . ': ' . $e->getMessage());
				continue;
			}
			if ($media === null) {
				continue;
			}
			$this->upsert($userId, $media);
			$etags[$fileId] = ['etag' => $etag, 'mtime' => $file->getMTime(), 'favorite' => $isFavorite];
			$indexed++;
		}

		return ['indexed' => $indexed];
	}

	/**
	 * @param array<int, array<string, mixed>> $memories
	 * @param array<int, true> $favorites
	 */
	private function buildMedia(string $userId, File $file, array $memories, array $favorites, ?string $etag = null): ?Media {
		$mime = $file->getMimeType();
		$kind = str_starts_with($mime, 'video/') ? 'video' : 'image';

		$meta = $memories[(int)$file->getId()] ?? null;
		$exif = $kind === 'image' ? $this->exif->read($file) : ['takenAt' => null, 'lat' => null, 'lon' => null, 'width' => null, 'height' => null];

		$takenAt = $meta['takenAt'] ?? $exif['takenAt'] ?? null;
		if ($takenAt === null) {
			$takenAt = $file->getMTime();
		}

		$media = new Media();
		$media->setUserId($userId);
		$media->setFileId((int)$file->getId());
		$media->setTakenAt((int)$takenAt);
		$media->setMtime($file->getMTime());
		$media->setLat($meta['lat'] ?? $exif['lat'] ?? null);
		$media->setLon($meta['lon'] ?? $exif['lon'] ?? null);
		$media->setWidth((int)($meta['width'] ?? $exif['width'] ?? 0));
		$media->setHeight((int)($meta['height'] ?? $exif['height'] ?? 0));
		$media->setDurationMs(0);
		$media->setKind($kind);
		$media->setQuality(0.5);
		$media->setSharpness(null);
		$media->setEtag($etag ?? md5((string)$file->getEtag() . '|' . $file->getMTime()));
		$media->setPath($this->relativePath($file, $userId));
		$media->setFavorite(isset($favorites[(int)$file->getId()]));

		return $media;
	}

	private function upsert(string $userId, Media $media): void {
		$this->mediaMapper->deleteByUserAndFile($userId, (int)$media->getFileId());
		$this->mediaMapper->insert($media);
	}

	private function relativePath(File $file, string $userId): string {
		$path = $file->getPath();
		$prefix = '/' . $userId . '/files';
		if (str_starts_with($path, $prefix)) {
			return substr($path, strlen($prefix)) ?: '/';
		}
		return $path;
	}

	/**
	 * @param array<int, true> $seen
	 */
	private function removeMissing(string $userId, array $seen): int {
		$existing = $this->mediaMapper->fileIdsOfUser($userId);
		$removed = 0;
		foreach ($existing as $fileId) {
			if (!isset($seen[$fileId])) {
				$this->mediaMapper->deleteByUserAndFile($userId, $fileId);
				$removed++;
			}
		}
		return $removed;
	}

	/**
	 * @return array<int, true>
	 */
	private function favoriteFileIds(string $userId): array {
		try {
			$tagMapper = $this->tagManager->load('files');
			$ids = $tagMapper->getFavorites();
			$out = [];
			foreach ($ids as $id) {
				$out[(int)$id] = true;
			}
			return $out;
		} catch (\Throwable $e) {
			return [];
		}
	}

	private function lockRemaining(string $userId): int {
		$key = 'index_lock_' . substr(sha1($userId), 0, 12);
		$at = $this->appConfig->getValueInt(Application::APP_ID, $key, 0);
		$remaining = $at + self::LOCK_TTL - time();
		return $remaining > 0 ? $remaining : 0;
	}

	private function stateKey(string $userId): string {
		return 'index_' . substr(sha1($userId), 0, 12);
	}

	/**
	 * @param array<string, mixed> $state
	 */
	private function writeState(string $userId, array $state): void {
		$this->appConfig->setValueString(
			Application::APP_ID,
			$this->stateKey($userId),
			json_encode($state, JSON_UNESCAPED_UNICODE)
		);
	}
}
