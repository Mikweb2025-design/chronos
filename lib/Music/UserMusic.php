<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Music;

use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\Search\ISearchComparison;
use Psr\Log\LoggerInterface;

/**
 * The user's own songs from Files (mp3, m4a, ogg, flac, wav) as film music.
 * Track ids look like "file-<fileId>"; they never leave the owner's account.
 */
class UserMusic {
	public const PREFIX = 'file-';
	private const LIMIT = 200;
	private const EXTENSIONS = ['mp3', 'm4a', 'aac', 'ogg', 'flac', 'wav'];
	private const TYPES = ['audio/mpeg', 'audio/mp4', 'audio/x-m4a', 'audio/aac', 'audio/ogg', 'audio/flac', 'audio/x-flac', 'audio/wav', 'audio/x-wav'];

	public function __construct(
		private IRootFolder $rootFolder,
		private LoggerInterface $logger,
	) {
	}

	public static function isUserTrack(string $id): bool {
		return str_starts_with($id, self::PREFIX);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listForUser(string $userId): array {
		try {
			$home = $this->rootFolder->getUserFolder($userId);
			$nodes = $home->searchByMime('audio');
		} catch (\Throwable $e) {
			$this->logger->debug('Chronos: cannot list music of ' . $userId . ': ' . $e->getMessage());
			return [];
		}
		$tracks = [];
		foreach ($nodes as $node) {
			if (!$node instanceof File || !$this->isSong($node)) {
				continue;
			}
			$tracks[] = $this->describe($node, $home->getRelativePath($node->getPath()) ?? $node->getName());
			if (count($tracks) >= self::LIMIT) {
				break;
			}
		}
		usort($tracks, static fn (array $a, array $b) => strnatcasecmp((string)$a['title'], (string)$b['title']));
		return $tracks;
	}

	/**
	 * @return array<string, mixed>|null track with empty beats (a synthetic beat grid is used)
	 */
	public function find(string $userId, string $id): ?array {
		$file = $this->file($userId, $id);
		return $file === null ? null : $this->describe($file, $file->getName()) + ['beats' => []];
	}

	/**
	 * Copy the song into the render work dir and return the local path.
	 */
	public function localCopy(string $userId, string $id, string $workDir): ?string {
		$file = $this->file($userId, $id);
		if ($file === null) {
			return null;
		}
		$ext = strtolower(pathinfo($file->getName(), PATHINFO_EXTENSION)) ?: 'audio';
		$target = rtrim($workDir, '/') . '/music.' . preg_replace('/[^a-z0-9]/', '', $ext);
		$in = $file->fopen('rb');
		$out = fopen($target, 'wb');
		if (!is_resource($in) || !is_resource($out)) {
			return null;
		}
		stream_copy_to_stream($in, $out);
		fclose($in);
		fclose($out);
		return filesize($target) > 0 ? $target : null;
	}

	public function file(string $userId, string $id): ?File {
		if (!self::isUserTrack($id)) {
			return null;
		}
		$fileId = (int)substr($id, strlen(self::PREFIX));
		if ($fileId <= 0) {
			return null;
		}
		try {
			$node = $this->rootFolder->getUserFolder($userId)->getFirstNodeById($fileId);
		} catch (\Throwable $e) {
			return null;
		}
		return $node instanceof File && $this->isSong($node) ? $node : null;
	}

	/**
	 * Music files only: no macOS "._" shadow files, no voice/meeting
	 * recordings (opus, amr, 3gp), nothing tiny.
	 */
	private function isSong(File $file): bool {
		$name = $file->getName();
		if (str_starts_with($name, '._') || str_starts_with($name, '.')) {
			return false;
		}
		if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
			return false;
		}
		return in_array($file->getMimetype(), self::TYPES, true) && $file->getSize() > 200 * 1024;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function describe(File $file, string $path): array {
		return [
			'id' => self::PREFIX . $file->getId(),
			'title' => trim(str_replace('_', ' ', rawurldecode(pathinfo($file->getName(), PATHINFO_FILENAME)))),
			'bpm' => 0,
			'durationMs' => 0,
			'license' => '',
			'source' => 'files',
			'mood' => 'own',
			'file' => '',
			'fileId' => (int)$file->getId(),
			'path' => rawurldecode('/' . ltrim($path, '/')),
		];
	}
}
