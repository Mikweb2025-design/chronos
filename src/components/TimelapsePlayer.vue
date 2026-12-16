<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="chronos-section">
		<div
			class="chronos-timelapse-stage"
			role="region"
			:aria-label="t('Timelapse preview')"
			tabindex="0"
			@keydown="onKeydown">
			<div>
				<canvas
					ref="canvas"
					:width="plan.canvas.w"
					:height="plan.canvas.h"
					aria-hidden="true" />
				<div class="chronos-timelapse-caption">
					<span>{{ currentFrame?.label ?? '' }}</span>
					<span>{{ currentFrame?.age ?? '' }}</span>
				</div>
			</div>
		</div>

		<div class="chronos-film-controls">
			<button
				type="button"
				class="chronos-button"
				:aria-label="playing ? t('Pause') : t('Play')"
				@click="toggle">
				<svg
					v-if="!playing"
					viewBox="0 0 24 24"
					width="18"
					height="18"
					fill="currentColor"
					aria-hidden="true"><path d="M8 5v14l11-7z" /></svg>
				<svg
					v-else
					viewBox="0 0 24 24"
					width="18"
					height="18"
					fill="currentColor"
					aria-hidden="true"><path d="M7 5h4v14H7zm6 0h4v14h-4z" /></svg>
				<span>{{ playing ? t('Pause') : t('Play') }}</span>
			</button>

			<span class="chronos-film-time" aria-hidden="true">{{ firstLabel }}</span>
			<div class="chronos-scrubber">
				<label class="chronos-sr-only" for="chronos-timelapse-seek">{{ t('Frame') }}</label>
				<input
					id="chronos-timelapse-seek"
					v-model.number="index"
					class="chronos-timelapse-scrubber"
					type="range"
					min="0"
					:max="Math.max(0, plan.frames.length - 1)"
					step="1"
					:style="{ '--chronos-progress': progressPct + '%' }"
					:aria-valuetext="t('Frame {a} of {b}', { a: index + 1, b: plan.frames.length })"
					@input="show(Number(($event.target as HTMLInputElement).value))">
			</div>
			<span class="chronos-film-time" aria-hidden="true">{{ lastLabel }}</span>

			<span class="chronos-status">{{ index + 1 }} / {{ plan.frames.length }}</span>

			<div class="chronos-field chronos-film-controls__speed">
				<label class="chronos-sr-only" for="chronos-timelapse-speed">{{ t('Speed') }}</label>
				<select id="chronos-timelapse-speed" v-model.number="speed" class="chronos-select">
					<option :value="0.5">
						0.5×
					</option>
					<option :value="1">
						1×
					</option>
					<option :value="2">
						2×
					</option>
					<option :value="4">
						4×
					</option>
				</select>
			</div>
			<button
				type="button"
				class="chronos-button chronos-button--ghost"
				:aria-pressed="loop"
				@click="loop = !loop">
				{{ loop ? t('Loop on') : t('Loop off') }}
			</button>
		</div>

		<p class="chronos-hint">
			{{ t('Faces are aligned by the eyes; frames with no usable face are skipped.') }}
			<span class="chronos-film-keys">{{ t('Keys: space play, arrows step, Home and End jump.') }}</span>
			<span v-if="plan.skipped > 0">{{ n('%n frame was skipped.', '%n frames were skipped.', plan.skipped) }}</span>
		</p>
	</div>
</template>

<script setup lang="ts">
import type { TimelapsePlan } from '@/types'

import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { frameUrl } from '@/api/client'
import { n, t } from '@/i18n'

const props = defineProps<{ plan: TimelapsePlan }>()
const canvas = ref<HTMLCanvasElement | null>(null)
const index = ref(0)
const playing = ref(false)
const speed = ref(1)
const loop = ref(false)
let timer: number | undefined
let previous = 0

const progressPct = computed(() => (props.plan.frames.length > 1 ? (index.value / (props.plan.frames.length - 1)) * 100 : 0))
const firstLabel = computed(() => props.plan.frames[0]?.label.slice(0, 7) ?? '')
const lastLabel = computed(() => props.plan.frames[props.plan.frames.length - 1]?.label.slice(0, 7) ?? '')
const currentFrame = computed(() => props.plan.frames[index.value] ?? null)

const images = new Map<number, HTMLImageElement>()

/**
 *
 * @param fileId
 */
function imageFor(fileId: number): HTMLImageElement {
	const cached = images.get(fileId)
	if (cached) {
		return cached
	}
	const image = new Image()
	image.decoding = 'async'
	image.src = frameUrl(fileId, 1080, 1350)
	image.onload = () => {
		if (props.plan.frames[index.value]?.fileId === fileId) {
			draw()
		}
	}
	images.set(fileId, image)
	return image
}

/**
 *
 * @param next
 */
function show(next: number): void {
	const clamped = Math.max(0, Math.min(props.plan.frames.length - 1, next))
	previous = index.value
	index.value = clamped
	draw(1)
}

/**
 *
 * @param mix
 */
function draw(mix = 0): void {
	const element = canvas.value
	const frame = props.plan.frames[index.value]
	if (!element || !frame) {
		return
	}
	const ctx = element.getContext('2d')
	if (!ctx) {
		return
	}
	const { width, height } = element
	ctx.fillStyle = '#0d0e15'
	ctx.fillRect(0, 0, width, height)

	const paint = (target: typeof frame): void => {
		const image = imageFor(target.fileId)
		if (!image.complete || image.naturalWidth === 0) {
			return
		}
		// the transform is in original pixels, the image is a smaller preview
		const sourceW = Number((target as { width?: number }).width) || image.naturalWidth
		const ratio = image.naturalWidth / sourceW
		const transform = target.transform ?? { cropX: 0, cropY: 0, cropW: sourceW, cropH: image.naturalHeight / ratio }
		const cropW = (transform.cropW > 1 ? transform.cropW : sourceW) * ratio
		const scale = width / cropW
		const dx = -transform.cropX * ratio * scale
		const dy = -transform.cropY * ratio * scale
		ctx.drawImage(image, dx, dy, image.naturalWidth * scale, image.naturalHeight * scale)
	}

	ctx.globalAlpha = 1
	const current = props.plan.frames[index.value]
	if (mix > 0 && previous !== index.value) {
		const old = props.plan.frames[previous]
		if (old) {
			ctx.globalAlpha = 1 - mix
			paint(old)
		}
	}
	ctx.globalAlpha = mix > 0 ? mix : 1
	paint(current)
	ctx.globalAlpha = 1
}

/**
 *
 */
function toggle(): void {
	if (playing.value) {
		pause()
		return
	}
	if (props.plan.frames.length < 2) {
		return
	}
	if (index.value >= props.plan.frames.length - 1) {
		show(0)
	}
	playing.value = true
	step()
}

/**
 *
 */
function step(): void {
	if (!playing.value) {
		return
	}
	const next = index.value + 1
	if (next >= props.plan.frames.length) {
		if (loop.value) {
			show(0)
			timer = window.setTimeout(step, Math.max(60, props.plan.holdMs / speed.value))
			return
		}
		pause()
		return
	}
	show(next)
	timer = window.setTimeout(step, Math.max(60, props.plan.holdMs / speed.value))
}

/**
 *
 */
function pause(): void {
	playing.value = false
	if (timer) {
		window.clearTimeout(timer)
		timer = undefined
	}
}

/**
 *
 * @param event
 */
function onKeydown(event: KeyboardEvent): void {
	if (event.key === ' ' || event.key === 'Enter') {
		event.preventDefault()
		toggle()
	} else if (event.key === 'ArrowRight') {
		event.preventDefault()
		show(index.value + 1)
	} else if (event.key === 'ArrowLeft') {
		event.preventDefault()
		show(index.value - 1)
	} else if (event.key === 'Home') {
		event.preventDefault()
		show(0)
	} else if (event.key === 'End') {
		event.preventDefault()
		show(props.plan.frames.length - 1)
	}
}

watch(() => props.plan, () => {
	pause()
	index.value = 0
	draw()
}, { deep: false })

onMounted(() => {
	props.plan.frames.slice(0, 6).forEach((frame) => imageFor(frame.fileId))
	draw()
})

onBeforeUnmount(() => {
	pause()
	images.clear()
})
</script>
