<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\BackgroundJob\RenderJob;
use OCA\Chronos\Db\FilmLinkMapper;
use OCA\Chronos\Db\Project;
use OCA\Chronos\Db\ProjectMapper;
use OCA\Chronos\Music\MusicLibrary;
use OCA\Chronos\Music\UserMusic;
use OCA\Chronos\Service\StoryboardService;
use OCA\Chronos\Storyboard\StoryboardSanitizer;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Film and timelapse projects.
 *
 * Creating a project is a pure storyboard build: nothing is rendered, nothing
 * leaves the server, and the result is exactly what the browser preview plays.
 */
class ProjectController extends OCSController {
	private const MAX_STORYBOARD_BYTES = 524288;
	private const MAX_PARAMS_BYTES = 16384;

	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $userSession,
		private ProjectMapper $projects,
		private StoryboardService $storyboards,
		private IJobList $jobList,
		private ITimeFactory $time,
		private StoryboardSanitizer $sanitizer,
		private IRootFolder $rootFolder,
		private MusicLibrary $music,
		private UserMusic $userMusic,
		private FilmLinkMapper $filmLinks,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function index(?string $type = null): DataResponse {
		$items = $this->projects->findByUser($this->userId(), $type);
		return new DataResponse([
			'projects' => array_map(static fn (Project $p) => $p->toClientArray(), $items),
		]);
	}

	#[NoAdminRequired]
	public function create(
		string $type = 'film',
		string $template = 'year',
		string $title = '',
		string $format = 'mp4',
		?array $params = null,
		?array $storyboard = null,
	): DataResponse {
		$uid = $this->userId();
		$params = is_array($params) ? $params : [];
		$type = $type === 'timelapse' ? 'timelapse' : 'film';

		if (is_array($storyboard) && $storyboard !== []) {
			$built = ['storyboard' => $storyboard, 'title' => $title];
		} elseif ($type === 'timelapse') {
			$plan = $this->storyboards->buildTimelapse($uid, $params);
			$built = ['storyboard' => $plan, 'title' => $title !== '' ? $title : 'Zeitraffer'];
		} else {
			$film = $this->storyboards->buildFilm($uid, $params + ['template' => $template]);
			$built = ['storyboard' => $film['storyboard'], 'title' => $title !== '' ? $title : $film['title']];
		}

		$project = new Project();
		$project->setUserId($uid);
		$project->setType($type);
		$project->setTemplate($template);
		$project->setTitle((string)$built['title']);
		$project->setParams($params);
		$project->setStoryboard($built['storyboard']);
		$project->setStatus('draft');
		$project->setProgress(0);
		$project->setOutputFormat(in_array($format, ['mp4', 'webm', 'gif'], true) ? $format : 'mp4');
		$project->setCreatedAt($this->time->getTime());
		$project->setUpdatedAt($this->time->getTime());
		$project = $this->projects->insert($project);

		return new DataResponse($project->toClientArray(), 201);
	}

	#[NoAdminRequired]
	public function show(int $id): DataResponse {
		return new DataResponse($this->owned($id)->toClientArray());
	}

	/**
	 * Saves what the film editor changed (PUT, PATCH for older clients).
	 *
	 * A film storyboard is never stored as sent: it is rebuilt by the
	 * StoryboardSanitizer, which keeps canvas, style and grade from the stored
	 * project, checks that every file id belongs to a file the user can open and
	 * validates the result. Saving an edit puts a finished project back to
	 * "draft", the old render no longer matches.
	 */
	#[NoAdminRequired]
	public function update(
		int $id,
		?string $title = null,
		?array $params = null,
		?array $storyboard = null,
		?string $format = null,
	): DataResponse {
		$project = $this->owned($id);
		if (in_array($project->getStatus(), ['queued', 'rendering'], true)) {
			return new DataResponse(['error' => 'Project is rendering'], 409);
		}
		if ($title !== null) {
			$title = trim($title);
			if ($title === '' || mb_strlen($title) > 200) {
				return new DataResponse(['error' => 'The title must have 1 to 200 characters'], 400);
			}
		}
		if ($params !== null && strlen((string)json_encode($params)) > self::MAX_PARAMS_BYTES) {
			return new DataResponse(['error' => 'The settings are too large'], 413);
		}

		$edited = false;
		if ($storyboard !== null && $storyboard !== []) {
			if ($project->getType() !== 'film') {
				return new DataResponse(['error' => 'Only films can be edited'], 400);
			}
			if (strlen((string)json_encode($storyboard)) > self::MAX_STORYBOARD_BYTES) {
				return new DataResponse(['error' => 'The storyboard is too large'], 413);
			}
			$current = $project->getStoryboard() ?? [];
			$uid = $this->userId();
			$folder = $this->rootFolder->getUserFolder($uid);
			try {
				$clean = $this->sanitizer->sanitize(
					$storyboard,
					$current,
					static fn (int $fileId): bool => $folder->getFirstNodeById($fileId) instanceof File,
					fn (string $trackId): bool => UserMusic::isUserTrack($trackId)
						? $this->userMusic->find($uid, $trackId) !== null
						: $this->music->find($trackId) !== null,
				);
			} catch (\InvalidArgumentException $e) {
				return new DataResponse(['error' => $e->getMessage()], 400);
			}
			$project->setStoryboard($clean);
			$edited = true;
		}

		if ($title !== null) {
			$project->setTitle($title);
		}
		if ($params !== null) {
			$project->setParams($params);
		}
		if ($format !== null) {
			$project->setOutputFormat(in_array($format, ['mp4', 'webm', 'gif'], true) ? $format : 'mp4');
		}
		if ($edited && in_array($project->getStatus(), ['done', 'failed'], true)) {
			$project->setStatus('draft');
			$project->setProgress(0);
			$project->setError(null);
		}
		$project->setUpdatedAt($this->time->getTime());
		$project = $this->projects->update($project);
		return new DataResponse($project->toClientArray());
	}

	#[NoAdminRequired]
	public function destroy(int $id): DataResponse {
		$project = $this->owned($id);
		// the public links of a film go with it, before the film itself
		$this->filmLinks->deleteByProject((int)$project->getId());
		$this->projects->delete($project);
		return new DataResponse(['deleted' => true]);
	}

	#[NoAdminRequired]
	public function render(int $id): DataResponse {
		$project = $this->owned($id);
		if ($project->getStoryboard() === null) {
			return new DataResponse(['error' => 'Project has no storyboard'], 400);
		}
		if (in_array($project->getStatus(), ['queued', 'rendering'], true)) {
			return new DataResponse($project->toClientArray(), 202);
		}
		$project->setStatus('queued');
		$project->setProgress(0);
		$project->setError(null);
		$project->setUpdatedAt($this->time->getTime());
		$project = $this->projects->update($project);
		$this->jobList->add(RenderJob::class, ['projectId' => (int)$project->getId()]);
		return new DataResponse($project->toClientArray(), 202);
	}

	#[NoAdminRequired]
	public function progress(int $id): DataResponse {
		$project = $this->owned($id);
		return new DataResponse([
			'id' => (int)$project->getId(),
			'status' => $project->getStatus(),
			'progress' => (int)$project->getProgress(),
			'outputFileId' => $project->getOutputFileId() !== null ? (int)$project->getOutputFileId() : null,
			'error' => $project->getError(),
		]);
	}

	#[NoAdminRequired]
	public function cancel(int $id): DataResponse {
		$project = $this->owned($id);
		if (in_array($project->getStatus(), ['queued', 'rendering'], true)) {
			$project->setStatus('failed');
			$project->setError('Cancelled by the user');
			$project->setUpdatedAt($this->time->getTime());
			$project = $this->projects->update($project);
		}
		return new DataResponse($project->toClientArray());
	}

	#[NoAdminRequired]
	public function rescue(int $id): DataResponse {
		$project = $this->owned($id);
		if ($project->getStatus() === 'failed') {
			$project->setStatus('queued');
			$project->setProgress(0);
			$project->setError(null);
			$project->setUpdatedAt($this->time->getTime());
			$project = $this->projects->update($project);
			$this->jobList->add(RenderJob::class, ['projectId' => (int)$project->getId()]);
		}
		return new DataResponse($project->toClientArray());
	}

	private function owned(int $id): Project {
		$project = $this->projects->findByIdAndUser($id, $this->userId());
		if ($project === null) {
			throw new \OCP\AppFramework\OCS\OCSNotFoundException('Project not found');
		}
		return $project;
	}

	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \RuntimeException('No user session');
		}
		return $user->getUID();
	}
}
