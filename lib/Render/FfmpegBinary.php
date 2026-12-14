<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Render;

use RuntimeException;

/**
 * Thin, testable wrapper around an ffmpeg/ffprobe binary.
 *
 * Arguments are always passed as an array, never through a shell string, so a
 * file name containing spaces or quotes cannot break out.
 */
class FfmpegBinary {
	public function __construct(
		private string $ffmpegPath = 'ffmpeg',
		private string $ffprobePath = 'ffprobe',
	) {
	}

	public function withPath(string $ffmpegPath, ?string $ffprobePath = null): self {
		$clone = clone $this;
		$clone->ffmpegPath = $ffmpegPath;
		$clone->ffprobePath = $ffprobePath ?? $this->guessProbe($ffmpegPath);
		return $clone;
	}

	public function ffmpeg(): string {
		return $this->ffmpegPath;
	}

	public function ffprobe(): string {
		return $this->ffprobePath;
	}

	public function isAvailable(): bool {
		try {
			$result = $this->run([$this->ffmpegPath, '-version'], 5);
			return $result['code'] === 0 && str_contains($result['stdout'], 'ffmpeg version');
		} catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * @param string[] $args
	 * @return array{code: int, stdout: string, stderr: string}
	 */
	public function run(array $args, int $timeoutSeconds = 600): array {
		$descriptors = [
			0 => ['pipe', 'r'],
			1 => ['pipe', 'w'],
			2 => ['pipe', 'w'],
		];
		$process = @proc_open($args, $descriptors, $pipes);
		if (!is_resource($process)) {
			throw new RuntimeException('Cannot start ' . $args[0]);
		}

		fclose($pipes[0]);
		stream_set_blocking($pipes[1], false);
		stream_set_blocking($pipes[2], false);

		$stdout = '';
		$stderr = '';
		$start = microtime(true);
		$timedOut = false;

		while (true) {
			$status = proc_get_status($process);
			$stdout .= (string)stream_get_contents($pipes[1]);
			$stderr .= (string)stream_get_contents($pipes[2]);
			if (!$status['running']) {
				break;
			}
			if (microtime(true) - $start > $timeoutSeconds) {
				$timedOut = true;
				proc_terminate($process, 9);
				break;
			}
			usleep(50000);
		}

		$stdout .= (string)stream_get_contents($pipes[1]);
		$stderr .= (string)stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$code = proc_close($process);

		if ($timedOut) {
			throw new RuntimeException('ffmpeg timed out after ' . $timeoutSeconds . 's');
		}
		return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
	}

	public function version(): string {
		try {
			$result = $this->run([$this->ffmpegPath, '-version'], 10);
			$line = strtok($result['stdout'], "\n");
			return is_string($line) ? trim($line) : '';
		} catch (\Throwable $e) {
			return '';
		}
	}

	/**
	 * @return array{durationMs: int, width: int, height: int}|null
	 */
	public function probe(string $path): ?array {
		try {
			$result = $this->run([
				$this->ffprobePath,
				'-v', 'error',
				'-select_streams', 'v:0',
				'-show_entries', 'stream=width,height,duration:format=duration',
				'-of', 'json',
				$path,
			], 20);
			if ($result['code'] !== 0) {
				return null;
			}
			$data = json_decode($result['stdout'], true);
			if (!is_array($data)) {
				return null;
			}
			$stream = $data['streams'][0] ?? [];
			$duration = (float)($stream['duration'] ?? $data['format']['duration'] ?? 0);
			return [
				'durationMs' => (int)round($duration * 1000),
				'width' => (int)($stream['width'] ?? 0),
				'height' => (int)($stream['height'] ?? 0),
			];
		} catch (\Throwable $e) {
			return null;
		}
	}

	private function guessProbe(string $ffmpegPath): string {
		if (str_contains($ffmpegPath, '/')) {
			$candidate = dirname($ffmpegPath) . '/ffprobe';
			if (is_executable($candidate)) {
				return $candidate;
			}
		}
		return 'ffprobe';
	}
}
