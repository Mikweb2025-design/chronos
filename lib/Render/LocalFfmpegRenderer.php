<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Render;

use RuntimeException;

/**
 * Server side ffmpeg renderer. Used when the administrator configured an
 * ffmpeg binary (the default on most installations) and no ExApp is running.
 *
 * The renderer never invents timing: every clip start and duration comes from
 * the storyboard contract, and the filter graph is built by
 * FfmpegGraphBuilder so the numbers match the browser preview.
 */
class LocalFfmpegRenderer implements RendererInterface {
	public function __construct(
		private FfmpegBinary $ffmpeg,
		private FfmpegGraphBuilder $graph,
	) {
	}

	public function id(): string {
		return 'local-ffmpeg';
	}

	public function supports(string $format): bool {
		return in_array($format, ['mp4', 'webm', 'gif', 'webp'], true);
	}

	public function renderFilm(array $storyboard, array $options): string {
		$canvas = $storyboard['canvas'] ?? [];
		$canvasW = (int)($canvas['w'] ?? 1920);
		$canvasH = (int)($canvas['h'] ?? 1080);
		$fps = max(1, (int)($canvas['fps'] ?? FfmpegGraphBuilder::FPS));
		$style = (string)($storyboard['style'] ?? 'cinema');

		$workDir = $this->workDir($options);
		$output = (string)$options['outputPath'];
		$resolver = $options['resolve'];
		$progress = $options['onProgress'] ?? null;
		$clips = $storyboard['clips'] ?? [];
		if ($clips === []) {
			throw new RuntimeException('Storyboard has no clips');
		}

		$segments = [];
		$total = count($clips);
		foreach ($clips as $index => $clip) {
			$fileId = (int)($clip['fileId'] ?? 0);
			$path = (string)$resolver($fileId);
			if ($path === '' || !is_file($path)) {
				throw new RuntimeException('Source file ' . $fileId . ' is not readable');
			}
			$durationMs = max(300, (int)($clip['durationMs'] ?? 1000));
			$frames = max(2, (int)round($durationMs / 1000 * $fps));
			$segment = $workDir . '/clip-' . $index . '.mp4';

			if (($clip['kind'] ?? 'image') === 'video') {
				$sourceIn = max(0, (float)($clip['video']['sourceInMs'] ?? 0) / 1000);
				$filter = $this->graph->videoClipFilter($canvasW, $canvasH, $style);
				$args = [
					$this->ffmpeg->ffmpeg(), '-y', '-hide_banner', '-loglevel', 'error',
					'-ss', (string)$sourceIn,
					'-t', (string)round($durationMs / 1000, 3),
					'-i', $path,
					'-vf', $filter,
					'-an', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '21',
					'-r', (string)$fps, '-pix_fmt', 'yuv420p',
					$segment,
				];
			} else {
				$filter = $this->graph->imageClipFilter(
					is_array($clip['motion'] ?? null) ? $clip['motion'] : [],
					$canvasW,
					$canvasH,
					$frames,
					$durationMs / 1000,
					$style
				);
				$args = [
					// one input frame: zoompan emits `d` frames per input frame,
					// so a looped input would multiply the work by fps × seconds
					$this->ffmpeg->ffmpeg(), '-y', '-hide_banner', '-loglevel', 'error',
					'-i', $path,
					'-vf', $filter,
					'-frames:v', (string)$frames,
					'-an', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '21',
					'-r', (string)$fps, '-pix_fmt', 'yuv420p',
					$segment,
				];
			}

			$this->execute($args, $workDir . '/ffmpeg-clip-' . $index . '.log');
			$segments[] = $segment;
			if (is_callable($progress)) {
				$progress((int)round(($index + 1) / max(1, $total) * 85), 'clip ' . ($index + 1) . '/' . $total);
			}
		}

		$concatList = $workDir . '/concat.txt';
		$lines = array_map(static fn (string $path): string => "file '" . str_replace("'", "'\\''", $path) . "'", $segments);
		file_put_contents($concatList, implode("\n", $lines) . "\n");

		$music = (string)($options['musicPath'] ?? '');
		$hasMusic = $music !== '' && is_file($music);
		$totalMs = 0;
		foreach ($clips as $clip) {
			$totalMs = max($totalMs, (int)($clip['startMs'] ?? 0) + (int)($clip['durationMs'] ?? 0));
		}

		$args = [
			$this->ffmpeg->ffmpeg(), '-y', '-hide_banner', '-loglevel', 'error',
			'-f', 'concat', '-safe', '0', '-i', $concatList,
		];
		if ($hasMusic) {
			$args[] = '-i';
			$args[] = $music;
			$args[] = '-map';
			$args[] = '0:v:0';
			$args[] = '-map';
			$args[] = '1:a:0';
		} else {
			$args[] = '-map';
			$args[] = '0:v:0';
		}

		$overlayFilter = $this->titleFilter($storyboard, $options, $canvasW, $canvasH, $fps);
		if ($overlayFilter !== null) {
			$args[] = '-vf';
			$args[] = $overlayFilter;
		}

		$format = (string)($options['format'] ?? 'mp4');
		if ($format === 'gif') {
			$args = [
				$this->ffmpeg->ffmpeg(), '-y', '-hide_banner', '-loglevel', 'error',
				'-f', 'concat', '-safe', '0', '-i', $concatList,
				'-vf', 'fps=12,scale=' . $canvasW . ':-1:flags=lanczos,split[s0][s1];[s0]palettegen[p];[s1][p]paletteuse',
				$output,
			];
		} elseif ($format === 'webm') {
			$args[] = '-c:v';
			$args[] = 'libvpx-vp9';
			$args[] = '-crf';
			$args[] = '32';
			$args[] = '-b:v';
			$args[] = '0';
			if ($hasMusic) {
				$args[] = '-c:a';
				$args[] = 'libopus';
			}
			$args[] = $output;
		} else {
			$args[] = '-c:v';
			$args[] = 'libx264';
			$args[] = '-preset';
			$args[] = 'veryfast';
			$args[] = '-crf';
			$args[] = '20';
			$args[] = '-pix_fmt';
			$args[] = 'yuv420p';
			$args[] = '-movflags';
			$args[] = '+faststart';
			if ($hasMusic) {
				$args[] = '-af';
				$args[] = 'afade=t=in:st=0:d=0.6,afade=t=out:st=' . max(0, $totalMs / 1000 - 1.5) . ':d=1.5';
				$args[] = '-c:a';
				$args[] = 'aac';
				$args[] = '-b:a';
				$args[] = '192k';
				$args[] = '-shortest';
			} else {
				$args[] = '-an';
			}
			$args[] = $output;
		}

		$this->execute($args, $workDir . '/ffmpeg-final.log');
		if (is_callable($progress)) {
			$progress(100, 'done');
		}

		if (!is_file($output) || filesize($output) === 0) {
			throw new RuntimeException('ffmpeg produced no output');
		}
		return $output;
	}

	public function renderTimelapse(array $plan, array $options): string {
		$outW = (int)($options['outW'] ?? 1080);
		$outH = (int)($options['outH'] ?? 1350);
		$fps = (int)($options['fps'] ?? FfmpegGraphBuilder::FPS);
		$holdMs = max(100, (int)($plan['holdMs'] ?? 400));
		$frames = $plan['frames'] ?? [];
		if ($frames === []) {
			throw new RuntimeException('Timelapse plan has no frames');
		}

		$workDir = $this->workDir($options);
		$output = (string)$options['outputPath'];
		$resolver = $options['resolve'];
		$progress = $options['onProgress'] ?? null;

		$segments = [];
		$total = count($frames);
		foreach ($frames as $index => $frame) {
			$fileId = (int)($frame['fileId'] ?? 0);
			$path = (string)$resolver($fileId);
			if ($path === '' || !is_file($path)) {
				throw new RuntimeException('Timelapse source ' . $fileId . ' is not readable');
			}
			$size = @getimagesize($path);
			$srcW = is_array($size) ? (int)$size[0] : $outW;
			$srcH = is_array($size) ? (int)$size[1] : $outH;
			$duration = $holdMs / 1000;

			$filter = $this->graph->timelapseFrameFilter(
				is_array($frame['transform'] ?? null) ? $frame['transform'] : [],
				$outW,
				$outH,
				$srcW,
				$srcH
			);
			$segment = $workDir . '/frame-' . $index . '.mp4';
			$args = [
				$this->ffmpeg->ffmpeg(), '-y', '-hide_banner', '-loglevel', 'error',
				'-loop', '1', '-framerate', (string)$fps,
				'-t', (string)round($duration, 3),
				'-i', $path,
				'-vf', $filter,
				'-an', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20',
				'-r', (string)$fps, '-pix_fmt', 'yuv420p',
				$segment,
			];
			$this->execute($args, $workDir . '/ffmpeg-frame-' . $index . '.log');
			$segments[] = $segment;
			if (is_callable($progress) && $index % 10 === 0) {
				$progress((int)round(($index + 1) / max(1, $total) * 90), 'frame ' . ($index + 1) . '/' . $total);
			}
		}

		$concatList = $workDir . '/frames.txt';
		$lines = array_map(static fn (string $path): string => "file '" . str_replace("'", "'\\''", $path) . "'", $segments);
		file_put_contents($concatList, implode("\n", $lines) . "\n");

		$music = (string)($options['musicPath'] ?? '');
		$hasMusic = $music !== '' && is_file($music);
		$args = [
			$this->ffmpeg->ffmpeg(), '-y', '-hide_banner', '-loglevel', 'error',
			'-f', 'concat', '-safe', '0', '-i', $concatList,
		];
		if ($hasMusic) {
			$args[] = '-i';
			$args[] = $music;
			$args[] = '-c:v';
			$args[] = 'libx264';
			$args[] = '-crf';
			$args[] = '20';
			$args[] = '-pix_fmt';
			$args[] = 'yuv420p';
			$args[] = '-c:a';
			$args[] = 'aac';
			$args[] = '-shortest';
		} else {
			$args[] = '-c';
			$args[] = 'copy';
			$args[] = '-an';
		}
		$args[] = $output;
		$this->execute($args, $workDir . '/ffmpeg-timelapse.log');

		if (is_callable($progress)) {
			$progress(100, 'done');
		}
		if (!is_file($output) || filesize($output) === 0) {
			throw new RuntimeException('ffmpeg produced no timelapse output');
		}
		return $output;
	}

	public function renderStill(array $clip, array $options): ?string {
		$canvasW = (int)($options['w'] ?? 1920);
		$canvasH = (int)($options['h'] ?? 1080);
		$fps = FfmpegGraphBuilder::FPS;
		$durationMs = max(300, (int)($clip['durationMs'] ?? 1000));
		$frames = max(2, (int)round($durationMs / 1000 * $fps));
		$fraction = max(0.0, min(1.0, (float)($options['fraction'] ?? 0.5)));
		$frame = max(1, (int)round($frames * $fraction));

		$path = (string)($options['resolve'])((int)($clip['fileId'] ?? 0));
		if ($path === '' || !is_file($path)) {
			return null;
		}
		$out = (string)$options['outputPath'];
		$style = (string)($options['style'] ?? 'cinema');
		$filter = $this->graph->imageClipFilter(
			is_array($clip['motion'] ?? null) ? $clip['motion'] : [],
			$canvasW,
			$canvasH,
			$frames,
			$durationMs / 1000,
			$style
		);

		$this->execute([
			$this->ffmpeg->ffmpeg(), '-y', '-hide_banner', '-loglevel', 'error',
			'-loop', '1', '-framerate', (string)$fps,
			'-t', (string)($frame / $fps + 0.2),
			'-i', $path,
			'-vf', $filter,
			'-frames:v', '1',
			$out,
		], dirname($out) . '/ffmpeg-still.log');

		return is_file($out) ? $out : null;
	}

	/**
	 * @param string[] $args
	 */
	private function execute(array $args, string $logFile): void {
		$result = $this->ffmpeg->run($args, (int)($GLOBALS['CHRONOS_RENDER_TIMEOUT'] ?? 3600));
		if ($result['code'] !== 0) {
			@file_put_contents($logFile, $result['stderr']);
			throw new RuntimeException('ffmpeg failed: ' . substr(trim($result['stderr']), 0, 400));
		}
	}

	private function workDir(array $options): string {
		$dir = (string)($options['workDir'] ?? '');
		if ($dir === '') {
			$dir = sys_get_temp_dir() . '/chronos-render-' . bin2hex(random_bytes(6));
		}
		if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
			throw new RuntimeException('Cannot create render work dir');
		}
		return rtrim($dir, '/');
	}

	private function titleFilter(array $storyboard, array $options, int $w, int $h, int $fps): ?string {
		if (empty($options['burnOverlays'])) {
			return null;
		}
		$font = (string)($options['fontPath'] ?? '');
		if ($font === '' || !is_file($font)) {
			return null;
		}
		$title = '';
		foreach ($storyboard['overlays'] ?? [] as $overlay) {
			if (($overlay['type'] ?? '') === 'title') {
				$title = (string)($overlay['text'] ?? '');
				break;
			}
		}
		if ($title === '') {
			return null;
		}

		$textFile = dirname((string)$options['outputPath']) . '/title.txt';
		file_put_contents($textFile, $title);
		$escaped = str_replace(['\\', ':', "'"], ['\\\\', '\\:', "\\'"], $textFile);

		return sprintf(
			"scale=%d:%d,drawtext=fontfile='%s':textfile='%s':fontcolor=white:fontsize=%d:x=(w-text_w)/2:y=h*0.42:alpha='if(lt(t,0.5),t/0.5,if(lt(t,2.6),1,max(0,(3-t)/0.4)))'",
			$w,
			$h,
			str_replace(':', '\\:', $font),
			$escaped,
			max(28, (int)round($h * 0.07))
		);
	}
}
