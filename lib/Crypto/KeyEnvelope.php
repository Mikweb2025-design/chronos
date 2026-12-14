<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Crypto;

use RuntimeException;

/**
 * The key envelope wraps the per-capsule 32 byte key with the instance wide
 * master key. That way a stolen database dump alone does not reveal capsule
 * contents, but an admin with full server access can (honest promise, see
 * docs/security.md).
 *
 * Envelope format: base64( nonce(24) | ciphertext )
 */
class KeyEnvelope {
	public const NONCE_BYTES = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;

	public static function wrap(string $capsuleKey, string $masterKey): string {
		$nonce = random_bytes(self::NONCE_BYTES);
		$cipher = sodium_crypto_secretbox($capsuleKey, $nonce, $masterKey);
		return base64_encode($nonce . $cipher);
	}

	public static function unwrap(string $envelope, string $masterKey): string {
		$raw = base64_decode($envelope, true);
		if ($raw === false || strlen($raw) <= self::NONCE_BYTES) {
			throw new RuntimeException('Malformed key envelope');
		}
		$nonce = substr($raw, 0, self::NONCE_BYTES);
		$cipher = substr($raw, self::NONCE_BYTES);
		$key = sodium_crypto_secretbox_open($cipher, $nonce, $masterKey);
		if ($key === false) {
			throw new RuntimeException('Cannot unwrap capsule key (wrong master key?)');
		}
		if (strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
			throw new RuntimeException('Unwrapped capsule key has invalid length');
		}
		return $key;
	}

	public static function newCapsuleKey(): string {
		return random_bytes(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES);
	}

	public static function newMasterKey(): string {
		return base64_encode(random_bytes(32));
	}
}
