<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\Db\Face;
use OCA\Chronos\Db\FaceMapper;
use OCA\Chronos\Db\Media;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Integration\RecognizeFaceProvider;
use OCA\Chronos\Music\MusicLibrary;
use OCA\Chronos\Music\UserMusic;
use OCA\Chronos\Storyboard\BeatGrid;
use OCA\Chronos\Storyboard\FilmSelector;
use OCA\Chronos\Storyboard\StoryboardValidator;
use OCA\Chronos\Timelapse\Alignment;
use OCA\Chronos\Timelapse\TimelapsePlanner;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IL10N;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

/**
 * Builds the storyboard contract from the media index.
 *
 * Heavy per-photo analysis (sharpness previews) is limited to a spread subset
 * so a 2 000 photo year still produces a storyboard in a couple of seconds.
 * The refined values are cached in chronos_media.quality.
 */
class StoryboardService {
	private const MAX_CANDIDATES = 8000;
	private const MAX_SCORED = 240;

	public function __construct(
		private MediaMapper $mediaMapper,
		private FaceMapper $faceMapper,
		private RecognizeFaceProvider $recognize,
		private IRootFolder $rootFolder,
		private QualityScorer $qualityScorer,
		private FilmSelector $selector,
		private MusicLibrary $music,
		private UserMusic $userMusic,
		private StoryboardValidator $validator,
		private TimelapsePlanner $timelapsePlanner,
		private ITimeFactory $time,
		private IL10N $l10n,
		private SettingsService $settings,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array{storyboard: array<string, mixed>, title: string, stats: array<string, mixed>}
	 */
	public function buildFilm(string $userId, array $params): array {
		$template = (string)($params['template'] ?? 'year');
		$durationMs = (int)round(((float)($params['durationSeconds'] ?? 60)) * 1000);
		$durationMs = max(15000, min(180000, $durationMs));
		$style = (string)($params['style'] ?? 'cinema');
		$locale = (string)($params['locale'] ?? 'de');

		$range = $this->resolveRange($template, $params);

		$candidates = $this->loadCandidates($userId, $template, $params, $range);
		if ($candidates === []) {
			return [
				'storyboard' => [
					'version' => 1,
					'canvas' => ['w' => 1920, 'h' => 1080, 'fps' => 30],
					'style' => $style,
					'music' => null,
					'clips' => [],
					'overlays' => [],
					'grade' => $this->grade($style),
				],
				'title' => $this->title($template, $range, $params),
				'stats' => ['candidates' => 0, 'clips' => 0, 'durationMs' => $durationMs],
			];
		}

		$faces = $this->faceMap($userId, array_map(static fn (Media $m) => $m->getFileId(), $candidates));
		$prepared = $this->prepareCandidates($candidates, $faces);
		$prepared = $this->refineQuality($userId, $prepared);

		$track = $this->chooseTrack($userId, $params);
		$grid = $track !== null
			? new BeatGrid($track['beats'])
			: new BeatGrid(BeatGrid::synthetic($durationMs));

		$built = $this->selector->build($prepared, [
			'durationMs' => $durationMs,
			'style' => $style,
			'locale' => $locale,
			// every film opens with a title card: the user's title or the template's
			'title' => $this->title($template, $range, $params),
			'subtitle' => (string)($params['subtitle'] ?? ''),
			'credits' => $this->l10n->t('Made with Chronos'),
			'from' => $range['from'],
			'to' => $range['to'],
			'order' => (string)($params['order'] ?? ''),
			'fileIds' => ($params['order'] ?? '') === 'clock' ? (array)($params['fileIds'] ?? []) : [],
		], $grid);

		$storyboard = [
			'version' => 1,
			'canvas' => ['w' => 1920, 'h' => 1080, 'fps' => 30],
			'style' => $style,
			'music' => $track !== null ? ['trackId' => $track['id'], 'startMs' => (int)($params['musicStartMs'] ?? 0), 'gainDb' => -3] : null,
			'clips' => $built['clips'],
			'overlays' => $built['overlays'],
			'grade' => $this->grade($style),
			'meta' => [
				'template' => $template,
				'from' => $range['from'],
				'to' => $range['to'],
				'generatedAt' => $this->time->getTime(),
				'candidates' => $built['stats']['candidates'] ?? count($candidates),
				'afterDedupe' => $built['stats']['afterDedupe'] ?? 0,
			],
		];

		$this->validator->assertValid($storyboard);

		return [
			'storyboard' => $storyboard,
			'title' => $this->title($template, $range, $params),
			'stats' => $built['stats'],
		];
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 */
	public function buildTimelapse(string $userId, array $params): array {
		$clusterId = isset($params['clusterId']) ? (int)$params['clusterId'] : 0;
		$folder = (string)($params['folder'] ?? '');
		$interval = (string)($params['interval'] ?? 'month');
		$birthdayTs = isset($params['birthdayTs']) ? (int)$params['birthdayTs'] : 0;
		$locale = (string)($params['locale'] ?? 'de');

		if ($clusterId > 0) {
			$fileIds = $this->recognize->filesForCluster($userId, $clusterId);
			$media = $this->mediaMapper->findByFileIds($userId, $fileIds);
			$candidates = array_values($media);
		} else {
			$candidates = $this->mediaMapper->findCandidates($userId, [
				'folder' => $folder,
				'kinds' => ['image'],
				'limit' => 4000,
			]);
		}

		usort($candidates, static fn (Media $a, Media $b) => $a->getTakenAt() <=> $b->getTakenAt());

		$faces = $this->faceMap($userId, array_map(static fn (Media $m) => $m->getFileId(), $candidates));
		$frames = [];
		foreach ($candidates as $media) {
			$fileId = (int)$media->getFileId();
			$list = $faces[$fileId] ?? [];
			if ($list === [] && $clusterId > 0) {
				continue; // a person timelapse needs that person's face
			}
			if ($list === []) {
				// no face data (Recognize missing): frame the centre of the photo
				// at full height, so a folder still becomes a "photo per month" film
				$face = ['x' => 0.3, 'y' => 0.19, 'w' => 0.4, 'h' => 0.52];
			} else {
				usort($list, static fn ($a, $b) => ((float)$b['w'] * (float)$b['h']) <=> ((float)$a['w'] * (float)$a['h']));
				$face = $list[0];
			}
			$frames[] = [
				'fileId' => $fileId,
				'takenAt' => $media->getTakenAt(),
				'width' => max(1, $media->getWidth()),
				'height' => max(1, $media->getHeight()),
				'sharpness' => $media->getSharpness() ?? 0.5,
				'yaw' => null,
				'pitch' => null,
				'face' => ['x' => $face['x'], 'y' => $face['y'], 'w' => $face['w'], 'h' => $face['h']],
				'eyes' => $face['eyes'] ?? null,
			];
		}

		$plan = $this->timelapsePlanner->plan($frames, [
			'interval' => $interval,
			'maxFrames' => 240,
			'outW' => 1080,
			'outH' => 1350,
		]);

		$sizes = [];
		foreach ($frames as $input) {
			$sizes[(int)$input['fileId']] = [(int)$input['width'], (int)$input['height']];
		}
		$outFrames = [];
		foreach ($plan['frames'] as $frame) {
			$label = '';
			$age = '';
			if ($birthdayTs > 0) {
				$age = Alignment::age($birthdayTs, $frame['takenAt'], $locale);
			}
			$label = (new \DateTimeImmutable('@' . $frame['takenAt']))->format('Y-m-d');
			$source = $sizes[(int)$frame['fileId']] ?? null;
			$outFrames[] = $frame + [
				'age' => $age,
				'label' => $label,
				// original size: the browser preview scales the crop to its thumbnail
				'width' => $source[0] ?? 0,
				'height' => $source[1] ?? 0,
			];
		}

		return [
			'version' => 1,
			'type' => 'timelapse',
			'canvas' => ['w' => 1080, 'h' => 1350, 'fps' => 30],
			'frames' => $outFrames,
			'holdMs' => (int)($params['holdMs'] ?? 400),
			'interval' => $interval,
			'precise' => $plan['frames'] !== [] && ($plan['frames'][0]['precise'] ?? false),
			'skipped' => $plan['skipped'],
			'birthdayTs' => $birthdayTs > 0 ? $birthdayTs : null,
			'generatedAt' => $this->time->getTime(),
		];
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array{from: int, to: int}
	 */
	private function resolveRange(string $template, array $params): array {
		$now = $this->time->getDateTime();
		$year = (int)($params['year'] ?? $now->format('Y'));

		return match ($template) {
			'year' => [
				'from' => (new \DateTimeImmutable($year . '-01-01 00:00:00', new \DateTimeZone('UTC')))->getTimestamp(),
				'to' => (new \DateTimeImmutable($year . '-12-31 23:59:59', new \DateTimeZone('UTC')))->getTimestamp(),
			],
			'range' => [
				'from' => $this->parseDate($params['from'] ?? null, $year . '-01-01'),
				'to' => $this->parseDate($params['to'] ?? null, $year . '-12-31', true),
			],
			'album', 'folder', 'person', 'place', 'otd' => [
				'from' => isset($params['from']) ? $this->parseDate($params['from'], '1970-01-01') : 0,
				'to' => isset($params['to']) ? $this->parseDate($params['to'], '2100-01-01', true) : PHP_INT_MAX,
			],
			default => ['from' => 0, 'to' => PHP_INT_MAX],
		};
	}

	private function parseDate(mixed $value, string $fallback, bool $endOfDay = false): int {
		$value = is_string($value) && trim($value) !== '' ? trim($value) : $fallback;
		try {
			$date = new \DateTimeImmutable($value . (strlen($value) === 10 ? ($endOfDay ? ' 23:59:59' : ' 00:00:00') : ''), new \DateTimeZone('UTC'));
			return $date->getTimestamp();
		} catch (\Throwable $e) {
			return $endOfDay ? PHP_INT_MAX : 0;
		}
	}

	/**
	 * @param array{from: int, to: int} $range
	 * @param array<string, mixed> $params
	 * @return Media[]
	 */
	private function loadCandidates(string $userId, string $template, array $params, array $range): array {
		if ($template === 'person') {
			$clusterId = isset($params['clusterId']) ? (int)$params['clusterId'] : 0;
			if ($clusterId <= 0) {
				return [];
			}
			$fileIds = $this->recognize->filesForCluster($userId, $clusterId, self::MAX_CANDIDATES);
			$media = array_values($this->mediaMapper->findByFileIds($userId, $fileIds));
			return array_values(array_filter($media, static fn (Media $m) => $m->getTakenAt() >= $range['from'] && $m->getTakenAt() <= $range['to']));
		}

		if ($template === 'otd') {
			// "on this day": the memories were chosen by id (and checked for access) by OnThisDayService
			$ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array)($params['fileIds'] ?? [])), static fn (int $id): bool => $id > 0))), 0, 200);
			return array_values($this->mediaMapper->findByFileIds($userId, $ids));
		}

		if ($template === 'place') {
			$lat = isset($params['lat']) ? (float)$params['lat'] : null;
			$lon = isset($params['lon']) ? (float)$params['lon'] : null;
			if ($lat === null || $lon === null) {
				return [];
			}
			return $this->mediaMapper->findNear($userId, $lat, $lon, (float)($params['radiusKm'] ?? 25), self::MAX_CANDIDATES);
		}

		$found = $this->mediaMapper->findCandidates($userId, [
			'from' => $range['from'],
			'to' => $range['to'] === PHP_INT_MAX ? null : $range['to'],
			'folder' => $template === 'album' || $template === 'folder' ? (string)($params['folder'] ?? '') : null,
			'kinds' => ['image', 'video'],
			'limit' => self::MAX_CANDIDATES,
		]);
		if ($template !== 'year' && $template !== 'range') {
			return $found;
		}
		// a film of the year must not contain the films Chronos rendered earlier
		$films = '/' . trim($this->settings->getFilmFolder(), '/') . '/';
		return array_values(array_filter($found, static fn (Media $m): bool => !str_starts_with('/' . ltrim($m->getPath(), '/'), $films)));
	}

	/**
	 * @param int[] $fileIds
	 * @return array<int, array<int, array{x: float, y: float, w: float, h: float, eyes?: array|null}>>
	 */
	private function faceMap(string $userId, array $fileIds): array {
		$cached = $this->faceMapper->findByFileIds($userId, $fileIds);
		$out = [];
		foreach ($cached as $fileId => $faces) {
			$out[$fileId] = array_map(static fn (Face $face) => $face->toClientArray(), $faces);
		}

		$missing = array_values(array_diff($fileIds, array_keys($out)));
		if ($missing !== [] && $this->recognize->isAvailable()) {
			$live = $this->recognize->facesForFiles($userId, $missing);
			foreach ($live as $fileId => $faces) {
				$out[$fileId] = $faces;
			}
		}
		return $out;
	}

	/**
	 * @param Media[] $candidates
	 * @param array<int, array<int, array<string, mixed>>> $faces
	 * @return array<int, array<string, mixed>>
	 */
	private function prepareCandidates(array $candidates, array $faces): array {
		$out = [];
		foreach ($candidates as $media) {
			$fileId = (int)$media->getFileId();
			$list = $faces[$fileId] ?? [];
			$faceRatio = 0.0;
			foreach ($list as $face) {
				$faceRatio = max($faceRatio, (float)$face['w'] * (float)$face['h']);
			}
			$resolution = $media->getWidth() > 0 && $media->getHeight() > 0
				? min(1.0, ($media->getWidth() * $media->getHeight()) / 12_000_000)
				: 0.4;

			$out[] = [
				'fileId' => $fileId,
				'kind' => $media->getKind(),
				'takenAt' => (int)$media->getTakenAt(),
				'quality' => (float)$media->getQuality(),
				'dbQuality' => (float)$media->getQuality(),
				'sharpness' => $media->getSharpness(),
				'faceRatio' => $faceRatio,
				'faces' => $list,
				'width' => (int)$media->getWidth(),
				'height' => (int)$media->getHeight(),
				'favorite' => (bool)$media->getFavorite(),
				'path' => (string)$media->getPath(),
				'durationMs' => (int)$media->getDurationMs(),
				'_cheapScore' => 0.45 * $faceRatio * 4 + 0.2 * $resolution + ($media->getFavorite() ? 0.15 : 0) + 0.2 * (float)$media->getQuality(),
			];
		}
		return $out;
	}

	/**
	 * Refines quality for a spread subset with real preview analysis.
	 *
	 * @param array<int, array<string, mixed>> $candidates
	 * @return array<int, array<string, mixed>>
	 */
	private function refineQuality(string $userId, array $candidates): array {
		$toScore = $this->spreadSubset($candidates, self::MAX_SCORED);
		if ($toScore === []) {
			return $candidates;
		}

		$folder = $this->userFolder($userId);
		if ($folder === null) {
			return $candidates;
		}

		$scored = [];
		foreach ($toScore as $key) {
			$candidate = $candidates[$key];
			try {
				$node = $folder->getFirstNodeById($candidate['fileId']);
			} catch (NotFoundException $e) {
				continue;
			} catch (\Throwable $e) {
				continue;
			}
			if (!$node instanceof File) {
				continue;
			}
			$score = $this->qualityScorer->score($node, $candidate['faces'], $candidate['favorite']);
			$scored[$key] = $score['quality'];
			$candidates[$key]['quality'] = $score['quality'];
			$candidates[$key]['sharpness'] = $score['sharpness'];

			try {
				$media = $this->mediaMapper->findByUserAndFile($userId, (int)$candidate['fileId']);
				if ($media !== null) {
					$media->setQuality($score['quality']);
					$media->setSharpness($score['sharpness']);
					$this->mediaMapper->update($media);
				}
			} catch (\Throwable $e) {
				$this->logger->debug('Chronos: Could not cache quality: ' . $e->getMessage());
			}
		}

		return $candidates;
	}

	/**
	 * Picks indices spread over the months, so the quality analysis covers the
	 * whole range instead of only the biggest month.
	 *
	 * @param array<int, array<string, mixed>> $candidates
	 * @return int[]
	 */
	private function spreadSubset(array $candidates, int $limit): array {
		$buckets = [];
		foreach ($candidates as $index => $candidate) {
			$month = gmdate('Y-m', (int)$candidate['takenAt']);
			$buckets[$month][] = ['index' => $index, 'score' => (float)$candidate['_cheapScore']];
		}
		if ($buckets === []) {
			return [];
		}

		foreach ($buckets as &$bucket) {
			usort($bucket, static fn ($a, $b) => $b['score'] <=> $a['score']);
		}
		unset($bucket);

		$perBucket = max(4, (int)ceil($limit / count($buckets)));
		$picked = [];
		$rounds = 0;
		do {
			$added = false;
			foreach ($buckets as $bucket) {
				if (isset($bucket[$rounds])) {
					$picked[] = $bucket[$rounds]['index'];
					$added = true;
				}
				if (count($picked) >= $limit) {
					break 2;
				}
			}
			$rounds++;
		} while ($added && $rounds < $perBucket);

		return $picked;
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>|null
	 */
	private function chooseTrack(string $userId, array $params): ?array {
		$trackId = (string)($params['trackId'] ?? '');
		if (UserMusic::isUserTrack($trackId)) {
			$own = $this->userMusic->find($userId, $trackId);
			if ($own !== null) {
				return $own;
			}
		}
		if ($trackId !== '') {
			$track = $this->music->find($trackId);
			if ($track !== null) {
				return $track;
			}
		}
		$style = (string)($params['style'] ?? 'cinema');
		$defaults = ['cinema' => 'golden-hour', 'energy' => 'horizon', 'nostalgia' => 'quiet-morning'];
		$fallback = $defaults[$style] ?? 'golden-hour';
		$track = $this->music->find($fallback);
		if ($track !== null) {
			return $track;
		}
		$all = $this->music->tracks();
		return $all[0] ?? null;
	}

	/**
	 * @param array{from: int, to: int} $range
	 * @param array<string, mixed> $params
	 */
	private function title(string $template, array $range, array $params): string {
		if (!empty($params['title']) && is_string($params['title'])) {
			return $params['title'];
		}
		$from = (int)$range['from'];
		$to = (int)$range['to'] === PHP_INT_MAX ? $this->time->getTime() : (int)$range['to'];
		$fromYear = (int)gmdate('Y', $from);
		$toYear = (int)gmdate('Y', $to);

		return match ($template) {
			'year' => (string)$fromYear,
			'person' => $this->l10n->t('Portrait'),
			'place' => $this->l10n->t('Places'),
			default => $fromYear === $toYear ? (string)$fromYear : $fromYear . '–' . $toYear,
		};
	}

	/**
	 * @return array<string, mixed>
	 */
	private function grade(string $style): array {
		return match ($style) {
			'nostalgia' => ['lut' => null, 'grain' => 0.18, 'vignette' => 0.35, 'warmth' => 0.18],
			'energy' => ['lut' => null, 'grain' => 0.02, 'vignette' => 0.08, 'warmth' => 0.0],
			default => ['lut' => null, 'grain' => 0.04, 'vignette' => 0.15, 'warmth' => 0.06],
		};
	}

	private function userFolder(string $userId): ?Folder {
		try {
			return $this->rootFolder->getUserFolder($userId);
		} catch (\Throwable $e) {
			return null;
		}
	}
}
