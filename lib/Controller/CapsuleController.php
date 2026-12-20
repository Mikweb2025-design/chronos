<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\Db\Capsule;
use OCA\Chronos\Db\CapsuleItem;
use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\Exception\ForbiddenException;
use OCA\Chronos\Exception\SealedException;
use OCA\Chronos\Service\CapsuleService;
use OCA\Chronos\Service\CapsuleVault;
use OCA\Chronos\Service\EchoService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\AppFramework\OCSController;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Authenticated capsule endpoints. Every method resolves the capsule through
 * the current user: a guessed id from another account is a 404, never a leak.
 */
class CapsuleController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private CapsuleService $capsules,
		private CapsuleVault $vault,
		private EchoService $echoes,
		private IRootFolder $rootFolder,
		private LoggerInterface $logger,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function index(string $role = 'all'): DataResponse {
		$uid = $this->userId();
		$own = $this->capsules->listOwn($uid);
		$incoming = $this->capsules->listIncoming($uid);
		return new DataResponse([
			'own' => $role === 'incoming' ? [] : $own,
			'incoming' => $role === 'own' ? [] : $incoming,
			'capsules' => $role === 'incoming' ? $incoming : array_merge($own, $incoming),
		]);
	}

	#[NoAdminRequired]
	public function create(
		string $title = '',
		string $coverStyle = 'wax',
		string $occasion = 'classic',
		?string $unlockAt = null,
		?array $unlockRule = null,
		string $tz = 'UTC',
		?array $recipients = null,
	): DataResponse {
		$capsule = $this->capsules->create($this->userId(), [
			'title' => $title,
			'coverStyle' => $coverStyle,
			'occasion' => $occasion,
			'unlockAt' => $unlockAt,
			'unlockRule' => $unlockRule,
			'tz' => $tz,
			'recipients' => $recipients,
		]);
		return new DataResponse($capsule->toClientArray(time()), 201);
	}

	#[NoAdminRequired]
	public function show(int $id): DataResponse {
		try {
			return new DataResponse($this->capsules->getOwnedDetail($this->userId(), $id));
		} catch (CapsuleNotFoundException) {
			// A recipient may open the card view too; drafts stay private.
			$payload = $this->capsules->openForUser($this->userId(), $id);
			$payload['editable'] = false;
			return new DataResponse($payload);
		}
	}

	#[NoAdminRequired]
	public function update(
		int $id,
		?string $title = null,
		?string $coverStyle = null,
		?string $occasion = null,
		?string $unlockAt = null,
		?array $unlockRule = null,
		?string $tz = null,
		?array $recipients = null,
	): DataResponse {
		$data = [];
		foreach (['title' => $title, 'coverStyle' => $coverStyle, 'occasion' => $occasion, 'unlockAt' => $unlockAt, 'unlockRule' => $unlockRule, 'tz' => $tz, 'recipients' => $recipients] as $key => $value) {
			if ($value !== null) {
				$data[$key] = $value;
			}
		}
		$capsule = $this->capsules->update($this->userId(), $id, $data);
		return new DataResponse($capsule->toClientArray(time()));
	}

	#[NoAdminRequired]
	public function destroy(int $id): DataResponse {
		$this->capsules->delete($this->userId(), $id);
		return new DataResponse(['deleted' => true]);
	}

	#[NoAdminRequired]
	public function addItem(int $id, int $fileId, ?string $kind = null): DataResponse {
		$item = $this->capsules->addFileItem($this->userId(), $id, $fileId, $kind);
		return new DataResponse($item->toClientArray(), 201);
	}

	#[NoAdminRequired]
	public function addLetter(int $id, string $text = ''): DataResponse {
		$item = $this->capsules->addContentItem($this->userId(), $id, [
			'kind' => CapsuleItem::KIND_LETTER,
			'name' => 'letter.md',
			'mime' => 'text/markdown',
			'content' => $text,
		]);
		return new DataResponse($item->toClientArray(), 201);
	}

	#[NoAdminRequired]
	public function upload(int $id): DataResponse {
		$file = $this->request->getUploadedFile('file');
		if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
			return new DataResponse(['error' => 'No file uploaded'], 400);
		}
		$in = fopen((string)$file['tmp_name'], 'r');
		if (!is_resource($in)) {
			return new DataResponse(['error' => 'Upload not readable'], 400);
		}
		$mime = (string)($file['type'] ?? 'application/octet-stream');
		try {
			$item = $this->capsules->addStreamItem($this->userId(), $id, [
				'name' => (string)$file['name'],
				'mime' => $mime,
				'kind' => str_starts_with($mime, 'video/') ? CapsuleItem::KIND_VIDEO : CapsuleItem::KIND_FILE,
				'size' => (int)($file['size'] ?? 0),
			], $in);
		} finally {
			if (is_resource($in)) {
				fclose($in);
			}
		}
		return new DataResponse($item->toClientArray(), 201);
	}

	#[NoAdminRequired]
	public function deleteItem(int $id, int $itemId): DataResponse {
		$this->capsules->deleteItem($this->userId(), $id, $itemId);
		return new DataResponse(['deleted' => true]);
	}

	#[NoAdminRequired]
	public function seal(int $id, bool $confirm = false): DataResponse {
		$capsule = $this->capsules->seal($this->userId(), $id, $confirm);
		return new DataResponse($capsule->toClientArray(time()));
	}

	#[NoAdminRequired]
	#[PasswordConfirmationRequired]
	public function breakSeal(int $id, bool $confirm = false): DataResponse {
		if (!$confirm) {
			return new DataResponse(['error' => 'Breaking a seal needs a second confirmation'], 400);
		}
		$capsule = $this->capsules->breakSeal($this->userId(), $id);
		return new DataResponse($capsule->toClientArray(time()));
	}

	#[NoAdminRequired]
	public function open(int $id): DataResponse {
		return new DataResponse($this->capsules->openForUser($this->userId(), $id));
	}

	/**
	 * Echoes of an opened capsule: the owner's indexed photos and videos
	 * from the same calendar day in other years. Owner only (a recipient
	 * gets a 404 through getOwned(), never the owner's other photos);
	 * sealed/draft capsules answer with their honest status and no years.
	 */
	#[NoAdminRequired]
	public function echoes(int $id, int $perYear = 24): DataResponse {
		return new DataResponse($this->echoes->echoes($this->userId(), $id, max(1, min(60, $perYear))));
	}

	#[NoAdminRequired]
	public function adopt(int $id): DataResponse {
		return new DataResponse($this->capsules->adopt($this->userId(), $id));
	}

	#[NoAdminRequired]
	public function createLink(int $id, ?string $password = null, ?string $email = null, ?string $label = null): DataResponse {
		return new DataResponse($this->capsules->createPublicLink(
			$this->userId(),
			$id,
			$password !== '' ? $password : null,
			$email !== '' ? $email : null,
			$label,
		));
	}

	#[NoAdminRequired]
	public function revokeLink(int $id, int $recipientId): DataResponse {
		$this->capsules->revokePublicLink($this->userId(), $id, $recipientId);
		return new DataResponse(['revoked' => true]);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function downloadFile(int $id, int $itemId): Response {
		return $this->downloadItem($id, $itemId);
	}

	#[NoAdminRequired]
	public function downloadItem(int $id, int $itemId): Response {
		$capsule = $this->capsules->getOwned($this->userId(), $id);
		if (!$this->isOpen($capsule)) {
			throw new SealedException('This capsule is still sealed');
		}
		$item = $this->capsules->findItem($capsule, $itemId);
		if ($item->getKind() === CapsuleItem::KIND_LETTER) {
			return new DataDownloadResponse(
				$this->vault->readString($capsule, $item->getVaultName()),
				$item->getName(),
				$item->getMime(),
			);
		}
		return $this->streamedDownload($capsule, $item);
	}

	private function streamedDownload(Capsule $capsule, CapsuleItem $item): Response {
		$tmp = tempnam(sys_get_temp_dir(), 'chronos-dl-');
		if ($tmp === false) {
			throw new \RuntimeException('Cannot create a temporary download file');
		}
		$out = fopen($tmp, 'w+b');
		if (!is_resource($out)) {
			throw new \RuntimeException('Cannot write the temporary download file');
		}
		try {
			$this->vault->decryptToStream($capsule, $item->getVaultName(), $out);
		} finally {
			fclose($out);
		}
		register_shutdown_function(static function () use ($tmp): void {
			@unlink($tmp);
		});
		$response = new StreamResponse($tmp);
		$response->addHeader('Content-Disposition', 'attachment; filename="' . rawurlencode($item->getName()) . '"');
		try {
			$response->addHeader('Content-Type', $item->getMime());
		} catch (\Throwable $e) {
			$response->addHeader('Content-Type', 'application/octet-stream');
		}
		return $response;
	}

	private function isOpen(Capsule $capsule): bool {
		return $capsule->getState() === Capsule::STATE_DRAFT
			|| $capsule->getState() === Capsule::STATE_BROKEN
			|| ($capsule->getState() === Capsule::STATE_OPENED && time() >= $capsule->getUnlockAt());
	}

	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \RuntimeException('No user session');
		}
		return $user->getUID();
	}
}
