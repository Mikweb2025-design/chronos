<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Capsule\UnlockRule;
use PHPUnit\Framework\TestCase;

class UnlockRuleTest extends TestCase {
	public function testFixedDateIsConvertedToUtc(): void {
		$ts = UnlockRule::toTimestamp([
			'type' => 'fixed',
			'at' => '2043-03-14T09:00:00',
			'tz' => 'Europe/Berlin',
		]);
		self::assertSame('2043-03-14T08:00:00+00:00', gmdate('c', $ts));
	}

	public function testFixedDateRejectsMissingValue(): void {
		$this->expectException(\InvalidArgumentException::class);
		UnlockRule::toTimestamp(['type' => 'fixed']);
	}

	public function testBirthdayOnLeapDayClampsToEndOfMonth(): void {
		$ts = UnlockRule::toTimestamp([
			'type' => 'birthday',
			'month' => 2,
			'day' => 29,
			'year' => 2043,
			'hour' => 9,
			'tz' => 'UTC',
		]);
		self::assertSame('2043-02-28 09:00:00', gmdate('Y-m-d H:i:s', $ts));
	}

	public function testBirthdayOnLeapYearKeepsTheDay(): void {
		$ts = UnlockRule::toTimestamp([
			'type' => 'birthday',
			'month' => 2,
			'day' => 29,
			'year' => 2044,
			'hour' => 0,
			'tz' => 'UTC',
		]);
		self::assertSame('2044-02-29 00:00:00', gmdate('Y-m-d H:i:s', $ts));
	}

	public function testDescribeUsesLocaleMonthNames(): void {
		$rule = ['type' => 'fixed', 'at' => '2043-03-14T09:00:00', 'tz' => 'Europe/Berlin'];
		self::assertStringContainsString('März', UnlockRule::describe($rule, 'de')['text']);
		self::assertStringContainsString('marzo', UnlockRule::describe($rule, 'it')['text']);
		self::assertSame(UnlockRule::toTimestamp($rule), UnlockRule::describe($rule)['timestamp']);
	}

	public function testRemainingSplitsYearsAndMonths(): void {
		$now = (new \DateTimeImmutable('2026-01-01 00:00:00', new \DateTimeZone('UTC')))->getTimestamp();
		$unlock = (new \DateTimeImmutable('2043-04-01 00:00:00', new \DateTimeZone('UTC')))->getTimestamp();
		$remaining = UnlockRule::remaining($unlock, $now);
		self::assertFalse($remaining['past']);
		self::assertSame(17, $remaining['years']);
		self::assertSame(3, $remaining['months']);
	}

	public function testProgressIsClamped(): void {
		self::assertSame(0.0, UnlockRule::progress(0, 100, 0));
		self::assertSame(0.5, UnlockRule::progress(0, 100, 50));
		self::assertSame(1.0, UnlockRule::progress(0, 100, 300));
	}

	public function testUnknownTimezoneIsRejected(): void {
		$this->expectException(\InvalidArgumentException::class);
		UnlockRule::toTimestamp(['type' => 'fixed', 'at' => '2043-01-01', 'tz' => 'Mars/Olympus']);
	}
}
