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
	/** @var array<string, int> */
	private static array $versions = [];
	/** @var array<string, string> */
	private static array $filters = [];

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
	 * @param callable(string): void|null $onStdout called with every new chunk of stdout (progress parsing)
	 * @return array{code: int, stdout: string, stderr: string}
	 */
	public function run(array $args, int $timeoutSeconds = 600, ?callable $onStdout = null): array {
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
			$chunk = (string)stream_get_contents($pipes[1]);
			$stdout .= $chunk;
			if ($onStdout !== null && $chunk !== '') {
				$onStdout($chunk);
			}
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

	/**
	 * Major version of the binary (0 when unknown, e.g. a git snapshot).
	 */
	public function majorVersion(): int {
		$key = $this->ffmpegPath;
		if (!isset(self::$versions[$key])) {
			$line = $this->version();
			self::$versions[$key] = preg_match('/version\s+n?(\d+)\./i', $line, $m) ? (int)$m[1] : 0;
		}
		return self::$versions[$key];
	}

	/**
	 * Arguments that load a filtergraph from a file. `-filter_complex_script`
	 * was removed from recent ffmpeg (8.x/9.x), `-/filter_complex` exists since
	 * 7.0; older builds (5.x/6.x, Debian and Ubuntu LTS) only know the former.
	 * Unknown version: the new spelling.
	 *
	 * @return string[]
	 */
	public function filterGraphArgs(string $file): array {
		$major = $this->majorVersion();
		if ($major > 0 && $major < 7) {
			return ['-filter_complex_script', $file];
		}
		return ['-/filter_complex', $file];
	}

	/**
	 * True when this build has the filter (drawtext needs libfreetype and is
	 * missing from some minimal builds).
	 */
	public function hasFilter(string $name): bool {
		$key = $this->ffmpegPath;
		if (!isset(self::$filters[$key])) {
			try {
				$result = $this->run([$this->ffmpegPath, '-hide_banner', '-filters'], 10);
				self::$filters[$key] = $result['code'] === 0 ? $result['stdout'] : '';
			} catch (\Throwable $e) {
				self::$filters[$key] = '';
			}
		}
		return (bool)preg_match('/^\s*\S+\s+' . preg_quote($name, '/') . '\s/m', self::$filters[$key]);
	}

	/**
	 * True when the file has an audio stream.
	 */
	public function hasAudio(string $path): bool {
		try {
			$result = $this->run([$this->ffprobePath, '-v', 'error', '-select_streams', 'a:0', '-show_entries', 'stream=codec_type', '-of', 'csv=p=0', $path], 20);
			return $result['code'] === 0 && trim($result['stdout']) === 'audio';
		} catch (\Throwable $e) {
			return false;
		}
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
