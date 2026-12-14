<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Music;

/**
 * Bundled, license clean music with pre-computed beat maps.
 *
 * Each track has a matching `<id>.beats.json` next to the audio file:
 *   {"id":"golden-hour","title":"Golden Hour","bpm":92,"durationMs":95000,
 *    "license":"CC0-1.0","source":"generated","beats":[0,652,1304,...]}
 *
 * The beat map is generated once (scripts/build-music.py) and committed, so
 * preview and render cut at identical times without runtime analysis.
 */
class MusicLibrary {
	private ?array $index = null;

	public function __construct(
		private string $musicDir,
	) {
	}

	public static function defaultDir(): string {
		return dirname(__DIR__, 2) . '/music';
	}

	/** @return array<int, array<string, mixed>> */
	public function tracks(): array {
		if ($this->index !== null) {
			return $this->index;
		}

		$tracks = [];
		foreach (glob($this->musicDir . '/*.beats.json') ?: [] as $file) {
			$data = json_decode((string)file_get_contents($file), true);
			if (!is_array($data) || !isset($data['id'])) {
				continue;
			}
			$audio = $this->audioFile((string)$data['id']);
			if ($audio === null) {
				continue;
			}
			$tracks[] = [
				'id' => (string)$data['id'],
				'title' => (string)($data['title'] ?? $data['id']),
				'bpm' => (int)($data['bpm'] ?? 0),
				'durationMs' => (int)($data['durationMs'] ?? 0),
				'license' => (string)($data['license'] ?? 'CC0-1.0'),
				'source' => (string)($data['source'] ?? 'generated'),
				'mood' => (string)($data['mood'] ?? 'calm'),
				'file' => basename($audio),
				'beats' => array_map('intval', $data['beats'] ?? []),
			];
		}

		usort($tracks, static fn ($a, $b) => strcmp($a['id'], $b['id']));
		$this->index = $tracks;
		return $tracks;
	}

	public function trackCount(): int {
		return count($this->tracks());
	}

	/** @return array<string, mixed>|null */
	public function find(string $id): ?array {
		foreach ($this->tracks() as $track) {
			if ($track['id'] === $id) {
				return $track;
			}
		}
		return null;
	}

	public function pathOf(string $id): ?string {
		return $this->audioFile($id);
	}

	/**
	 * Metadata only, without beat arrays (lighter API payload).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function listForClient(): array {
		return array_map(static function (array $track): array {
			unset($track['beats']);
			return $track;
		}, $this->tracks());
	}

	private function audioFile(string $id): ?string {
		foreach (['mp3', 'ogg', 'm4a'] as $ext) {
			$candidate = $this->musicDir . '/' . $id . '.' . $ext;
			if (is_file($candidate)) {
				return $candidate;
			}
		}
		return null;
	}
}
