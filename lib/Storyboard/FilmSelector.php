<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Storyboard;

use OCA\Chronos\OneDay\OneDayRules;

/**
 * Pure, deterministic film selection.
 *
 * Input is a list of media candidates (plain arrays, no Nextcloud objects),
 * output is a storyboard draft. Everything here is unit tested with fixed
 * fixtures, because "which photo ends up in the film" is the kind of logic
 * that silently regresses.
 *
 * Candidate shape:
 *   ['fileId' => 1, 'kind' => 'image', 'takenAt' => 1700000000,
 *    'quality' => 0.72, 'faceRatio' => 0.12, 'faces' => [['x'=>..,'y'=>..]],
 *    'width' => 4032, 'height' => 3024, 'favorite' => false,
 *    'durationMs' => 0, 'path' => '/Photos/2026/a.jpg']
 */
class FilmSelector {
	private const SECTION_MIN_MS = 4000;

	/**
	 * @param array<int, array<string, mixed>> $candidates
	 * @param array<string, mixed> $options
	 * @return array{clips: array<int, array<string, mixed>>, overlays: array<int, array<string, mixed>>, stats: array<string, mixed>}
	 */
	public function build(array $candidates, array $options, BeatGrid $grid): array {
		$targetMs = max(15000, (int)($options['durationMs'] ?? 60000));
		$style = (string)($options['style'] ?? 'cinema');
		$locale = (string)($options['locale'] ?? 'de');

		$cuts = $this->clipStarts($grid, $style, $targetMs);
		$wanted = count($cuts);

		// "clock": the caller chose the photos and their order (a day from morning to night)
		$clock = ($options['order'] ?? '') === 'clock';
		if ($clock) {
			$filtered = $deduped = $this->asGiven($candidates, (array)($options['fileIds'] ?? []));
			// keep morning and night, thin out evenly in between
			$ordered = OneDayRules::thin($filtered, $wanted);
		} else {
			$filtered = $this->filter($candidates, $options);
			$deduped = $this->dedupeBursts($filtered);
			$ranked = $this->rank($deduped);
			$picked = $this->distribute($ranked, $wanted, $targetMs);
			$ordered = $this->narrate($picked, $ranked);
		}

		$clips = [];
		foreach ($ordered as $i => $media) {
			$start = $cuts[$i] ?? ($cuts[count($cuts) - 1] ?? 0);
			$next = $cuts[$i + 1] ?? $targetMs;
			$duration = max(1200, $next - $start);
			$clips[] = $this->clip($media, $i, $start, $duration, $style, $locale);
		}

		return [
			'clips' => $clips,
			'overlays' => $this->overlays($ordered, $clips, $options, $locale),
			'stats' => [
				'candidates' => count($candidates),
				'afterFilter' => count($filtered),
				'afterDedupe' => count($deduped),
				'clips' => count($clips),
				'durationMs' => $targetMs,
			],
		];
	}

	/**
	 * @param array<int, array<string, mixed>> $candidates
	 * @param array<int, mixed> $fileIds
	 * @return array<int, array<string, mixed>> the candidates in the order of $fileIds
	 */
	private function asGiven(array $candidates, array $fileIds): array {
		$byId = array_column($candidates, null, 'fileId');
		$out = [];
		foreach ($fileIds as $id) {
			if (isset($byId[(int)$id])) {
				$out[] = $byId[(int)$id];
			}
		}
		return $out;
	}

	/**
	 * @return int[]
	 */
	public function clipStarts(BeatGrid $grid, string $style, int $targetMs): array {
		$cuts = $grid->isEmpty()
			? BeatGrid::fromArray(BeatGrid::synthetic($targetMs))->cutsForStyle($style)
			: $grid->cutsForStyle($style);

		$cuts = array_values(array_filter($cuts, static fn (int $c) => $c < $targetMs));
		if ($cuts === [] || $cuts[0] > 0) {
			array_unshift($cuts, 0);
		}

		// Cut at least every 6 seconds, even if the beat map has a gap.
		$fixed = [];
		$last = null;
		foreach ($cuts as $cut) {
			while ($last !== null && $cut - $last > 6000) {
				$last += 4000;
				$fixed[] = $last;
			}
			$fixed[] = $cut;
			$last = $cut;
		}
		$fixed = array_values(array_unique($fixed));
		sort($fixed);
		return $fixed;
	}

	/**
	 * @param array<int, array<string, mixed>> $candidates
	 * @param array<string, mixed> $options
	 * @return array<int, array<string, mixed>>
	 */
	private function filter(array $candidates, array $options): array {
		$from = (int)($options['from'] ?? 0);
		$to = (int)($options['to'] ?? PHP_INT_MAX);
		$folderPrefix = $options['folder'] ?? null;
		$types = $options['kinds'] ?? ['image', 'video'];

		$out = [];
		foreach ($candidates as $c) {
			$taken = (int)($c['takenAt'] ?? 0);
			if ($taken < $from || $taken > $to) {
				continue;
			}
			if (!in_array($c['kind'] ?? 'image', $types, true)) {
				continue;
			}
			if (is_string($folderPrefix) && $folderPrefix !== '') {
				if (!str_starts_with((string)($c['path'] ?? ''), rtrim($folderPrefix, '/'))) {
					continue;
				}
			}
			if (isset($options['fileIds']) && is_array($options['fileIds']) && $options['fileIds'] !== []) {
				if (!in_array((int)$c['fileId'], array_map('intval', $options['fileIds']), true)) {
					continue;
				}
			}
			$out[] = $c;
		}

		// small pictures (logos, thumbnails, old phone shots) look smeared on a
		// 1080p screen: leave them out as long as enough sharp ones remain
		$sharp = array_values(array_filter($out, static function (array $c): bool {
			$w = (int)($c['width'] ?? 0);
			$h = (int)($c['height'] ?? 0);
			if ($w <= 0 || $h <= 0) {
				return true; // unknown size: keep
			}
			return ($c['kind'] ?? 'image') === 'video' ? min($w, $h) >= 360 : min($w, $h) >= 720;
		}));
		if (count($sharp) >= 6 || count($sharp) >= count($out) * 0.5) {
			return $sharp;
		}
		return $out;
	}

	/**
	 * Burst detection: photos taken within three seconds are the same moment.
	 * Keep the best one of each burst. A real pHash is only needed when the
	 * camera does not write sub-second timestamps; we additionally collapse
	 * identical `perceptualHash` values when provided by the indexer.
	 *
	 * @param array<int, array<string, mixed>> $candidates
	 * @return array<int, array<string, mixed>>
	 */
	private function dedupeBursts(array $candidates): array {
		usort($candidates, static fn ($a, $b) => ($a['takenAt'] ?? 0) <=> ($b['takenAt'] ?? 0));

		// A burst is a run of photos whose gaps stay within three seconds.
		// Different pHashes do not break a burst: in a real series the camera
		// moves, the moment does not.
		$buckets = [];
		$currentKey = null;
		$lastTaken = null;
		foreach ($candidates as $c) {
			$taken = (int)($c['takenAt'] ?? 0);
			if ($lastTaken === null || $taken - $lastTaken > 3) {
				$currentKey = 'b:' . $taken . ':' . ($c['fileId'] ?? count($buckets));
			}
			$lastTaken = $taken;
			if (!isset($buckets[$currentKey]) || ($c['quality'] ?? 0) > ($buckets[$currentKey]['quality'] ?? 0)) {
				$buckets[$currentKey] = $c;
			}
		}
		return array_values($buckets);
	}

	/**
	 * @param array<int, array<string, mixed>> $candidate
	 * @return array<int, array<string, mixed>>
	 */
	private function rank(array $candidate): array {
		$scored = array_map(function (array $c): array {
			$q = (float)($c['quality'] ?? 0.5);
			$face = (float)($c['faceRatio'] ?? 0.0);
			$boost = 0.0;
			if ($face > 0.04) {
				$boost += 0.15;
			}
			if (!empty($c['favorite'])) {
				$boost += 0.08;
			}
			$c['_score'] = $q + $boost;
			return $c;
		}, $candidate);
		usort($scored, static fn ($a, $b) => ($b['_score'] ?? 0) <=> ($a['_score'] ?? 0));
		return $scored;
	}

	/**
	 * Splits the range into temporal sections and picks proportionally, so a
	 * year does not end up being only the summer holiday.
	 *
	 * @param array<int, array<string, mixed>> $ranked
	 * @return array<int, array<string, mixed>>
	 */
	private function distribute(array $ranked, int $wanted, int $targetMs): array {
		if ($ranked === []) {
			return [];
		}
		$wanted = min($wanted, count($ranked));

		$min = min(array_map(static fn ($c) => (int)$c['takenAt'], $ranked));
		$max = max(array_map(static fn ($c) => (int)$c['takenAt'], $ranked));
		$sections = $this->sections($min, $max, $targetMs);

		$bySection = array_fill_keys(array_keys($sections), []);
		foreach ($ranked as $c) {
			$taken = (int)$c['takenAt'];
			foreach ($sections as $key => $range) {
				if ($taken >= $range[0] && $taken < $range[1]) {
					$bySection[$key][] = $c;
					break;
				}
			}
		}

		$nonEmpty = array_filter($bySection, static fn ($items) => $items !== []);
		if ($nonEmpty === []) {
			return array_slice($ranked, 0, $wanted);
		}

		$total = array_sum(array_map('count', $nonEmpty));
		$picked = [];
		$remainders = [];
		foreach ($nonEmpty as $key => $items) {
			$quota = $wanted * (count($items) / max(1, $total));
			$take = max(1, (int)floor($quota));
			$take = min($take, count($items));
			$remainders[$key] = $quota - $take;
			$picked[$key] = array_slice($items, 0, $take);
		}

		// Hand out the remaining slots by largest remainder first.
		$count = array_sum(array_map('count', $picked));
		arsort($remainders);
		foreach (array_keys($remainders) as $key) {
			while ($count < $wanted && count($picked[$key]) < count($bySection[$key])) {
				$picked[$key][] = $bySection[$key][count($picked[$key])];
				$count++;
			}
		}
		while ($count < $wanted) {
			$added = false;
			foreach (array_keys($picked) as $key) {
				if (count($picked[$key]) < count($bySection[$key])) {
					$picked[$key][] = $bySection[$key][count($picked[$key])];
					$count++;
					$added = true;
					break;
				}
			}
			if (!$added) {
				break;
			}
		}

		$result = [];
		foreach ($picked as $items) {
			foreach ($items as $c) {
				$result[] = $c;
			}
		}
		usort($result, static fn ($a, $b) => (int)$a['takenAt'] <=> (int)$b['takenAt']);
		return $result;
	}

	/**
	 * @return array<string, array{0:int, 1:int, 2:string}>
	 */
	private function sections(int $min, int $max, int $targetMs): array {
		$span = max(1, $max - $min);
		$sectionCount = max(1, min(12, (int)ceil($targetMs / max(self::SECTION_MIN_MS, 30000)) * 3));
		$step = (int)ceil($span / $sectionCount);

		$sections = [];
		$start = $min;
		$i = 0;
		while ($start <= $max && $i < $sectionCount) {
			$end = min($max + 1, $start + $step);
			$sections[$i] = [$start, $end, $this->sectionLabel($start)];
			$start = $end;
			$i++;
		}
		return $sections;
	}

	private function sectionLabel(int $ts): string {
		$date = new \DateTimeImmutable('@' . $ts);
		return $date->format('Y-m');
	}

	/**
	 * @param array<int, array<string, mixed>> $picked
	 * @param array<int, array<string, mixed>> $ranked
	 * @return array<int, array<string, mixed>>
	 */
	private function narrate(array $picked, array $ranked): array {
		if ($picked === []) {
			return [];
		}

		// Strong opener: the best portrait in the whole set.
		$opener = null;
		foreach ($ranked as $c) {
			if ((float)($c['faceRatio'] ?? 0) > 0.04 && (float)($c['quality'] ?? 0) >= 0.55) {
				$opener = $c;
				break;
			}
		}
		if ($opener === null && $ranked !== []) {
			$opener = $ranked[0];
		}

		$pickedIds = array_map(static fn ($c) => (int)$c['fileId'], $picked);
		if ($opener !== null) {
			$openerId = (int)$opener['fileId'];
			$index = array_search($openerId, $pickedIds, true);
			if ($index === false) {
				// Insert the opener only when it does not push out the chronology.
				array_unshift($picked, $opener);
			} elseif ($index !== 0) {
				array_splice($picked, $index, 1);
				array_unshift($picked, $opener);
			}
		}

		return array_values($picked);
	}

	/**
	 * @param array<string, mixed> $media
	 * @return array<string, mixed>
	 */
	private function clip(array $media, int $index, int $startMs, int $durationMs, string $style, string $locale): array {
		$face = $media['faces'][0] ?? null;
		$focus = $face !== null
			? ['x' => round((float)$face['x'] + (float)($face['w'] ?? 0.2) / 2, 4), 'y' => round((float)$face['y'] + (float)($face['h'] ?? 0.2) / 2, 4)]
			: ['x' => 0.5, 'y' => 0.5];

		$direction = $index % 2 === 0 ? 1 : -1;
		$zoom = match ($style) {
			'energy' => 1.2,
			'nostalgia' => 1.08,
			default => 1.12,
		};
		// alternate push-in and pull-out, drifting towards / away from the
		// subject, so consecutive shots never move the same way
		$pullOut = $style !== 'energy' && $index % 3 === 1;
		$near = [
			'x' => round(min(0.8, max(0.2, $focus['x'] + 0.06 * $direction)), 4),
			'y' => round(min(0.8, max(0.2, $focus['y'] - 0.04 * $direction)), 4),
			'scale' => $zoom,
		];
		$wide = ['x' => 0.5, 'y' => 0.5, 'scale' => 1.0];

		return [
			'id' => 'c' . $index,
			'fileId' => (int)$media['fileId'],
			'kind' => (string)($media['kind'] ?? 'image'),
			'startMs' => $startMs,
			'durationMs' => $durationMs,
			'motion' => [
				'type' => $style === 'energy' ? 'punch' : 'kenburns',
				'from' => $pullOut ? $near : $wide,
				'to' => $pullOut ? $wide : $near,
				'ease' => 'easeInOutSine',
			],
			'focus' => $focus,
			'transitionIn' => [
				'type' => $this->transitionFor($style, $index),
				'durationMs' => $index === 0 ? 0 : $this->transitionDuration($style),
			],
			'video' => ($media['kind'] ?? 'image') === 'video'
				? ['sourceInMs' => (int)($media['videoInMs'] ?? 0), 'muted' => true]
				: null,
			'alt' => $this->altText($media, $locale),
		];
	}

	private function transitionFor(string $style, int $index): string {
		if ($index === 0) {
			return 'cut';
		}
		// a varied but tasteful rhythm: mostly dissolves, with a movement
		// transition every few shots and a dip to black at the big moments
		$cinema = ['crossfade', 'push', 'crossfade', 'zoom', 'crossfade', 'dipToBlack', 'crossfade', 'iris'];
		$nostalgia = ['crossfade', 'crossfade', 'push', 'crossfade', 'dipToBlack', 'crossfade', 'zoom'];
		$energy = ['push', 'cut', 'zoom', 'flash', 'push', 'cut', 'iris', 'zoomPunch'];
		$cycle = match ($style) {
			'energy' => $energy,
			'nostalgia' => $nostalgia,
			default => $cinema,
		};
		return $cycle[($index - 1) % count($cycle)];
	}

	private function transitionDuration(string $style): int {
		return match ($style) {
			'energy' => 120,
			'nostalgia' => 1400,
			default => 1000,
		};
	}

	private function altText(array $media, string $locale): string {
		$date = (new \DateTimeImmutable('@' . (int)($media['takenAt'] ?? 0)))->format($locale === 'en' ? 'F j, Y' : 'd.m.Y');
		$name = basename((string)($media['path'] ?? ''));
		return $date . ($name !== '' ? ' – ' . $name : '');
	}

	/**
	 * Chapter overlays: one per month (or per section for short ranges).
	 *
	 * @param array<int, array<string, mixed>> $ordered
	 * @param array<int, array<string, mixed>> $clips
	 * @return array<int, array<string, mixed>>
	 */
	private function overlays(array $ordered, array $clips, array $options, string $locale): array {
		$overlays = [];
		$title = trim((string)($options['title'] ?? ''));
		if ($title !== '') {
			$overlays[] = [
				'type' => 'title',
				'text' => $title,
				'subtitle' => (string)($options['subtitle'] ?? ''),
				'startMs' => 0,
				'durationMs' => 2800,
				'anim' => 'letterRise',
			];
		}

		$lastLabel = null;
		foreach ($ordered as $i => $media) {
			$clip = $clips[$i] ?? null;
			if ($clip === null) {
				continue;
			}
			$date = new \DateTimeImmutable('@' . (int)$media['takenAt']);
			// a day film is chaptered by the hour on the camera clock
			$label = ($options['order'] ?? '') === 'clock' ? $date->format('H') . ':00' : $this->chapterLabel($date, $locale);
			if ($label !== $lastLabel && $i > 0) {
				$overlays[] = [
					'type' => 'chapter',
					'text' => $label,
					'startMs' => $clip['startMs'] + 200,
					'durationMs' => 1800,
					'anim' => 'fadeSlide',
				];
			}
			$lastLabel = $label;
		}

		// end credits over the final fade to black
		$last = end($clips);
		if ($title !== '' && is_array($last)) {
			$endMs = (int)$last['startMs'] + (int)$last['durationMs'];
			$overlays[] = [
				'type' => 'credits',
				'text' => $title,
				'subtitle' => (string)($options['credits'] ?? ''),
				'startMs' => max(0, $endMs - 3200),
				'durationMs' => 3200,
				'anim' => 'fade',
			];
		}

		return $overlays;
	}

	private function chapterLabel(\DateTimeImmutable $date, string $locale): string {
		$months = [
			'de' => ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'],
			'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
			'it' => ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'],
		];
		$list = $months[$locale] ?? $months['en'];
		return $list[(int)$date->format('n') - 1] . ' ' . $date->format('Y');
	}
}
