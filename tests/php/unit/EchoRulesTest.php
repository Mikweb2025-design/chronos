<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Chronos\Echoes\EchoRules;
use PHPUnit\Framework\TestCase;

class EchoRulesTest extends TestCase {
	private function ts(string $local, string $tz = 'UTC'): int {
		return (new DateTimeImmutable($local, new DateTimeZone($tz)))->getTimestamp();
	}

	private function row(int $id, string $takenUtc, float $quality = 0.5, bool $favorite = false, string $kind = 'image'): array {
		return ['fileId' => $id, 'kind' => $kind, 'takenAt' => $this->ts($takenUtc), 'quality' => $quality, 'favorite' => $favorite, 'path' => '/Photos/' . $id . '.jpg'];
	}

	public function testSameCalendarDayInOtherYearsIsGroupedNewestFirst(): void {
		$rows = [
			$this->row(1, '2025-12-16 10:00:00'),
			$this->row(2, '2023-12-16 09:00:00'),
			$this->row(3, '2023-12-16 18:30:00'),
			$this->row(4, '2025-12-15 23:59:59'), // day before: not an echo
			$this->row(5, '2025-12-17 00:00:00'), // day after: not an echo
			$this->row(6, '2025-06-16 10:00:00'), // another month-day
		];
		$years = EchoRules::group($rows, 12, 16, 2026, new DateTimeZone('UTC'));
		self::assertSame([2025, 2023], array_column($years, 'year'));
		self::assertSame([1, 2], array_column($years, 'count'));
		self::assertSame([1], array_map(static fn ($i) => $i['fileId'], $years[0]['items']));
		self::assertSame([2, 3], array_map(static fn ($i) => $i['fileId'], $years[1]['items']));
	}

	public function testTheUnlockYearNeverEchoes(): void {
		$rows = [
			$this->row(1, '2026-12-16 10:00:00'), // the capsule's own day
			$this->row(2, '2025-12-16 10:00:00'),
		];
		$years = EchoRules::group($rows, 12, 16, 2026, new DateTimeZone('UTC'));
		self::assertSame([2025], array_column($years, 'year'));
	}

	public function testOwnItemsAndDatelessMediaAreExcluded(): void {
		$rows = [
			$this->row(7, '2025-12-16 10:00:00'), // a file inside the capsule
			['fileId' => 8, 'kind' => 'image', 'takenAt' => 0, 'quality' => 0.9, 'favorite' => true, 'path' => '/Photos/8.jpg'],
			$this->row(9, '2025-12-16 11:00:00', 0.5, false, 'audio'), // not photo/video
			$this->row(10, '2025-12-16 12:00:00'),
		];
		$years = EchoRules::group($rows, 12, 16, 2026, new DateTimeZone('UTC'), [7]);
		self::assertSame([2025], array_column($years, 'year'));
		self::assertSame([10], array_map(static fn ($i) => $i['fileId'], $years[0]['items']));
		self::assertSame(1, $years[0]['count']);
	}

	public function testLeapDayMatchesLeapDayOnly(): void {
		// A capsule opening on 29 February 2028 echoes 29 February of other
		// leap years only — never 28 February or 1 March of a non-leap year.
		$rows = [
			$this->row(1, '2024-02-29 10:00:00'),
			$this->row(2, '2025-02-28 10:00:00'),
			$this->row(3, '2025-03-01 10:00:00'),
			$this->row(4, '2020-02-29 09:00:00'),
			$this->row(5, '2028-02-29 10:00:00'), // unlock year
		];
		$years = EchoRules::group($rows, 2, 29, 2028, new DateTimeZone('UTC'));
		self::assertSame([2024, 2020], array_column($years, 'year'));

		$windows = EchoRules::windows(2, 29, 2028, 2028, 2019, new DateTimeZone('UTC'));
		self::assertSame([2024, 2020], array_column($windows, 'year'));
		self::assertSame($this->ts('2024-02-29 00:00:00'), $windows[0]['from']);
		self::assertSame($this->ts('2024-02-29 23:59:59'), $windows[0]['to']);
	}

	public function testMatchingUsesTheCapsuleTimeZone(): void {
		// 23:30 UTC on 15 June is already 16 June in Rome (CEST, UTC+2).
		$rows = [$this->row(1, '2025-06-15 23:30:00')];
		$rome = EchoRules::group($rows, 6, 16, 2026, new DateTimeZone('Europe/Rome'));
		self::assertSame([2025], array_column($rome, 'year'));
		$utc = EchoRules::group($rows, 6, 16, 2026, new DateTimeZone('UTC'));
		self::assertSame([], $utc);
		self::assertSame(['year' => 2025, 'month' => 6, 'day' => 16], EchoRules::localDate($this->ts('2025-06-15 23:30:00'), new DateTimeZone('Europe/Rome')));
	}

	public function testWindowsAreExactLocalDaysEvenOnDstDays(): void {
		// 29 March 2026 is the spring-forward day in Rome: 23 hours long.
		$windows = EchoRules::windows(3, 29, 2027, 2027, 2026, new DateTimeZone('Europe/Rome'));
		self::assertSame([2026], array_column($windows, 'year'));
		self::assertSame($this->ts('2026-03-29 00:00:00', 'Europe/Rome'), $windows[0]['from']);
		self::assertSame(23 * 3600 - 1, $windows[0]['to'] - $windows[0]['from']);

		$plain = EchoRules::windows(6, 16, 2026, 2026, 2024, new DateTimeZone('Europe/Rome'));
		self::assertSame([2025, 2024], array_column($plain, 'year'));
	}

	public function testSealedAndDraftCapsulesHaveNoEchoes(): void {
		$unlock = $this->ts('2030-12-16 09:00:00');
		self::assertSame('sealed', EchoRules::statusFor('sealed', $unlock, $unlock - 1));
		// even when the moment has come: nobody opened the capsule yet
		self::assertSame('sealed', EchoRules::statusFor('sealed', $unlock, $unlock));
		self::assertSame('not_opened', EchoRules::statusFor('draft', $unlock, $unlock + 86400));
		self::assertSame('ok', EchoRules::statusFor('opened', $unlock, $unlock));
		self::assertSame('sealed', EchoRules::statusFor('opened', $unlock, $unlock - 1));
		// a broken seal shows its content before the date, so it echoes too
		self::assertSame('ok', EchoRules::statusFor('broken', $unlock, $unlock - 86400));
	}

	public function testFavouritesAndQualityComeFirstAndCountIsTheRealNumber(): void {
		$rows = [
			$this->row(1, '2025-12-16 10:00:00', 0.2),
			$this->row(2, '2025-12-16 11:00:00', 0.9),
			$this->row(3, '2025-12-16 12:00:00', 0.5, true),
			$this->row(4, '2025-12-16 13:00:00', 0.5),
		];
		$years = EchoRules::group($rows, 12, 16, 2026, new DateTimeZone('UTC'), [], 2);
		self::assertSame(4, $years[0]['count']);
		self::assertSame([3, 2], array_map(static fn ($i) => $i['fileId'], $years[0]['items']));
	}

	public function testLeapYearArithmetic(): void {
		self::assertTrue(EchoRules::isLeapYear(2024));
		self::assertFalse(EchoRules::isLeapYear(2025));
		self::assertFalse(EchoRules::isLeapYear(2100));
		self::assertTrue(EchoRules::isLeapYear(2000));
		self::assertTrue(EchoRules::dateExists(2024, 2, 29));
		self::assertFalse(EchoRules::dateExists(2025, 2, 29));
		self::assertFalse(EchoRules::dateExists(2025, 2, 30));
	}
}
