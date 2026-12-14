<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Crypto\KeyEnvelope;
use OCA\Chronos\Crypto\SecretStream;
use OCA\Chronos\Db\Capsule;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\File;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The capsule vault lives in appdata, outside every user folder, so capsule
 * contents are not reachable through WebDAV, previews or search indexes.
 * Everything inside is encrypted with a per-capsule key (secretstream).
 */
class CapsuleVault {
	private const ROOT = 'vault';

	public function __construct(
		private IAppDataFactory $appDataFactory,
		private SettingsService $settings,
		private LoggerInterface $logger,
	) {
	}

	public function getKey(Capsule $capsule): string {
		$envelope = (string)$capsule->getKeyEnvelope();
		if ($envelope === '') {
			throw new RuntimeException('Capsule has no key envelope');
		}
		return KeyEnvelope::unwrap($envelope, $this->settings->getMasterKey());
	}

	/**
	 * Creates a new capsule key and returns the envelope to persist.
	 */
	public function createKeyEnvelope(): array {
		$key = KeyEnvelope::newCapsuleKey();
		return [$key, KeyEnvelope::wrap($key, $this->settings->getMasterKey())];
	}

	/**
	 * @param resource $in plaintext stream, consumed
	 * @return array{vaultName: string, size: int, checksum: string}
	 */
	public function storeStream(int $capsuleId, string $key, $in, ?string $vaultName = null): array {
		$folder = $this->capsuleFolder($capsuleId, true);
		$vaultName = $vaultName ?? bin2hex(random_bytes(16)) . '.bin';

		$file = $folder->newFile($vaultName);
		$out = $file->write();
		try {
			SecretStream::encryptStream($in, $out, $key);
		} finally {
			if (is_resource($out)) {
				fclose($out);
			}
			if (is_resource($in)) {
				fclose($in);
			}
		}

		clearstatcache();
		$encrypted = $folder->getFile($vaultName);
		$checksum = hash('sha256', (string)$encrypted->getContent());

		return [
			'vaultName' => $vaultName,
			'size' => (int)$encrypted->getSize(),
			'checksum' => $checksum,
		];
	}

	/**
	 * Copies a Nextcloud file into the vault without keeping plaintext around.
	 *
	 * @return array{vaultName: string, size: int, checksum: string}
	 */
	public function storeFile(int $capsuleId, string $key, File $file): array {
		$in = $file->fopen('r');
		if (!is_resource($in)) {
			throw new RuntimeException('Cannot read source file');
		}
		return $this->storeStream($capsuleId, $key, $in);
	}

	public function storeString(int $capsuleId, string $key, string $plaintext, ?string $name = null): array {
		$in = fopen('php://temp', 'w+b');
		fwrite($in, $plaintext);
		rewind($in);
		return $this->storeStream($capsuleId, $key, $in, $name);
	}

	public function readString(Capsule $capsule, string $vaultName): string {
		$file = $this->file($capsule->getId(), $vaultName);
		$in = $file->read();
		$out = fopen('php://temp', 'w+b');
		try {
			SecretStream::decryptStream($in, $out, $this->getKey($capsule));
			rewind($out);
			$content = stream_get_contents($out);
			return $content === false ? '' : $content;
		} finally {
			if (is_resource($in)) {
				fclose($in);
			}
			if (is_resource($out)) {
				fclose($out);
			}
		}
	}

	/**
	 * Decrypts a vault file into an output stream. Used by the download
	 * response, which writes chunk by chunk.
	 *
	 * @param resource $out
	 */
	public function decryptToStream(Capsule $capsule, string $vaultName, $out): void {
		$file = $this->file($capsule->getId(), $vaultName);
		$in = $file->read();
		try {
			SecretStream::decryptStream($in, $out, $this->getKey($capsule));
		} finally {
			if (is_resource($in)) {
				fclose($in);
			}
		}
	}

	public function exists(int $capsuleId, string $vaultName): bool {
		try {
			$this->capsuleFolder($capsuleId, false)->getFile($vaultName);
			return true;
		} catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * Integrity check without exposing plaintext.
	 */
	public function verify(Capsule $capsule, string $vaultName): bool {
		try {
			$file = $this->file($capsule->getId(), $vaultName);
			$in = $file->read();
			try {
				return SecretStream::verifyStream($in, $this->getKey($capsule));
			} finally {
				if (is_resource($in)) {
					fclose($in);
				}
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Vault verification failed for capsule ' . $capsule->getId() . ': ' . $e->getMessage());
			return false;
		}
	}

	public function deleteCapsule(int $capsuleId): void {
		try {
			$this->capsuleFolder($capsuleId, false)->delete();
		} catch (NotFoundException $e) {
			// already gone
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Cannot delete vault for capsule ' . $capsuleId . ': ' . $e->getMessage());
		}
	}

	/**
	 * @return int[] item ids that have a maybe orphaned vault file
	 */
	public function listVaultFiles(int $capsuleId): array {
		try {
			$names = [];
			foreach ($this->capsuleFolder($capsuleId, false)->getDirectoryListing() as $file) {
				$names[] = $file->getName();
			}
			return $names;
		} catch (\Throwable $e) {
			return [];
		}
	}

	private function file(int $capsuleId, string $vaultName): ISimpleFile {
		return $this->capsuleFolder($capsuleId, false)->getFile($vaultName);
	}

	private function capsuleFolder(int $capsuleId, bool $create): ISimpleFolder {
		$appData = $this->appData();
		try {
			$root = $appData->getFolder(self::ROOT);
		} catch (NotFoundException $e) {
			if (!$create) {
				throw $e;
			}
			try {
				$root = $appData->newFolder(self::ROOT);
			} catch (\Throwable $inner) {
				throw new RuntimeException('Cannot create Chronos vault root', 0, $inner);
			}
		}

		$name = 'c' . $capsuleId;
		try {
			return $root->getFolder($name);
		} catch (NotFoundException $e) {
			if (!$create) {
				throw $e;
			}
			try {
				return $root->newFolder($name);
			} catch (NotPermittedException $inner) {
				throw new RuntimeException('Cannot create capsule vault folder', 0, $inner);
			}
		}
	}

	private function appData(): IAppData {
		return $this->appDataFactory->get(Application::APP_ID);
	}
}
