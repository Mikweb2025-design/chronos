<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Render;

/**
 * The one contract every renderer implements. The local ffmpeg binary and the
 * optional AppAPI ExApp both receive the same validated storyboard, so a film
 * looks identical whichever engine produced it.
 */
interface RendererInterface {
	/** Stable identifier, used in logs and the capabilities endpoint. */
	public function id(): string;

	public function supports(string $format): bool;

	/**
	 * Render a film storyboard to a local file.
	 *
	 * @param array<string, mixed> $storyboard validated storyboard v1
	 * @param array<string, mixed> $options canvas overrides, font path, music path, progress callback
	 * @return string path to the produced file
	 */
	public function renderFilm(array $storyboard, array $options): string;

	/**
	 * Render a face aligned timelapse.
	 *
	 * @param array<string, mixed> $plan timelapse plan (frames with transforms)
	 * @param array<string, mixed> $options
	 * @return string path to the produced file
	 */
	public function renderTimelapse(array $plan, array $options): string;

	/**
	 * True when this renderer can extract an aligned still for the studio
	 * preview server side (used for the SSIM comparison test).
	 */
	public function renderStill(array $clip, array $options): ?string;
}
