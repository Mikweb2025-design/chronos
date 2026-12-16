<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Render;

/**
 * Server side ffmpeg renderer. Used when the administrator configured an
 * ffmpeg binary (the default on most installations) and no ExApp is running.
 *
 * The renderer never invents timing: every clip start and duration comes from
 * the storyboard contract, and the filter graph is built by
 * FfmpegGraphBuilder so the numbers match the browser preview.
 */
class LocalFfmpegRenderer implements RendererInterface {
	/** Absolute time (microtime) by which the running render must be done; null outside a render. */
	private ?float $deadline = null;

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
		$begin = microtime(true);
		$this->deadline = $begin + (int)($GLOBALS['CHRONOS_RENDER_TIMEOUT'] ?? 3600);
		$temps = [];
		try {
			return $this->renderFilmInner($storyboard, $options, $begin, $temps);
		} finally {
			$this->deadline = null;
			foreach ($temps as $temp) {
				@unlink($temp);
			}
		}
	}

	/**
	 * @param array<string, mixed> $storyboard
	 * @param array<string, mixed> $options
	 * @param list<string> $temps files to delete when the render ends, whatever happens
	 */
	private function renderFilmInner(array $storyboard, array $options, float $begin, array &$temps): string {
		$canvas = is_array($storyboard['canvas'] ?? null) ? $storyboard['canvas'] : [];
		$style = (string)($storyboard['style'] ?? 'cinema');

		$workDir = $this->workDir($options);
		$output = (string)$options['outputPath'];
		$resolver = $options['resolve'];
		$progress = $options['onProgress'] ?? null;
		$log = is_callable($options['onLog'] ?? null) ? $options['onLog'] : static function (string $line): void {
		};
		$format = (string)($options['format'] ?? 'mp4');
		$clips = $this->playableClips(array_values($storyboard['clips'] ?? []), $resolver, $workDir);
		if ($clips === []) {
			throw new RenderException('Storyboard has no clips');
		}

		// Timeline: slot = time a clip owns on screen; each segment is rendered
		// longer by the following transition so xfade can overlap them.
		$count = count($clips);
		$baseFps = max(1, (int)($canvas['fps'] ?? FfmpegGraphBuilder::FPS));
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
		$totalSec = array_sum($slots);

		$maxSource = (($options['quality'] ?? '') === 'ultra') ? $this->widestSource($clips, $resolver) : 0;
		$profile = RenderProfile::fromOptions($options, $canvas + ['fps' => $baseFps], $totalSec, $maxSource);
		if ($profile->note !== '') {
			$log('render profile: ' . $profile->note);
		}
		$canvasW = $profile->width;
		$canvasH = $profile->height;
		$fps = $profile->fps;
		$report = $this->progressReporter($progress);

		$segments = [];
		foreach ($clips as $index => $clip) {
			$fileId = (int)($clip['fileId'] ?? 0);
			$path = (string)$resolver($fileId);
			if ($path === '' || !is_file($path)) {
				throw new RenderException('Source file ' . $fileId . ' is not readable');
			}
			$seconds = $slots[$index] + ($transitions[$index + 1]['duration'] ?? 0.0);
			$frames = max(2, (int)round($seconds * $fps));
			$segment = $workDir . '/clip-' . $index . '.mp4';
			$temps[] = $segment;

			if (($clip['kind'] ?? 'image') === 'video') {
				$sourceIn = max(0, (float)($clip['video']['sourceInMs'] ?? 0) / 1000);
				$args = array_merge([
					$this->ffmpeg->ffmpeg(), '-y', '-nostdin', '-hide_banner', '-loglevel', 'error',
					'-ss', (string)$sourceIn,
					'-i', $path,
					'-vf', $this->graph->videoClipFilter($canvasW, $canvasH, $style, $fps) . ',tpad=stop_mode=clone:stop_duration=' . $this->graph->num($seconds),
					'-frames:v', (string)$frames,
					'-an', '-c:v', 'libx264', '-preset', $profile->clipPreset, '-crf', (string)max(14, $profile->clipCrf + 4),
					'-r', (string)$fps, '-pix_fmt', 'yuv420p',
				], FfmpegGraphBuilder::ENCODER_COLOR_ARGS, [$segment]);
			} else {
				$args = array_merge([
					// one input frame: the loop filter repeats it, the perspective
					// crop moves over it. A looped input would decode the photo
					// fps × seconds times.
					$this->ffmpeg->ffmpeg(), '-y', '-nostdin', '-hide_banner', '-loglevel', 'error',
					'-framerate', (string)$fps,
					'-i', $path,
					'-vf', $this->graph->imageClipFilter(
						is_array($clip['motion'] ?? null) ? $clip['motion'] : [],
						$canvasW,
						$canvasH,
						$frames,
						$seconds,
						$style,
						$this->displayAspect($path),
						$fps,
						$profile->quality === 'ultra' ? 1.25 : 0.0
					),
					'-frames:v', (string)$frames,
					'-an', '-c:v', 'libx264', '-preset', $profile->clipPreset, '-crf', (string)$profile->clipCrf,
					'-r', (string)$fps, '-pix_fmt', 'yuv420p',
				], FfmpegGraphBuilder::ENCODER_COLOR_ARGS, [$segment]);
			}

			$this->execute($args, $workDir . '/ffmpeg-clip-' . $index . '.log', 'clip ' . ($index + 1) . ' of ' . $count);
			if (!is_file($segment) || filesize($segment) === 0) {
				throw new RenderException('Clip ' . ($index + 1) . ' produced no video');
			}
			$segments[] = $segment;
			$done = $index + 1;
			$left = (microtime(true) - $begin) / $done * ($count - $done);
			$report((int)round($done / max(1, $count) * 70), 'clip ' . $done . '/' . $count . ($done < $count ? ', about ' . $this->humanSeconds($left * 1.6) . ' left' : ''));
		}

		// Sound first (cheap, audio only): music + the clips' own sound,
		// ducked, normalised to -16 LUFS, limited. Never fatal.
		$audioFile = null;
		if ($format !== 'gif') {
			$audioFile = $this->buildAudio($clips, $slots, $transitions, $totalSec, $storyboard, $options, $format, $workDir, $temps, $log);
		}
		$report(76, 'audio');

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
		if ($leakPng !== null) {
			$temps[] = $leakPng;
		}
		$moments = $leakPng !== null ? $this->graph->leakMoments($transitions, $slots, $style) : [];
		if ($moments !== []) {
			array_push($graph, ...$this->graph->leakGraph($label, $count . ':v', 'leaked', $moments, $style, $leakW, $canvasW));
			$label = 'leaked';
		}
		$finish = $this->graph->finishFilters($style, $canvasW, $canvasH, $totalSec, $profile->grain);
		$text = $this->textFilters($storyboard, $options, $canvasW, $canvasH, $totalSec, $workDir);
		$tail = ['format=yuv420p', FfmpegGraphBuilder::COLOR_TAGS];
		$curtain = $this->graph->curtainGraph('graded', 'opened', $style, $canvasW, $canvasH, $fps);
		if ($curtain !== []) {
			$graph[] = sprintf('[%s]%s[graded]', $label, implode(',', $finish));
			array_push($graph, ...$curtain);
			$graph[] = sprintf('[opened]%s[vout]', implode(',', array_merge($text, $tail)));
		} else {
			$graph[] = sprintf('[%s]%s[vout]', $label, implode(',', array_merge($finish, $text, $tail)));
		}

		$args = [$this->ffmpeg->ffmpeg(), '-y', '-nostdin', '-hide_banner', '-loglevel', 'error', '-nostats', '-progress', 'pipe:1'];
		foreach ($segments as $segment) {
			$args[] = '-i';
			$args[] = $segment;
		}
		$nextInput = $count;
		if ($moments !== []) {
			array_push($args, '-loop', '1', '-i', (string)$leakPng);
			$nextInput++;
		}
		if ($audioFile !== null) {
			array_push($args, '-i', $audioFile);
		}

		$graphFile = $workDir . '/graph.txt';
		$temps[] = $graphFile;
		file_put_contents($graphFile, implode(";\n", $graph));
		array_push($args, ...$this->ffmpeg->filterGraphArgs($graphFile));
		array_push($args, '-map', '[vout]');
		if ($audioFile !== null) {
			array_push($args, '-map', $nextInput . ':a', '-c:a', 'copy');
		} else {
			$args[] = '-an';
		}
		array_push($args, '-t', $this->graph->num($totalSec));

		$finalStart = microtime(true);
		$onProgress = $this->encodeProgress($report, $totalSec, 76, 98, $finalStart);
		if ($format === 'gif') {
			$gif = $workDir . '/film.mp4';
			$temps[] = $gif;
			array_push($args, '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', '-pix_fmt', 'yuv420p', ...FfmpegGraphBuilder::ENCODER_COLOR_ARGS);
			$args[] = $gif;
			$this->execute($args, $workDir . '/ffmpeg-final.log', 'final video', $onProgress);
			$gifW = min(960, $canvasW);
			$scale = $canvasW >= $canvasH ? $gifW . ':-2' : '-2:' . min(960, $canvasH);
			$this->execute([
				$this->ffmpeg->ffmpeg(), '-y', '-nostdin', '-hide_banner', '-loglevel', 'error', '-i', $gif,
				'-vf', 'fps=12,scale=' . $scale . ':flags=lanczos,split[s0][s1];[s0]palettegen=stats_mode=diff[p];[s1][p]paletteuse=dither=bayer:bayer_scale=5:diff_mode=rectangle',
				$output,
			], $workDir . '/ffmpeg-gif.log', 'gif');
		} else {
			if ($format === 'webm') {
				// cpu-used 2 keeps VP9 at a speed a server can afford (the default, 0, is several times slower)
				array_push($args, '-c:v', 'libvpx-vp9', '-crf', (string)($profile->quality === 'standard' ? 33 : 30), '-b:v', '0', '-row-mt', '1', '-deadline', 'good', '-cpu-used', '2', '-pix_fmt', 'yuv420p', ...FfmpegGraphBuilder::ENCODER_COLOR_ARGS);
			} else {
				// high quality, capped so a 3 minute 1080p film stays below ~450 MB
				array_push(
					$args,
					'-c:v', 'libx264', '-preset', $profile->finalPreset, '-crf', (string)$profile->finalCrf,
					'-maxrate', $profile->maxRate, '-bufsize', $profile->bufSize, '-tune', 'film', '-profile:v', 'high',
					'-pix_fmt', 'yuv420p', ...FfmpegGraphBuilder::ENCODER_COLOR_ARGS, ...['-movflags', '+faststart']
				);
			}
			$args[] = $output;
			$this->execute($args, $workDir . '/ffmpeg-final.log', 'final video', $onProgress);
		}

		$report(100, 'done');
		if (!is_file($output) || filesize($output) === 0) {
			throw new RenderException('ffmpeg produced no output');
		}
		return $output;
	}

	/**
	 * Sound track of the film as one file (AAC in .m4a for mp4, Opus for
	 * webm), or null when there is no music and no clip sound, or when the
	 * audio chain failed: a film without sound is better than no film.
	 *
	 * Two passes: mix (music fades, ducking under the clips' own sound), then
	 * loudnorm measured on the mix and applied linearly, so the integrated
	 * loudness lands on -16 LUFS within a fraction of a LU.
	 *
	 * @param list<array<string, mixed>> $clips
	 * @param array<int, float> $slots
	 * @param array<int, array{type: string, duration: float}> $transitions
	 * @param array<string, mixed> $storyboard
	 * @param array<string, mixed> $options
	 * @param list<string> $temps
	 */
	private function buildAudio(array $clips, array $slots, array $transitions, float $totalSec, array $storyboard, array $options, string $format, string $workDir, array &$temps, callable $log): ?string {
		$music = (string)($options['musicPath'] ?? '');
		$music = ($music !== '' && is_file($music)) ? $music : '';
		$resolver = $options['resolve'];

		$clipAudio = [];
		$offset = 0.0;
		foreach ($clips as $i => $clip) {
			if (($clip['kind'] ?? 'image') === 'video' && empty($clip['video']['mute'])) {
				$path = (string)$resolver((int)($clip['fileId'] ?? 0));
				if ($path !== '' && $this->ffmpeg->hasAudio($path)) {
					$clipAudio[] = [
						'path' => $path,
						'sourceIn' => max(0.0, (float)($clip['video']['sourceInMs'] ?? 0) / 1000),
						'offset' => $offset,
						'duration' => $slots[$i] + ($transitions[$i + 1]['duration'] ?? 0.0),
					];
				}
			}
			$offset += $slots[$i];
		}
		if ($music === '' && $clipAudio === []) {
			return null;
		}
		$gainDb = (float)($storyboard['music']['gainDb'] ?? 0.0);
		try {
			return $this->mixAudio($music, $clipAudio, $totalSec, $gainDb, $format, $workDir, $temps);
		} catch (\Throwable $e) {
			$log('audio with clip sound failed, retrying with music only: ' . $e->getMessage());
		}
		if ($music !== '' && $clipAudio !== []) {
			try {
				return $this->mixAudio($music, [], $totalSec, $gainDb, $format, $workDir, $temps);
			} catch (\Throwable $e) {
				$log('audio failed, film is rendered without sound: ' . $e->getMessage());
			}
		}
		return null;
	}

	/**
	 * @param list<array{path: string, sourceIn: float, offset: float, duration: float}> $clipAudio
	 * @param list<string> $temps
	 */
	private function mixAudio(string $music, array $clipAudio, float $totalSec, float $gainDb, string $format, string $workDir, array &$temps): string {
		$args = [$this->ffmpeg->ffmpeg(), '-y', '-nostdin', '-hide_banner', '-loglevel', 'error'];
		$clipInputs = [];
		$index = 0;
		foreach ($clipAudio as $clip) {
			array_push($args, '-ss', $this->graph->num($clip['sourceIn']), '-t', $this->graph->num($clip['duration']), '-i', $clip['path']);
			$clipInputs[] = ['index' => $index++, 'offset' => $clip['offset'], 'duration' => $clip['duration']];
		}
		$musicIndex = null;
		if ($music !== '') {
			array_push($args, '-stream_loop', '-1', '-i', $music);
			$musicIndex = $index;
		}
		$mix = $this->graph->audioMixGraph($musicIndex, $clipInputs, $totalSec, $clipInputs !== [] ? $gainDb : 0.0);
		if ($mix === null) {
			throw new RenderException('No audio to mix');
		}
		$graphFile = $workDir . '/audio-graph.txt';
		$mixWav = $workDir . '/mix.wav';
		$final = $workDir . ($format === 'webm' ? '/audio.opus' : '/audio.m4a');
		array_push($temps, $graphFile, $mixWav, $final);
		file_put_contents($graphFile, implode(";\n", $mix['graph']));
		array_push($args, ...$this->ffmpeg->filterGraphArgs($graphFile));
		array_push($args, '-map', '[' . $mix['label'] . ']', '-t', $this->graph->num($totalSec), '-c:a', 'pcm_f32le', '-ar', '48000', $mixWav);
		$this->execute($args, $workDir . '/ffmpeg-audio-mix.log', 'audio mix');

		// pass 1: measure (loudnorm prints JSON on stderr at info level)
		$measure = $this->ffmpeg->run([
			$this->ffmpeg->ffmpeg(), '-nostdin', '-hide_banner', '-nostats', '-i', $mixWav,
			'-af', $this->graph->loudnormMeasureFilter(), '-f', 'null', '-',
		], $this->remaining(300));
		$measured = $measure['code'] === 0 ? $this->graph->parseLoudnorm($measure['stderr']) : null;

		// pass 2: apply (linear when measured, dynamic otherwise) and encode
		$codec = $format === 'webm' ? ['-c:a', 'libopus', '-b:a', '160k'] : ['-c:a', 'aac', '-b:a', '192k'];
		$this->execute(array_merge(
			[$this->ffmpeg->ffmpeg(), '-y', '-nostdin', '-hide_banner', '-loglevel', 'error', '-i', $mixWav, '-af', $this->graph->loudnormApplyFilter($measured), '-ar', '48000'],
			$codec,
			[$final]
		), $workDir . '/ffmpeg-audio-final.log', 'audio normalisation');
		if (!is_file($final) || filesize($final) === 0) {
			throw new RenderException('Audio track is empty');
		}
		return $final;
	}

	/**
	 * Largest source width in px over all clips (0 when unknown).
	 *
	 * @param list<array<string, mixed>> $clips
	 */
	private function widestSource(array $clips, callable $resolver): int {
		$widest = 0;
		foreach ($clips as $clip) {
			$path = (string)$resolver((int)($clip['fileId'] ?? 0));
			if ($path === '' || !is_file($path)) {
				continue;
			}
			if (($clip['kind'] ?? 'image') === 'video') {
				$width = (int)($this->ffmpeg->probe($path)['width'] ?? 0);
			} else {
				$size = @getimagesize($path);
				$width = is_array($size) ? max((int)$size[0], (int)$size[1]) : 0;
			}
			$widest = max($widest, $width);
		}
		return $widest;
	}

	/**
	 * Progress callback that only fires when the whole percent changes (each
	 * call is a database write in the app).
	 */
	private function progressReporter(mixed $progress): callable {
		$last = -1;
		return static function (int $percent, string $stage) use ($progress, &$last): void {
			if (!is_callable($progress)) {
				return;
			}
			if ($percent === $last && $percent < 100) {
				return;
			}
			$last = $percent;
			$progress($percent, $stage);
		};
	}

	/**
	 * Turns `-progress pipe:1` output into percent and an ETA for the
	 * encode step that spans $from..$to percent.
	 */
	private function encodeProgress(callable $report, float $totalSec, int $from, int $to, float $startedAt): callable {
		return function (string $chunk) use ($report, $totalSec, $from, $to, $startedAt): void {
			if (!preg_match_all('/out_time_(?:us|ms)=(\d+)/', $chunk, $m) || $totalSec <= 0) {
				return;
			}
			$ratio = min(1.0, (float)end($m[1]) / 1000000 / $totalSec);
			if ($ratio <= 0.01) {
				return;
			}
			$elapsed = microtime(true) - $startedAt;
			$left = $elapsed * (1 - $ratio) / $ratio;
			$report((int)round($from + ($to - $from) * $ratio), 'encoding ' . (int)round($ratio * 100) . '%, about ' . $this->humanSeconds($left) . ' left');
		};
	}

	private function humanSeconds(float $seconds): string {
		$s = max(1, (int)round($seconds));
		return $s >= 90 ? (int)round($s / 60) . ' min' : $s . ' s';
	}

	public function renderTimelapse(array $plan, array $options): string {
		$this->deadline = microtime(true) + (int)($GLOBALS['CHRONOS_RENDER_TIMEOUT'] ?? 3600);
		$temps = [];
		try {
			return $this->renderTimelapseInner($plan, $options, $temps);
		} finally {
			$this->deadline = null;
			foreach ($temps as $temp) {
				@unlink($temp);
			}
		}
	}

	/**
	 * @param list<string> $temps
	 */
	private function renderTimelapseInner(array $plan, array $options, array &$temps): string {
		$outW = (int)($options['outW'] ?? 1080);
		$outH = (int)($options['outH'] ?? 1350);
		$fps = (int)($options['fps'] ?? FfmpegGraphBuilder::FPS);
		$holdMs = max(100, (int)($plan['holdMs'] ?? 400));
		$frames = $plan['frames'] ?? [];
		if ($frames === []) {
			throw new RenderException('Timelapse plan has no frames');
		}

		$workDir = $this->workDir($options);
		$output = (string)$options['outputPath'];
		$resolver = $options['resolve'];
		$report = $this->progressReporter($options['onProgress'] ?? null);

		$segments = [];
		$total = count($frames);
		foreach ($frames as $index => $frame) {
			$fileId = (int)($frame['fileId'] ?? 0);
			$path = (string)$resolver($fileId);
			if ($path === '' || !is_file($path)) {
				throw new RenderException('Timelapse source ' . $fileId . ' is not readable');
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
			$temps[] = $segment;
			$args = array_merge([
				$this->ffmpeg->ffmpeg(), '-y', '-nostdin', '-hide_banner', '-loglevel', 'error',
				'-loop', '1', '-framerate', (string)$fps,
				'-t', (string)round($duration, 3),
				'-i', $path,
				'-vf', $filter,
				'-an', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '18',
				'-r', (string)$fps, '-pix_fmt', 'yuv420p',
			], FfmpegGraphBuilder::ENCODER_COLOR_ARGS, [$segment]);
			$this->execute($args, $workDir . '/ffmpeg-frame-' . $index . '.log', 'timelapse frame ' . ($index + 1));
			$segments[] = $segment;
			if ($index % 10 === 0) {
				$report((int)round(($index + 1) / max(1, $total) * 85), 'frame ' . ($index + 1) . '/' . $total);
			}
		}

		$concatList = $workDir . '/frames.txt';
		$temps[] = $concatList;
		$lines = array_map(static fn (string $path): string => "file '" . str_replace("'", "'\\''", $path) . "'", $segments);
		file_put_contents($concatList, implode("\n", $lines) . "\n");

		$totalSec = $total * $holdMs / 1000;
		$music = (string)($options['musicPath'] ?? '');
		$audioFile = null;
		if ($music !== '' && is_file($music)) {
			try {
				$audioFile = $this->mixAudio($music, [], $totalSec, 0.0, 'mp4', $workDir, $temps);
			} catch (\Throwable $e) {
				$audioFile = null;
			}
		}
		$report(90, 'audio');

		$args = [
			$this->ffmpeg->ffmpeg(), '-y', '-nostdin', '-hide_banner', '-loglevel', 'error',
			'-f', 'concat', '-safe', '0', '-i', $concatList,
		];
		if ($audioFile !== null) {
			array_push($args, '-i', $audioFile, '-map', '0:v', '-map', '1:a', '-c', 'copy', '-t', $this->graph->num($totalSec), '-movflags', '+faststart');
		} else {
			array_push($args, '-c', 'copy', '-an', '-movflags', '+faststart');
		}
		$args[] = $output;
		$this->execute($args, $workDir . '/ffmpeg-timelapse.log', 'timelapse');

		$report(100, 'done');
		if (!is_file($output) || filesize($output) === 0) {
			throw new RenderException('ffmpeg produced no timelapse output');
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
		$frame = max(0, min($frames - 1, (int)round(($frames - 1) * $fraction)));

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
			$style,
			$this->displayAspect($path),
			$fps
		);

		$this->execute([
			$this->ffmpeg->ffmpeg(), '-y', '-nostdin', '-hide_banner', '-loglevel', 'error',
			'-framerate', (string)$fps,
			'-i', $path,
			'-vf', $filter . sprintf(',select=eq(n\\,%d)', $frame),
			'-frames:v', '1',
			$out,
		], dirname($out) . '/ffmpeg-still.log', 'still');

		return is_file($out) ? $out : null;
	}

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

	/**
	 * Seconds left in the render budget, capped at $cap. Every ffmpeg call
	 * gets what is left of the job timeout, so a render as a whole stays
	 * bounded, not just each step.
	 */
	private function remaining(int $cap = 3600): int {
		if ($this->deadline === null) {
			return $cap;
		}
		$left = (int)floor($this->deadline - microtime(true));
		if ($left < 5) {
			throw new RenderException('The render took longer than the allowed time and was stopped');
		}
		return min($cap, $left);
	}

	/**
	 * @param string[] $args
	 * @param callable(string): void|null $onStdout
	 */
	private function execute(array $args, string $logFile, string $step = 'render', ?callable $onStdout = null): void {
		$result = $this->ffmpeg->run($args, $this->remaining(), $onStdout);
		if ($result['code'] !== 0) {
			$stderr = trim($result['stderr']);
			@file_put_contents($logFile, $stderr);
			// the user sees a short, path-free line; the full tail goes to the server log
			$lines = array_values(array_filter(array_map('trim', explode("\n", $stderr)), static fn (string $l): bool => $l !== ''));
			$last = $lines === [] ? 'no error output' : (string)end($lines);
			throw new RenderException(
				'ffmpeg failed in step "' . $step . '": ' . mb_substr(RenderException::scrub($last), 0, 300),
				substr($stderr, -3000)
			);
		}
	}

	private function workDir(array $options): string {
		$dir = (string)($options['workDir'] ?? '');
		if ($dir === '') {
			$dir = sys_get_temp_dir() . '/chronos-render-' . bin2hex(random_bytes(6));
		}
		if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
			throw new RenderException('Cannot create render work directory');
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
		if (!$this->ffmpeg->hasFilter('drawtext')) {
			// minimal ffmpeg builds have no libfreetype: no titles beats no film
			return [];
		}
		// sizes follow a 16:9 frame of the same width, so a 9:16 film gets readable, not giant, text
		$r = $this->graph->referenceHeight($w, $h);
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
					$fontArg, $this->escapeFilterPath($file), (int)round($r * 0.075), (int)round($r * 0.02), $alpha
				);
				$line = trim((string)($overlay['subtitle'] ?? ''));
				if ($line !== '') {
					$sub = $workDir . '/text-' . ($n++) . '.txt';
					file_put_contents($sub, $line);
					$filters[] = sprintf(
						"drawtext=fontfile='%s':textfile='%s':fontcolor=white@0.7:fontsize=%d:x=(w-text_w)/2:y=h/2+%d:alpha='%s'",
						$fontArg, $this->escapeFilterPath($sub), (int)round($r * 0.03), (int)round($r * 0.05), $alpha
					);
				}
				continue;
			}
			if ($type === 'title') {
				$filters[] = sprintf(
					"drawtext=fontfile='%s':textfile='%s':fontcolor=white@0.97:fontsize='%s':x=(w-text_w)/2:y=(h-text_h)/2-%d:borderw=1:bordercolor=black@0.25:shadowcolor=black@0.6:shadowx=0:shadowy=4:alpha='%s'",
					$fontArg, $this->escapeFilterPath($file), $this->graph->pushInSize($this->titleSize($r, $w, $text), $start, $dur), (int)round($r * 0.04), $alpha
				);
				$subtitle = trim((string)($overlay['subtitle'] ?? ''));
				if ($subtitle !== '') {
					$sub = $workDir . '/text-' . ($n++) . '.txt';
					file_put_contents($sub, $subtitle);
					$filters[] = sprintf(
						"drawtext=fontfile='%s':textfile='%s':fontcolor=white@0.8:fontsize=%d:x=(w-text_w)/2:y=h/2+%d:shadowcolor=black@0.5:shadowx=0:shadowy=2:alpha='%s'",
						$fontArg, $this->escapeFilterPath($sub), (int)round($r * 0.038), (int)round($r * 0.07), $this->graph->fadeAlpha($start + 0.4, $dur - 0.4, 0.9)
					);
				}
			} else {
				$filters[] = sprintf(
					"drawtext=fontfile='%s':textfile='%s':fontcolor=white@0.9:fontsize=%d:x=%d:y=h-%d-text_h:shadowcolor=black@0.5:shadowx=0:shadowy=2:alpha='%s'",
					$fontArg, $this->escapeFilterPath($file), (int)round($r * 0.036), (int)round($w * 0.06), (int)round($this->graph->letterboxHeight((string)($storyboard['style'] ?? 'cinema'), $w, $h) + $r * 0.05), $alpha
				);
			}
		}
		return $filters;
	}

	/**
	 * Title font size: 12 % of the reference height, but small enough that
	 * the longest line still fits the width after the 9 % push-in.
	 */
	private function titleSize(int $reference, int $width, string $text): int {
		$base = (int)round($reference * 0.12);
		$chars = max(1, mb_strlen($text));
		$fit = (int)floor($width * 0.86 / ($chars * 0.62 * 1.09));
		return max(12, min($base, $fit));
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
				$this->ffmpeg->ffmpeg(), '-y', '-nostdin', '-hide_banner', '-loglevel', 'error',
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
