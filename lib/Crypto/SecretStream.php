<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Crypto;

use RuntimeException;

/**
 * Chunked authenticated encryption for capsule payloads.
 *
 * Format: "CHR1" | 24 byte secretstream header | chunks
 * Cipher: libsodium crypto_secretstream_xchacha20poly1305.
 *
 * Streaming matters: a 4 GB video letter must not be loaded into memory, and
 * every chunk is authenticated, so a flipped byte is detected instead of
 * silently decrypted.
 */
class SecretStream {
	public const MAGIC = 'CHR1';
	public const CHUNK_SIZE = 1048576;
	public const HEADER_BYTES = 24;
	public const ABYTES = 17;

	/**
	 * @param resource $in
	 * @param resource $out
	 */
	public static function encryptStream($in, $out, string $key): void {
		if (strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
			throw new RuntimeException('Invalid capsule key length');
		}

		[$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
		fwrite($out, self::MAGIC);
		fwrite($out, $header);

		$chunk = self::readFull($in, self::CHUNK_SIZE);
		if ($chunk === false) {
			throw new RuntimeException('Cannot read source stream');
		}

		if ($chunk === '') {
			$cipher = sodium_crypto_secretstream_xchacha20poly1305_push(
				$state,
				'',
				'',
				SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
			);
			fwrite($out, $cipher);
			return;
		}

		while (true) {
			$next = self::readFull($in, self::CHUNK_SIZE);
			$final = $next === false || $next === '';
			$cipher = sodium_crypto_secretstream_xchacha20poly1305_push(
				$state,
				$chunk,
				'',
				$final
					? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
					: SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE
			);
			fwrite($out, $cipher);
			if ($final) {
				return;
			}
			$chunk = $next;
		}
	}

	/**
	 * fread() may return fewer bytes than asked for on wrapped streams (Nextcloud
	 * file streams hand out 8 KiB at a time). The chunk size is part of the vault
	 * format, so every chunk must be read in full or the file ends at EOF.
	 *
	 * @param resource $in
	 * @return string|false
	 */
	private static function readFull($in, int $length) {
		$data = '';
		while (strlen($data) < $length) {
			$part = fread($in, $length - strlen($data));
			if ($part === false) {
				return $data === '' ? false : $data;
			}
			if ($part === '') {
				if (feof($in)) {
					break;
				}
				continue;
			}
			$data .= $part;
		}
		return $data;
	}

	/**
	 * @param resource $in
	 * @param resource $out
	 */
	public static function decryptStream($in, $out, string $key): void {
		if (strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
			throw new RuntimeException('Invalid capsule key length');
		}

		$magic = fread($in, strlen(self::MAGIC));
		if ($magic !== self::MAGIC) {
			throw new RuntimeException('Not a Chronos vault file');
		}
		$header = fread($in, self::HEADER_BYTES);
		if (!is_string($header) || strlen($header) !== self::HEADER_BYTES) {
			throw new RuntimeException('Truncated vault header');
		}

		$state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
		$readSize = self::CHUNK_SIZE + self::ABYTES;

		while (!feof($in)) {
			$cipher = self::readFull($in, $readSize);
			if ($cipher === false || $cipher === '') {
				break;
			}
			try {
				$result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $cipher);
			} catch (\SodiumException $e) {
				throw new RuntimeException('Vault integrity check failed', 0, $e);
			}
			if ($result === false) {
				throw new RuntimeException('Vault integrity check failed');
			}
			[$plain, $tag] = $result;
			if ($plain !== '') {
				fwrite($out, $plain);
			}
			if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
				if (!feof($in)) {
					throw new RuntimeException('Trailing data after final vault block');
				}
				return;
			}
		}

		throw new RuntimeException('Truncated vault stream (missing final block)');
	}

	/**
	 * Convenience wrapper for small payloads (letters, JSON, thumbnails).
	 */
	public static function encryptString(string $plain, string $key): string {
		$in = fopen('php://temp', 'w+b');
		$out = fopen('php://temp', 'w+b');
		fwrite($in, $plain);
		rewind($in);
		self::encryptStream($in, $out, $key);
		rewind($out);
		$result = stream_get_contents($out);
		fclose($in);
		fclose($out);
		return $result === false ? '' : $result;
	}

	public static function decryptString(string $cipher, string $key): string {
		$in = fopen('php://temp', 'w+b');
		$out = fopen('php://temp', 'w+b');
		fwrite($in, $cipher);
		rewind($in);
		self::decryptStream($in, $out, $key);
		rewind($out);
		$result = stream_get_contents($out);
		fclose($in);
		fclose($out);
		return $result === false ? '' : $result;
	}

	/**
	 * Integrity check without exposing plaintext to the caller.
	 *
	 * @param resource $in
	 */
	public static function verifyStream($in, string $key): bool {
		$sink = fopen('php://temp', 'w+b');
		try {
			self::decryptStream($in, $sink, $key);
			return true;
		} catch (\Throwable $e) {
			return false;
		} finally {
			fclose($sink);
		}
	}
}
