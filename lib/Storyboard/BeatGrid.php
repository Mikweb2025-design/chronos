<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Storyboard;

/**
 * Deterministic beat grid for a track.
 *
 * A beat map is a list of beat timestamps in milliseconds, produced once
 * offline (see music/*.beats.json) so that the browser preview and the
 * server renderer cut at exactly the same points in time.
 */
class BeatGrid {
	/** @var int[] */
	private array $beats;

	/**
	 * @param int[] $beats ascending timestamps in ms
	 */
	public function __construct(array $beats) {
		sort($beats);
		$this->beats = array_values(array_unique(array_map('intval', $beats)));
	}

	public static function fromArray(array $data): self {
		$beats = $data['beats'] ?? $data;
		if (!is_array($beats)) {
			return new self([]);
		}
		return new self(array_map(static fn ($b) => (int)$b, $beats));
	}

	/** @return int[] */
	public function all(): array {
		return $this->beats;
	}

	public function count(): int {
		return count($this->beats);
	}

	public function isEmpty(): bool {
		return $this->beats === [];
	}

	/**
	 * Returns every N-th beat, starting at beat 0.
	 *
	 * @return int[]
	 */
	public function every(int $n): array {
		if ($n < 1) {
			$n = 1;
		}
		$out = [];
		foreach ($this->beats as $i => $beat) {
			if ($i % $n === 0) {
				$out[] = $beat;
			}
		}
		return $out;
	}

	/**
	 * Cut points for a given style. These are the *start* times of clips.
	 *
	 * @return int[]
	 */
	public function cutsForStyle(string $style): array {
		$stride = match ($style) {
			'energy' => 2,
			'nostalgia' => 4,
			'cinema' => 4,
			default => 4,
		};
		$cuts = $this->every($stride);
		return $cuts === [] ? [0] : $cuts;
	}

	/**
	 * Beat markers inside a time window, used to draw fine vertical lines in
	 * the studio timeline.
	 *
	 * @return int[]
	 */
	public function between(int $fromMs, int $toMs): array {
		return array_values(array_filter(
			$this->beats,
			static fn (int $b): bool => $b >= $fromMs && $b <= $toMs
		));
	}

	/**
	 * Falls back to an evenly spaced grid when no beat map is available,
	 * so that a film without music still has a rhythm.
	 *
	 * @return int[]
	 */
	public static function synthetic(int $durationMs, int $bpm = 90): array {
		$interval = (int)round(60000 / max(30, $bpm));
		$beats = [];
		for ($t = 0; $t <= $durationMs; $t += $interval) {
			$beats[] = $t;
		}
		return $beats;
	}
}
