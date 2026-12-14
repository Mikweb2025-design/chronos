<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Timelapse;

/**
 * Chooses one image per interval (week/month/year) for a timelapse, keeping
 * the sharpest and most frontal frame of each interval.
 */
class TimelapsePlanner {
	private const MIN_FACE_SIZE_PX = 80;
	private const MAX_YAW_DEG = 25.0;

	/**
	 * @param array<int, array<string, mixed>> $frames candidate frames:
	 *        ['fileId'=>1,'takenAt'=>ts,'width'=>4032,'height'=>3024,'sharpness'=>0.7,
	 *         'yaw'=>4.0,'pitch'=>2.0,'face'=>['x'=>..,'y'=>..,'w'=>..,'h'=>..],
	 *         'eyes'=>[['x'=>..,'y'=>..],['x'=>..,'y'=>..]]]
	 * @param array{interval?: string, maxFrames?: int, outW?: int, outH?: int} $options
	 * @return array{frames: array<int, array<string, mixed>>, skipped: int}
	 */
	public function plan(array $frames, array $options = []): array {
		$interval = (string)($options['interval'] ?? 'month');
		$maxFrames = (int)($options['maxFrames'] ?? 240);
		$outW = (int)($options['outW'] ?? 1080);
		$outH = (int)($options['outH'] ?? 1350);

		$usable = [];
		$skipped = 0;
		foreach ($frames as $frame) {
			$face = $frame['face'] ?? null;
			if ($face === null) {
				$skipped++;
				continue;
			}
			$facePx = (float)$face['h'] * (float)($frame['height'] ?? $outH);
			if ($facePx < self::MIN_FACE_SIZE_PX) {
				$skipped++;
				continue;
			}
			if (isset($frame['yaw']) && abs((float)$frame['yaw']) > self::MAX_YAW_DEG) {
				$skipped++;
				continue;
			}
			$usable[] = $frame;
		}

		usort($usable, static fn ($a, $b) => (int)$a['takenAt'] <=> (int)$b['takenAt']);

		$buckets = [];
		foreach ($usable as $frame) {
			$key = $this->bucketKey((int)$frame['takenAt'], $interval);
			$score = 0.6 * (float)($frame['sharpness'] ?? 0.5) + 0.4 * $this->frontality($frame);
			if (!isset($buckets[$key]) || $score > $buckets[$key]['_score']) {
				$buckets[$key] = $frame + ['_score' => $score];
			}
		}

		$chosen = array_values($buckets);
		usort($chosen, static fn ($a, $b) => (int)$a['takenAt'] <=> (int)$b['takenAt']);

		// Even out oversized sets, keep the best frames when thinning.
		if (count($chosen) > $maxFrames) {
			$step = count($chosen) / $maxFrames;
			$thinned = [];
			for ($i = 0; $i < $maxFrames; $i++) {
				$thinned[] = $chosen[(int)floor($i * $step)];
			}
			$chosen = $thinned;
		}

		$out = [];
		foreach ($chosen as $index => $frame) {
			$alignment = isset($frame['eyes']) && count($frame['eyes']) === 2
				? Alignment::fromEyes(['w' => $frame['width'] ?? $outW, 'h' => $frame['height'] ?? $outH], $frame['eyes'], $outW, $outH)
				: Alignment::fromFaceBox(['w' => $frame['width'] ?? $outW, 'h' => $frame['height'] ?? $outH], $frame['face'], $outW, $outH);

			$out[] = [
				'index' => $index,
				'fileId' => (int)$frame['fileId'],
				'takenAt' => (int)$frame['takenAt'],
				'transform' => Alignment::clamp($alignment, ['w' => $frame['width'] ?? $outW, 'h' => $frame['height'] ?? $outH]),
				'precise' => isset($frame['eyes']),
				'score' => round((float)$frame['_score'], 4),
			];
		}

		return ['frames' => $out, 'skipped' => $skipped];
	}

	private function bucketKey(int $ts, string $interval): string {
		$date = new \DateTimeImmutable('@' . $ts);
		return match ($interval) {
			'year' => $date->format('Y'),
			'week' => $date->format('o-\WW'),
			'day' => $date->format('Y-m-d'),
			default => $date->format('Y-m'),
		};
	}

	private function frontality(array $frame): float {
		$yaw = abs((float)($frame['yaw'] ?? 0.0));
		$pitch = abs((float)($frame['pitch'] ?? 0.0));
		$yawScore = max(0.0, 1.0 - $yaw / self::MAX_YAW_DEG);
		$pitchScore = max(0.0, 1.0 - $pitch / 30.0);
		return 0.7 * $yawScore + 0.3 * $pitchScore;
	}
}
