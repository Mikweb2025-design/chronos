<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Db\Project;
use OCA\Chronos\Db\ProjectMapper;
use OCA\Chronos\Music\MusicLibrary;
use OCA\Chronos\Music\UserMusic;
use OCA\Chronos\Render\ExAppRenderer;
use OCA\Chronos\Render\LocalFfmpegRenderer;
use OCA\Chronos\Render\RenderException;
use OCA\Chronos\Render\RenderProfile;
use OCA\Chronos\Render\RendererInterface;
use OCA\Chronos\Storyboard\StoryboardValidator;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Turns a queued project into a file in the user's own folder.
 *
 * Rendering is deliberately synchronous inside the job: one project at a time,
 * progress visible in the UI, output written to `/Chronos/Filme` (or the
 * configured folder) so the result is a normal Nextcloud file the user can
 * share, sync and back up.
 */
class RenderService {
	public function __construct(
		private ProjectMapper $projects,
		private StoryboardValidator $validator,
		private LocalFfmpegRenderer $localRenderer,
		private ExAppRenderer $exAppRenderer,
		private SettingsService $settings,
		private MusicLibrary $music,
		private UserMusic $userMusic,
		private IRootFolder $rootFolder,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
	) {
	}

	public function renderer(): RendererInterface {
		if ($this->exAppRenderer->isAvailable()) {
			return $this->exAppRenderer;
		}
		return $this->localRenderer;
	}

/**
	 * @param callable(int, string): void|null $progress
	 */
	public function renderProject(Project $project, ?callable $progress = null): Project {
		$project->setStatus('rendering');
		$project->setProgress(3);
		$project->setError(null);
		$project->setUpdatedAt(time());
		$project = $this->projects->update($project);
		$this->report($progress, 3, 'preparing');

		$workDir = $this->workDir($project);
		$outputPath = $workDir . '/output.' . $project->getOutputFormat();
		$resolver = $this->resolver($project->getUserId(), $workDir);
		$renderer = $this->renderer();

		try {
			if ($project->getType() === 'timelapse') {
				$plan = $project->getStoryboard();
				if ($plan === null) {
					throw new RuntimeException('Project has no timelapse plan');
				}
				$musicPath = $this->musicPath((string)($project->getParams()['trackId'] ?? ''), $project->getUserId(), $workDir);
				$renderer->renderTimelapse($plan, [
					'outW' => (int)($plan['canvas']['w'] ?? 1080),
					'outH' => (int)($plan['canvas']['h'] ?? 1350),
					'outputPath' => $outputPath,
					'workDir' => $workDir,
					'resolve' => $resolver,
					'musicPath' => $musicPath,
					'onProgress' => function (int $percent, string $stage) use ($project, $progress): void {
						$project->setProgress(min(95, $percent));
						$project->setUpdatedAt(time());
						$this->projects->update($project);
						$this->report($progress, $percent, $stage);
					},
				]);
			} else {
				$storyboard = $project->getStoryboard();
				if ($storyboard === null) {
					throw new RuntimeException('Project has no storyboard');
				}
				$this->validator->assertValid($storyboard);
				$trackId = (string)($storyboard['music']['trackId'] ?? '');
				// optional quality / aspect / fps / grain: unknown or missing = the classic 1080p film
				$renderOptions = RenderProfile::extractOptions($project->getParams(), $storyboard);
				$renderer->renderFilm($storyboard, $renderOptions + [
					'canvas' => $storyboard['canvas'] ?? null,
					'style' => $storyboard['style'] ?? 'cinema',
					'format' => $project->getOutputFormat(),
					'outputPath' => $outputPath,
					'workDir' => $workDir,
					'resolve' => $resolver,
					'musicPath' => $this->musicPath($trackId, $project->getUserId(), $workDir),
					'fontPath' => $this->fontPath(),
					'burnOverlays' => true,
					'onLog' => function (string $line) use ($project): void {
						$this->logger->info('Chronos: project ' . $project->getId() . ': ' . $line);
					},
					'onProgress' => function (int $percent, string $stage) use ($project, $progress): void {
						$project->setProgress(min(95, $percent));
						$project->setUpdatedAt(time());
						$this->projects->update($project);
						$this->report($progress, $percent, $stage);
					},
				]);
			}

			$outputFileId = $this->storeOutput($project, $outputPath);
			$project->setOutputFileId($outputFileId);
			$project->setStatus('done');
			$project->setProgress(100);
			$project->setUpdatedAt(time());
			$project->setError(null);
			$project = $this->projects->update($project);
			$this->report($progress, 100, 'done');

			return $project;
		} catch (\Throwable $e) {
			$project->setStatus('failed');
			$project->setProgress(0);
			$project->setError($this->shortError($e->getMessage()));
			$project->setUpdatedAt(time());
			$this->projects->update($project);
			// the raw ffmpeg output (it can name files of other users) goes to the server log only
			$detail = $e instanceof RenderException && $e->detail() !== '' ? ' | ' . $e->detail() : '';
			$this->logger->error('Chronos: Render of project ' . $project->getId() . ' failed: ' . $e->getMessage() . $detail);
			$this->report($progress, 0, 'failed');
			throw $e;
		} finally {
			$this->cleanup($workDir);
		}
	}

	/**
	 * @return callable(int): string
	 */
	private function resolver(string $userId, string $workDir): callable {
		$folder = $this->rootFolder->getUserFolder($userId);
		return function (int $fileId) use ($folder, $workDir): string {
			$node = $folder->getFirstNodeById($fileId);
			if (!$node instanceof File) {
				return '';
			}
			try {
				$storage = $node->getStorage();
				if ($storage->isLocal()) {
					$local = $storage->getLocalFile($node->getInternalPath());
					if (is_string($local) && is_file($local)) {
						return $local;
					}
				}
			} catch (\Throwable $e) {
				// fall through to a temp copy
			}

			$in = $node->fopen('r');
			if (!is_resource($in)) {
				return '';
			}
			$target = $workDir . '/src-' . $fileId . '-' . preg_replace('/[^A-Za-z0-9._-]/', '', $node->getName());
			$out = fopen($target, 'w+b');
			if (!is_resource($out)) {
				fclose($in);
				return '';
			}
			stream_copy_to_stream($in, $out);
			fclose($in);
			fclose($out);
			return $target;
		};
	}

	private function storeOutput(Project $project, string $outputPath): int {
		$folder = $this->rootFolder->getUserFolder($project->getUserId());
		$base = $this->settings->getFilmFolder();
		if (!$folder->nodeExists($base)) {
			$folder->newFolder($base);
		}
		/** @var Folder $target */
		$target = $folder->get($base);

		$name = $this->fileName($project, $project->getOutputFormat());
		if ($target->nodeExists($name)) {
			$name = $target->getNonExistingName($name);
		}
		clearstatcache(true, $outputPath);
		$size = is_file($outputPath) ? (int)filesize($outputPath) : 0;
		if ($size <= 0) {
			throw new RuntimeException('The renderer produced an empty file');
		}
		$in = fopen($outputPath, 'rb');
		if (!is_resource($in)) {
			throw new RuntimeException('Cannot read render output');
		}
		try {
			// newFile() with a stream lets the storage write and update the
			// file cache (size, mtime) in one step
			$file = $target->newFile($name, $in);
		} finally {
			if (is_resource($in)) {
				fclose($in);
			}
		}
		if ($file->getSize() <= 0) {
			$file->delete();
			throw new RuntimeException('Saving the film into Files failed');
		}
		return (int)$file->getId();
	}

	private function fileName(Project $project, string $extension): string {
		$title = trim($project->getTitle());
		$title = preg_replace('/[\/\\\\:*?"<>|]+/u', '-', $title) ?: 'Chronos';
		$title = mb_substr($title, 0, 80);
		return $title . ' – ' . $project->getId() . '.' . $extension;
	}

	private function musicPath(string $trackId, string $userId, string $workDir): string {
		if ($trackId === '') {
			return '';
		}
		if (UserMusic::isUserTrack($trackId)) {
			return $this->userMusic->localCopy($userId, $trackId, $workDir) ?? '';
		}
		return $this->music->pathOf($trackId) ?? '';
	}

	private function fontPath(): string {
		$candidates = [
			dirname(__DIR__, 2) . '/fonts/Fraunces-SemiBold.ttf',
			'/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
			'/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
		];
		foreach ($candidates as $candidate) {
			if (is_file($candidate)) {
				return $candidate;
			}
		}
		return '';
	}

	private function workDir(Project $project): string {
		$base = (string)($this->appConfig->getValueString(Application::APP_ID, 'render_work_dir', '') ?: '');
		if ($base === '') {
			$base = sys_get_temp_dir();
		}
		$dir = rtrim($base, '/') . '/chronos-render-' . $project->getId() . '-' . bin2hex(random_bytes(4));
		if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
			throw new RuntimeException('Cannot create render work directory');
		}
		return $dir;
	}

	private function cleanup(string $dir): void {
		if (!is_dir($dir)) {
			return;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($items as $item) {
			$item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
		}
		@rmdir($dir);
	}

	private function shortError(string $message): string {
		return mb_substr(RenderException::scrub($message), 0, 500);
	}

	/**
	 * @param callable(int, string): void|null $progress
	 */
	private function report(?callable $progress, int $percent, string $stage): void {
		if ($progress !== null) {
			$progress($percent, $stage);
		}
	}
}
