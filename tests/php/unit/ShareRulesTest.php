<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\FilmShare\ShareRules;
use PHPUnit\Framework\TestCase;

class ShareRulesTest extends TestCase {
	public function testTokensAreLongRandomAndUrlSafe(): void {
		$a = ShareRules::newToken();
		$b = ShareRules::newToken();
		self::assertNotSame($a, $b);
		self::assertGreaterThanOrEqual(43, strlen($a)); // 256 bit
		self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $a);
		self::assertTrue(ShareRules::plausibleToken($a));
		self::assertSame(64, strlen(ShareRules::hashToken($a)));
		self::assertNotSame($a, ShareRules::hashToken($a));
	}

	public function testImplausibleTokensNeverReachTheDatabase(): void {
		foreach (['', 'abc', str_repeat('a', 31), str_repeat('a', 129), str_repeat('a', 40) . '/', str_repeat('a', 40) . '%00', str_repeat('é', 40)] as $bad) {
			self::assertFalse(ShareRules::plausibleToken($bad), json_encode($bad));
		}
	}

	public function testExpiry(): void {
		self::assertSame(1000 + 86400, ShareRules::expiresAt(1, 1000));
		self::assertSame(1000 + 7 * 86400, ShareRules::expiresAt(ShareRules::DEFAULT_DAYS, 1000));
		self::assertSame(1000 + 30 * 86400, ShareRules::expiresAt(30, 1000));
		self::assertSame(0, ShareRules::expiresAt(0, 1000));
		$this->expectException(\InvalidArgumentException::class);
		ShareRules::expiresAt(365, 1000);
	}

	public function testMaxViews(): void {
		self::assertSame(0, ShareRules::normalizeMaxViews(null));
		self::assertSame(0, ShareRules::normalizeMaxViews(0));
		self::assertSame(0, ShareRules::normalizeMaxViews(-5));
		self::assertSame(3, ShareRules::normalizeMaxViews(3));
		self::assertSame(ShareRules::MAX_VIEWS_LIMIT, ShareRules::normalizeMaxViews(10 ** 9));
	}

	public function testPasswordRules(): void {
		self::assertNull(ShareRules::checkPassword(null));
		self::assertNull(ShareRules::checkPassword(''));
		self::assertSame('abcd', ShareRules::checkPassword('abcd'));
		foreach (['abc', str_repeat('x', 201)] as $bad) {
			try {
				ShareRules::checkPassword($bad);
				self::fail('accepted');
			} catch (\InvalidArgumentException) {
				self::assertTrue(true);
			}
		}
	}

	public function testActiveAndState(): void {
		$now = 1000;
		self::assertTrue(ShareRules::isActive(true, 0, 0, 99999, $now));
		self::assertTrue(ShareRules::isActive(true, $now + 1, 5, 4, $now));
		self::assertFalse(ShareRules::isActive(false, 0, 0, 0, $now));
		self::assertFalse(ShareRules::isActive(true, $now, 0, 0, $now)); // expires exactly now
		self::assertFalse(ShareRules::isActive(true, 0, 5, 5, $now));
		self::assertSame('active', ShareRules::stateOf(true, 0, 0, 0, $now));
		self::assertSame('revoked', ShareRules::stateOf(false, 0, 0, 0, $now));
		self::assertSame('expired', ShareRules::stateOf(true, 5, 0, 0, $now));
		self::assertSame('exhausted', ShareRules::stateOf(true, 0, 2, 2, $now));
	}

	public function testOnlyVideoTypesAreServed(): void {
		self::assertTrue(ShareRules::mimeAllowed('video/mp4'));
		self::assertTrue(ShareRules::mimeAllowed('VIDEO/WEBM'));
		foreach (['image/gif', 'text/html', 'application/octet-stream', 'video/x-matroska', ''] as $bad) {
			self::assertFalse(ShareRules::mimeAllowed($bad), $bad);
		}
	}

	public function testTicketBelongsToOneLinkAndExpires(): void {
		$now = 1_800_000_000;
		$ticket = ShareRules::ticket('secret', 'hash-a', $now);
		self::assertTrue(ShareRules::ticketValid('secret', 'hash-a', $ticket, $now));
		self::assertTrue(ShareRules::ticketValid('secret', 'hash-a', $ticket, $now + ShareRules::TICKET_SECONDS - 1));
		self::assertFalse(ShareRules::ticketValid('secret', 'hash-a', $ticket, $now + ShareRules::TICKET_SECONDS));
		self::assertFalse(ShareRules::ticketValid('secret', 'hash-b', $ticket, $now), 'another link');
		self::assertFalse(ShareRules::ticketValid('other-secret', 'hash-a', $ticket, $now), 'another server secret');
	}

	public function testForgedAndMalformedTicketsAreRefused(): void {
		$now = 1_800_000_000;
		[$exp, $mac] = explode('.', ShareRules::ticket('secret', 'hash-a', $now));
		// extending the expiry invalidates the mac
		self::assertFalse(ShareRules::ticketValid('secret', 'hash-a', ($exp + 99999) . '.' . $mac, $now));
		foreach (['', 'x', $exp, $exp . '.', $exp . '.' . strtoupper($mac), $exp . '.' . substr($mac, 1), '0.' . $mac] as $bad) {
			self::assertFalse(ShareRules::ticketValid('secret', 'hash-a', $bad, $now), json_encode($bad));
		}
		// a ticket from the far future cannot be minted by the client either
		$far = ShareRules::ticket('secret', 'hash-a', $now + 10 * ShareRules::TICKET_SECONDS);
		self::assertFalse(ShareRules::ticketValid('secret', 'hash-a', $far, $now));
	}
}
