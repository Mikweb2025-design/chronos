<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="chronos-editor" @keydown="onKeydown">
		<StoryboardPlayer
			ref="player"
			:storyboard="board"
			preserveTime />

		<section class="chronos-editor__panel" :aria-label="t('Film editor')">
			<header class="chronos-editor__bar">
				<div class="chronos-editor__headline">
					<h3>{{ t('Edit the storyboard') }}</h3>
					<span class="chronos-status">
						{{ n('%n clip', '%n clips', board.clips.length) }} · {{ formatTotal(total) }}
					</span>
					<span v-if="dirty" class="chronos-chip chronos-chip--warn">{{ t('Unsaved changes') }}</span>
				</div>
				<div class="chronos-editor__undo" role="group" :aria-label="t('History')">
					<button
						type="button"
						class="chronos-button chronos-button--ghost"
						:disabled="!history.canUndo"
						:title="t('Undo (Ctrl+Z)')"
						@click="undo">
						<svg
							viewBox="0 0 24 24"
							width="16"
							height="16"
							fill="none"
							stroke="currentColor"
							stroke-width="2"
							stroke-linecap="round"
							stroke-linejoin="round"
							aria-hidden="true"><path d="M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3" /></svg>
						{{ t('Undo') }}
					</button>
					<button
						type="button"
						class="chronos-button chronos-button--ghost"
						:disabled="!history.canRedo"
						:title="t('Redo (Ctrl+Shift+Z)')"
						@click="redo">
						{{ t('Redo') }}
						<svg
							viewBox="0 0 24 24"
							width="16"
							height="16"
							fill="none"
							stroke="currentColor"
							stroke-width="2"
							stroke-linecap="round"
							stroke-linejoin="round"
							aria-hidden="true"><path d="m15 14 5-5-5-5M20 9H10a6 6 0 0 0 0 12h3" /></svg>
					</button>
				</div>
			</header>

			<p class="chronos-hint">
				{{ t('Drag the pictures to reorder them, or use the arrow buttons. Click a picture to jump to it in the preview.') }}
			</p>

			<ol
				ref="strip"
				class="chronos-strip"
				:aria-label="t('Clips in the film')"
				@dragover.prevent>
				<li
					v-for="(clip, index) in board.clips"
					:key="clip.id"
					class="chronos-strip__item"
					:class="{
						'is-selected': index === selected,
						'is-dragging': dragFrom === index,
						'is-drop-before': dropAt === index && dragFrom !== null && dragFrom > index,
						'is-drop-after': dropAt === index && dragFrom !== null && dragFrom < index,
					}"
					draggable="true"
					@dragstart="onDragStart($event, index)"
					@dragover.prevent="onDragOver(index)"
					@drop.prevent="onDrop(index)"
					@dragend="endDrag">
					<button
						type="button"
						class="chronos-strip__thumb"
						:aria-label="clipLabel(clip, index)"
						:aria-current="index === selected ? 'true' : undefined"
						:data-index="index"
						@click="select(index, true)"
						@keydown="onThumbKey($event, index)">
						<img
							:src="frameUrl(clip.fileId, 320, 220)"
							:alt="clip.alt || ''"
							loading="lazy"
							draggable="false"
							width="160"
							height="110">
						<span class="chronos-strip__index">{{ index + 1 }}</span>
						<span v-if="clip.kind === 'video'" class="chronos-strip__badge">{{ t('Video') }}</span>
						<span class="chronos-strip__duration">{{ seconds(clip.durationMs) }} s</span>
					</button>
				</li>
			</ol>

			<div
				v-if="current"
				class="chronos-editor__inspector"
				role="group"
				:aria-label="t('Selected clip')">
				<strong class="chronos-editor__which">{{ t('Clip %s of %s', { s: [selected + 1, board.clips.length] }) }}</strong>
				<div class="chronos-editor__tools">
					<button
						type="button"
						class="chronos-button chronos-button--ghost"
						:disabled="selected === 0"
						@click="moveSelected(-1)">
						<span aria-hidden="true">←</span> {{ t('Move earlier') }}
					</button>
					<button
						type="button"
						class="chronos-button chronos-button--ghost"
						:disabled="selected >= board.clips.length - 1"
						@click="moveSelected(1)">
						{{ t('Move later') }} <span aria-hidden="true">→</span>
					</button>

					<div class="chronos-stepper" role="group" :aria-label="t('Duration of this clip')">
						<button
							type="button"
							class="chronos-button chronos-button--ghost"
							:aria-label="t('Shorter by half a second')"
							:disabled="current.durationMs <= MIN_CLIP_MS"
							@click="nudge(-DURATION_STEP_MS)">
							−
						</button>
						<output class="chronos-stepper__value" aria-live="polite">{{ seconds(current.durationMs) }} s</output>
						<button
							type="button"
							class="chronos-button chronos-button--ghost"
							:aria-label="t('Longer by half a second')"
							:disabled="current.durationMs >= MAX_CLIP_MS"
							@click="nudge(DURATION_STEP_MS)">
							+
						</button>
					</div>

					<button
						type="button"
						class="chronos-button chronos-button--danger"
						:disabled="board.clips.length <= 1"
						@click="removeSelected">
						{{ t('Remove clip') }}
					</button>
				</div>
			</div>

			<div class="chronos-editor__fields">
				<div class="chronos-field">
					<label for="edit-title">{{ t('Title card') }}</label>
					<input
						id="edit-title"
						:value="titleText(board)"
						class="chronos-input"
						type="text"
						maxlength="240"
						:placeholder="t('No title card')"
						@change="onTitle(($event.target as HTMLInputElement).value)">
				</div>
				<div class="chronos-field">
					<label for="edit-music">{{ t('Music') }}</label>
					<select
						id="edit-music"
						:value="board.music?.trackId ?? ''"
						class="chronos-select"
						@change="onMusic(($event.target as HTMLSelectElement).value)">
						<option value="">
							{{ t('No music (silent)') }}
						</option>
						<option v-if="unlistedTrack" :value="unlistedTrack">
							{{ unlistedTrack }}
						</option>
						<optgroup v-if="ownTracks.length" :label="t('Your music')">
							<option v-for="track in ownTracks" :key="track.id" :value="track.id">
								{{ track.title }}
							</option>
						</optgroup>
						<optgroup :label="t('Chronos music')">
							<option v-for="track in bundledTracks" :key="track.id" :value="track.id">
								{{ track.title }}
							</option>
						</optgroup>
					</select>
				</div>
			</div>

			<p class="chronos-sr-only" role="status" aria-live="polite">
				{{ announcement }}
			</p>
		</section>

		<div class="chronos-editor__actions">
			<button
				type="button"
				class="chronos-button"
				:disabled="!dirty || saving"
				@click="save">
				{{ saving ? t('Saving…') : t('Save changes') }}
			</button>
			<slot name="actions" :dirty="dirty" :saveFirst="saveFirst" />
		</div>
	</div>
</template>

<script setup lang="ts">
import type { Clip, Project, Storyboard } from '@/types'

import { computed, ref, shallowRef, watch } from 'vue'
import StoryboardPlayer from '@/components/StoryboardPlayer.vue'
import { frameUrl } from '@/api/client'
import { n, t } from '@/i18n'
import { useAppStore } from '@/stores/app'
import { useProjectsStore } from '@/stores/projects'
import {
	DURATION_STEP_MS,
	History,
	MAX_CLIP_MS,
	MIN_CLIP_MS,
	moveClip,
	nudgeClipDuration,
	removeClip,
	seconds,
	setMusic,
	setTitle,
	titleText,
	totalMs,
} from '@/utils/filmEditor'

const props = defineProps<{ project: Project }>()
const emit = defineEmits<{
	saved: [project: Project]
	error: [message: string]
}>()

const app = useAppStore()
const projects = useProjectsStore()

const history = new History<Storyboard>(props.project.storyboard as Storyboard)
const board = shallowRef<Storyboard>(history.value)
const baseline = shallowRef<Storyboard>(history.value)
const selected = ref(0)
const saving = ref(false)
const announcement = ref('')
const dragFrom = ref<number | null>(null)
const dropAt = ref<number | null>(null)
const player = ref<InstanceType<typeof StoryboardPlayer> | null>(null)
const strip = ref<HTMLElement | null>(null)

const current = computed<Clip | undefined>(() => board.value.clips[selected.value])
const total = computed(() => totalMs(board.value))
const dirty = computed(() => board.value !== baseline.value)
const ownTracks = computed(() => app.tracks.filter((track) => track.source === 'files'))
const bundledTracks = computed(() => app.tracks.filter((track) => track.source !== 'files'))
const unlistedTrack = computed(() => {
	const id = board.value.music?.trackId
	return id && !app.tracks.some((track) => track.id === id) ? id : ''
})

// a different project (or a re-selected one) starts a fresh history
watch(() => props.project.id, () => reset(props.project.storyboard as Storyboard))

/**
 * @param storyboard the project's saved storyboard
 */
function reset(storyboard: Storyboard): void {
	history.reset(storyboard)
	board.value = storyboard
	baseline.value = storyboard
	selected.value = 0
}

/**
 * @param next the edited storyboard
 * @param message what to announce to screen readers
 */
function apply(next: Storyboard, message = ''): void {
	if (history.push(next)) {
		board.value = next
		selected.value = Math.min(selected.value, next.clips.length - 1)
		if (message) {
			announcement.value = message
		}
	}
}

/**
 *
 */
function undo(): void {
	if (history.canUndo) {
		board.value = history.undo()
		selected.value = Math.min(selected.value, board.value.clips.length - 1)
		announcement.value = t('Undone')
	}
}

/**
 *
 */
function redo(): void {
	if (history.canRedo) {
		board.value = history.redo()
		selected.value = Math.min(selected.value, board.value.clips.length - 1)
		announcement.value = t('Redone')
	}
}

/**
 * @param index clip index
 * @param seekPlayer jump the preview to this clip
 */
function select(index: number, seekPlayer = false): void {
	selected.value = index
	if (seekPlayer) {
		const clip = board.value.clips[index]
		if (clip) {
			player.value?.seek(clip.startMs + 100)
		}
	}
}

/**
 * @param clip clip
 * @param index its index
 */
function clipLabel(clip: Clip, index: number): string {
	return t('Clip %s of %s, %s seconds', { s: [index + 1, board.value.clips.length, seconds(clip.durationMs)] })
		+ (clip.alt ? ': ' + clip.alt : '')
}

/**
 * @param delta -1 or 1
 */
function moveSelected(delta: number): void {
	const from = selected.value
	const to = from + delta
	if (to < 0 || to >= board.value.clips.length) {
		return
	}
	apply(moveClip(board.value, from, to), t('Clip moved to position %s of %s', { s: [to + 1, board.value.clips.length] }))
	selected.value = to
	focusThumb(to)
}

/**
 * @param delta duration change in ms
 */
function nudge(delta: number): void {
	const next = nudgeClipDuration(board.value, selected.value, delta)
	apply(next, t('Clip duration %s seconds', { s: seconds(next.clips[selected.value].durationMs) }))
}

/**
 *
 */
function removeSelected(): void {
	if (board.value.clips.length <= 1) {
		return
	}
	const index = selected.value
	apply(removeClip(board.value, index), t('Clip removed, %s left', { s: board.value.clips.length - 1 }))
	selected.value = Math.min(index, board.value.clips.length - 1)
	focusThumb(selected.value)
}

/**
 * @param text new title
 */
function onTitle(text: string): void {
	apply(setTitle(board.value, text), t('Title changed'))
}

/**
 * @param trackId chosen track id or ''
 */
function onMusic(trackId: string): void {
	apply(setMusic(board.value, trackId), trackId ? t('Music changed') : t('Music off'))
}

/**
 * @param index thumb to focus after the DOM updated
 */
function focusThumb(index: number): void {
	window.setTimeout(() => {
		strip.value?.querySelector<HTMLElement>(`[data-index="${index}"]`)?.focus()
	}, 30)
}

/**
 * Arrow keys walk the strip, Alt+arrows (or Shift+arrows) move the clip.
 *
 * @param event keyboard event
 * @param index clip index
 */
function onThumbKey(event: KeyboardEvent, index: number): void {
	const key = event.key
	if (key === 'ArrowLeft' || key === 'ArrowRight') {
		event.preventDefault()
		const delta = key === 'ArrowLeft' ? -1 : 1
		if (event.altKey || event.shiftKey) {
			selected.value = index
			moveSelected(delta)
		} else {
			const next = Math.max(0, Math.min(board.value.clips.length - 1, index + delta))
			select(next)
			focusThumb(next)
		}
	} else if (key === 'Delete' || key === 'Backspace') {
		event.preventDefault()
		selected.value = index
		removeSelected()
	} else if (key === 'Home' || key === 'End') {
		event.preventDefault()
		const next = key === 'Home' ? 0 : board.value.clips.length - 1
		select(next)
		focusThumb(next)
	}
}

/**
 * Undo / redo shortcuts, except while typing in a field.
 *
 * @param event keyboard event
 */
function onKeydown(event: KeyboardEvent): void {
	const target = event.target as HTMLElement
	if (['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName) && target.getAttribute('type') !== 'range') {
		return
	}
	if (!(event.ctrlKey || event.metaKey)) {
		return
	}
	const key = event.key.toLowerCase()
	if (key === 'z' && !event.shiftKey) {
		event.preventDefault()
		undo()
	} else if ((key === 'z' && event.shiftKey) || key === 'y') {
		event.preventDefault()
		redo()
	}
}

/**
 * @param event drag event
 * @param index dragged clip
 */
function onDragStart(event: DragEvent, index: number): void {
	dragFrom.value = index
	selected.value = index
	if (event.dataTransfer) {
		event.dataTransfer.effectAllowed = 'move'
		event.dataTransfer.setData('text/plain', String(index))
	}
}

/**
 * @param index hovered clip
 */
function onDragOver(index: number): void {
	if (dragFrom.value !== null) {
		dropAt.value = index
	}
}

/**
 * @param index drop target
 */
function onDrop(index: number): void {
	const from = dragFrom.value
	endDrag()
	if (from === null || from === index) {
		return
	}
	apply(moveClip(board.value, from, index), t('Clip moved to position %s of %s', { s: [index + 1, board.value.clips.length] }))
	selected.value = index
}

/**
 *
 */
function endDrag(): void {
	dragFrom.value = null
	dropAt.value = null
}

/**
 * @param ms total length
 */
function formatTotal(ms: number): string {
	const secs = Math.round(ms / 1000)
	return `${Math.floor(secs / 60)}:${String(secs % 60).padStart(2, '0')}`
}

/**
 * Saves the edit; resolves true when the server accepted it (or nothing changed).
 */
async function saveFirst(): Promise<boolean> {
	if (!dirty.value) {
		return true
	}
	saving.value = true
	try {
		const saved = await projects.update(props.project.id, {
			storyboard: board.value,
			title: props.project.title,
		})
		const storyboard = saved.storyboard as Storyboard
		if (JSON.stringify(storyboard) === JSON.stringify(board.value)) {
			// the server stored exactly this: keep the undo history
			baseline.value = board.value
		} else {
			// the server repaired something (ids, limits): continue from its version
			history.reset(storyboard)
			board.value = storyboard
			baseline.value = storyboard
			selected.value = Math.min(selected.value, storyboard.clips.length - 1)
		}
		announcement.value = t('Saved')
		emit('saved', saved)
		return true
	} catch (e) {
		emit('error', e instanceof Error ? e.message : String(e))
		return false
	} finally {
		saving.value = false
	}
}

/**
 *
 */
async function save(): Promise<void> {
	await saveFirst()
}

defineExpose({ saveFirst, dirty })
</script>
