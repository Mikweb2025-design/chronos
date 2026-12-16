<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\FilmShare;

/**
 * Pure rules of film share links: tokens, expiry, limits, tickets.
 * No Nextcloud and no database, tested in ShareRulesTest.
 */
final class ShareRules {
	public const DEFAULT_DAYS = 7;
	/** 0 = never expires. */
	public const ALLOWED_DAYS = [1, 7, 30, 0];
	public const MAX_ACTIVE_PER_USER = 20;
	public const MAX_VIEWS_LIMIT = 100000;
	public const MIN_PASSWORD = 4;
	public const MAX_PASSWORD = 200;
	/** How long the stream address handed out by an opened page keeps working. */
	public const TICKET_SECONDS = 21600;
	/** Mime types a share link may serve. */
	public const MIME_TYPES = ['video/mp4', 'video/webm'];

	/** 32 random bytes as base64url: 256 bit, 43 characters. */
	public static function newToken(): string {
		return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
	}

	public static function hashToken(string $token): string {
		return hash('sha256', $token);
	}

	/** A token that cannot be ours is rejected before the database is asked. */
	public static function plausibleToken(string $token): bool {
		return strlen($token) >= 32 && strlen($token) <= 128 && preg_match('/^[A-Za-z0-9_-]+$/', $token) === 1;
	}

	/** @return int expiry timestamp, 0 for "never" */
	public static function expiresAt(int $days, int $now): int {
		if (!in_array($days, self::ALLOWED_DAYS, true)) {
			throw new \InvalidArgumentException('Choose 1, 7 or 30 days, or no expiry');
		}
		return $days === 0 ? 0 : $now + $days * 86400;
	}

	public static function normalizeMaxViews(?int $value): int {
		if ($value === null || $value <= 0) {
			return 0;
		}
		return min($value, self::MAX_VIEWS_LIMIT);
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public static function checkPassword(?string $password): ?string {
		if ($password === null || $password === '') {
			return null;
		}
		if (mb_strlen($password) < self::MIN_PASSWORD) {
			throw new \InvalidArgumentException('The password must have at least 4 characters');
		}
		if (mb_strlen($password) > self::MAX_PASSWORD) {
			throw new \InvalidArgumentException('The password is too long');
		}
		return $password;
	}

	public static function isActive(bool $enabled, int $expiresAt, int $maxViews, int $views, int $now): bool {
		return $enabled
			&& ($expiresAt === 0 || $expiresAt > $now)
			&& ($maxViews === 0 || $views < $maxViews);
	}

	/** Why a link is not usable, for the owner's list. */
	public static function stateOf(bool $enabled, int $expiresAt, int $maxViews, int $views, int $now): string {
		if (!$enabled) {
			return 'revoked';
		}
		if ($expiresAt !== 0 && $expiresAt <= $now) {
			return 'expired';
		}
		if ($maxViews !== 0 && $views >= $maxViews) {
			return 'exhausted';
		}
		return 'active';
	}

	public static function mimeAllowed(string $mime): bool {
		return in_array(strtolower($mime), self::MIME_TYPES, true);
	}

	/**
	 * The stream address of an opened page is "<expiry>.<hmac>". The hmac covers
	 * the link's token hash, so a ticket is good for exactly one link and one
	 * time window, and nothing but the server secret can make one.
	 */
	public static function ticket(string $secret, string $tokenHash, int $now): string {
		$exp = $now + self::TICKET_SECONDS;
		return $exp . '.' . hash_hmac('sha256', $tokenHash . '|' . $exp, $secret);
	}

	public static function ticketValid(string $secret, string $tokenHash, string $ticket, int $now): bool {
		if (preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/', $ticket, $m) !== 1) {
			return false;
		}
		$exp = (int)$m[1];
		$expected = hash_hmac('sha256', $tokenHash . '|' . $exp, $secret);
		// compare first, check the clock second: both always run
		$same = hash_equals($expected, $m[2]);
		return $same && $exp > $now && $exp <= $now + self::TICKET_SECONDS + 60;
	}
}
