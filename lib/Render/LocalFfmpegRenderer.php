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
		$clips = $this->playableClips(array_values($storyboard['clips'] ?? []), $resolver, $workDir);
		if ($clips === []) {
			throw new RuntimeException('Storyboard has no clips');
		}

		// Timeline: slot = time a clip owns on screen; each segment is rendered
		// longer by the following transition so xfade can overlap them.
		$count = count($clips);
		$slots = [];
		$transitions = [];
		foreach ($clips as $i => $clip) {
			$start = (int)($clip['startMs'] ?? 0);
			$next = isset($clips[$i + 1]) ? (int)($clips[$i + 1]['startMs'] ?? 0) : $start + (int)($clip['durationMs'] ?? 1000);
			$slots[$i] = max(300, $next - $start) / 1000;
			if ($i > 0) {
				$transitions[$i] = $this->graph->transition($clip['transitionIn'] ?? [], $style, $slots[$i - 1], $i);
			}
		}

		$segments = [];
		foreach ($clips as $index => $clip) {
			$fileId = (int)($clip['fileId'] ?? 0);
			$path = (string)$resolver($fileId);
			if ($path === '' || !is_file($path)) {
				throw new RuntimeException('Source file ' . $fileId . ' is not readable');
			}
			$seconds = $slots[$index] + ($transitions[$index + 1]['duration'] ?? 0.0);
			$frames = max(2, (int)round($seconds * $fps));
			$segment = $workDir . '/clip-' . $index . '.mp4';

			if (($clip['kind'] ?? 'image') === 'video') {
				$sourceIn = max(0, (float)($clip['video']['sourceInMs'] ?? 0) / 1000);
				$args = [
					$this->ffmpeg->ffmpeg(), '-y', '-hide_banner', '-loglevel', 'error',
					'-ss', (string)$sourceIn,
					'-i', $path,
					'-vf', $this->graph->videoClipFilter($canvasW, $canvasH, $style) . ',tpad=stop_mode=clone:stop_duration=' . $this->graph->num($seconds),
					'-frames:v', (string)$frames,
					'-an', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '18',
					'-r', (string)$fps, '-pix_fmt', 'yuv420p',
					$segment,
				];
			} else {
				$args = [
					// one input frame: zoompan emits `d` frames per input frame,
					// so a looped input would multiply the work by fps × seconds
					$this->ffmpeg->ffmpeg(), '-y', '-hide_banner', '-loglevel', 'error',
					'-i', $path,
					'-vf', $this->graph->imageClipFilter(
						is_array($clip['motion'] ?? null) ? $clip['motion'] : [],
						$canvasW,
						$canvasH,
						$frames,
						$seconds,
						$style,
						$this->displayAspect($path)
					),
					'-frames:v', (string)$frames,
					'-an', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '14',
					'-r', (string)$fps, '-pix_fmt', 'yuv420p',
					$segment,
				];
			}

			$this->execute($args, $workDir . '/ffmpeg-clip-' . $index . '.log');
			if (!is_file($segment) || filesize($segment) === 0) {
				throw new RuntimeException('Clip ' . ($index + 1) . ' (file ' . $fileId . ') produced no video');
			}
			$segments[] = $segment;
			if (is_callable($progress)) {
				$progress((int)round(($index + 1) / max(1, $count) * 80), 'clip ' . ($index + 1) . '/' . $count);
			}
		}

		$totalSec = array_sum($slots);
		$format = (string)($options['format'] ?? 'mp4');

		// Video graph: dissolve chain, then the "film" finish (grain, vignette,
		// letterbox, fade from/to black, titles).
		$graph = [];
		$label = '0:v';
		$offset = 0.0;
		for ($i = 1; $i < $count; $i++) {
			$offset += $slots[$i - 1];
			$t = $transitions[$i];
			$out = 'x' . $i;
			$graph[] = sprintf('[%s][%d:v]xfade=transition=%s:duration=%s:offset=%s[%s]', $label, $i, $t['type'], $this->graph->num($t['duration']), $this->graph->num($offset), $out);
			$label = $out;
		}
		// light on film: bloom on the highlights, then a warm light leak that
		// sweeps across at the opening title and on every second transition
		array_push($graph, ...$this->graph->glowGraph($label, 'glowed', $style, $canvasW, $canvasH));
		$label = 'glowed';
		$leakW = (int)round($canvasW * 0.57);
		$leakPng = $this->leakImage($style, $leakW, $canvasH, $workDir);
		$moments = $leakPng !== null ? $this->graph->leakMoments($transitions, $slots, $style) : [];
		if ($moments !== []) {
			array_push($graph, ...$this->graph->leakGraph($label, $count . ':v', 'leaked', $moments, $style, $leakW, $canvasW));
			$label = 'leaked';
		}
		$finish = $this->graph->finishFilters($style, $canvasW, $canvasH, $totalSec);
		$text = $this->textFilters($storyboard, $options, $canvasW, $canvasH, $totalSec, $workDir);
		$curtain = $this->graph->curtainGraph('graded', 'opened', $style, $canvasW, $canvasH);
		if ($curtain !== []) {
			$graph[] = sprintf('[%s]%s[graded]', $label, implode(',', $finish));
			array_push($graph, ...$curtain);
			$graph[] = sprintf('[opened]%s[vout]', implode(',', array_merge($text, ['format=yuv420p'])));
		} else {
			$graph[] = sprintf('[%s]%s[vout]', $label, implode(',', array_merge($finish, $text, ['format=yuv420p'])));
		}

		$args = [$this->ffmpeg->ffmpeg(), '-y', '-hide_banner', '-loglevel', 'error'];
		foreach ($segments as $segment) {
			$args[] = '-i';
			$args[] = $segment;
		}
		$musicIndex = $count;
		if ($moments !== []) {
			array_push($args, '-loop', '1', '-i', (string)$leakPng);
			$musicIndex++;
		}
		$music = (string)($options['musicPath'] ?? '');
		$hasMusic = $music !== '' && is_file($music) && $format !== 'gif';
		if ($hasMusic) {
			array_push($args, '-stream_loop', '-1', '-i', $music);
			$fadeOut = min(4.0, max(1.5, $totalSec * 0.08));
			$graph[] = sprintf(
				'[%d:a]atrim=0:%s,asetpts=PTS-STARTPTS,afade=t=in:st=0:d=1.2,afade=t=out:st=%s:d=%s,aresample=48000[aout]',
				$musicIndex,
				$this->graph->num($totalSec),
				$this->graph->num(max(0, $totalSec - $fadeOut)),
				$this->graph->num($fadeOut)
			);
		}

		$graphFile = $workDir . '/graph.txt';
		file_put_contents($graphFile, implode(";\n", $graph));
		array_push($args, '-filter_complex_script', $graphFile, '-map', '[vout]');
		if ($hasMusic) {
			array_push($args, '-map', '[aout]');
		}
		array_push($args, '-t', $this->graph->num($totalSec));

		if ($format === 'gif') {
			$gif = $workDir . '/film.mp4';
			array_push($args, '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', $gif);
			$this->execute($args, $workDir . '/ffmpeg-final.log');
			$this->execute([
				$this->ffmpeg->ffmpeg(), '-y', '-hide_banner', '-loglevel', 'error', '-i', $gif,
				'-vf', 'fps=12,scale=' . min(960, $canvasW) . ':-1:flags=lanczos,split[s0][s1];[s0]palettegen[p];[s1][p]paletteuse',
				$output,
			], $workDir . '/ffmpeg-gif.log');
		} else {
			if ($format === 'webm') {
				array_push($args, '-c:v', 'libvpx-vp9', '-crf', '30', '-b:v', '0', '-row-mt', '1');
				if ($hasMusic) {
					array_push($args, '-c:a', 'libopus', '-b:a', '160k');
				}
			} else {
				// high quality 1080p, capped so a 3 minute film stays below ~450 MB
				array_push($args, '-c:v', 'libx264', '-preset', 'slow', '-crf', '17', '-maxrate', '20M', '-bufsize', '40M', '-tune', 'film', '-pix_fmt', 'yuv420p', '-movflags', '+faststart');
				if ($hasMusic) {
					array_push($args, '-c:a', 'aac', '-b:a', '192k');
				}
			}
			if (!$hasMusic) {
				$args[] = '-an';
			}
			$args[] = $output;
			$this->execute($args, $workDir . '/ffmpeg-final.log');
		}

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
	/**
	 * Drop clips whose source cannot be decoded (truncated uploads, odd
	 * codecs) and stretch the remaining ones so the film keeps its length.
	 *
	 * @param list<array<string, mixed>> $clips
	 * @return list<array<string, mixed>>
	 */
	private function playableClips(array $clips, callable $resolver, string $workDir): array {
		if ($clips === []) {
			return [];
		}
		$last = end($clips);
		$total = (int)($last['startMs'] ?? 0) + (int)($last['durationMs'] ?? 0);
		$keep = [];
		foreach ($clips as $i => $clip) {
			$path = (string)$resolver((int)($clip['fileId'] ?? 0));
			if ($path === '' || !is_file($path)) {
				continue;
			}
			if (($clip['kind'] ?? 'image') === 'video' && !$this->decodes($path, (float)($clip['video']['sourceInMs'] ?? 0) / 1000, $workDir . '/probe-' . $i . '.png')) {
				continue;
			}
			$keep[] = $clip;
		}
		if ($keep === [] || count($keep) === count($clips)) {
			return $keep;
		}
		$sum = array_sum(array_map(static fn (array $c) => max(1, (int)($c['durationMs'] ?? 1000)), $keep));
		$factor = $total > 0 ? $total / $sum : 1.0;
		$start = 0;
		foreach ($keep as $i => $clip) {
			$duration = (int)round(max(1, (int)($clip['durationMs'] ?? 1000)) * $factor);
			$keep[$i]['startMs'] = $start;
			$keep[$i]['durationMs'] = $duration;
			if ($i === 0) {
				$keep[$i]['transitionIn'] = ['type' => 'cut', 'durationMs' => 0];
			}
			$start += $duration;
		}
		return $keep;
	}

	/**
	 * True when ffmpeg can decode at least one video frame at $at seconds
	 * (falls back to the very start).
	 */
	private function decodes(string $path, float $at, string $probe): bool {
		foreach (array_unique([max(0.0, $at), 0.0]) as $seek) {
			@unlink($probe);
			try {
				$this->ffmpeg->run([$this->ffmpeg->ffmpeg(), '-y', '-v', 'error', '-ss', (string)$seek, '-i', $path, '-frames:v', '1', $probe], 60);
			} catch (\Throwable $e) {
				continue;
			}
			if (is_file($probe) && filesize($probe) > 0) {
				@unlink($probe);
				return true;
			}
		}
		return false;
	}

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

	/**
	 * Opening title (with subtitle) and chapter labels, burned in with the
	 * app's serif font. Every text goes through a file, never the command line.
	 *
	 * @return string[]
	 */
	private function textFilters(array $storyboard, array $options, int $w, int $h, float $totalSec, string $workDir): array {
		if (empty($options['burnOverlays'])) {
			return [];
		}
		$font = (string)($options['fontPath'] ?? '');
		if ($font === '' || !is_file($font)) {
			return [];
		}
		$fontArg = $this->escapeFilterPath($font);
		$filters = [];
		$n = 0;
		foreach ($storyboard['overlays'] ?? [] as $overlay) {
			$text = trim((string)($overlay['text'] ?? ''));
			$type = (string)($overlay['type'] ?? '');
			if ($text === '' || !in_array($type, ['title', 'chapter', 'credits'], true)) {
				continue;
			}
			$start = max(0.0, (int)($overlay['startMs'] ?? 0) / 1000);
			$dur = max(1.0, (int)($overlay['durationMs'] ?? 2000) / 1000);
			if ($start >= $totalSec) {
				continue;
			}
			if ($type === 'title') {
				$start = max(0.6, $start);
				$dur = max($dur, 3.6);
			}
			$alpha = $this->graph->fadeAlpha($start, $dur, $type === 'title' ? 0.9 : 0.5);
			$file = $workDir . '/text-' . ($n++) . '.txt';
			file_put_contents($file, $type === 'chapter' ? $text : mb_strtoupper($text));
			if ($type === 'credits') {
				$filters[] = sprintf(
					"drawtext=fontfile='%s':textfile='%s':fontcolor=white@0.95:fontsize=%d:x=(w-text_w)/2:y=(h-text_h)/2-%d:alpha='%s'",
					$fontArg, $this->escapeFilterPath($file), (int)round($h * 0.075), (int)round($h * 0.02), $alpha
				);
				$line = trim((string)($overlay['subtitle'] ?? ''));
				if ($line !== '') {
					$sub = $workDir . '/text-' . ($n++) . '.txt';
					file_put_contents($sub, $line);
					$filters[] = sprintf(
						"drawtext=fontfile='%s':textfile='%s':fontcolor=white@0.7:fontsize=%d:x=(w-text_w)/2:y=h/2+%d:alpha='%s'",
						$fontArg, $this->escapeFilterPath($sub), (int)round($h * 0.03), (int)round($h * 0.05), $alpha
					);
				}
				continue;
			}
			if ($type === 'title') {
				$filters[] = sprintf(
					"drawtext=fontfile='%s':textfile='%s':fontcolor=white@0.97:fontsize='%s':x=(w-text_w)/2:y=(h-text_h)/2-%d:borderw=1:bordercolor=black@0.25:shadowcolor=black@0.6:shadowx=0:shadowy=4:alpha='%s'",
					$fontArg, $this->escapeFilterPath($file), $this->graph->pushInSize((int)round($h * 0.12), $start, $dur), (int)round($h * 0.04), $alpha
				);
				$subtitle = trim((string)($overlay['subtitle'] ?? ''));
				if ($subtitle !== '') {
					$sub = $workDir . '/text-' . ($n++) . '.txt';
					file_put_contents($sub, $subtitle);
					$filters[] = sprintf(
						"drawtext=fontfile='%s':textfile='%s':fontcolor=white@0.8:fontsize=%d:x=(w-text_w)/2:y=h/2+%d:shadowcolor=black@0.5:shadowx=0:shadowy=2:alpha='%s'",
						$fontArg, $this->escapeFilterPath($sub), (int)round($h * 0.038), (int)round($h * 0.07), $this->graph->fadeAlpha($start + 0.4, $dur - 0.4, 0.9)
					);
				}
			} else {
				$filters[] = sprintf(
					"drawtext=fontfile='%s':textfile='%s':fontcolor=white@0.9:fontsize=%d:x=%d:y=h-%d-text_h:shadowcolor=black@0.5:shadowx=0:shadowy=2:alpha='%s'",
					$fontArg, $this->escapeFilterPath($file), (int)round($h * 0.036), (int)round($w * 0.06), (int)round($h * ($this->graph->letterboxHeight((string)($storyboard['style'] ?? 'cinema'), $w, $h) / $h + 0.05)), $alpha
				);
			}
		}
		return $filters;
	}

	/**
	 * A soft vertical band of warm light with an alpha falloff, rendered once
	 * and swept over the film. Null when ffmpeg could not draw it.
	 */
	private function leakImage(string $style, int $w, int $h, string $workDir): ?string {
		[$r, $g0, $g1, $b0, $b1] = $this->graph->leakPalette($style);
		$png = $workDir . '/leak.png';
		$sigma = (int)round($w * 0.19);
		$cx = intdiv($w, 2);
		$geq = sprintf(
			"geq=r='%d':g='%d+%d*Y/H':b='%d+%d*Y/H':a='255*exp(-pow(X-%d\\,2)/(2*pow(%d\\,2)))*(0.55+0.45*sin(PI*Y/H))'",
			$r, $g0, $g1 - $g0, $b0, $b1 - $b0, $cx, $sigma
		);
		try {
			$this->execute([
				$this->ffmpeg->ffmpeg(), '-y', '-hide_banner', '-loglevel', 'error',
				'-f', 'lavfi', '-i', sprintf('color=c=black@0:s=%dx%d,format=rgba,%s', $w, $h, $geq),
				'-frames:v', '1', $png,
			], $workDir . '/ffmpeg-leak.log');
		} catch (\Throwable) {
			return null;
		}
		return is_file($png) && filesize($png) > 0 ? $png : null;
	}

	/**
	 * Width/height of a photo as displayed (EXIF orientation 5–8 swaps them).
	 */
	private function displayAspect(string $path): float {
		$size = @getimagesize($path);
		if (!is_array($size) || ($size[0] ?? 0) <= 0 || ($size[1] ?? 0) <= 0) {
			return 0.0;
		}
		[$w, $h] = [(int)$size[0], (int)$size[1]];
		if (function_exists('exif_read_data') && in_array($size[2] ?? 0, [IMAGETYPE_JPEG, IMAGETYPE_TIFF_II, IMAGETYPE_TIFF_MM], true)) {
			$exif = @exif_read_data($path);
			if (is_array($exif) && (int)($exif['Orientation'] ?? 1) >= 5) {
				[$w, $h] = [$h, $w];
			}
		}
		return $w / $h;
	}

	private function escapeFilterPath(string $path): string {
		return str_replace(['\\', ':', "'", ','], ['\\\\', '\\:', "\\'", '\\,'], $path);
	}
}
