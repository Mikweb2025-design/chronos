<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\FilmShare;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\ICallbackResponse;
use OCP\AppFramework\Http\IOutput;
use OCP\AppFramework\Http\Response;
use OCP\Files\File;

/**
 * Streams (a byte range of) one file in small chunks: a film of several
 * hundred megabytes never sits in memory, and a player can seek.
 *
 * No file name and no path ever appears in a header.
 */
class RangeStreamResponse extends Response implements ICallbackResponse {
	private const CHUNK = 262144;

	public function __construct(
		private File $file,
		string $mime,
		private int $start,
		private int $end,
		int $size,
		bool $partial,
	) {
		parent::__construct();
		$this->setStatus($partial ? Http::STATUS_PARTIAL_CONTENT : Http::STATUS_OK);
		$this->addHeader('Content-Type', $mime);
		$this->addHeader('Content-Length', (string)($end - $start + 1));
		$this->addHeader('Accept-Ranges', 'bytes');
		if ($partial) {
			$this->addHeader('Content-Range', sprintf('bytes %d-%d/%d', $start, $end, $size));
		}
		$this->addHeader('Content-Disposition', 'inline');
	}

	public function callback(IOutput $output): void {
		$handle = $this->file->fopen('r');
		if (!is_resource($handle)) {
			return;
		}
		@set_time_limit(0);
		try {
			$position = 0;
			if ($this->start > 0) {
				$meta = stream_get_meta_data($handle);
				if (($meta['seekable'] ?? false) && @fseek($handle, $this->start) === 0) {
					$position = $this->start;
				} else {
					// a storage that cannot seek: read and drop up to the start
					while ($position < $this->start && !feof($handle)) {
						$skipped = fread($handle, (int)min(self::CHUNK, $this->start - $position));
						if ($skipped === false || $skipped === '') {
							return;
						}
						$position += strlen($skipped);
					}
				}
			}
			$remaining = $this->end - $this->start + 1;
			while ($remaining > 0 && !feof($handle)) {
				$chunk = fread($handle, (int)min(self::CHUNK, $remaining));
				if ($chunk === false || $chunk === '') {
					break;
				}
				$remaining -= strlen($chunk);
				$output->setOutput($chunk);
				if (ob_get_level() > 0) {
					@ob_flush();
				}
				flush();
				if (connection_aborted()) {
					break;
				}
			}
		} finally {
			fclose($handle);
		}
	}
}
