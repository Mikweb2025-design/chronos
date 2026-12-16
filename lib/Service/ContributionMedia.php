<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\Exception\ContributionException;

/**
 * Decides whether bytes uploaded by a stranger are a photo or a short video.
 *
 * Photos are inspected and cleaned by ContributionImage (re-encoded, metadata
 * stripped). Videos are never decoded in PHP: the container is recognised by
 * its own signature *and* by libmagic, the extension is derived from that
 * type, and the original bytes are stored in the capsule vault. They are
 * served with a strict Content-Type + nosniff and are only reachable after
 * the owner approves them (and, once sealed, after the unlock date).
 */
class ContributionMedia {
	public const VIDEO_TYPES = [
		'video/mp4' => 'mp4',
		'video/quicktime' => 'mov',
		'video/webm' => 'webm',
	];

	/** All types a contribution can contain. */
	public const TYPES = [
		...ContributionImage::TYPES,
		...self::VIDEO_TYPES,
	];

	/** Bytes read from the start of a file to recognise a video container. */
	private const HEAD_BYTES = 64;

	/**
	 * @return array{mime: string, ext: string, kind: string, width: int, height: int}
	 * @throws ContributionException
	 */
	public static function inspect(string $bytes): array {
		$video = self::inspectVideoBytes($bytes);
		if ($video !== null) {
			return [
				'mime' => $video,
				'ext' => self::VIDEO_TYPES[$video],
				'kind' => 'video',
				'width' => 0,
				'height' => 0,
			];
		}
		$image = ContributionImage::inspect($bytes);
		return [
			...$image,
			'kind' => 'image',
		];
	}

	/**
	 * Same decision for a file on disk without reading the whole video into
	 * memory. Used for the temporary upload of a guest.
	 *
	 * @return array{mime: string, ext: string, kind: string, width: int, height: int}
	 * @throws ContributionException
	 */
	public static function inspectPath(string $path, int $size): array {
		if ($size <= 0 || !is_file($path)) {
			throw new ContributionException(ContributionException::NOT_IMAGE, 'Only photos and videos can be added');
		}
		$handle = @fopen($path, 'rb');
		if (!is_resource($handle)) {
			throw new ContributionException(ContributionException::UPLOAD, 'The upload failed');
		}
		$head = (string)fread($handle, self::HEAD_BYTES);
		fclose($handle);

		if (self::isVideoMagic($head)) {
			$mime = self::magicMimeFile($path);
			if ($mime === null || !isset(self::VIDEO_TYPES[$mime])) {
				throw new ContributionException(ContributionException::NOT_IMAGE, 'Only photos and videos can be added');
			}
			return [
				'mime' => $mime,
				'ext' => self::VIDEO_TYPES[$mime],
				'kind' => 'video',
				'width' => 0,
				'height' => 0,
			];
		}

		$bytes = file_get_contents($path);
		if ($bytes === false) {
			throw new ContributionException(ContributionException::UPLOAD, 'The upload failed');
		}
		return self::inspect($bytes);
	}

	/**
	 * Cheap check used to decide whether a temporary upload should be read
	 * into memory (photo) or streamed (video).
	 */
	public static function looksLikeVideoFile(string $path): bool {
		$handle = @fopen($path, 'rb');
		if (!is_resource($handle)) {
			return false;
		}
		$head = (string)fread($handle, self::HEAD_BYTES);
		fclose($handle);
		return self::isVideoMagic($head);
	}

	/**
	 * @param array{mime: string, ext: string, kind: string} $info
	 * @return array{bytes: string, stripped: bool}
	 * @throws ContributionException
	 */
	public static function sanitize(string $bytes, array $info): array {
		if (($info['kind'] ?? 'image') === 'video') {
			return ['bytes' => $bytes, 'stripped' => false];
		}
		return ContributionImage::sanitize($bytes, $info);
	}

	public static function isVideoMime(string $mime): bool {
		return isset(self::VIDEO_TYPES[strtolower($mime)]);
	}

	/**
	 * Cheap check for bytes already in memory, used to reject oversized
	 * photos before inspecting them as images.
	 */
	public static function looksLikeVideoBytes(string $bytes): bool {
		return strlen($bytes) >= 16 && self::inspectVideoBytes($bytes) !== null;
	}

	/**
	 * @return string|null canonical video mime, or null when the bytes are not a video
	 */
	private static function inspectVideoBytes(string $bytes): ?string {
		if (strlen($bytes) < 16) {
			return null;
		}
		$head = substr($bytes, 0, 4096);
		if (!self::isVideoMagic($head)) {
			return null;
		}
		$mime = self::magicMimeBuffer($head);
		if ($mime === null) {
			$mime = self::magicMimeBuffer($bytes);
		}
		return $mime !== null && isset(self::VIDEO_TYPES[$mime]) ? $mime : null;
	}

	/**
	 * MP4/QuickTime: ISO base media `ftyp` box at offset 4.
	 * WebM/Matroska: EBML magic.
	 */
	private static function isVideoMagic(string $head): bool {
		if (strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp') {
			return true;
		}
		return strlen($head) >= 4 && substr($head, 0, 4) === "\x1A\x45\xDF\xA3";
	}

	private static function magicMimeBuffer(string $bytes): ?string {
		if (!class_exists(\finfo::class)) {
			return null;
		}
		$mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
		return is_string($mime) && $mime !== '' ? strtolower($mime) : null;
	}

	private static function magicMimeFile(string $path): ?string {
		if (!class_exists(\finfo::class)) {
			return null;
		}
		$mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
		return is_string($mime) && $mime !== '' ? strtolower($mime) : null;
	}
}
