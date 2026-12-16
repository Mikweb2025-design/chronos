<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\Exception\ContributionException;
use OCA\Chronos\Service\ContributionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IInitialStateService;
use OCP\IRequest;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * The public side of "Collect memories": a page and one POST, both addressed
 * by an unguessable token. Reasoning behind the attributes:
 *
 *  - #[PublicPage]: contributors have no account.
 *  - #[NoCSRFRequired] on the POST: CSRF protects actions an *ambient*
 *    credential (the session cookie) would authorise. This endpoint takes no
 *    authority from the session at all: it acts on the capsule owner through
 *    the token in the URL, and the only effect is adding a pending, unvisible
 *    row. A forged cross-site request therefore needs the token (which the
 *    attacker would already hold) and gains nothing it could not do directly.
 *    Requiring a request token would only make long forms fail after a session
 *    timeout on a phone, losing the contributor's text.
 *  - #[AnonRateLimit] / #[UserRateLimit]: bounds the volume per IP (or per
 *    account when someone happens to be logged in). Numbers are generous enough
 *    for a wedding party sharing one Wi-Fi address.
 *  - #[BruteForceProtection]: wrong passwords are registered with the
 *    throttler, which slows down and finally blocks that address (a short
 *    password is the only thing here that can be guessed). Unknown, expired or
 *    disabled links are deliberately NOT counted: a 256 bit token cannot be
 *    guessed, and counting stale links would let one guest with an old
 *    invitation lock out everyone behind the same venue Wi-Fi. Every response
 *    for an unusable link is identical.
 *  - Size limits: at most 5 photos of 15 MB, 60 + 2000 characters, a maximum
 *    number and total size of pending memories per capsule (service).
 */
class PublicContributeController extends Controller {
	public const ACTION = 'chronos-contribute';

	public function __construct(
		string $appName,
		IRequest $request,
		private ContributionService $contributions,
		private IInitialStateService $initialState,
		private LoggerInterface $logger,
	) {
		parent::__construct($appName, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 600)]
	#[UserRateLimit(limit: 60, period: 600)]
	#[BruteForceProtection(action: self::ACTION)]
	public function page(string $token): TemplateResponse {
		try {
			$info = $this->contributions->publicInfo($token);
		} catch (CapsuleNotFoundException) {
			$response = new TemplateResponse(Application::APP_ID, 'contribute_unavailable', [], 'guest');
			$response->setStatus(Http::STATUS_NOT_FOUND);
			return $response;
		}

		$this->initialState->provideInitialState(Application::APP_ID, 'contribute', $info);
		Util::addScript(Application::APP_ID, 'public');
		// The view's own styles live in the public entry's stylesheet.
		Util::addStyle(Application::APP_ID, 'public');
		Util::addStyle(Application::APP_ID, 'main');
		return new TemplateResponse(Application::APP_ID, 'contribute', [], 'guest');
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 3600)]
	#[UserRateLimit(limit: 20, period: 3600)]
	#[BruteForceProtection(action: self::ACTION)]
	public function submit(string $token, string $name = '', string $text = '', ?string $password = null): DataResponse {
		try {
			$files = $this->readUploads();
			$this->contributions->submit($token, $password, $name, $text, $files);
		} catch (CapsuleNotFoundException) {
			return new DataResponse(['error' => 'Not available', 'code' => 'unavailable'], Http::STATUS_NOT_FOUND);
		} catch (ContributionException $e) {
			$status = match ($e->reason) {
				ContributionException::PASSWORD => Http::STATUS_FORBIDDEN,
				ContributionException::FULL => Http::STATUS_CONFLICT,
				ContributionException::QUOTA => 507,
				ContributionException::FILE_TOO_LARGE,
				ContributionException::VIDEO_TOO_LARGE => Http::STATUS_REQUEST_ENTITY_TOO_LARGE,
				default => Http::STATUS_BAD_REQUEST,
			};
			$response = new DataResponse(['error' => $e->getMessage(), 'code' => $e->reason], $status);
			if ($e->reason === ContributionException::PASSWORD) {
				$response->throttle(['action' => self::ACTION]);
			}
			return $response;
		}
		return new DataResponse(['ok' => true], Http::STATUS_CREATED);
	}

	/**
	 * Collects the uploaded photos and videos (fields photo0 .. photo9) after
	 * checking count, PHP's own upload status and declared size, before
	 * reading any photo into memory. Videos stay on disk and are streamed
	 * into the owner's storage by the service.
	 *
	 * @return list<array{path: string, size: int}>
	 */
	private function readUploads(): array {
		$uploads = [];
		for ($i = 0; $i < 10; $i++) {
			$file = $this->request->getUploadedFile('photo' . $i);
			if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
				continue;
			}
			$uploads[] = $file;
		}

		// PHP drops the whole body silently when post_max_size is exceeded.
		$postMax = self::iniBytes((string)ini_get('post_max_size'));
		if ($postMax > 0 && (int)$this->request->getHeader('Content-Length') > $postMax) {
			throw new ContributionException(ContributionException::FILE_TOO_LARGE, 'A photo is larger than 15 MB or a video larger than 100 MB');
		}
		if (count($uploads) > ContributionService::MAX_FILES + ContributionService::MAX_VIDEOS) {
			throw new ContributionException(ContributionException::TOO_MANY_FILES, 'Too many photos or videos');
		}

		$files = [];
		foreach ($uploads as $file) {
			$error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
			if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
				throw new ContributionException(ContributionException::FILE_TOO_LARGE, 'A photo is larger than 15 MB or a video larger than 100 MB');
			}
			if ($error !== UPLOAD_ERR_OK) {
				throw new ContributionException(ContributionException::UPLOAD, 'The upload failed');
			}
			$tmp = (string)($file['tmp_name'] ?? '');
			if ($tmp === '' || !is_uploaded_file($tmp)) {
				throw new ContributionException(ContributionException::UPLOAD, 'The upload failed');
			}
			$size = filesize($tmp);
			if ($size === false || $size > ContributionService::MAX_VIDEO_BYTES) {
				throw new ContributionException(ContributionException::FILE_TOO_LARGE, 'A photo is larger than 15 MB or a video larger than 100 MB');
			}
			$files[] = ['path' => $tmp, 'size' => (int)$size];
		}
		return $files;
	}

	private static function iniBytes(string $value): int {
		$value = trim($value);
		$number = (int)$value;
		return match (strtolower(substr($value, -1))) {
			'g' => $number * 1024 ** 3,
			'm' => $number * 1024 ** 2,
			'k' => $number * 1024,
			default => $number,
		};
	}
}
