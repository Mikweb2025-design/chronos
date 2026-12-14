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
use OCA\Chronos\Service\CapabilityService;
use OCA\Chronos\Service\MediaIndexService;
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
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function status(): DataResponse {
		$uid = $this->userId();
		return new DataResponse($this->indexer->getState($uid) + [
			'state' => $this->indexer->getState($uid),
		]);
	}

	#[NoAdminRequired]
	public function rebuild(): DataResponse {
		$uid = $this->userId();
		$this->indexer->reset($uid);
		$this->jobList->add(IndexJob::class, ['userId' => $uid]);
		return new DataResponse(['queued' => true, 'state' => $this->indexer->getState($uid)]);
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
		return new DataResponse(['tracks' => $this->music->listForClient()]);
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
