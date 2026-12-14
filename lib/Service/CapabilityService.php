<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Music\MusicLibrary;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\ITempManager;
use Psr\Log\LoggerInterface;

/**
 * Answers "what can this server actually do?" — the UI adapts to it instead
 * of presenting buttons that fail later.
 */
class CapabilityService {
	private const CACHE_TTL = 300;

	public function __construct(
		private SettingsService $settings,
		private IAppManager $appManager,
		private IClientService $clientService,
		private IAppConfig $appConfig,
		private IDBConnection $db,
		private ITempManager $tempManager,
		private MusicLibrary $musicLibrary,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getCapabilities(): array {
		$ffmpeg = $this->detectFfmpeg();
		$exapp = $this->detectExApp();
		$recognize = $this->detectRecognize();
		$memories = $this->detectMemories();

		return [
			'version' => $this->appVersion(),
			'ffmpeg' => $ffmpeg['available'],
			'ffmpegPath' => $ffmpeg['path'],
			'ffmpegVersion' => $ffmpeg['version'],
			'exapp' => $exapp,
			'recognize' => $recognize,
			'memories' => $memories,
			'imagick' => extension_loaded('imagick'),
			'sodium' => extension_loaded('sodium'),
			'publicLinks' => true,
			'preciseAlignment' => $exapp,
			'beatDetection' => $exapp,
			'musicTracks' => $this->musicLibrary->trackCount(),
			'formats' => ['mp4', 'gif', 'webp'],
			'maxRenderHeight' => $exapp ? 2160 : ($ffmpeg['available'] ? 1080 : 0),
		];
	}

	/**
	 * @return array{available: bool, path: string, version: string}
	 */
	public function detectFfmpeg(): array {
		$cached = $this->cached('ffmpeg');
		if ($cached !== null) {
			return $cached;
		}

		$path = $this->settings->getFfmpegPath();
		$result = ['available' => false, 'path' => $path, 'version' => ''];

		if ($path !== '' && $this->isExecutablePath($path)) {
			$output = [];
			$code = 1;
			@exec(escapeshellarg($path) . ' -version 2>&1', $output, $code);
			if ($code === 0 && isset($output[0])) {
				$result['available'] = true;
				$result['version'] = trim(substr((string)$output[0], 0, 120));
			}
		}

		$this->storeCache('ffmpeg', $result);
		return $result;
	}

	public function detectExApp(): bool {
		$cached = $this->cached('exapp');
		if ($cached !== null) {
			return (bool)($cached['available'] ?? false);
		}

		$url = $this->settings->getExAppUrl();
		$available = false;
		if ($url !== '' && str_starts_with($url, 'http')) {
			try {
				$client = $this->clientService->newClient();
				$response = $client->get($url . '/heartbeat', [
					'timeout' => 2,
					'connect_timeout' => 2,
					'nextcloud' => ['allow_local_address' => true],
				]);
				$available = $response->getStatusCode() === 200;
			} catch (\Throwable $e) {
				$this->logger->debug('Chronos: ExApp not reachable: ' . $e->getMessage());
			}
		}

		$this->storeCache('exapp', ['available' => $available]);
		return $available;
	}

	public function detectRecognize(): bool {
		if (!$this->appManager->isEnabledForUser('recognize')) {
			return false;
		}
		return $this->tableExists('recognize_face_detections');
	}

	public function detectMemories(): bool {
		if (!$this->appManager->isEnabledForUser('memories')) {
			return false;
		}
		return $this->tableExists('memories');
	}

	public function tableExists(string $table): bool {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from($table)->setMaxResults(1);
			$qb->executeQuery()->closeCursor();
			return true;
		} catch (\Throwable $e) {
			return false;
		}
	}

	public function clearCache(): void {
		foreach (['ffmpeg', 'exapp'] as $key) {
			$this->appConfig->deleteKey(Application::APP_ID, 'cap_' . $key);
			$this->appConfig->deleteKey(Application::APP_ID, 'cap_' . $key . '_at');
		}
	}

	/**
	 * @return array{available: bool, path: string, version: string}|null
	 */
	private function cached(string $key): ?array {
		$raw = $this->appConfig->getValueString(Application::APP_ID, 'cap_' . $key, '');
		$at = $this->appConfig->getValueInt(Application::APP_ID, 'cap_' . $key . '_at', 0);
		if ($raw === '' || $at + self::CACHE_TTL < time()) {
			return null;
		}
		$decoded = json_decode($raw, true);
		return is_array($decoded) ? $decoded : null;
	}

	private function storeCache(string $key, array $value): void {
		$this->appConfig->setValueString(Application::APP_ID, 'cap_' . $key, json_encode($value));
		$this->appConfig->setValueInt(Application::APP_ID, 'cap_' . $key . '_at', time());
	}

	private function isExecutablePath(string $path): bool {
		if (str_contains($path, '/')) {
			return is_executable($path);
		}
		// Bare command name: let the shell resolve it through PATH.
		return !str_contains($path, ' ') && !str_contains($path, '..') && preg_match('/^[A-Za-z0-9._-]+$/', $path) === 1;
	}

	private function appVersion(): string {
		try {
			return $this->appManager->getAppVersion(Application::APP_ID);
		} catch (\Throwable $e) {
			return '1.0.0';
		}
	}
}
