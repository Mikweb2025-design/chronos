<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Storyboard;

use InvalidArgumentException;

/**
 * Turns a storyboard sent by the film editor into a storyboard that is safe to
 * store and render.
 *
 * The browser may only change what the editor offers: which clips are in the
 * film, their order and duration, the text overlays and the music. Everything
 * else (canvas, style, grade, meta) always comes from the stored storyboard, a
 * client can never switch it. Each clip is rebuilt field by field from a
 * whitelist with clamped numbers, and every file id has to be one the user can
 * open. The start times are recomputed here, so the clips are always one
 * gap-free line.
 */
class StoryboardSanitizer {
	public const MAX_CLIPS = 400;
	public const MIN_CLIP_MS = 500;
	public const MAX_CLIP_MS = 30000;
	public const MAX_TOTAL_MS = 1800000;
	public const MAX_OVERLAYS = 120;
	public const MAX_TEXT = 240;

	public function __construct(private StoryboardValidator $validator) {
	}

	/**
	 * @param array<string, mixed> $incoming storyboard from the client
	 * @param array<string, mixed> $current the storyboard stored for the project
	 * @param callable(int): bool $canAccess true when the user may open this file id
	 * @param callable(string): bool $trackKnown true when the music track exists for the user
	 * @return array<string, mixed>
	 * @throws InvalidArgumentException
	 */
	public function sanitize(array $incoming, array $current, callable $canAccess, callable $trackKnown): array {
		$rawClips = $incoming['clips'] ?? null;
		if (!is_array($rawClips) || $rawClips === [] || !array_is_list($rawClips)) {
			throw new InvalidArgumentException('A film needs at least one clip');
		}
		if (count($rawClips) > self::MAX_CLIPS) {
			throw new InvalidArgumentException('A film holds at most ' . self::MAX_CLIPS . ' clips');
		}

		/** @var array<int, array<string, mixed>> $known clips already in the project, by file id */
		$known = [];
		foreach (($current['clips'] ?? []) as $clip) {
			if (is_array($clip) && isset($clip['fileId'])) {
				$known[(int)$clip['fileId']] ??= $clip;
			}
		}

		$access = [];
		$clips = [];
		$usedIds = [];
		$cursor = 0;
		foreach (array_values($rawClips) as $index => $raw) {
			if (!is_array($raw)) {
				throw new InvalidArgumentException('clips[' . $index . '] must be an object');
			}
			$fileId = $raw['fileId'] ?? null;
			if (!is_int($fileId) || $fileId <= 0) {
				throw new InvalidArgumentException('clips[' . $index . '].fileId must be a positive integer');
			}
			if (!array_key_exists($fileId, $access)) {
				$access[$fileId] = (bool)$canAccess($fileId);
			}
			if (!$access[$fileId]) {
				throw new InvalidArgumentException('Unknown file in the film');
			}

			$base = $known[$fileId] ?? [];
			$kind = $base['kind'] ?? ($raw['kind'] ?? 'image');
			$kind = $kind === 'video' ? 'video' : 'image';

			$id = $this->cleanId($raw['id'] ?? null, $usedIds, $index);
			$usedIds[$id] = true;

			$duration = $this->clampInt($raw['durationMs'] ?? ($base['durationMs'] ?? 3000), self::MIN_CLIP_MS, self::MAX_CLIP_MS, 3000);
			$transition = $raw['transitionIn']['type'] ?? ($base['transitionIn']['type'] ?? 'crossfade');
			if (!is_string($transition) || !in_array($transition, StoryboardValidator::TRANSITIONS, true)) {
				$transition = 'crossfade';
			}
			$transitionMs = $this->clampInt($raw['transitionIn']['durationMs'] ?? ($base['transitionIn']['durationMs'] ?? 600), 0, 3000, 600);
			if ($index === 0) {
				// nothing to blend with at the very start
				$transition = 'cut';
				$transitionMs = 0;
			} elseif ($transition === 'cut') {
				$transitionMs = 0;
			}
			$transitionMs = min($transitionMs, intdiv($duration, 2));

			$video = null;
			if ($kind === 'video') {
				$rawVideo = is_array($raw['video'] ?? null) ? $raw['video'] : (is_array($base['video'] ?? null) ? $base['video'] : []);
				$video = [
					'sourceInMs' => $this->clampInt($rawVideo['sourceInMs'] ?? 0, 0, 86400000, 0),
					'muted' => ($rawVideo['muted'] ?? true) !== false,
				];
			}

			$motionSource = is_array($raw['motion'] ?? null) ? $raw['motion'] : (is_array($base['motion'] ?? null) ? $base['motion'] : []);
			$clips[] = [
				'id' => $id,
				'fileId' => $fileId,
				'kind' => $kind,
				'startMs' => $cursor,
				'durationMs' => $duration,
				'motion' => [
					'type' => $this->word($motionSource['type'] ?? null, 'kenburns'),
					'from' => $this->point($motionSource['from'] ?? null),
					'to' => $this->point($motionSource['to'] ?? null),
					'ease' => $this->word($motionSource['ease'] ?? null, 'easeInOutSine'),
				],
				'focus' => $this->point($raw['focus'] ?? ($base['focus'] ?? null), false),
				'transitionIn' => ['type' => $transition, 'durationMs' => $transitionMs],
				'video' => $video,
				'alt' => $this->text($raw['alt'] ?? ($base['alt'] ?? '')),
			];
			$cursor += $duration;
		}

		if ($cursor > self::MAX_TOTAL_MS) {
			throw new InvalidArgumentException('The film is longer than 30 minutes');
		}

		$out = $current;
		$out['version'] = 1;
		$out['clips'] = $clips;
		$out['overlays'] = $this->overlays($incoming['overlays'] ?? [], $cursor);
		$out['music'] = $this->music($incoming['music'] ?? null, $current['music'] ?? null, $trackKnown);

		$this->validator->assertValid($out);
		return $out;
	}

	/**
	 * @param mixed $raw
	 * @return array<int, array<string, mixed>>
	 */
	private function overlays(mixed $raw, int $totalMs): array {
		if (!is_array($raw)) {
			return [];
		}
		if (count($raw) > self::MAX_OVERLAYS) {
			throw new InvalidArgumentException('Too many text overlays');
		}
		$out = [];
		foreach (array_values($raw) as $index => $overlay) {
			if (!is_array($overlay)) {
				throw new InvalidArgumentException('overlays[' . $index . '] must be an object');
			}
			$type = $overlay['type'] ?? '';
			if (!is_string($type) || !in_array($type, StoryboardValidator::OVERLAYS, true)) {
				throw new InvalidArgumentException('overlays[' . $index . '].type is not supported');
			}
			$start = $this->clampInt($overlay['startMs'] ?? 0, 0, max(0, $totalMs), 0);
			$entry = [
				'type' => $type,
				'text' => $this->text($overlay['text'] ?? ''),
				'startMs' => $start,
				'durationMs' => $this->clampInt($overlay['durationMs'] ?? 2000, 300, 20000, 2000),
				'anim' => $this->word($overlay['anim'] ?? null, 'fade'),
			];
			if (isset($overlay['subtitle'])) {
				$entry['subtitle'] = $this->text($overlay['subtitle']);
			}
			if ($entry['text'] === '' && ($entry['subtitle'] ?? '') === '') {
				continue;
			}
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * @param mixed $raw
	 * @param mixed $current
	 * @param callable(string): bool $trackKnown
	 * @return array{trackId: string, startMs: int, gainDb: float|int}|null
	 */
	private function music(mixed $raw, mixed $current, callable $trackKnown): ?array {
		if ($raw === null) {
			return null;
		}
		if (!is_array($raw) || !isset($raw['trackId']) || !is_string($raw['trackId'])) {
			throw new InvalidArgumentException('music.trackId must be a string');
		}
		$trackId = $raw['trackId'];
		if ($trackId === '') {
			return null;
		}
		$unchanged = is_array($current) && ($current['trackId'] ?? null) === $trackId;
		if (strlen($trackId) > 200 || (!$unchanged && !$trackKnown($trackId))) {
			throw new InvalidArgumentException('Unknown music track');
		}
		$gain = $raw['gainDb'] ?? ($current['gainDb'] ?? -3);
		$gain = is_numeric($gain) ? max(-60.0, min(0.0, (float)$gain)) : -3.0;
		return [
			'trackId' => $trackId,
			'startMs' => $this->clampInt($raw['startMs'] ?? 0, 0, 86400000, 0),
			'gainDb' => $gain,
		];
	}

	/**
	 * @param mixed $raw
	 * @return array{x: float, y: float, scale?: float}
	 */
	private function point(mixed $raw, bool $withScale = true): array {
		$raw = is_array($raw) ? $raw : [];
		$num = static fn (mixed $v, float $min, float $max, float $fallback): float => is_numeric($v) ? round(max($min, min($max, (float)$v)), 4) : $fallback;
		$point = [
			'x' => $num($raw['x'] ?? null, 0.0, 1.0, 0.5),
			'y' => $num($raw['y'] ?? null, 0.0, 1.0, 0.5),
		];
		if ($withScale) {
			$point['scale'] = $num($raw['scale'] ?? null, 1.0, 3.0, 1.0);
		}
		return $point;
	}

	private function clampInt(mixed $value, int $min, int $max, int $fallback): int {
		if (is_float($value) && is_finite($value)) {
			$value = (int)round($value);
		}
		if (!is_int($value)) {
			return $fallback;
		}
		return max($min, min($max, $value));
	}

	private function word(mixed $value, string $fallback): string {
		return is_string($value) && preg_match('/^[A-Za-z][A-Za-z0-9]{0,23}$/', $value) === 1 ? $value : $fallback;
	}

	private function text(mixed $value): string {
		if (!is_string($value)) {
			return '';
		}
		$value = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '');
		return mb_substr($value, 0, self::MAX_TEXT);
	}

	/**
	 * @param array<string, bool> $used
	 */
	private function cleanId(mixed $id, array $used, int $index): string {
		if (is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,40}$/', $id) === 1 && !isset($used[$id])) {
			return $id;
		}
		$candidate = 'c' . $index;
		while (isset($used[$candidate])) {
			$candidate .= 'x';
		}
		return $candidate;
	}
}
