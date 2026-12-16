<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Render\FfmpegBinary;
use OCA\Chronos\Render\FfmpegGraphBuilder;
use OCA\Chronos\Render\LocalFfmpegRenderer;
use OCA\Chronos\Render\RenderException;
use PHPUnit\Framework\TestCase;

/**
 * Real renders with the ffmpeg on this machine: a few synthetic frames,
 * 6 seconds, checked with ffprobe and ffmpeg's own loudness meter. Skipped
 * cleanly when ffmpeg or ffprobe is missing.
 */
class FfmpegRenderIntegrationTest extends TestCase {
	/** one scratch folder for the whole class: the synthetic media is made once */
	private static string $shared = '';
	/** @var array<int, string>|null */
	private static ?array $media = null;
	private string $dir = '';
	private FfmpegBinary $ffmpeg;

	protected function setUp(): void {
		$this->ffmpeg = new FfmpegBinary('ffmpeg', 'ffprobe');
		if (!$this->ffmpeg->isAvailable()) {
			self::markTestSkipped('ffmpeg is not installed');
		}
		try {
			$probe = $this->ffmpeg->run(['ffprobe', '-version'], 5);
		} catch (\Throwable) {
			self::markTestSkipped('ffprobe is not installed');
		}
		if ($probe['code'] !== 0) {
			self::markTestSkipped('ffprobe is not installed');
		}
		foreach (['loudnorm', 'ebur128', 'perspective', 'xfade', 'sidechaincompress'] as $filter) {
			if (!$this->ffmpeg->hasFilter($filter)) {
				self::markTestSkipped('this ffmpeg build lacks the ' . $filter . ' filter');
			}
		}
		if (self::$shared === '') {
			self::$shared = sys_get_temp_dir() . '/chronos-it-' . bin2hex(random_bytes(5));
			mkdir(self::$shared, 0700, true);
		}
		$this->dir = self::$shared;
	}

	public static function tearDownAfterClass(): void {
		$dir = self::$shared;
		self::$shared = '';
		self::$media = null;
		if ($dir === '' || !is_dir($dir)) {
			return;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($items as $item) {
			$item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
		}
		@rmdir($dir);
	}

	/**
	 * @param string[] $args
	 */
	private function ff(array $args): void {
		$r = $this->ffmpeg->run(array_merge(['ffmpeg', '-y', '-nostdin', '-hide_banner', '-loglevel', 'error'], $args), 120);
		self::assertSame(0, $r['code'], 'ffmpeg ' . implode(' ', $args) . ': ' . $r['stderr']);
	}

	/**
	 * @return array<int, string> fileId => path
	 */
	private function media(): array {
		if (self::$media !== null) {
			return self::$media;
		}
		$d = $this->dir;
		$this->ff(['-f', 'lavfi', '-i', 'testsrc2=s=1600x900:d=1', '-frames:v', '1', $d . '/a.png']);
		$this->ff(['-f', 'lavfi', '-i', 'smptebars=s=1200x900:d=1', '-frames:v', '1', $d . '/b.png']);
		$this->ff(['-f', 'lavfi', '-i', 'testsrc=s=900x1200:d=1', '-frames:v', '1', $d . '/c.png']);
		// quiet on purpose (about -31 LUFS): the film must come out at -16
		$this->ff(['-f', 'lavfi', '-i', 'sine=f=330:d=8', '-af', 'volume=0.2', '-ac', '2', $d . '/music.wav']);
		$this->ff([
			'-f', 'lavfi', '-i', 'testsrc2=s=1280x720:r=30:d=3',
			'-f', 'lavfi', '-i', 'sine=f=600:d=3', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest', $d . '/clip.mp4',
		]);
		self::$media = [1 => $d . '/a.png', 2 => $d . '/b.png', 3 => $d . '/c.png', 4 => $d . '/clip.mp4'];
		return self::$media;
	}

	/**
	 * @param list<int> $fileIds
	 * @return array<string, mixed>
	 */
	private function storyboard(array $fileIds, int $slotMs = 2000): array {
		$clips = [];
		foreach ($fileIds as $i => $id) {
			$clips[] = [
				'id' => 'c' . $i,
				'fileId' => $id,
				'kind' => $id === 4 ? 'video' : 'image',
				'video' => $id === 4 ? ['sourceInMs' => 0] : null,
				'startMs' => $i * $slotMs,
				'durationMs' => $slotMs,
				'motion' => ['type' => 'kenburns', 'from' => ['x' => 0.4, 'y' => 0.5, 'scale' => 1.0], 'to' => ['x' => 0.6, 'y' => 0.45, 'scale' => 1.15], 'ease' => 'easeInOutCubic'],
				'transitionIn' => ['type' => $i === 0 ? 'cut' : 'crossfade', 'durationMs' => 600],
			];
		}
		return [
			'version' => 1,
			'canvas' => ['w' => 1920, 'h' => 1080, 'fps' => 30],
			'style' => 'cinema',
			'music' => ['trackId' => 'x', 'startMs' => 0, 'gainDb' => -6],
			'clips' => $clips,
			'overlays' => [],
			'grade' => ['lut' => null, 'grain' => 0, 'vignette' => 0.3, 'warmth' => 0],
		];
	}

	/**
	 * @param array<string, mixed> $storyboard
	 * @param array<string, mixed> $options
	 * @return array{path: string, log: list<string>}
	 */
	private function render(array $storyboard, array $options, string $name): array {
		$media = $this->media();
		$log = [];
		$work = $this->dir . '/work-' . $name;
		$out = $this->dir . '/' . $name . '.' . ($options['format'] ?? 'mp4');
		$renderer = new LocalFfmpegRenderer($this->ffmpeg, new FfmpegGraphBuilder());
		$renderer->renderFilm($storyboard, $options + [
			'outputPath' => $out,
			'workDir' => $work,
			'resolve' => static fn (int $id): string => $media[$id] ?? '',
			'burnOverlays' => false,
			'onLog' => static function (string $line) use (&$log): void {
				$log[] = $line;
			},
		]);
		self::assertFileExists($out);
		return ['path' => $out, 'log' => $log];
	}

	/**
	 * @return array{streams: list<array<string, mixed>>, format: array<string, mixed>}
	 */
	private function probe(string $file): array {
		$r = $this->ffmpeg->run(['ffprobe', '-v', 'error', '-show_streams', '-show_format', '-of', 'json', $file], 20);
		self::assertSame(0, $r['code']);
		$data = json_decode($r['stdout'], true);
		self::assertIsArray($data);
		return $data;
	}

	/**
	 * @param array{streams: list<array<string, mixed>>} $probe
	 * @return array<string, mixed>|null
	 */
	private function stream(array $probe, string $type): ?array {
		foreach ($probe['streams'] as $s) {
			if (($s['codec_type'] ?? '') === $type) {
				return $s;
			}
		}
		return null;
	}

	/**
	 * @return array{lufs: float, peak: float}
	 */
	private function loudness(string $file): array {
		$r = $this->ffmpeg->run(['ffmpeg', '-nostdin', '-hide_banner', '-nostats', '-i', $file, '-vn', '-af', 'ebur128=peak=true', '-f', 'null', '-'], 60);
		$summary = substr($r['stderr'], (int)strrpos($r['stderr'], 'Summary:'));
		self::assertSame(1, preg_match('/I:\s+(-?\d+(?:\.\d+)?) LUFS/', $summary, $i), $summary);
		self::assertSame(1, preg_match('/Peak:\s+(-?\d+(?:\.\d+)?) dBFS/', $summary, $p), $summary);
		return ['lufs' => (float)$i[1], 'peak' => (float)$p[1]];
	}

	public function testFilmHasTheRequestedSpecsAndNormalisedLoudness(): void {
		$result = $this->render($this->storyboard([1, 4, 2]), ['musicPath' => $this->dir . '/music.wav', 'quality' => 'standard'], 'std');
		$probe = $this->probe($result['path']);
		$video = $this->stream($probe, 'video');
		$audio = $this->stream($probe, 'audio');
		self::assertNotNull($video);
		self::assertNotNull($audio);

		self::assertSame('h264', $video['codec_name']);
		self::assertSame(1280, $video['width']);
		self::assertSame(720, $video['height']);
		self::assertSame('30/1', $video['r_frame_rate']);
		self::assertSame('yuv420p', $video['pix_fmt']);
		// colour is stated, not left to the player: Rec.709, limited range
		self::assertSame('bt709', $video['color_space'] ?? '');
		self::assertSame('bt709', $video['color_primaries'] ?? '');
		self::assertSame('bt709', $video['color_transfer'] ?? '');
		self::assertSame('tv', $video['color_range'] ?? '');
		self::assertSame('aac', $audio['codec_name']);
		self::assertSame('48000', (string)$audio['sample_rate']);
		self::assertSame(2, $audio['channels']);

		// 3 slots of 2 s
		self::assertEqualsWithDelta(6.0, (float)$probe['format']['duration'], 0.25);
		self::assertEqualsWithDelta(6.0, (float)($audio['duration'] ?? $probe['format']['duration']), 0.3);

		$loud = $this->loudness($result['path']);
		self::assertEqualsWithDelta(-16.0, $loud['lufs'], 2.0, 'integrated loudness');
		self::assertLessThan(-0.3, $loud['peak'], 'no clipping');
	}

	public function testClassicDefaultsAreUnchanged(): void {
		// no quality/aspect/fps options: the storyboard canvas, 30 fps, high encoder settings
		$result = $this->render($this->storyboard([1, 3], 1500), [], 'classic');
		$probe = $this->probe($result['path']);
		$video = $this->stream($probe, 'video');
		self::assertNotNull($video);
		self::assertSame(1920, $video['width']);
		self::assertSame(1080, $video['height']);
		self::assertSame('30/1', $video['r_frame_rate']);
		self::assertSame('yuv420p', $video['pix_fmt']);
		self::assertNull($this->stream($probe, 'audio'), 'no music chosen: no audio stream, and no crash');
		self::assertEqualsWithDelta(3.0, (float)$probe['format']['duration'], 0.25);
		self::assertSame([], $result['log']);
	}

	public function testVerticalSixtyFpsAndGrain(): void {
		$result = $this->render($this->storyboard([2, 3], 1500), ['quality' => 'standard', 'aspect' => '9:16', 'fps' => 60, 'grain' => true], 'vertical');
		$video = $this->stream($this->probe($result['path']), 'video');
		self::assertNotNull($video);
		self::assertSame(720, $video['width']);
		self::assertSame(1280, $video['height']);
		self::assertSame('60/1', $video['r_frame_rate']);
		self::assertSame('yuv420p', $video['pix_fmt']);
	}

	public function testSquareWebm(): void {
		$result = $this->render($this->storyboard([1, 2], 1500), ['quality' => 'standard', 'aspect' => '1:1', 'format' => 'webm', 'musicPath' => $this->dir . '/music.wav'], 'square');
		$probe = $this->probe($result['path']);
		$video = $this->stream($probe, 'video');
		$audio = $this->stream($probe, 'audio');
		self::assertNotNull($video);
		self::assertNotNull($audio);
		self::assertSame('vp9', $video['codec_name']);
		self::assertSame(720, $video['width']);
		self::assertSame(720, $video['height']);
		self::assertSame('opus', $audio['codec_name']);
		self::assertEqualsWithDelta(-16.0, $this->loudness($result['path'])['lufs'], 2.0);
	}

	public function testBrokenMusicFileCostsTheSoundNotTheFilm(): void {
		file_put_contents($this->dir . '/broken.mp3', 'this is not audio');
		$result = $this->render($this->storyboard([1, 2], 1500), ['quality' => 'standard', 'musicPath' => $this->dir . '/broken.mp3'], 'broken');
		$probe = $this->probe($result['path']);
		self::assertNotNull($this->stream($probe, 'video'));
		self::assertNull($this->stream($probe, 'audio'));
		self::assertNotSame([], $result['log'], 'the failure is reported to the log');
		foreach ($result['log'] as $line) {
			self::assertStringNotContainsString($this->dir, $line);
		}
	}

	public function testUltraFallsBackToHighWhenTheSourcesAreSmall(): void {
		// 1600 px sources cannot carry 4K: no wasted encode, and the log says so
		$result = $this->render($this->storyboard([1, 2], 1200), ['quality' => 'ultra', 'fps' => 30], 'ultra');
		$video = $this->stream($this->probe($result['path']), 'video');
		self::assertNotNull($video);
		self::assertSame(1920, $video['width']);
		self::assertSame(1080, $video['height']);
		self::assertStringContainsString('sources too small', implode(' ', $result['log']));
	}

	public function testFailureMessageHasNoPathsButTheLogDetailDoes(): void {
		file_put_contents($this->dir . '/broken.png', 'not an image at all');
		$renderer = new LocalFfmpegRenderer($this->ffmpeg, new FfmpegGraphBuilder());
		$broken = $this->dir . '/broken.png';
		try {
			$renderer->renderFilm($this->storyboard([1]), [
				'outputPath' => $this->dir . '/never.mp4',
				'workDir' => $this->dir . '/work-fail',
				'resolve' => static fn (int $id): string => $broken,
				'quality' => 'standard',
			]);
			self::fail('a broken picture must fail the render');
		} catch (RenderException $e) {
			self::assertStringContainsString('clip 1 of 1', $e->getMessage());
			self::assertStringNotContainsString($this->dir, $e->getMessage());
			self::assertStringNotContainsString('/tmp/', $e->getMessage());
			self::assertNotSame('', $e->detail());
		}
		self::assertFileDoesNotExist($this->dir . '/never.mp4');
	}

	public function testRenderLeavesNoIntermediateFilesBehind(): void {
		$this->render($this->storyboard([1, 2], 1200), ['quality' => 'standard', 'musicPath' => $this->dir . '/music.wav'], 'clean');
		$left = array_map('basename', glob($this->dir . '/work-clean/*') ?: []);
		foreach ($left as $file) {
			self::assertDoesNotMatchRegularExpression('/\.(mp4|wav|m4a|opus)$/', $file, 'leftover ' . $file);
		}
	}

	public function testKenBurnsGlidesWithoutJitter(): void {
		$this->ff([
			'-f', 'lavfi', '-i', "color=c=black:s=1920x1080,format=gray,geq=lum='255*exp(-(pow(X-1056\\,2)+pow(Y-540\\,2))/(2*30*30))'",
			'-frames:v', '1', $this->dir . '/blob.png',
		]);
		$motion = ['from' => ['x' => 0.4, 'y' => 0.5, 'scale' => 1.0], 'to' => ['x' => 0.6, 'y' => 0.45, 'scale' => 1.18]];
		$frames = 60;
		$builder = new FfmpegGraphBuilder();

		$new = $builder->imageClipFilter($motion, 960, 540, $frames, 2.0, 'energy');
		$den = $frames - 1;
		$e = sprintf('(((on/%1$d)*(on/%1$d))*(3-2*(on/%1$d)))', $den);
		// what shipped before: zoompan on a 2x picture (integer crop rounding)
		$legacy = sprintf(
			"scale=1920:1080:force_original_aspect_ratio=increase:flags=lanczos,crop=1920:1080,zoompan=z='1+(0.18)*%1\$s':x='(iw-iw/zoom)*(0.4+(0.2)*%1\$s)':y='(ih-ih/zoom)*(0.5+(-0.05)*%1\$s)':d=%2\$d:s=960x540:fps=30,format=yuv420p",
			$e,
			$frames
		);

		$newJitter = $this->jitter($new, $frames, true);
		$legacyJitter = $this->jitter($legacy, $frames, false);
		// px per frame^2 of unexplained wobble in the centre of the blob
		self::assertLessThan(0.1, $newJitter, 'new filter jitter');
		self::assertLessThan($legacyJitter / 3, $newJitter, 'at least three times smoother than zoompan (' . round($legacyJitter, 3) . ' px)');
	}

	/**
	 * Largest second difference of the blob centre, minus nothing: the true
	 * path is a smoothstep, whose own curvature is well below 0.1 px per
	 * frame squared at this size, so what exceeds that is stepping.
	 */
	private function jitter(string $filter, int $frames, bool $loop): float {
		$raw = $this->dir . '/blob-' . ($loop ? 'new' : 'old') . '.gray';
		$args = [];
		if ($loop) {
			array_push($args, '-framerate', '30');
		}
		array_push($args, '-i', $this->dir . '/blob.png', '-vf', $filter . ',format=gray', '-frames:v', (string)$frames, '-f', 'rawvideo', '-pix_fmt', 'gray', $raw);
		$this->ff($args);
		$w = 960;
		$h = 540;
		$data = (string)file_get_contents($raw);
		self::assertSame($w * $h * $frames, strlen($data), 'frame count');
		$centres = [];
		for ($f = 0; $f < $frames; $f++) {
			$sum = 0.0;
			$sx = 0.0;
			$sy = 0.0;
			$offset = $f * $w * $h;
			for ($y = 0; $y < $h; $y++) {
				$row = substr($data, $offset + $y * $w, $w);
				foreach (unpack('C*', $row) ?: [] as $x => $v) {
					if ($v > 12) {
						$sum += $v;
						$sx += $v * ($x - 1);
						$sy += $v * $y;
					}
				}
			}
			self::assertGreaterThan(0.0, $sum, 'blob visible in frame ' . $f);
			$centres[] = [$sx / $sum, $sy / $sum];
		}
		$worst = 0.0;
		for ($i = 1; $i < $frames - 1; $i++) {
			foreach ([0, 1] as $axis) {
				$worst = max($worst, abs($centres[$i - 1][$axis] - 2 * $centres[$i][$axis] + $centres[$i + 1][$axis]));
			}
		}
		return $worst;
	}

	public function testMusicDucksUnderTheClipSoundAndRecovers(): void {
		$this->ff(['-f', 'lavfi', '-i', 'sine=f=1000:d=3', $this->dir . '/voice.wav']);
		$this->ff(['-f', 'lavfi', '-i', 'sine=f=440:d=9', $this->dir . '/bed.wav']);
		$builder = new FfmpegGraphBuilder();
		$mix = $builder->audioMixGraph(1, [['index' => 0, 'offset' => 3.0, 'duration' => 3.0]], 9.0, 0.0);
		self::assertNotNull($mix);
		$graphFile = $this->dir . '/audio.txt';
		file_put_contents($graphFile, implode(";\n", $mix['graph']));
		$this->ff(array_merge(
			['-i', $this->dir . '/voice.wav', '-i', $this->dir . '/bed.wav'],
			$this->ffmpeg->filterGraphArgs($graphFile),
			['-map', '[' . $mix['label'] . ']', '-t', '9', $this->dir . '/mixed.wav']
		));
		$level = function (float $from, float $to): float {
			$r = $this->ffmpeg->run(['ffmpeg', '-nostdin', '-hide_banner', '-nostats', '-ss', (string)$from, '-t', (string)($to - $from), '-i', $this->dir . '/mixed.wav', '-af', 'bandpass=f=440:width_type=h:w=50,volumedetect', '-f', 'null', '-'], 30);
			self::assertSame(1, preg_match('/mean_volume:\s+(-?\d+(?:\.\d+)?) dB/', $r['stderr'], $m), $r['stderr']);
			return (float)$m[1];
		};
		$before = $level(1.8, 2.8);
		$during = $level(4.0, 5.5);
		$after = $level(6.9, 7.4);
		self::assertLessThan($before - 5.0, $during, 'music is at least 5 dB down while the clip plays');
		self::assertEqualsWithDelta($before, $after, 2.0, 'and comes back afterwards');
		// the clip sound itself is not ducked
		$r = $this->ffmpeg->run(['ffmpeg', '-nostdin', '-hide_banner', '-nostats', '-ss', '4', '-t', '1.5', '-i', $this->dir . '/mixed.wav', '-af', 'bandpass=f=1000:width_type=h:w=50,volumedetect', '-f', 'null', '-'], 30);
		self::assertSame(1, preg_match('/mean_volume:\s+(-?\d+(?:\.\d+)?) dB/', $r['stderr'], $m));
		self::assertGreaterThan(-40.0, (float)$m[1]);
	}
}
