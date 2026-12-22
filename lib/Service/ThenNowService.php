<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\BackgroundJob\ThenNowJob;
use OCA\Chronos\Db\MediaMapper;
use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\Integration\RecognizeFaceProvider;
use OCA\Chronos\OnThisDay\OnThisDayRules;
use OCA\Chronos\ThenNow\FrameSignature;
use OCA\Chronos\ThenNow\ThenNowRules;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\Config\IUserConfig;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IDateTimeZone;
use OCP\IPreview;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use Psr\Log\LoggerInterface;

/**
 * "Then & now": photos of the same place, years apart, laid over each other.
 *
 * What it promises
 *  - Places come from the positions the media index already holds (Memories or
 *    EXIF). They group photos on the server and never leave it: no payload of
 *    this service contains a coordinate or a distance, and no map is asked.
 *  - Only photos inside the folders the user chose, never the film folder, and
 *    every file is checked to still be readable by the user on each request.
 *  - Framing is judged from small previews, a bounded number per call. The
 *    result is kept in app data, so opening the page costs one count query as
 *    long as the library did not change.
 *  - Dismissed pairs, own pairs and alignments are per user preferences.
 */
class ThenNowService {
	private const K_STATE = 'then_now';
	private const CACHE_FOLDER = 'thennow';
	private const CACHE_VERSION = 1;
	private const MAX_DISMISSED = 500;
	private const MAX_HIDDEN = 300;
	private const MAX_ALIGNED = 300;
	public const MAX_OWN = 40;
	private const PREVIEW_SIZE = 256;
	/** JPEG of a comparison: far above what the page produces. */
	private const MAX_IMAGE_BYTES = 20 * 1024 * 1024;
	private const MAX_IMAGE_SIDE = 8000;

	public function __construct(
		private MediaMapper $media,
		private SettingsService $settings,
		private RecognizeFaceProvider $faces,
		private IUserConfig $userConfig,
		private IUserManager $userManager,
		private IAppDataFactory $appDataFactory,
		private IRootFolder $rootFolder,
		private IPreview $preview,
		private IDateTimeZone $dateTimeZone,
		private ITimeFactory $time,
		private IJobList $jobList,
		private IFactory $l10nFactory,
		private LoggerInterface $logger,
	) {
	}

	// ----- the page ------------------------------------------------------

	/**
	 * @return array<string, mixed>
	 */
	public function overview(string $userId): array {
		$state = $this->state($userId);
		[$plan, $looks] = $this->plan($userId, $state);
		$home = $this->rootFolder->getUserFolder($userId);

		$items = [];
		foreach ($state['own'] as [$a, $b]) {
			$own = $this->ownPair($userId, $home, $a, $b);
			if ($own !== null) {
				$items[] = $own;
			}
		}
		$readable = [];
		foreach ($plan['items'] as $item) {
			$item['stops'] = array_values(array_filter($item['stops'], function (array $stop) use ($home, &$readable): bool {
				return $readable[$stop['fileId']] ??= $this->imageFile($home, $stop['fileId']) !== null;
			}));
			$left = array_column($item['stops'], 'fileId');
			if (in_array($item['then'], $left, true) && in_array($item['now'], $left, true)) {
				$items[] = $item;
			}
		}

		return [
			'items' => $items,
			'align' => (object)$state['align'],
			'photos' => $plan['photos'],
			'located' => $plan['located'],
			'places' => $plan['places'],
			'people' => $plan['people'],
			'pending' => count($this->wanted($plan, $looks)),
			'dismissed' => count($state['no']) + count($state['hide']),
		];
	}

	/**
	 * Looks at the framing of photos that were not looked at yet, for at most
	 * $budgetSeconds. What is left continues in the background.
	 *
	 * @return array{looked: int, pending: int}
	 */
	public function look(string $userId, float $budgetSeconds): array {
		$start = microtime(true);
		[$plan, $looks] = $this->plan($userId, $this->state($userId));
		$wanted = $this->wanted($plan, $looks);
		if ($wanted === []) {
			return ['looked' => 0, 'pending' => 0];
		}
		$home = $this->rootFolder->getUserFolder($userId);
		$looked = 0;
		foreach ($wanted as [$fileId, $etag]) {
			$looks[$fileId] = $this->lookAt($home, $fileId, $etag);
			$looked++;
			if (microtime(true) - $start >= $budgetSeconds) {
				break;
			}
		}
		// photos no place asks for any more
		$looks = array_intersect_key($looks, array_flip(array_column($plan['want'], 0)));
		$this->writeCache($userId, ['key' => '', 'plan' => null, 'looks' => $looks]);

		$pending = count($wanted) - $looked;
		if ($pending > 0 && !$this->jobList->has(ThenNowJob::class, ['userId' => $userId])) {
			$this->jobList->add(ThenNowJob::class, ['userId' => $userId]);
		}
		return ['looked' => $looked, 'pending' => $pending];
	}

	/**
	 * @param array<string, mixed> $plan
	 * @param array<int, array{0: string, 1: float, 2: string}> $looks
	 * @return list<array{0: int, 1: string}>
	 */
	private function wanted(array $plan, array $looks): array {
		return array_values(array_filter(
			$plan['want'],
			static fn (array $want): bool => ($looks[$want[0]][0] ?? null) !== $want[1],
		));
	}

	/**
	 * A photo without a usable preview is remembered as such (aspect 0), so
	 * it is not tried again until the file changes.
	 *
	 * @return array{0: string, 1: float, 2: string} etag, aspect, encoded lines
	 */
	private function lookAt(Folder $home, int $fileId, string $etag): array {
		try {
			$file = $this->imageFile($home, $fileId);
			if ($file !== null && $this->preview->isAvailable($file)) {
				$content = $this->preview->getPreview($file, self::PREVIEW_SIZE, self::PREVIEW_SIZE, false)->getContent();
				$look = FrameSignature::fromImage($content);
				if ($look !== null) {
					return [$etag, $look['aspect'], FrameSignature::encode($look['shape'])];
				}
			}
		} catch (\Throwable $e) {
			$this->logger->debug('Chronos: No preview to compare file ' . $fileId . ': ' . $e->getMessage());
		}
		return [$etag, 0.0, ''];
	}

	// ----- the plan ------------------------------------------------------

	/**
	 * The stored plan while nothing it depends on changed, otherwise a new one.
	 *
	 * @param array{own: list<array{0: int, 1: int}>, no: list<string>, hide: list<string>, align: array<string, mixed>} $state
	 * @return array{0: array<string, mixed>, 1: array<int, array{0: string, 1: float, 2: string}>}
	 */
	private function plan(string $userId, array $state): array {
		$cache = $this->readCache($userId);
		$print = $this->media->photoFingerprint($userId);
		$folders = $this->settings->getMediaFolders($userId);
		$filmFolder = $this->settings->getFilmFolder();
		$tz = $this->dateTimeZone->getTimeZone($this->time->getTime(), $userId);
		// the day is part of the key: Recognize can sort people anew without a sign
		$key = md5((string)json_encode([
			$print, $folders, $filmFolder, $tz->getName(), $state['no'], $state['hide'],
			gmdate('Y-m-d', $this->time->getTime()),
		]));
		if ($cache['plan'] !== null && $cache['key'] === $key) {
			return [$cache['plan'], $cache['looks']];
		}

		$allowed = static fn (string $path): bool => OnThisDayRules::pathAllowed($path, $folders, $filmFolder);
		$photos = [];
		foreach ($print['located'] > 0 ? $this->media->findLocated($userId, $allowed) : [] as $row) {
			if (ThenNowRules::validPosition($row['lat'], $row['lon'])) {
				$row['date'] = ThenNowRules::dateOf($row['takenAt'], $row['mtime'], $tz);
				$photos[] = $row;
			}
		}

		$looks = [];
		foreach ($cache['looks'] as $fileId => [, $aspect, $shape]) {
			$looks[$fileId] = ['aspect' => $aspect, 'shape' => FrameSignature::decode($shape)];
		}
		$dismissed = array_fill_keys($state['no'], true);
		$hidden = [];
		foreach ($state['hide'] as $anchor) {
			if ($anchor[0] === 'f') {
				$hidden[(int)substr($anchor, 1)] = true;
			}
		}
		$planned = ThenNowRules::plan($photos, $looks, $dismissed, $hidden);
		$people = $this->people($userId, $tz, $allowed, $dismissed, $state['hide']);

		$plan = [
			'items' => array_map($this->itemPayload(...), array_merge($planned['items'], $people)),
			'want' => $planned['want'],
			'photos' => $print['photos'],
			'located' => count($photos),
			'places' => $planned['places'],
			'people' => count($people),
		];
		$this->writeCache($userId, ['key' => $key, 'plan' => $plan, 'looks' => $cache['looks']]);
		return [$plan, $cache['looks']];
	}

	/**
	 * @param callable(string): bool $allowed
	 * @param array<string, true> $dismissed
	 * @param list<string> $hidden
	 * @return list<array<string, mixed>>
	 */
	private function people(string $userId, \DateTimeZone $tz, callable $allowed, array $dismissed, array $hidden): array {
		$items = [];
		foreach ($this->faces->peopleWithFaces($userId, ThenNowRules::MAX_PEOPLE) as $person) {
			if (in_array('p' . $person['id'], $hidden, true)) {
				continue;
			}
			$photos = [];
			foreach ($this->media->findByFileIds($userId, array_keys($person['faces'])) as $fileId => $media) {
				if ($media->getKind() !== 'image' || !$allowed($media->getPath())) {
					continue;
				}
				$photos[] = [
					'id' => $fileId,
					'takenAt' => $media->getTakenAt(),
					'mtime' => $media->getMtime(),
					'date' => ThenNowRules::dateOf($media->getTakenAt(), $media->getMtime(), $tz),
					'width' => $media->getWidth(),
					'height' => $media->getHeight(),
					'face' => $person['faces'][$fileId],
				];
			}
			$pair = ThenNowRules::personPair($photos, $dismissed);
			if ($pair !== null) {
				$items[] = ['kind' => 'person', 'person' => ['id' => $person['id'], 'name' => $person['title']]] + $pair;
			}
		}
		return $items;
	}

	/**
	 * What the browser gets to know about an item. An allow-list on purpose:
	 * positions are in the photos handed in and must not slip through.
	 *
	 * @param array<string, mixed> $item
	 * @return array<string, mixed>
	 */
	private function itemPayload(array $item): array {
		return [
			'kind' => $item['kind'],
			'person' => $item['person'] ?? null,
			'then' => $item['then'],
			'now' => $item['now'],
			'view' => $item['view'],
			'season' => $item['season'],
			'stops' => array_map(static fn (array $photo): array => [
				'fileId' => $photo['id'],
				'date' => ThenNowRules::iso($photo['date']),
				'fileDated' => $photo['takenAt'] === $photo['mtime'],
				'face' => $photo['face'] ?? null,
			], $item['stops']),
		];
	}

	// ----- the user's own pairs ------------------------------------------

	/**
	 * Remembers two photos the user picked by hand.
	 *
	 * @return array<string, mixed> the item
	 */
	public function addOwn(string $userId, int $a, int $b): array {
		if ($a === $b) {
			throw new \InvalidArgumentException('Please choose two different photos.');
		}
		$item = $this->ownPair($userId, $this->rootFolder->getUserFolder($userId), $a, $b);
		if ($item === null) {
			throw new CapsuleNotFoundException('File not found');
		}
		$state = $this->state($userId);
		$pair = [$item['then'], $item['now']];
		$state['own'] = array_values(array_filter($state['own'], static fn (array $known): bool => $known !== $pair));
		array_unshift($state['own'], $pair);
		$this->saveState($userId, $state);
		return $item;
	}

	/** @return array<string, mixed>|null */
	private function ownPair(string $userId, Folder $home, int $a, int $b): ?array {
		$rows = $this->media->findByFileIds($userId, [$a, $b]);
		$tz = $this->dateTimeZone->getTimeZone($this->time->getTime(), $userId);
		$photos = [];
		foreach ([$a, $b] as $fileId) {
			$file = $this->imageFile($home, $fileId);
			if ($file === null) {
				return null;
			}
			$mtime = isset($rows[$fileId]) ? $rows[$fileId]->getMtime() : $file->getMTime();
			$takenAt = isset($rows[$fileId]) ? $rows[$fileId]->getTakenAt() : $mtime;
			$photos[] = ['id' => $fileId, 'takenAt' => $takenAt, 'mtime' => $mtime, 'date' => ThenNowRules::dateOf($takenAt, $mtime, $tz)];
		}
		usort($photos, static fn (array $x, array $y): int => [$x['takenAt'], $x['id']] <=> [$y['takenAt'], $y['id']]);
		return $this->itemPayload([
			'kind' => 'own',
			'then' => $photos[0]['id'],
			'now' => $photos[1]['id'],
			'view' => '',
			'season' => '',
			'stops' => $photos,
		]);
	}

	// ----- decisions -----------------------------------------------------

	/**
	 * @param string $scope 'pair' (only these two), 'place', 'person' or 'own'
	 */
	public function dismiss(string $userId, string $scope, int $a, int $b, int $person = 0): void {
		$this->saveState($userId, $this->without($this->state($userId), $scope, $a, $b, $person, true));
	}

	public function undoDismiss(string $userId, string $scope, int $a, int $b, int $person = 0): void {
		if ($scope === 'own') {
			$this->addOwn($userId, $a, $b);
			return;
		}
		$this->saveState($userId, $this->without($this->state($userId), $scope, $a, $b, $person, false));
	}

	/** Every dismissed suggestion comes back. */
	public function restoreAll(string $userId): void {
		$state = $this->state($userId);
		$state['no'] = [];
		$state['hide'] = [];
		$this->saveState($userId, $state);
	}

	/**
	 * @param array{own: list<array{0: int, 1: int}>, no: list<string>, hide: list<string>, align: array<string, mixed>} $state
	 * @return array{own: list<array{0: int, 1: int}>, no: list<string>, hide: list<string>, align: array<string, mixed>}
	 */
	private function without(array $state, string $scope, int $a, int $b, int $person, bool $add): array {
		if ($a < 1 || $b < 1) {
			throw new \InvalidArgumentException('Unknown pair');
		}
		if ($scope === 'own') {
			$state['own'] = array_values(array_filter($state['own'], static fn (array $p): bool => ThenNowRules::pairKey(...$p) !== ThenNowRules::pairKey($a, $b)));
			return $state;
		}
		[$list, $entries] = match ($scope) {
			'pair' => ['no', [ThenNowRules::pairKey($a, $b)]],
			// both photos mark the place, so it stays hidden when one is deleted
			'place' => ['hide', ['f' . $a, 'f' . $b]],
			'person' => ['hide', ['p' . $person]],
			default => throw new \InvalidArgumentException('Unknown scope'),
		};
		$rest = array_values(array_diff($state[$list], $entries));
		$state[$list] = $add ? array_merge($rest, $entries) : $rest;
		return $state;
	}

	/**
	 * Stores how the newer photo lies on the older one; all null = forget it.
	 *
	 * @return array{x: float, y: float, s: float, r: float}|null
	 */
	public function setAlign(string $userId, int $then, int $now, ?float $x, ?float $y, ?float $s, ?float $r): ?array {
		$home = $this->rootFolder->getUserFolder($userId);
		if ($then === $now || $this->imageFile($home, $then) === null || $this->imageFile($home, $now) === null) {
			throw new CapsuleNotFoundException('File not found');
		}
		$state = $this->state($userId);
		$key = $then . '-' . $now;
		unset($state['align'][$key]);
		$align = null;
		if ($x !== null && $y !== null && $s !== null && $r !== null) {
			$align = ThenNowRules::normalizeAlign($x, $y, $s, $r);
			$state['align'][$key] = $align;
		}
		$this->saveState($userId, $state);
		return $align;
	}

	// ----- saving a comparison -------------------------------------------

	/**
	 * Writes the picture the page rendered next to the user's films, a folder
	 * no memory feature looks into, so a comparison never becomes a "photo".
	 *
	 * @return array{fileId: int, path: string}
	 */
	public function saveImage(string $userId, string $tmpPath, int $then, int $now): array {
		$home = $this->rootFolder->getUserFolder($userId);
		$pair = $this->ownPair($userId, $home, $then, $now);
		if ($pair === null) {
			throw new CapsuleNotFoundException('File not found');
		}
		$size = @getimagesize($tmpPath);
		if ($size === false || $size[2] !== IMAGETYPE_JPEG || max($size[0], $size[1]) > self::MAX_IMAGE_SIDE
			|| (int)filesize($tmpPath) > self::MAX_IMAGE_BYTES) {
			throw new \InvalidArgumentException('The picture could not be saved.');
		}
		$user = $this->userManager->get($userId);
		$l = $this->l10nFactory->get(Application::APP_ID, $user !== null ? $this->l10nFactory->getUserLanguage($user) : null);
		$title = str_replace(['/', '\\'], '-', $l->t('Then and now'));
		$years = array_unique(array_map(static fn (array $stop): string => substr($stop['date'], 0, 4), $pair['stops']));

		$path = '/' . trim($this->settings->getFilmFolder(), '/') . '/' . $title;
		$folder = $home->nodeExists($path) ? $home->get($path) : $home->newFolder($path);
		$stream = fopen($tmpPath, 'r');
		if (!$folder instanceof Folder || $stream === false) {
			throw new \InvalidArgumentException('The picture could not be saved.');
		}
		try {
			$file = $folder->newFile($folder->getNonExistingName($title . ' ' . implode('-', $years) . '.jpg'), $stream);
		} finally {
			if (is_resource($stream)) {
				fclose($stream);
			}
		}
		return ['fileId' => (int)$file->getId(), 'path' => (string)$home->getRelativePath($file->getPath())];
	}

	// ----- storage -------------------------------------------------------

	/**
	 * @return array{own: list<array{0: int, 1: int}>, no: list<string>, hide: list<string>, align: array<string, mixed>}
	 */
	private function state(string $userId): array {
		$raw = json_decode($this->userConfig->getValueString($userId, Application::APP_ID, self::K_STATE, '', true), true);
		$raw = is_array($raw) ? $raw : [];
		return [
			'own' => $raw['own'] ?? [],
			'no' => $raw['no'] ?? [],
			'hide' => $raw['hide'] ?? [],
			'align' => $raw['align'] ?? [],
		];
	}

	/** @param array{own: list<array{0: int, 1: int}>, no: list<string>, hide: list<string>, align: array<string, mixed>} $state */
	private function saveState(string $userId, array $state): void {
		$state['own'] = array_slice($state['own'], 0, self::MAX_OWN);
		$state['no'] = array_slice($state['no'], -self::MAX_DISMISSED);
		$state['hide'] = array_slice($state['hide'], -self::MAX_HIDDEN);
		$state['align'] = array_slice($state['align'], -self::MAX_ALIGNED, null, true);
		$this->userConfig->setValueString($userId, Application::APP_ID, self::K_STATE, (string)json_encode($state), true);
	}

	/**
	 * @return array{key: string, plan: array<string, mixed>|null, looks: array<int, array{0: string, 1: float, 2: string}>}
	 */
	private function readCache(string $userId): array {
		try {
			$data = json_decode($this->cacheFolder()->getFile($this->cacheName($userId))->getContent(), true);
			if (is_array($data) && ($data['v'] ?? 0) === self::CACHE_VERSION) {
				return ['key' => $data['key'], 'plan' => $data['plan'], 'looks' => $data['looks']];
			}
		} catch (NotFoundException) {
			// first visit
		} catch (\Throwable $e) {
			$this->logger->debug('Chronos: Then and now starts over: ' . $e->getMessage());
		}
		return ['key' => '', 'plan' => null, 'looks' => []];
	}

	/** @param array{key: string, plan: array<string, mixed>|null, looks: array<int, array{0: string, 1: float, 2: string}>} $cache */
	private function writeCache(string $userId, array $cache): void {
		$json = (string)json_encode(['v' => self::CACHE_VERSION] + $cache);
		try {
			$folder = $this->cacheFolder();
			$name = $this->cacheName($userId);
			if ($folder->fileExists($name)) {
				$folder->getFile($name)->putContent($json);
			} else {
				$folder->newFile($name, $json);
			}
		} catch (\Throwable $e) {
			// without the cache the page is slower, not wrong
			$this->logger->warning('Chronos: Could not store the then and now plan: ' . $e->getMessage());
		}
	}

	private function cacheFolder(): ISimpleFolder {
		$appData = $this->appDataFactory->get(Application::APP_ID);
		try {
			return $appData->getFolder(self::CACHE_FOLDER);
		} catch (NotFoundException) {
			return $appData->newFolder(self::CACHE_FOLDER);
		}
	}

	private function cacheName(string $userId): string {
		return sha1($userId) . '.json';
	}

	public function forgetUser(string $userId): void {
		$this->userConfig->deleteUserConfig($userId, Application::APP_ID, self::K_STATE);
		$folder = $this->cacheFolder();
		if ($folder->fileExists($this->cacheName($userId))) {
			$folder->getFile($this->cacheName($userId))->delete();
		}
	}

	private function imageFile(Folder $home, int $fileId): ?File {
		try {
			$node = $home->getFirstNodeById($fileId);
			return $node instanceof File && $node->isReadable() && str_starts_with($node->getMimeType(), 'image/') ? $node : null;
		} catch (\Throwable) {
			return null;
		}
	}
}
