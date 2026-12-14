<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Storyboard;

use InvalidArgumentException;

/**
 * Validates storyboard JSON (contract version 1).
 *
 * The same rules exist in TypeScript (`src/engines/storyboard/validate.ts`)
 * and in JSON Schema (`schemas/storyboard.v1.json`). The backend check is the
 * authoritative one, because renders must never start on a broken contract.
 */
class StoryboardValidator {
	public const TRANSITIONS = ['cut', 'crossfade', 'dipToBlack', 'zoomPunch', 'lightLeak', 'push', 'zoom', 'iris', 'flash'];
	public const OVERLAYS = ['title', 'chapter', 'credits'];
	public const STYLES = ['cinema', 'energy', 'nostalgia'];

	/**
	 * @return string[] list of human readable errors, empty when valid
	 */
	public function validate(array $storyboard): array {
		$errors = [];

		if (($storyboard['version'] ?? null) !== 1) {
			$errors[] = 'version must be 1';
		}

		$canvas = $storyboard['canvas'] ?? null;
		if (!is_array($canvas)) {
			$errors[] = 'canvas is required';
		} else {
			foreach (['w', 'h', 'fps'] as $key) {
				if (!isset($canvas[$key]) || !is_int($canvas[$key]) || $canvas[$key] <= 0) {
					$errors[] = 'canvas.' . $key . ' must be a positive integer';
				}
			}
		}

		$style = $storyboard['style'] ?? 'cinema';
		if (!in_array($style, self::STYLES, true)) {
			$errors[] = 'style must be one of ' . implode(', ', self::STYLES);
		}

		$clips = $storyboard['clips'] ?? null;
		if (!is_array($clips) || $clips === []) {
			$errors[] = 'clips must be a non-empty array';
			$clips = [];
		}

		$previousEnd = -1;
		foreach ($clips as $index => $clip) {
			$prefix = 'clips[' . $index . ']';
			if (!is_array($clip)) {
				$errors[] = $prefix . ' must be an object';
				continue;
			}
			if (!isset($clip['fileId']) || !is_int($clip['fileId']) || $clip['fileId'] <= 0) {
				$errors[] = $prefix . '.fileId must be a positive integer';
			}
			if (!isset($clip['kind']) || !in_array($clip['kind'], ['image', 'video'], true)) {
				$errors[] = $prefix . '.kind must be image or video';
			}
			$start = $clip['startMs'] ?? null;
			$duration = $clip['durationMs'] ?? null;
			if (!is_int($start) || $start < 0) {
				$errors[] = $prefix . '.startMs must be >= 0';
			}
			if (!is_int($duration) || $duration < 300) {
				$errors[] = $prefix . '.durationMs must be >= 300';
			}
			if (is_int($start) && is_int($duration)) {
				if ($start < $previousEnd - 25) {
					$errors[] = $prefix . ' overlaps the previous clip';
				}
				$previousEnd = max($previousEnd, $start + $duration);
			}

			$motion = $clip['motion'] ?? null;
			if (!is_array($motion) || !isset($motion['from'], $motion['to'])) {
				$errors[] = $prefix . '.motion.from/to are required';
			} else {
				foreach (['from', 'to'] as $key) {
					$point = $motion[$key];
					if (!is_array($point) || !isset($point['scale']) || !is_numeric($point['scale']) || $point['scale'] <= 0) {
						$errors[] = $prefix . '.motion.' . $key . '.scale must be > 0';
					}
				}
			}

			$transition = $clip['transitionIn']['type'] ?? null;
			if ($transition !== null && !in_array($transition, self::TRANSITIONS, true)) {
				$errors[] = $prefix . '.transitionIn.type is not supported';
			}
		}

		foreach ($storyboard['overlays'] ?? [] as $index => $overlay) {
			if (!is_array($overlay)) {
				$errors[] = 'overlays[' . $index . '] must be an object';
				continue;
			}
			if (!in_array($overlay['type'] ?? '', self::OVERLAYS, true)) {
				$errors[] = 'overlays[' . $index . '].type is not supported';
			}
			if (!is_int($overlay['startMs'] ?? null) || ($overlay['startMs'] ?? -1) < 0) {
				$errors[] = 'overlays[' . $index . '].startMs must be >= 0';
			}
		}

		$music = $storyboard['music'] ?? null;
		if ($music !== null) {
			if (!is_array($music)) {
				$errors[] = 'music must be an object or null';
			} elseif (!isset($music['trackId']) || !is_string($music['trackId'])) {
				$errors[] = 'music.trackId must be a string';
			}
		}

		return $errors;
	}

	/**
	 * @throws InvalidArgumentException
	 */
	public function assertValid(array $storyboard): void {
		$errors = $this->validate($storyboard);
		if ($errors !== []) {
			throw new InvalidArgumentException('Invalid storyboard: ' . implode('; ', array_slice($errors, 0, 8)));
		}
	}

	public function totalDurationMs(array $storyboard): int {
		$end = 0;
		foreach ($storyboard['clips'] ?? [] as $clip) {
			$end = max($end, (int)($clip['startMs'] ?? 0) + (int)($clip['durationMs'] ?? 0));
		}
		return $end;
	}
}
