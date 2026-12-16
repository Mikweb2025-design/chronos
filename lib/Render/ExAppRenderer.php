<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Render;

use OCA\Chronos\Service\SettingsService;
use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Optional AppAPI / HaRP renderer.
 *
 * The ExApp receives the same storyboard JSON, resolves file ids through the
 * AppAPI file API and returns a finished file. Nothing here is required for the
 * app to work: if the container is missing, LocalFfmpegRenderer takes over.
 */
class ExAppRenderer implements RendererInterface {
	public function __construct(
		private SettingsService $settings,
		private IClientService $clientService,
		private LoggerInterface $logger,
	) {
	}

	public function id(): string {
		return 'exapp-chronos-engine';
	}

	public function supports(string $format): bool {
		return in_array($format, ['mp4', 'webm', 'gif'], true);
	}

	public function isAvailable(): bool {
		$url = $this->settings->getExAppUrl();
		if ($url === '' || !str_starts_with($url, 'http')) {
			return false;
		}
		try {
			$response = $this->client()->get($url . '/heartbeat', ['timeout' => 3, 'connect_timeout' => 2]);
			return $response->getStatusCode() === 200;
		} catch (\Throwable $e) {
			$this->logger->debug('Chronos: ExApp heartbeat failed: ' . $e->getMessage());
			return false;
		}
	}

	public function renderFilm(array $storyboard, array $options): string {
		return $this->render('/v1/render/film', [
			'storyboard' => $storyboard,
			'options' => $this->clientOptions($options),
		], (string)$options['outputPath']);
	}

	public function renderTimelapse(array $plan, array $options): string {
		return $this->render('/v1/render/timelapse', [
			'plan' => $plan,
			'options' => $this->clientOptions($options),
		], (string)$options['outputPath']);
	}

	public function renderStill(array $clip, array $options): ?string {
		try {
			return $this->render('/v1/render/still', [
				'clip' => $clip,
				'options' => $this->clientOptions($options),
			], (string)$options['outputPath'], 120);
		} catch (\Throwable $e) {
			$this->logger->debug('Chronos: ExApp still failed: ' . $e->getMessage());
			return null;
		}
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	private function render(string $endpoint, array $payload, string $outputPath, int $timeout = 3600): string {
		$url = $this->settings->getExAppUrl();
		if ($url === '') {
			throw new RuntimeException('No ExApp configured');
		}

		$response = $this->client()->post($url . $endpoint, [
			'body' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
			'headers' => array_merge(
				['Content-Type' => 'application/json', 'Accept' => 'video/mp4,application/octet-stream'],
				$this->authHeaders()
			),
			'timeout' => $timeout,
			'connect_timeout' => 5,
			'nextcloud' => ['allow_local_address' => true],
		]);

		if ($response->getStatusCode() >= 300) {
			throw new RuntimeException('ExApp render failed with HTTP ' . $response->getStatusCode());
		}

		$body = $response->getBody();
		$dir = dirname($outputPath);
		if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
			throw new RuntimeException('Cannot create output directory');
		}
		if (is_resource($body)) {
			$out = fopen($outputPath, 'w+b');
			if (!is_resource($out)) {
				fclose($body);
				throw new RuntimeException('Cannot write ExApp output');
			}
			stream_copy_to_stream($body, $out);
			fclose($body);
			fclose($out);
		} elseif (file_put_contents($outputPath, (string)$body) === false) {
			throw new RuntimeException('Cannot write ExApp output');
		}
		if (filesize($outputPath) === 0) {
			throw new RuntimeException('ExApp returned an empty file');
		}
		return $outputPath;
	}

	/**
	 * @param array<string, mixed> $options
	 * @return array<string, mixed>
	 */
	private function clientOptions(array $options): array {
		// optional render options are only sent when the user chose them
		$extra = array_filter(
			array_intersect_key($options, array_flip(['quality', 'aspect', 'grain'])),
			static fn ($value): bool => $value !== null && $value !== ''
		);
		return $extra + [
			'canvas' => $options['canvas'] ?? null,
			'style' => $options['style'] ?? 'cinema',
			'format' => $options['format'] ?? 'mp4',
			'fps' => $options['fps'] ?? 30,
			'music' => $options['music'] ?? null,
			'fileIds' => $options['fileIds'] ?? [],
		];
	}

	/**
	 * @return array<string, string>
	 */
	private function authHeaders(): array {
		$token = $this->settings->getExAppToken();
		return $token !== '' ? ['Authorization' => 'Bearer ' . $token] : [];
	}

	private function client(): \OCP\Http\Client\IClient {
		return $this->clientService->newClient();
	}
}
