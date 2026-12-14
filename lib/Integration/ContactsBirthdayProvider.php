<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Integration;

use OCP\Contacts\IManager;
use Psr\Log\LoggerInterface;

/**
 * Suggests capsule unlock dates from contact birthdays.
 *
 * vCard BDAY values come in several shapes: "1990-03-14", "19900314",
 * "--03-14" (no year) or a full timestamp. All of them are normalised here.
 */
class ContactsBirthdayProvider {
	public function __construct(
		private IManager $contactsManager,
		private LoggerInterface $logger,
	) {
	}

	public function isAvailable(): bool {
		try {
			return $this->contactsManager->isEnabled();
		} catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * @return array<int, array{id: string, name: string, month: int, day: int, year: ?int, email: ?string}>
	 */
	public function birthdays(string $searchTerm = '', int $limit = 300): array {
		if (!$this->isAvailable()) {
			return [];
		}

		$out = [];
		try {
			$books = $this->contactsManager->getUserAddressBooks();
			foreach ($books as $book) {
				$results = $book->search($searchTerm, ['FN', 'BDAY', 'EMAIL'], ['limit' => $limit]);
				foreach ($results as $contact) {
					$bday = $contact['BDAY'] ?? null;
					$parsed = $this->parseBirthday($bday);
					if ($parsed === null) {
						continue;
					}
					$name = (string)($contact['FN'] ?? $contact['N'] ?? '');
					$email = $contact['EMAIL'] ?? null;
					if (is_array($email)) {
						$email = $email[0] ?? null;
					}
					$out[] = [
						'id' => (string)($contact['UID'] ?? $contact['id'] ?? $name),
						'name' => $name !== '' ? $name : (string)($contact['id'] ?? ''),
						'month' => $parsed['month'],
						'day' => $parsed['day'],
						'year' => $parsed['year'],
						'email' => is_string($email) ? $email : null,
					];
				}
				if (count($out) >= $limit) {
					break;
				}
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Chronos: Cannot read contact birthdays: ' . $e->getMessage());
		}

		usort($out, static fn ($a, $b) => [$a['month'], $a['day']] <=> [$b['month'], $b['day']]);
		return array_slice($out, 0, $limit);
	}

	/**
	 * @return array{month: int, day: int, year: ?int}|null
	 */
	public function parseBirthday(mixed $raw): ?array {
		if (is_array($raw)) {
			$raw = $raw[0] ?? null;
		}
		if (!is_string($raw) || trim($raw) === '') {
			return null;
		}
		$value = strtoupper(trim($raw));
		// Strip vCard parameters and time part.
		$value = preg_replace('/^[^:]*:/', '', $value) ?? $value;
		$value = preg_replace('/T.*$/', '', $value) ?? $value;
		$value = str_replace(['/', '.'], '-', $value);

		if (preg_match('/^--(\d{2})-?(\d{2})$/', $value, $m)) {
			return ['month' => (int)$m[1], 'day' => (int)$m[2], 'year' => null];
		}
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
			return ['month' => (int)$m[2], 'day' => (int)$m[3], 'year' => (int)$m[1]];
		}
		if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m)) {
			return ['month' => (int)$m[2], 'day' => (int)$m[3], 'year' => (int)$m[1]];
		}
		if (preg_match('/^(\d{2})-(\d{2})$/', $value, $m)) {
			return ['month' => (int)$m[1], 'day' => (int)$m[2], 'year' => null];
		}
		return null;
	}
}
