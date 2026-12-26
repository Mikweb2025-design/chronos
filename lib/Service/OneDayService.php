<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Db\Project;
use OCA\Chronos\Db\ProjectMapper;
use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\OnThisDay\OnThisDayRules;
use OCA\Chronos\OneDay\OneDayRules;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IRootFolder;
use OCP\IDateTimeZone;

/**
 * "One day": the user's photos of all years on one 24 hour clock.
 *
 * Index only, limited to the chosen folders and outside the film folder.
 * Nothing is stored: the answer is computed when the page is opened. A client
 * never names files, so nothing outside the own index is read.
 */
class OneDayService {
	private const FILM_PHOTOS = 40;

	public function __construct(
		private MediaMapper $media,
		private SettingsService $settings,
		private StoryboardService $storyboards,
		private ProjectMapper $projects,
		private IRootFolder $rootFolder,
		private IDateTimeZone $dateTimeZone,
		private ITimeFactory $time,
	) {
	}

	/** @return array<string, mixed> */
	public function overview(string $userId, int $seed): array {
		$day = $this->day($userId, $seed);
		$photo = static fn (?array $p): ?array => $p === null ? null : [
			'fileId' => $p['id'],
			'date' => sprintf('%04d-%02d-%02d', intdiv($p['date'], 10000), intdiv($p['date'], 100) % 100, $p['date'] % 100),
			'minute' => $p['minute'],
		];
		$slots = [];
		foreach ($day['slots'] as $slot => $entry) {
			$slots[] = [
				'slot' => $slot,
				'count' => $entry['count'],
				'years' => $entry['years'],
				'photos' => array_map($photo, $entry['photos']),
			];
		}
		return [
			'slots' => $slots,
			'earliest' => $photo($day['earliest']),
			'latest' => $photo($day['latest']),
		] + $day;
	}

	/** @return array<string, mixed> a draft film that runs from morning to night */
	public function film(string $userId, int $seed, string $title, string $locale): array {
		$home = $this->rootFolder->getUserFolder($userId);
		$fileIds = [];
		foreach (OneDayRules::sequence($this->day($userId, $seed)['slots'], self::FILM_PHOTOS) as $id) {
			if ($home->getFirstNodeById($id) !== null) {
				$fileIds[] = $id;
			}
		}
		if ($fileIds === []) {
			throw new CapsuleNotFoundException('File not found');
		}
		$params = [
			'template' => 'otd',
			'fileIds' => $fileIds,
			'order' => 'clock',
			'title' => mb_substr(trim($title), 0, 80),
			'locale' => preg_match('/^[a-z]{2}/', $locale) === 1 ? substr($locale, 0, 2) : 'en',
			'durationSeconds' => max(15, min(100, (int)ceil(count($fileIds) * 2.4))),
		];
		$built = $this->storyboards->buildFilm($userId, $params);

		$project = new Project();
		$project->setUserId($userId);
		$project->setType('film');
		$project->setTemplate('otd');
		$project->setTitle($built['title']);
		$project->setParams($params);
		$project->setStoryboard($built['storyboard']);
		$project->setStatus('draft');
		$project->setProgress(0);
		$project->setOutputFormat('mp4');
		$project->setCreatedAt($this->time->getTime());
		$project->setUpdatedAt($this->time->getTime());
		return $this->projects->insert($project)->toClientArray();
	}

	/** @return array<string, mixed> */
	private function day(string $userId, int $seed): array {
		$now = $this->time->getTime();
		$tz = $this->dateTimeZone->getTimeZone($now, $userId);
		$today = (int)(new \DateTimeImmutable('@' . $now))->setTimezone($tz)->format('Ymd');
		$folders = $this->settings->getMediaFolders($userId);
		$filmFolder = $this->settings->getFilmFolder();
		$photos = $this->media->findDated(
			$userId,
			static fn (string $path): bool => OnThisDayRules::pathAllowed($path, $folders, $filmFolder),
		);
		return OneDayRules::collect($photos, $today, max(0, $seed));
	}
}
