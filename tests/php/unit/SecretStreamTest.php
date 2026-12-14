<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Crypto\SecretStream;
use PHPUnit\Framework\TestCase;

class SecretStreamTest extends TestCase {
	private function roundtrip(string $plaintext): string {
		$key = random_bytes(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES);
		$in = fopen('php://temp', 'w+b');
		fwrite($in, $plaintext);
		rewind($in);
		$cipher = fopen('php://temp', 'w+b');
		SecretStream::encryptStream($in, $cipher, $key);
		rewind($cipher);
		$out = fopen('php://temp', 'w+b');
		SecretStream::decryptStream($cipher, $out, $key);
		rewind($out);
		fclose($in);
		fclose($cipher);
		$decoded = stream_get_contents($out);
		fclose($out);
		return $decoded === false ? '' : $decoded;
	}

	public function testEmptyPayloadRoundtrips(): void {
		self::assertSame('', $this->roundtrip(''));
	}

	public function testSmallPayloadRoundtrips(): void {
		self::assertSame('Ein Brief an die Zukunft. üñî', $this->roundtrip('Ein Brief an die Zukunft. üñî'));
	}

	public function testMultiChunkPayloadRoundtrips(): void {
		$plaintext = random_bytes(SecretStream::CHUNK_SIZE * 2 + 12345);
		self::assertSame($plaintext, $this->roundtrip($plaintext));
	}

	public function testCiphertextStartsWithMagic(): void {
		$key = random_bytes(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES);
		$in = fopen('php://temp', 'w+b');
		fwrite($in, 'hello');
		rewind($in);
		$cipher = fopen('php://temp', 'w+b');
		SecretStream::encryptStream($in, $cipher, $key);
		rewind($cipher);
		self::assertSame('CHR1', fread($cipher, 4));
		fclose($in);
		fclose($cipher);
	}

	public function testTamperedChunkIsRejected(): void {
		$key = random_bytes(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES);
		$in = fopen('php://temp', 'w+b');
		fwrite($in, str_repeat('A', 4096));
		rewind($in);
		$cipher = fopen('php://temp', 'w+b');
		SecretStream::encryptStream($in, $cipher, $key);
		rewind($cipher);
		$bytes = stream_get_contents($cipher);
		fclose($cipher);

		// Flip one byte inside the first ciphertext chunk.
		$bytes[strlen($bytes) - 5] = chr(ord($bytes[strlen($bytes) - 5]) ^ 0xff);
		$tampered = fopen('php://temp', 'w+b');
		fwrite($tampered, $bytes);
		rewind($tampered);
		$out = fopen('php://temp', 'w+b');

		$this->expectException(\RuntimeException::class);
		try {
			SecretStream::decryptStream($tampered, $out, $key);
		} finally {
			fclose($in);
			fclose($tampered);
			fclose($out);
		}
	}

	public function testWrongMagicIsRejected(): void {
		$key = random_bytes(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES);
		$in = fopen('php://temp', 'w+b');
		fwrite($in, 'XXXX' . str_repeat('0', 64));
		rewind($in);
		$out = fopen('php://temp', 'w+b');
		$this->expectException(\RuntimeException::class);
		try {
			SecretStream::decryptStream($in, $out, $key);
		} finally {
			fclose($in);
			fclose($out);
		}
	}
}
