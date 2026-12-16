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
				class="chronos-button chronos-film-controls__play"
				:aria-label="playing ? t('Pause') : t('Play')"
				:title="t('Play / pause (space)')"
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

			<span class="chronos-film-time" aria-hidden="true">{{ format(currentMs) }}</span>
			<div class="chronos-scrubber">
				<div class="chronos-scrubber__ticks" aria-hidden="true">
					<span
						v-for="tick in clipTicks"
						:key="'c' + tick.ms"
						class="chronos-scrubber__tick"
						:style="{ left: tick.pct + '%' }" />
					<span
						v-for="tick in chapterTicks"
						:key="'h' + tick.ms"
						class="chronos-scrubber__tick chronos-scrubber__tick--chapter"
						:title="tick.text"
						:style="{ left: tick.pct + '%' }" />
				</div>
				<label class="chronos-sr-only" for="chronos-seek">{{ t('Position in the film') }}</label>
				<input
					id="chronos-seek"
					type="range"
					min="0"
					:max="durationMs"
					step="50"
					:value="currentMs"
					:style="{ '--chronos-progress': progressPct + '%' }"
					:aria-valuetext="timeLabel"
					@input="seek(Number(($event.target as HTMLInputElement).value))">
			</div>
			<span class="chronos-film-time" aria-hidden="true">{{ format(durationMs) }}</span>

			<button
				v-if="track"
				type="button"
				class="chronos-button chronos-button--ghost"
				:aria-pressed="soundOn"
				:title="t('Sound (M)')"
				@click="toggleSound">
				{{ soundOn ? t('Sound on') : t('Sound off') }}
			</button>
			<button
				v-if="canFullscreen"
				type="button"
				class="chronos-button chronos-button--ghost"
				:aria-pressed="fullscreen"
				:title="t('Fullscreen (F)')"
				@click="toggleFullscreen">
				{{ fullscreen ? t('Exit fullscreen') : t('Fullscreen') }}
			</button>
			<span v-if="reduced.active()" class="chronos-chip">{{ t('Reduced motion') }}</span>
		</div>
		<p class="chronos-sr-only" aria-live="polite">
			{{ playing ? '' : timeLabel }}
		</p>
		<p class="chronos-hint">
			{{ t('This is the same storyboard the server renders: what you see here is what the film becomes.') }}
			<span class="chronos-film-keys">{{ t('Keys: space play, arrows seek, F fullscreen, M sound.') }}</span>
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

const props = withDefaults(defineProps<{ storyboard: Storyboard, autoplay?: boolean, preserveTime?: boolean }>(), { autoplay: false, preserveTime: false })
const app = useAppStore()
const reduced = useReducedMotion()
const canvas = ref<HTMLCanvasElement | null>(null)
const stage = ref<HTMLElement | null>(null)
const playing = ref(false)
const currentMs = ref(0)
const soundOn = ref(false)
const fullscreen = ref(false)
const canFullscreen = typeof document !== 'undefined' && document.fullscreenEnabled === true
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

const progressPct = computed(() => (durationMs.value > 0 ? Math.min(100, (currentMs.value / durationMs.value) * 100) : 0))

const clipTicks = computed(() => {
	const total = durationMs.value
	return total > 0 ? props.storyboard.clips.slice(1).map((clip) => ({ ms: clip.startMs, pct: (clip.startMs / total) * 100 })) : []
})

const chapterTicks = computed(() => {
	const total = durationMs.value
	return total > 0
		? props.storyboard.overlays.filter((overlay) => overlay.type === 'chapter').map((overlay) => ({ ms: overlay.startMs, text: overlay.text, pct: Math.min(100, (overlay.startMs / total) * 100) }))
		: []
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
	if (event.altKey || event.ctrlKey || event.metaKey) {
		return
	}
	const key = event.key.toLowerCase()
	if (key === ' ' || key === 'k' || key === 'enter') {
		event.preventDefault()
		toggle()
	} else if (key === 'arrowright' || key === 'l') {
		event.preventDefault()
		seek(currentMs.value + (event.shiftKey ? 5000 : 1000))
	} else if (key === 'arrowleft' || key === 'j') {
		event.preventDefault()
		seek(currentMs.value - (event.shiftKey ? 5000 : 1000))
	} else if (key === 'home') {
		event.preventDefault()
		seek(0)
	} else if (key === 'end') {
		event.preventDefault()
		seek(durationMs.value)
	} else if (key === 'f') {
		event.preventDefault()
		void toggleFullscreen()
	} else if (key === 'm' && track.value) {
		event.preventDefault()
		toggleSound()
	}
}

/**
 *
 */
async function toggleFullscreen(): Promise<void> {
	if (!stage.value) {
		return
	}
	try {
		if (document.fullscreenElement) {
			await document.exitFullscreen()
		} else {
			await stage.value.requestFullscreen()
		}
	} catch {
		// fullscreen can be blocked by the browser: nothing to do
	}
}

/**
 *
 */
function onFullscreenChange(): void {
	fullscreen.value = document.fullscreenElement === stage.value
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
		const resume = props.preserveTime ? Math.min(currentMs.value, durationMs.value) : 0
		pause()
		currentMs.value = resume
		compositor.setStoryboard(storyboard)
		compositor.setReducedMotion(reduced.active())
		if (resume > 0) {
			compositor.setTime(resume)
		}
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
	document.addEventListener('fullscreenchange', onFullscreenChange)
})

onBeforeUnmount(() => {
	document.removeEventListener('fullscreenchange', onFullscreenChange)
	pause()
	compositor?.destroy()
	compositor = null
	if (audio) {
		audio.src = ''
		audio = null
	}
})

defineExpose({ toggle, seek, pause })
</script>
