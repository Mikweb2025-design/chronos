<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\Service\ContributionMedia;
use OCA\Chronos\Service\ContributionService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\EmptyContentSecurityPolicy;
use OCP\AppFramework\Http\StreamResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\OCSController;
use OCP\IPreview;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Owner side of "Collect memories". Every method resolves the capsule through
 * the logged in user, so another account's ids are a 404.
 */
class ContributionController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private ContributionService $contributions,
		private IPreview $preview,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function status(int $id): DataResponse {
		return new DataResponse($this->contributions->status($this->userId(), $id));
	}

	/**
	 * Turn the link on or change its settings. `password`: absent keeps the
	 * current one, empty removes it.
	 */
	#[NoAdminRequired]
	public function enable(int $id, ?string $password = null, ?int $days = null, ?int $maxPending = null): DataResponse {
		return new DataResponse($this->contributions->enable($this->userId(), $id, $password, $days, $maxPending));
	}

	#[NoAdminRequired]
	public function disable(int $id): DataResponse {
		return new DataResponse($this->contributions->disable($this->userId(), $id));
	}

	#[NoAdminRequired]
	public function approve(int $id, int $contribId): DataResponse {
		return new DataResponse($this->contributions->approve($this->userId(), $id, $contribId));
	}

	#[NoAdminRequired]
	public function reject(int $id, int $contribId): DataResponse {
		$this->contributions->reject($this->userId(), $id, $contribId);
		return new DataResponse(['rejected' => true]);
	}

	/**
	 * Pending photo or video for the review list. Only the owner gets here;
	 * the bytes were re-encoded on upload (where possible) and are served as
	 * an image or video with nosniff and a CSP that allows nothing, so even a
	 * hostile file cannot run anything in the browser.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function photo(int $id, int $contribId, int $index, bool $thumb = false): Response {
		try {
			['file' => $file, 'mime' => $mime] = $this->contributions->pendingFile($this->userId(), $id, $contribId, $index);
		} catch (CapsuleNotFoundException) {
			// A real HTTP 404 (a DataResponse would be wrapped in an OCS envelope with status 200).
			return new DataDisplayResponse('', 404, ['Content-Type' => 'text/plain']);
		}
		if (ContributionMedia::isVideoMime($mime) && !$thumb) {
			$stream = $file->fopen('rb');
			if (!is_resource($stream)) {
				return new DataDisplayResponse('', 404, ['Content-Type' => 'text/plain']);
			}
			$response = new StreamResponse($stream, 200, ['Content-Type' => $mime]);
			$response->addHeader('X-Content-Type-Options', 'nosniff');
			$response->addHeader('Cache-Control', 'private, max-age=300');
			$response->setContentSecurityPolicy(new EmptyContentSecurityPolicy());
			return $response;
		}
		$content = null;
		if ($thumb && $mime !== 'image/gif' && $this->preview->isMimeSupported($mime)) {
			try {
				$small = $this->preview->getPreview($file, 320, 320, false);
				$content = $small->getContent();
				$mime = $small->getMimeType();
			} catch (\Throwable) {
				$content = null;
			}
		}
		if ($content === null) {
			if (!in_array($mime, array_keys(ContributionMedia::TYPES), true)) {
				$mime = 'application/octet-stream';
			}
			$content = $file->getContent();
		}
		$response = new DataDisplayResponse((string)$content, 200, ['Content-Type' => $mime]);
		$response->addHeader('X-Content-Type-Options', 'nosniff');
		$response->addHeader('Cache-Control', 'private, max-age=300');
		$response->setContentSecurityPolicy(new EmptyContentSecurityPolicy());
		return $response;
	}

	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \RuntimeException('No user session');
		}
		return $user->getUID();
	}
}
