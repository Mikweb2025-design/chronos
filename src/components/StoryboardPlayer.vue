<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="chronos-section">
		<div
			ref="stage"
			class="chronos-film-stage"
			tabindex="0"
			role="region"
			:aria-label="t('Film preview')"
			@keydown="onKeydown">
			<canvas
				ref="canvas"
				width="1920"
				height="1080"
				aria-hidden="true" />
			<div class="chronos-film-overlay" aria-live="polite">
				<Transition name="chronos-fade">
					<div v-if="activeOverlay" :key="activeOverlay.startMs">
						<h2>{{ activeOverlay.text }}</h2>
						<p v-if="activeOverlay.subtitle">
							{{ activeOverlay.subtitle }}
						</p>
					</div>
				</Transition>
			</div>
			<p v-if="!storyboard.clips.length" class="chronos-film-overlay">
				{{ t('No photos matched this film. Try another period or folder.') }}
			</p>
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

			<label class="chronos-sr-only" for="chronos-seek">{{ t('Position in the film') }}</label>
			<input
				id="chronos-seek"
				type="range"
				min="0"
				:max="durationMs"
				step="50"
				:value="currentMs"
				:aria-valuetext="timeLabel"
				@input="seek(Number(($event.target as HTMLInputElement).value))">

			<span class="chronos-status">{{ timeLabel }}</span>

			<button
				v-if="track"
				type="button"
				class="chronos-button chronos-button--ghost"
				:aria-pressed="soundOn"
				@click="toggleSound">
				{{ soundOn ? t('Sound on') : t('Sound off') }}
			</button>
			<span v-if="reduced.active()" class="chronos-chip">{{ t('Reduced motion') }}</span>
		</div>
		<p class="chronos-hint">
			{{ t('This is the same storyboard the server renders: what you see here is what the film becomes.') }}
		</p>
	</div>
</template>

<script setup lang="ts">
import type { Storyboard } from '@/types'

import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { fileUrl, musicUrl } from '@/api/client'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { t } from '@/i18n'
import { useAppStore } from '@/stores/app'
import { FilmCompositor } from '@/webgl/Compositor'

const props = withDefaults(defineProps<{ storyboard: Storyboard, autoplay?: boolean }>(), { autoplay: false })
const app = useAppStore()
const reduced = useReducedMotion()
const canvas = ref<HTMLCanvasElement | null>(null)
const stage = ref<HTMLElement | null>(null)
const playing = ref(false)
const currentMs = ref(0)
const soundOn = ref(false)
let compositor: FilmCompositor | null = null
let audio: HTMLAudioElement | null = null

const durationMs = computed(() => {
	const clips = props.storyboard.clips
	if (!clips.length) {
		return 0
	}
	const last = clips[clips.length - 1]
	return last.startMs + last.durationMs
})

const activeOverlay = computed(() => {
	return props.storyboard.overlays.find((overlay) => currentMs.value >= overlay.startMs && currentMs.value < overlay.startMs + overlay.durationMs) ?? null
})

const track = computed(() => {
	const id = props.storyboard.music?.trackId
	if (!id) {
		return null
	}
	return app.tracks.find((item) => item.id === id) ?? null
})

const timeLabel = computed(() => `${format(currentMs.value)} / ${format(durationMs.value)}`)

/**
 *
 * @param ms
 */
function format(ms: number): string {
	const total = Math.max(0, Math.round(ms / 1000))
	const minutes = Math.floor(total / 60)
	const seconds = String(total % 60).padStart(2, '0')
	return `${minutes}:${seconds}`
}

/**
 *
 */
function toggle(): void {
	if (!compositor) {
		return
	}
	if (playing.value) {
		pause()
	} else {
		if (currentMs.value >= durationMs.value) {
			currentMs.value = 0
		}
		playing.value = true
		compositor.play(currentMs.value)
		syncAudio(true)
	}
}

/**
 *
 */
function pause(): void {
	playing.value = false
	compositor?.pause()
	audio?.pause()
}

/**
 *
 * @param ms
 */
function seek(ms: number): void {
	currentMs.value = Math.min(durationMs.value, Math.max(0, ms))
	compositor?.setTime(currentMs.value)
	if (playing.value) {
		compositor?.play(currentMs.value)
		syncAudio(true)
	} else {
		syncAudio(false)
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
		seek(currentMs.value + 1000)
	} else if (event.key === 'ArrowLeft') {
		event.preventDefault()
		seek(currentMs.value - 1000)
	}
}

/**
 *
 */
function toggleSound(): void {
	soundOn.value = !soundOn.value
	if (soundOn.value && playing.value) {
		syncAudio(true)
	} else {
		audio?.pause()
	}
}

/**
 *
 * @param play
 */
function syncAudio(play: boolean): void {
	const music = props.storyboard.music
	if (!track.value || !music) {
		return
	}
	if (!audio) {
		audio = new Audio(track.value.fileId ? fileUrl(track.value.fileId) : musicUrl(track.value.file))
		audio.preload = 'auto'
		audio.loop = false
	}
	if (!soundOn.value) {
		audio.pause()
		return
	}
	audio.volume = Math.min(1, Math.max(0, Math.pow(10, (music.gainDb ?? -3) / 20)))
	const target = (music.startMs + currentMs.value) / 1000
	if (Math.abs(audio.currentTime - target) > 0.35) {
		audio.currentTime = target
	}
	if (play) {
		void audio.play().catch(() => {
			soundOn.value = false
		})
	}
}

watch(() => props.storyboard, (storyboard) => {
	if (compositor && storyboard) {
		pause()
		currentMs.value = 0
		compositor.setStoryboard(storyboard)
		compositor.setReducedMotion(reduced.active())
		if (props.autoplay && !reduced.active()) {
			toggle()
		}
	}
}, { deep: false })

onMounted(() => {
	if (!canvas.value) {
		return
	}
	compositor = new FilmCompositor(canvas.value)
	compositor.setReducedMotion(reduced.active())
	compositor.setHandlers({
		onTime: (ms) => {
			currentMs.value = ms
		},
		onEnd: () => {
			playing.value = false
			audio?.pause()
		},
	})
	compositor.setStoryboard(props.storyboard)
})

onBeforeUnmount(() => {
	pause()
	compositor?.destroy()
	compositor = null
	if (audio) {
		audio.src = ''
		audio = null
	}
})

defineExpose({ toggle, seek })
</script>
