<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\AppInfo\Application;
use OCP\Exceptions\AppConfigTypeConflictException;
use OCP\IAppConfig;

/**
 * Typed access to Chronos configuration. One place for every key, so that a
 * typo cannot silently disable ffmpeg detection.
 */
class SettingsService {
	public const KEY_FFMPEG_PATH = 'ffmpeg_path';
	public const KEY_EXAPP_URL = 'exapp_url';
	public const KEY_EXAPP_TOKEN = 'exapp_token';
	public const KEY_FILM_FOLDER = 'film_folder';
	public const KEY_MASTER_KEY = 'master_key';
	public const KEY_REDUCE_EFFECTS = 'reduce_effects';
	public const KEY_SOUND = 'sound_enabled';
	public const KEY_DEFAULT_FILM_LENGTH = 'default_film_length';
	public const KEY_LAST_CAPABILITY_CHECK = 'capability_checked_at';

	public function __construct(
		private IAppConfig $appConfig,
	) {
	}

	public function getFfmpegPath(): string {
		return $this->appConfig->getValueString(Application::APP_ID, self::KEY_FFMPEG_PATH, 'ffmpeg');
	}

	public function setFfmpegPath(string $path): void {
		$this->appConfig->setValueString(Application::APP_ID, self::KEY_FFMPEG_PATH, $path);
	}

	public function getExAppUrl(): string {
		return rtrim($this->appConfig->getValueString(Application::APP_ID, self::KEY_EXAPP_URL, ''), '/');
	}

	public function setExAppUrl(string $url): void {
		$this->appConfig->setValueString(Application::APP_ID, self::KEY_EXAPP_URL, rtrim($url, '/'));
	}

	public function getExAppToken(): string {
		return $this->appConfig->getValueString(Application::APP_ID, self::KEY_EXAPP_TOKEN, '');
	}

	public function setExAppToken(string $token): void {
		$this->appConfig->setValueString(Application::APP_ID, self::KEY_EXAPP_TOKEN, $token, false, true);
	}

	public function getFilmFolder(string $default = '/Chronos/Filme'): string {
		$folder = trim($this->appConfig->getValueString(Application::APP_ID, self::KEY_FILM_FOLDER, $default));
		return $folder === '' ? $default : $folder;
	}

	public function setFilmFolder(string $folder): void {
		$this->appConfig->setValueString(Application::APP_ID, self::KEY_FILM_FOLDER, trim($folder));
	}

	public function getReduceEffects(string $userId): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, $this->userKey(self::KEY_REDUCE_EFFECTS, $userId), false);
	}

	public function setReduceEffects(string $userId, bool $value): void {
		$this->appConfig->setValueBool(Application::APP_ID, $this->userKey(self::KEY_REDUCE_EFFECTS, $userId), $value);
	}

	public function getSoundEnabled(string $userId): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, $this->userKey(self::KEY_SOUND, $userId), false);
	}

	public function setSoundEnabled(string $userId, bool $value): void {
		$this->appConfig->setValueBool(Application::APP_ID, $this->userKey(self::KEY_SOUND, $userId), $value);
	}

	public function getDefaultFilmLength(string $userId): int {
		$value = $this->appConfig->getValueInt(Application::APP_ID, $this->userKey(self::KEY_DEFAULT_FILM_LENGTH, $userId), 60);
		return in_array($value, [30, 60, 180], true) ? $value : 60;
	}

	public function setDefaultFilmLength(string $userId, int $seconds): void {
		$seconds = in_array($seconds, [30, 60, 180], true) ? $seconds : 60;
		$this->appConfig->setValueInt(Application::APP_ID, $this->userKey(self::KEY_DEFAULT_FILM_LENGTH, $userId), $seconds);
	}

	/**
	 * The master key protects every capsule key envelope. It is generated on
	 * first use and must be part of backups (documented in docs/admin.md).
	 */
	public function getMasterKey(): string {
		$stored = $this->appConfig->getValueString(Application::APP_ID, self::KEY_MASTER_KEY, '');
		if ($stored !== '') {
			$decoded = base64_decode($stored, true);
			if ($decoded !== false && strlen($decoded) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
				return $decoded;
			}
		}

		$key = random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
		$this->appConfig->setValueString(Application::APP_ID, self::KEY_MASTER_KEY, base64_encode($key), false, true);
		return $key;
	}

	public function hasMasterKey(): bool {
		return $this->appConfig->getValueString(Application::APP_ID, self::KEY_MASTER_KEY, '') !== '';
	}

	private function userKey(string $key, string $userId): string {
		return $key . '_' . substr(sha1($userId), 0, 12);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getAllForUser(string $userId): array {
		return [
			'reduceEffects' => $this->getReduceEffects($userId),
			'soundEnabled' => $this->getSoundEnabled($userId),
			'defaultFilmLength' => $this->getDefaultFilmLength($userId),
			'filmFolder' => $this->getFilmFolder(),
		];
	}
}
