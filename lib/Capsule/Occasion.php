<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Capsule;

/**
 * Occasion templates: a theme for the capsule (seal colour, ceremony
 * particles, guest page copy). Stored as a small whitelisted id, so an old
 * client or a crafted request can never inject arbitrary strings into
 * templates or CSS class names.
 */
class Occasion {
	public const CLASSIC = 'classic';
	public const ALLOWED = [
		self::CLASSIC,
		'wedding',
		'baptism',
		'anniversary',
		'birthday',
		'graduation',
	];

	public static function normalize(mixed $value): string {
		$value = is_string($value) ? strtolower(trim($value)) : self::CLASSIC;
		return in_array($value, self::ALLOWED, true) ? $value : self::CLASSIC;
	}
}
