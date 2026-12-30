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
use OCA\Chronos\Journeys\JourneyRules;
use OCA\Chronos\OnThisDay\OnThisDayRules;
use OCA\Chronos\ThenNow\ThenNowRules;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IRootFolder;
use OCP\IDateTimeZone;

/**
 * "Journeys": the user's trips away from home.
 *
 * Index only, limited to the chosen folders and outside the film folder.
 * Nothing is stored: the answer is computed when the page is opened, and it
 * carries no coordinates.
 */
class JourneyService {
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
	public function overview(string $userId): array {
		$result = $this->journeys($userId);
		foreach ($result['journeys'] as &$journey) {
			unset($journey['film']);
		}
		unset($journey);
		return $result;
	}

	/** @return array<string, mixed> a draft film of one journey */
	public function film(string $userId, int $id, string $title, string $locale): array {
		$journey = null;
		foreach ($this->journeys($userId)['journeys'] as $candidate) {
			if ($candidate['id'] === $id) {
				$journey = $candidate;
				break;
			}
		}
		if ($journey === null) {
			throw new CapsuleNotFoundException('Journey not found');
		}
		$home = $this->rootFolder->getUserFolder($userId);
		$fileIds = array_values(array_filter($journey['film'], static fn (int $fileId): bool => $home->getFirstNodeById($fileId) !== null));
		if ($fileIds === []) {
			throw new CapsuleNotFoundException('File not found');
		}
		$params = [
			'template' => 'otd',
			'fileIds' => $fileIds,
			'title' => mb_substr(trim($title), 0, 80),
			'locale' => preg_match('/^[a-z]{2}/', $locale) === 1 ? substr($locale, 0, 2) : 'en',
			'durationSeconds' => max(15, min(90, (int)ceil(count($fileIds) * 2.4))),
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
	private function journeys(string $userId): array {
		$tz = $this->dateTimeZone->getTimeZone($this->time->getTime(), $userId);
		$folders = $this->settings->getMediaFolders($userId);
		$filmFolder = $this->settings->getFilmFolder();
		$photos = $this->media->findDated(
			$userId,
			static fn (string $path): bool => OnThisDayRules::pathAllowed($path, $folders, $filmFolder),
		);
		foreach ($photos as &$photo) {
			$photo['date'] = ThenNowRules::dateOf($photo['takenAt'], $photo['mtime'], $tz);
		}
		unset($photo);
		return JourneyRules::find($photos) + ['photos' => count($photos)];
	}
}
