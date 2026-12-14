<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Integration\RecognizeFaceProvider;
use OCA\Chronos\Service\MediaIndexService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\FileDisplayResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\OCSController;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IPreview;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * HTTP helpers for the browser preview: storyboard stills, candidate lists and
 * a permission-checked source stream used by <video>.
 */
class MediaController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private IRootFolder $rootFolder,
		private IPreview $preview,
		private MediaMapper $media,
		private MediaIndexService $indexer,
		private RecognizeFaceProvider $recognize,
		private \OCA\Chronos\Music\MusicLibrary $music,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function frame(int $fileId, int $width = 640, int $height = 360): Response {
		$file = $this->fileFor($fileId);
		$width = max(64, min(2560, $width));
		$height = max(64, min(2560, $height));
		try {
			$preview = $this->preview->getPreview($file, $width, $height, true);
		} catch (\Throwable $e) {
			return new DataResponse(['error' => 'No preview available'], 404);
		}
		$response = new FileDisplayResponse($preview);
		$response->cacheFor(3600);
		return $response;
	}

	/**
	 * Photos for the home screen: a backdrop reel and "on this day".
	 */
	#[NoAdminRequired]
	public function highlights(): DataResponse {
		$uid = $this->userId();
		return new DataResponse([
			'reel' => array_map(static fn ($media) => $media->toClientArray(), $this->media->findHighlights($uid, 16)),
			'onThisDay' => array_map(static fn ($media) => $media->toClientArray(), $this->media->findOnThisDay($uid, new \DateTimeImmutable('now'), 8)),
		]);
	}

	#[NoAdminRequired]
	public function candidates(
		string $kind = 'all',
		?int $from = null,
		?int $to = null,
		?int $year = null,
		?string $folder = null,
		?int $clusterId = null,
		bool $favorite = false,
		int $limit = 200,
		int $offset = 0,
	): DataResponse {
		$uid = $this->userId();
		$filters = ['limit' => max(1, min(1000, $limit)), 'offset' => max(0, $offset)];
		if ($kind === 'image' || $kind === 'video') {
			$filters['kinds'] = [$kind];
		}
		if ($year !== null) {
			$filters['from'] = (new \DateTimeImmutable($year . '-01-01 00:00:00', new \DateTimeZone('UTC')))->getTimestamp();
			$filters['to'] = (new \DateTimeImmutable($year . '-12-31 23:59:59', new \DateTimeZone('UTC')))->getTimestamp();
		}
		if ($from !== null) {
			$filters['from'] = $from;
		}
		if ($to !== null) {
			$filters['to'] = $to;
		}
		if ($folder !== null && $folder !== '') {
			$filters['folder'] = $folder;
		}
		if ($clusterId !== null && $clusterId > 0) {
			$fileIds = $this->recognize->filesForCluster($uid, $clusterId, 5000);
			if ($fileIds === []) {
				return new DataResponse(['items' => [], 'hasMore' => false]);
			}
			$filters['fileIds'] = $fileIds;
		}
		if ($favorite) {
			$filters['favorite'] = true;
		}

		$items = $this->media->findCandidates($uid, $filters);
		return new DataResponse([
			'items' => array_map(static fn ($media) => $media->toClientArray(), $items),
			'hasMore' => count($items) >= $filters['limit'],
		]);
	}

	#[NoAdminRequired]
	public function searchFiles(string $q, int $limit = 50): DataResponse {
		$uid = $this->userId();
		$items = $this->media->findCandidates($uid, ['search' => $q, 'limit' => max(1, min(200, $limit))]);
		return new DataResponse([
			'items' => array_map(static fn ($media) => $media->toClientArray(), $items),
		]);
	}

	#[NoAdminRequired]
	public function music(string $file): Response {
		$name = basename($file);
		$track = $this->music->find(pathinfo($name, PATHINFO_FILENAME));
		if ($track === null || $track['file'] !== $name) {
			return new DataResponse(['error' => 'Track not found'], 404);
		}
		$path = $this->music->pathOf((string)$track['id']);
		if ($path === null) {
			return new DataResponse(['error' => 'Track not found'], 404);
		}
		$mime = match (pathinfo($path, PATHINFO_EXTENSION)) {
			'mp3' => 'audio/mpeg',
			'ogg' => 'audio/ogg',
			'm4a' => 'audio/mp4',
			default => 'application/octet-stream',
		};
		$response = new \OCP\AppFramework\Http\StreamResponse($path, 200, [
			'Content-Type' => $mime,
			'Cache-Control' => 'private, max-age=86400',
		]);
		return $response;
	}

	#[NoAdminRequired]
	public function file(int $fileId): Response {
		$file = $this->fileFor($fileId);
		$response = new FileDisplayResponse($file);
		$response->cacheFor(0);
		return $response;
	}

	private function fileFor(int $fileId): File {
		$folder = $this->rootFolder->getUserFolder($this->userId());
		$node = $folder->getFirstNodeById($fileId);
		if (!$node instanceof File) {
			throw new \OCP\Files\NotFoundException('File not found');
		}
		return $node;
	}

	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \RuntimeException('No user session');
		}
		return $user->getUID();
	}
}
