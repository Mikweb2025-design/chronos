<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\BackgroundJob\RenderJob;
use OCA\Chronos\Controller\ProjectController;
use OCA\Chronos\Db\Project;
use OCA\Chronos\Db\ProjectMapper;
use OCA\Chronos\Music\MusicLibrary;
use OCA\Chronos\Music\UserMusic;
use OCA\Chronos\Service\StoryboardService;
use OCA\Chronos\Storyboard\StoryboardSanitizer;
use OCA\Chronos\Storyboard\StoryboardValidator;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ProjectControllerUpdateTest extends TestCase {
	private ProjectMapper&MockObject $mapper;
	private Folder&MockObject $folder;
	private MusicLibrary&MockObject $music;
	private ProjectController $controller;

	protected function setUp(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('tester');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$this->mapper = $this->createMock(ProjectMapper::class);
		$this->mapper->method('update')->willReturnArgument(0);
		$this->folder = $this->createMock(Folder::class);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($this->folder);
		$this->music = $this->createMock(MusicLibrary::class);
		$this->music->method('find')->willReturnCallback(static fn (string $id) => $id === 'horizon' ? ['id' => 'horizon'] : null);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1700000000);

		$this->controller = new ProjectController(
			'chronos',
			$this->createMock(IRequest::class),
			$session,
			$this->mapper,
			$this->createMock(StoryboardService::class),
			$this->createMock(IJobList::class),
			$time,
			new StoryboardSanitizer(new StoryboardValidator()),
			$root,
			$this->music,
			$this->createMock(UserMusic::class),
			$this->createMock(\OCA\Chronos\Db\FilmLinkMapper::class),
		);
	}

	private function clip(string $id, int $fileId, int $start): array {
		return [
			'id' => $id, 'fileId' => $fileId, 'kind' => 'image', 'startMs' => $start, 'durationMs' => 3000,
			'motion' => ['type' => 'kenburns', 'from' => ['x' => 0.5, 'y' => 0.5, 'scale' => 1.0], 'to' => ['x' => 0.5, 'y' => 0.5, 'scale' => 1.1], 'ease' => 'easeInOutSine'],
			'focus' => ['x' => 0.5, 'y' => 0.5],
			'transitionIn' => ['type' => 'crossfade', 'durationMs' => 600], 'video' => null, 'alt' => '',
		];
	}

	private function storyboard(): array {
		return [
			'version' => 1, 'canvas' => ['w' => 1920, 'h' => 1080, 'fps' => 30], 'style' => 'cinema',
			'music' => null, 'clips' => [$this->clip('c0', 1, 0), $this->clip('c1', 2, 3000)],
			'overlays' => [], 'grade' => ['lut' => null, 'grain' => 0.0, 'vignette' => 0.1, 'warmth' => 0.0],
		];
	}

	private function project(string $status = 'done', string $type = 'film'): Project {
		$p = new Project();
		$p->setId(5);
		$p->setUserId('tester');
		$p->setType($type);
		$p->setTitle('Old');
		$p->setStatus($status);
		$p->setStoryboard($this->storyboard());
		return $p;
	}

	private function allowFiles(int ...$ids): void {
		$this->folder->method('getFirstNodeById')->willReturnCallback(
			fn (int $id) => in_array($id, $ids, true) ? $this->createMock(File::class) : null
		);
	}

	public function testSavesReorderedStoryboardAndResetsFinishedProject(): void {
		$this->mapper->method('findByIdAndUser')->willReturn($this->project('done'));
		$this->allowFiles(1, 2);
		$sb = $this->storyboard();
		$sb['clips'] = [$sb['clips'][1], $sb['clips'][0]];
		$sb['music'] = ['trackId' => 'horizon', 'startMs' => 0, 'gainDb' => -3];
		$response = $this->controller->update(5, 'New title', null, $sb);
		self::assertSame(200, $response->getStatus());
		$data = $response->getData();
		self::assertSame('draft', $data['status']);
		self::assertSame('New title', $data['title']);
		self::assertSame([2, 1], array_column($data['storyboard']['clips'], 'fileId'));
		self::assertSame('horizon', $data['storyboard']['music']['trackId']);
	}

	public function testRejectsFilesTheUserCannotOpen(): void {
		$this->mapper->method('findByIdAndUser')->willReturn($this->project('draft'));
		$this->allowFiles(1);
		$response = $this->controller->update(5, null, null, $this->storyboard());
		self::assertSame(400, $response->getStatus());
		self::assertSame('Unknown file in the film', $response->getData()['error']);
	}

	public function testOtherUsersProjectIsNotFound(): void {
		$this->mapper->method('findByIdAndUser')->willReturn(null);
		$this->expectException(\OCP\AppFramework\OCS\OCSNotFoundException::class);
		$this->controller->update(5, 'x');
	}

	public function testRenderingProjectCannotBeEdited(): void {
		$this->mapper->method('findByIdAndUser')->willReturn($this->project('rendering'));
		self::assertSame(409, $this->controller->update(5, 'x')->getStatus());
	}

	public function testOversizedStoryboardIsRejected(): void {
		$this->mapper->method('findByIdAndUser')->willReturn($this->project('draft'));
		$sb = $this->storyboard();
		$sb['clips'][0]['alt'] = str_repeat('a', 600000);
		self::assertSame(413, $this->controller->update(5, null, null, $sb)->getStatus());
	}

	public function testTimelapseStoryboardCannotBeOverwritten(): void {
		$this->mapper->method('findByIdAndUser')->willReturn($this->project('draft', 'timelapse'));
		self::assertSame(400, $this->controller->update(5, null, null, $this->storyboard())->getStatus());
	}

	public function testEmptyTitleIsRejected(): void {
		$this->mapper->method('findByIdAndUser')->willReturn($this->project('draft'));
		self::assertSame(400, $this->controller->update(5, '   ')->getStatus());
	}
}
