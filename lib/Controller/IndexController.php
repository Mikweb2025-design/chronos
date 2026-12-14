<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\BackgroundJob\IndexJob;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Integration\ContactsBirthdayProvider;
use OCA\Chronos\Integration\MemoriesMetadataProvider;
use OCA\Chronos\Integration\RecognizeFaceProvider;
use OCA\Chronos\Music\MusicLibrary;
use OCA\Chronos\Music\UserMusic;
use OCA\Chronos\Service\CapabilityService;
use OCA\Chronos\Service\MediaIndexService;
use OCA\Chronos\Service\SettingsService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\BackgroundJob\IJobList;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Index status and the pickers the studio needs: years, people, folders,
 * favourite music, contact birthdays.
 */
class IndexController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private MediaIndexService $indexer,
		private MediaMapper $media,
		private RecognizeFaceProvider $recognize,
		private ContactsBirthdayProvider $contacts,
		private MemoriesMetadataProvider $memories,
		private MusicLibrary $music,
		private CapabilityService $capabilities,
		private IJobList $jobList,
		private SettingsService $settings,
		private UserMusic $userMusic,
	) {
		parent::__construct($appName, $request);
	}

	/** Seconds the rebuild request indexes itself before the rest goes to cron. */
	private const INLINE_BUDGET = 15;

	#[NoAdminRequired]
	public function status(): DataResponse {
		$uid = $this->userId();
		$this->ensureQueued($uid);
		$state = $this->indexer->getState($uid);
		return new DataResponse($state + [
			'state' => $state,
			'queued' => $this->jobList->has(IndexJob::class, ['userId' => $uid]),
		]);
	}

	#[NoAdminRequired]
	public function rebuild(): DataResponse {
		// incremental: unchanged files are skipped, vanished ones removed at the end
		return new DataResponse($this->runInline($this->userId()));
	}

	#[NoAdminRequired]
	public function folders(): DataResponse {
		return new DataResponse(['folders' => $this->settings->getMediaFolders($this->userId())]);
	}

	/**
	 * Save the folders to index (empty = whole home) and index them again.
	 *
	 * @param list<string> $folders
	 */
	#[NoAdminRequired]
	public function saveFolders(array $folders = []): DataResponse {
		$uid = $this->userId();
		$saved = $this->settings->setMediaFolders($uid, $folders);
		$this->indexer->reset($uid);
		return new DataResponse(['folders' => $saved] + $this->runInline($uid));
	}

	/**
	 * Index for a few seconds inside this request so the user sees photos at
	 * once, then leave the rest to the background job.
	 *
	 * @return array<string, mixed>
	 */
	private function runInline(string $uid): array {
		$state = $this->indexer->indexUser($uid, self::INLINE_BUDGET);
		$queued = false;
		if (($state['phase'] ?? '') === 'partial' || ($state['lock'] ?? 0) > 0) {
			$this->jobList->add(IndexJob::class, ['userId' => $uid]);
			$queued = true;
		}
		return ['queued' => $queued, 'state' => $state];
	}

	/**
	 * A user who opens Chronos for the first time, or whose last run stopped
	 * half-way without a follow-up job, gets a job queued automatically.
	 */
	private function ensureQueued(string $uid): void {
		$state = $this->indexer->getState($uid);
		$neverRan = ($state['startedAt'] ?? null) === null && (int)($state['media'] ?? 0) === 0;
		$stalled = ($state['phase'] ?? '') === 'partial' && empty($state['running']);
		if (($neverRan || $stalled) && !$this->jobList->has(IndexJob::class, ['userId' => $uid])) {
			$this->jobList->add(IndexJob::class, ['userId' => $uid]);
		}
	}

	#[NoAdminRequired]
	public function people(): DataResponse {
		return new DataResponse([
			'available' => $this->capabilities->detectRecognize(),
			'people' => $this->recognize->clusters($this->userId()),
		]);
	}

	#[NoAdminRequired]
	public function albums(): DataResponse {
		$uid = $this->userId();
		$stats = $this->media->stats($uid);
		$years = [];
		foreach ($this->media->yearHistogram($uid) as $year => $count) {
			$years[] = ['year' => (int)$year, 'count' => (int)$count];
		}
		$folders = [];
		foreach ($this->media->findCandidates($uid, ['limit' => 4000]) as $item) {
			$path = dirname((string)$item->getPath());
			if ($path === '.' || $path === '/') {
				continue;
			}
			$folders[$path] = ($folders[$path] ?? 0) + 1;
		}
		arsort($folders);
		$folderList = [];
		foreach (array_slice($folders, 0, 50, true) as $path => $count) {
			$folderList[] = ['path' => $path, 'count' => $count];
		}

		return new DataResponse([
			'stats' => $stats,
			'years' => $years,
			'folders' => $folderList,
			'favorites' => $this->favoriteCount($uid),
			'memories' => $this->memories->isAvailable(),
			'recognize' => $this->capabilities->detectRecognize(),
		]);
	}

	#[NoAdminRequired]
	public function tracks(): DataResponse {
		// the user's own songs first, then the bundled beds
		return new DataResponse(['tracks' => array_merge($this->userMusic->listForUser($this->userId()), $this->music->listForClient())]);
	}

	#[NoAdminRequired]
	public function contacts(): DataResponse {
		return new DataResponse([
			'available' => $this->contacts->isAvailable(),
			'birthdays' => $this->contacts->birthdays(),
		]);
	}

	private function favoriteCount(string $uid): int {
		$count = 0;
		foreach ($this->media->findCandidates($uid, ['favorite' => true, 'limit' => 5000]) as $_) {
			$count++;
		}
		return $count;
	}

	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \RuntimeException('No user session');
		}
		return $user->getUID();
	}
}
