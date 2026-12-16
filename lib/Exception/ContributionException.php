<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Exception;

/**
 * A contribution was refused for a reason the contributor can fix or should
 * hear about. `$reason` is a stable machine code; the message is a static
 * English sentence that never contains user supplied content.
 */
class ContributionException extends \InvalidArgumentException {
	public const NAME_REQUIRED = 'name_required';
	public const NAME_TOO_LONG = 'name_too_long';
	public const TEXT_TOO_LONG = 'text_too_long';
	public const EMPTY = 'empty';
	public const BAD_TEXT = 'bad_text';
	public const TOO_MANY_FILES = 'too_many_files';
	public const TOO_MANY_VIDEOS = 'too_many_videos';
	public const FILE_TOO_LARGE = 'file_too_large';
	public const VIDEO_TOO_LARGE = 'video_too_large';
	public const NOT_IMAGE = 'not_image';
	public const IMAGE_TOO_BIG = 'image_too_big';
	public const FULL = 'full';
	public const QUOTA = 'quota';
	public const PASSWORD = 'password';
	public const UPLOAD = 'upload';
	public const CAPACITY = 'capacity';

	public function __construct(public readonly string $reason, string $message) {
		parent::__construct($message);
	}
}
