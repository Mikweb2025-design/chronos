<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\Exception\ContributionException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotEnoughSpaceException;
use OCP\Files\NotFoundException;
use OCP\Files\FileInfo;
use Psr\Log\LoggerInterface;

/**
 * Pending photos live in the capsule owner's own storage, so they count
 * against the owner's quota, are backed up with everything else and are
 * invisible to other users. Layout: Chronos/Contributions/<capsuleId>/<random>.<ext>
 *
 * The folder carries a `.nomedia` marker: the Chronos media index, Memories
 * and Recognize skip it, so a stranger's photo never shows up in the owner's
 * timeline or in a retrospective film.
 *
 * File names are 128 bit random hex plus an extension taken from the sniffed
 * image type; nothing the contributor typed becomes part of a path.
 */
class ContributionStorage {
	public const BASE = 'Chronos/Contributions';
	private const NAME_PATTERN = '/^[a-f0-9]{32}\.(?:jpg|png|webp|gif|heic|mp4|webm|mov)$/';

	public function __construct(
		private IRootFolder $rootFolder,
		private LoggerInterface $logger,
	) {
	}

	public static function isValidName(string $name): bool {
		return preg_match(self::NAME_PATTERN, $name) === 1;
	}

	/**
	 * Writes the bytes as the owner. Fails with a friendly error when the
	 * owner's quota is exhausted.
	 */
	public function write(string $ownerId, int $capsuleId, string $bytes, string $ext): string {
		$name = bin2hex(random_bytes(16)) . '.' . $ext;
		if (!self::isValidName($name)) {
			throw new ContributionException(ContributionException::UPLOAD, 'Invalid file type');
		}
		try {
			$home = $this->rootFolder->getUserFolder($ownerId);
			$free = $home->getFreeSpace();
			if ($free !== FileInfo::SPACE_UNLIMITED && $free !== FileInfo::SPACE_UNKNOWN && $free < strlen($bytes)) {
				throw new ContributionException(ContributionException::QUOTA, 'The memory box is full right now');
			}
			$folder = $this->folder($home, $capsuleId, true);
			$file = $folder->newFile($name);
			$file->putContent($bytes);
		} catch (ContributionException $e) {
			throw $e;
		} catch (NotEnoughSpaceException $e) {
			$this->discard($ownerId, $capsuleId, $name);
			throw new ContributionException(ContributionException::QUOTA, 'The memory box is full right now');
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not store a contributed photo: ' . $e->getMessage(), ['app' => 'chronos']);
			$this->discard($ownerId, $capsuleId, $name);
			throw new ContributionException(ContributionException::UPLOAD, 'The photo could not be saved');
		}
		return $name;
	}

	/**
	 * Streams bytes from a file (guest videos are not loaded into memory).
	 *
	 * @param resource $stream consumed and closed
	 */
	public function writeStream(string $ownerId, int $capsuleId, $stream, int $size, string $ext): string {
		$name = bin2hex(random_bytes(16)) . '.' . $ext;
		if (!self::isValidName($name)) {
			if (is_resource($stream)) {
				fclose($stream);
			}
			throw new ContributionException(ContributionException::UPLOAD, 'Invalid file type');
		}
		try {
			$home = $this->rootFolder->getUserFolder($ownerId);
			$free = $home->getFreeSpace();
			if ($free !== FileInfo::SPACE_UNLIMITED && $free !== FileInfo::SPACE_UNKNOWN && $free < $size) {
				throw new ContributionException(ContributionException::QUOTA, 'The memory box is full right now');
			}
			$folder = $this->folder($home, $capsuleId, true);
			$file = $folder->newFile($name);
			$out = $file->fopen('w');
			if (!is_resource($out)) {
				throw new ContributionException(ContributionException::UPLOAD, 'The upload could not be saved');
			}
			$copied = stream_copy_to_stream($stream, $out);
			fclose($out);
			fclose($stream);
			if ($copied === false || $copied !== $size) {
				$this->discard($ownerId, $capsuleId, $name);
				throw new ContributionException(ContributionException::UPLOAD, 'The upload could not be saved');
			}
		} catch (ContributionException $e) {
			if (is_resource($stream)) {
				fclose($stream);
			}
			throw $e;
		} catch (NotEnoughSpaceException $e) {
			if (is_resource($stream)) {
				fclose($stream);
			}
			$this->discard($ownerId, $capsuleId, $name);
			throw new ContributionException(ContributionException::QUOTA, 'The memory box is full right now');
		} catch (\Throwable $e) {
			if (is_resource($stream)) {
				fclose($stream);
			}
			$this->logger->warning('Chronos: Could not store a contributed video: ' . $e->getMessage(), ['app' => 'chronos']);
			$this->discard($ownerId, $capsuleId, $name);
			throw new ContributionException(ContributionException::UPLOAD, 'The video could not be saved');
		}
		return $name;
	}

	public function find(string $ownerId, int $capsuleId, string $name): ?File {
		if (!self::isValidName($name)) {
			return null;
		}
		try {
			$node = $this->folder($this->rootFolder->getUserFolder($ownerId), $capsuleId, false)->get($name);
			return $node instanceof File ? $node : null;
		} catch (\Throwable) {
			return null;
		}
	}

	/**
	 * Removes a file for good. The trash bin is skipped (see
	 * ContributionTrashListener): a rejected stranger's photo must not linger
	 * in the owner's trash.
	 */
	public function discard(string $ownerId, int $capsuleId, string $name): void {
		$file = $this->find($ownerId, $capsuleId, $name);
		if ($file === null) {
			return;
		}
		$this->deleteNode($file);
	}

	/**
	 * Removes the whole folder of a capsule (capsule deleted, account removed).
	 */
	public function discardCapsule(string $ownerId, int $capsuleId): void {
		try {
			$folder = $this->folder($this->rootFolder->getUserFolder($ownerId), $capsuleId, false);
		} catch (\Throwable) {
			return;
		}
		$this->deleteNode($folder);
	}

	private function deleteNode(File|Folder $node): void {
		try {
			$node->delete();
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Could not delete a contributed file: ' . $e->getMessage(), ['app' => 'chronos']);
		}
	}

	private function folder(Folder $home, int $capsuleId, bool $create): Folder {
		$current = $home;
		$parts = ['Chronos', 'Contributions', (string)$capsuleId];
		foreach ($parts as $index => $part) {
			try {
				$next = $current->get($part);
				if (!$next instanceof Folder) {
					throw new NotFoundException($part . ' is not a folder');
				}
				$current = $next;
			} catch (NotFoundException $e) {
				if (!$create) {
					throw $e;
				}
				$current = $current->newFolder($part);
			}
			if ($create && $index >= 1) {
				$this->ensureNoMedia($current);
			}
		}
		return $current;
	}

	private function ensureNoMedia(Folder $folder): void {
		if (!$folder->nodeExists('.nomedia')) {
			$folder->newFile('.nomedia')->putContent('');
		}
	}
}
