<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\FilmShare\ByteRange;
use OCA\Chronos\FilmShare\RangeStreamResponse;
use OCA\Chronos\Music\MusicLibrary;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\EmptyContentSecurityPolicy;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\FileDisplayResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IPreview;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUserSession;

/**
 * Media bytes for plain `<img>`, `<video>` and `<audio>` tags.
 *
 * These endpoints are intentionally not OCS: an element cannot send the
 * `OCS-APIRequest` header, so OCS routes would answer 412 and every preview
 * would be a broken image.
 */
class StreamController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private ISession $session,
		private IRootFolder $rootFolder,
		private IPreview $preview,
		private MusicLibrary $music,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function frame(int $fileId, int $width = 960, int $height = 540, bool $crop = true): Response {
		$file = $this->fileFor($fileId);
		$width = max(64, min(2560, $width));
		$height = max(64, min(2560, $height));
		try {
			$preview = $this->preview->getPreview($file, $width, $height, $crop);
		} catch (\Throwable $e) {
			return new DataResponse(['error' => 'No preview available'], 404);
		}
		$response = new FileDisplayResponse($preview);
		$response->cacheFor(3600);
		return $response;
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function file(int $fileId): Response {
		$file = $this->fileFor($fileId);
		// read-only: let the parallel range requests of the player run side by side
		$this->session->close();
		$mime = $file->getMimeType();
		if (preg_match('#^(video|audio|image)/[a-z0-9.+-]+$#i', $mime) !== 1) {
			// never let a browser render a stray file as a page
			$mime = 'application/octet-stream';
		}
		$size = (int)$file->getSize();
		$range = ByteRange::parse($this->request->getHeader('Range') ?: null, $size);
		if ($range['type'] === ByteRange::UNSATISFIABLE) {
			$response = new DataResponse(['error' => 'Range not satisfiable'], Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE);
			$response->addHeader('Content-Range', 'bytes */' . $size);
			return $response;
		}
		$response = new RangeStreamResponse($file, $mime, $range['start'], $range['end'], $size, $range['type'] === ByteRange::PARTIAL);
		$response->addHeader('X-Content-Type-Options', 'nosniff');
		$response->addHeader('Cache-Control', 'private, no-cache');
		// Opened on its own, the file is a document made of one player: Nextcloud's
		// default policy (default-src 'none') would block that player from loading
		// the very bytes it was navigated to. Allow media and pictures of this site
		// only, nothing else (no script, no frame, no connection).
		$csp = new EmptyContentSecurityPolicy();
		$csp->addAllowedMediaDomain("'self'");
		$csp->addAllowedImageDomain("'self'");
		$response->setContentSecurityPolicy($csp);
		return $response;
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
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
		return new StreamResponse($path, 200, [
			'Content-Type' => $mime,
			'Cache-Control' => 'private, max-age=86400',
		]);
	}

	private function fileFor(int $fileId): File {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \RuntimeException('No user session');
		}
		$folder = $this->rootFolder->getUserFolder($user->getUID());
		$node = $folder->getFirstNodeById($fileId);
		if (!$node instanceof File) {
			throw new \OCP\Files\NotFoundException('File not found');
		}
		return $node;
	}
}
