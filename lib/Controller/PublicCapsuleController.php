<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Db\CapsuleItem;
use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\Exception\ForbiddenException;
use OCA\Chronos\Exception\SealedException;
use OCA\Chronos\Service\CapsuleVault;
use OCA\Chronos\Service\PublicCapsuleService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IInitialStateService;
use OCP\IRequest;
use OCP\ISession;
use OCP\Security\Bruteforce\IThrottler;
use OCP\Util;

/**
 * Token based capsule links.
 *
 * No session is required to see the cover and the unlock date; content is only
 * decrypted after the server clock passed the unlock date. Guessing tokens is
 * useless (192 bit) but rate limiting still applies to both endpoints.
 */
class PublicCapsuleController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private PublicCapsuleService $publicCapsules,
		private CapsuleVault $vault,
		private IInitialStateService $initialState,
		private ISession $session,
		private IThrottler $throttler,
	) {
		parent::__construct($appName, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: 'chronos-public')]
	public function page(string $token): TemplateResponse|DataResponse {
		try {
			$info = $this->publicCapsules->info($token);
		} catch (CapsuleNotFoundException|SealedException) {
			$this->throttler->registerAttempt('chronos-public', $this->request->getRemoteAddress());
			return new TemplateResponse(Application::APP_ID, 'notfound', [], 'guest');
		}

		$this->initialState->provideInitialState(Application::APP_ID, 'publicCapsule', $info);
		$this->initialState->provideInitialState(Application::APP_ID, 'publicToken', $token);
		Util::addScript(Application::APP_ID, 'public');
		Util::addStyle(Application::APP_ID, 'main');

		return new TemplateResponse(Application::APP_ID, 'public', [], 'guest');
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: 'chronos-public')]
	public function info(string $token): DataResponse {
		try {
			return new DataResponse($this->publicCapsules->info($token));
		} catch (CapsuleNotFoundException|SealedException) {
			$this->throttler->registerAttempt('chronos-public', $this->request->getRemoteAddress());
			return new DataResponse(['error' => 'Not found'], 404);
		}
	}

	/**
	 * The only place where capsule content becomes plaintext for an anonymous
	 * visitor. Every failure path is rate limited.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: 'chronos-public-unlock')]
	public function unlock(string $token, ?string $password = null): DataResponse {
		$this->throttler->sleepDelayOrThrowOnMax($this->request->getRemoteAddress(), 'chronos-public-unlock');
		try {
			$payload = $this->publicCapsules->unlock($token, $password);
		} catch (ForbiddenException $e) {
			$this->throttler->registerAttempt('chronos-public-unlock', $this->request->getRemoteAddress(), ['token' => substr($token, 0, 8)]);
			return new DataResponse(['error' => 'Wrong password'], 403);
		} catch (SealedException $e) {
			return new DataResponse(['error' => $e->getMessage()], 423);
		} catch (CapsuleNotFoundException) {
			$this->throttler->registerAttempt('chronos-public-unlock', $this->request->getRemoteAddress());
			return new DataResponse(['error' => 'Not found'], 404);
		}

		$this->session->set(PublicCapsuleService::SESSION_PREFIX . hash('sha256', $token), time());
		return new DataResponse($payload);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: 'chronos-public-download')]
	public function downloadFile(string $token, int $itemId): Response|DataResponse {
		return $this->download($token, $itemId);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: 'chronos-public-download')]
	public function download(string $token, int $itemId): Response|DataResponse {
		$this->throttler->sleepDelayOrThrowOnMax($this->request->getRemoteAddress(), 'chronos-public-download');
		try {
			$recipient = $this->publicCapsules->findByToken($token);
			if ($recipient->getPasswordHash() !== null
				&& $this->session->get(PublicCapsuleService::SESSION_PREFIX . hash('sha256', $token)) === null) {
				throw new ForbiddenException('Unlock the capsule first');
			}
			$item = $this->publicCapsules->item($token, $itemId);
		} catch (CapsuleNotFoundException|ForbiddenException|SealedException) {
			$this->throttler->registerAttempt('chronos-public-download', $this->request->getRemoteAddress());
			return new DataResponse(['error' => 'Not available'], 404);
		}

		if ($item->getKind() === CapsuleItem::KIND_LETTER) {
			$capsule = $this->publicCapsules->capsuleOf($item);
			return new DataDownloadResponse(
				$this->vault->readString($capsule, $item->getVaultName()),
				$item->getName(),
				$item->getMime(),
			);
		}

		$capsule = $this->publicCapsules->capsuleOf($item);
		$tmp = tempnam(sys_get_temp_dir(), 'chronos-pub-');
		if ($tmp === false) {
			return new DataResponse(['error' => 'Not available'], 500);
		}
		$out = fopen($tmp, 'w+b');
		if (!is_resource($out)) {
			return new DataResponse(['error' => 'Not available'], 500);
		}
		try {
			$this->vault->decryptToStream($capsule, $item->getVaultName(), $out);
		} catch (\Throwable $e) {
			fclose($out);
			@unlink($tmp);
			return new DataResponse(['error' => 'Not available'], 404);
		}
		fclose($out);
		register_shutdown_function(static function () use ($tmp): void {
			@unlink($tmp);
		});

		$response = new StreamResponse($tmp);
		$response->addHeader('Content-Disposition', 'attachment; filename="' . rawurlencode($item->getName()) . '"');
		$response->addHeader('Content-Type', $item->getMime() !== '' ? $item->getMime() : 'application/octet-stream');
		return $response;
	}
}
