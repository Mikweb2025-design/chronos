<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Render;

use RuntimeException;

/**
 * A render step failed. The message is safe to show to the user (no file
 * system paths); the raw ffmpeg output for the server log is in detail().
 */
class RenderException extends RuntimeException {
	public function __construct(string $message, private string $detail = '', ?\Throwable $previous = null) {
		parent::__construct($message, 0, $previous);
	}

	/**
	 * Raw tool output for the administrator's log only.
	 */
	public function detail(): string {
		return $this->detail;
	}

	/**
	 * Replace absolute paths with <path> so the message does not leak where
	 * another user's files, the data directory or the temp folder live.
	 */
	public static function scrub(string $text): string {
		$text = preg_replace('~(?<![\w.])(?:[A-Za-z]:)?(?:/[^\s:\'"\\\\,\[\]()]+){2,}~', '<path>', $text) ?? $text;
		return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
	}
}
