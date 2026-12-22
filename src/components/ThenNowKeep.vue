<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div
		class="chronos-dialog"
		role="presentation"
		@click.self="emit('close')"
		@keydown.esc.stop="emit('close')"
		@keydown.tab="trap">
		<div
			ref="panel"
			class="chronos-dialog__panel tnk"
			role="dialog"
			aria-modal="true"
			aria-labelledby="tnk-title">
			<h2 id="tnk-title">
				{{ t('Keep this comparison') }}
			</h2>
			<canvas
				ref="canvas"
				class="tnk__preview"
				role="img"
				:aria-label="t('Preview of the picture')" />

			<fieldset class="tnk__options">
				<legend class="chronos-sr-only">
					{{ t('Layout') }}
				</legend>
				<label class="tnk__option">
					<input v-model="layout" type="radio" value="side">
					<span>{{ t('Side by side') }}</span>
				</label>
				<label class="tnk__option">
					<input v-model="layout" type="radio" value="split">
					<span>{{ t('Split at the divider') }}</span>
				</label>
				<label class="tnk__option">
					<input v-model="labels" type="checkbox">
					<span>{{ t('Show the years') }}</span>
				</label>
			</fieldset>

			<div v-if="drafts.length" class="chronos-field">
				<label for="tnk-capsule">{{ t('Capsule that is not sealed yet') }}</label>
				<div class="tnk__capsule">
					<select id="tnk-capsule" v-model.number="capsuleId" class="chronos-select">
						<option v-for="capsule in drafts" :key="capsule.id" :value="capsule.id">
							{{ capsule.title }}
						</option>
					</select>
					<button
						type="button"
						class="chronos-button"
						:aria-disabled="busy !== ''"
						@click="toCapsule">
						{{ busy === 'capsule' ? t('Saving…') : t('Put into the capsule') }}
					</button>
				</div>
			</div>
			<p v-else class="chronos-hint">
				{{ t('To put it into a capsule, create one first. It stays open until you seal it.') }}
			</p>

			<p v-if="error" class="chronos-alert" role="alert">
				{{ error }}
			</p>
			<p v-if="saved" class="tnk__saved" role="status">
				{{ saved.text }}
				<a v-if="saved.href" :href="saved.href">{{ t('Show in Files') }}</a>
				<RouterLink v-else :to="'/capsules/' + saved.capsule">
					{{ t('Open the capsule') }}
				</RouterLink>
			</p>
			<div class="chronos-dialog__actions">
				<button type="button" class="chronos-button chronos-button--ghost" @click="emit('close')">
					{{ t('Close') }}
				</button>
				<button
					type="button"
					class="chronos-button chronos-button--primary"
					:aria-disabled="busy !== ''"
					@click="toFiles">
					{{ busy === 'files' ? t('Saving…') : t('Save to Files') }}
				</button>
			</div>
		</div>
	</div>
</template>

<script setup lang="ts">
import type { Align } from '@/utils/thennow'

import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import { api } from '@/api/client'
import { filesUrl, photoUrl, thenNowApi } from '@/api/thennow'
import { t } from '@/i18n'
import { useCapsulesStore } from '@/stores/capsules'
import { drawComparison } from '@/utils/thennow'

const props = defineProps<{
	thenId: number
	nowId: number
	thenLabel: string
	nowLabel: string
	images: { then: HTMLImageElement, now: HTMLImageElement }
	align: Align
	position: number
}>()
const emit = defineEmits<{ (e: 'close'): void }>()

/** Long side of one photo in the saved picture. */
const EXPORT_SIDE = 2048

const capsules = useCapsulesStore()
const canvas = ref<HTMLCanvasElement | null>(null)
const panel = ref<HTMLElement | null>(null)
const layout = ref<'side' | 'split'>('side')
const labels = ref(true)
const capsuleId = ref(0)
const busy = ref<'' | 'files' | 'capsule'>('')
const error = ref('')
const saved = ref<{ text: string, href?: string, capsule?: number } | null>(null)
const returnFocus = document.activeElement as HTMLElement | null

const drafts = computed(() => capsules.own.filter((capsule) => capsule.state === 'draft'))

/**
 * @param target
 * @param images
 * @param images.then
 * @param images.now
 * @param longSide
 */
function paint(target: HTMLCanvasElement, images: { then: HTMLImageElement, now: HTMLImageElement }, longSide: number): void {
	drawComparison(target, {
		...images,
		thenLabel: props.thenLabel,
		nowLabel: props.nowLabel,
		align: props.align,
		layout: layout.value,
		position: props.position / 100,
		labels: labels.value,
	}, longSide)
}

/**
 * Refresh the small preview.
 */
function preview(): void {
	if (canvas.value) {
		paint(canvas.value, props.images, 640)
	}
}

/**
 * @param fileId
 */
function load(fileId: number): Promise<HTMLImageElement> {
	return new Promise((resolve, reject) => {
		const image = new Image()
		image.onload = () => resolve(image)
		image.onerror = () => reject(new Error(t('One of the photos cannot be shown.')))
		image.src = photoUrl(fileId, EXPORT_SIDE)
	})
}

/**
 * The picture at full size. A canvas carries no metadata, so neither place
 * nor camera of the photos travels with it.
 */
async function render(): Promise<Blob> {
	const [then, now] = await Promise.all([load(props.thenId), load(props.nowId)])
	// never larger than the photos themselves
	const side = Math.min(EXPORT_SIDE, Math.max(then.naturalWidth, then.naturalHeight, now.naturalWidth, now.naturalHeight))
	const target = document.createElement('canvas')
	paint(target, { then, now }, side)
	return new Promise((resolve, reject) => {
		target.toBlob((blob) => (blob ? resolve(blob) : reject(new Error(t('The picture could not be saved.')))), 'image/jpeg', 0.92)
	})
}

/**
 * @param target
 * @param action
 */
async function run(target: 'files' | 'capsule', action: () => Promise<void>): Promise<void> {
	// not "disabled": a disabled button would drop the focus out of the dialog
	if (busy.value) {
		return
	}
	busy.value = target
	error.value = ''
	saved.value = null
	try {
		await action()
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busy.value = ''
	}
}

/**
 * Save next to the films.
 */
async function toFiles(): Promise<void> {
	await run('files', async () => {
		const file = await thenNowApi.save(props.thenId, props.nowId, await render())
		saved.value = { text: t('Saved as %s.', { s: file.path }), href: filesUrl(file.fileId) }
	})
}

/**
 * Hand the picture to the normal capsule upload.
 */
async function toCapsule(): Promise<void> {
	const id = capsuleId.value
	await run('capsule', async () => {
		const name = `${t('Then and now')} ${props.thenLabel}-${props.nowLabel}.jpg`
		await api.uploadToCapsule(id, new File([await render()], name, { type: 'image/jpeg' }))
		saved.value = { text: t('The picture is in the capsule.'), capsule: id }
	})
}

/**
 * Keep the focus inside the dialog.
 *
 * @param event
 */
function trap(event: KeyboardEvent): void {
	const list = [...panel.value!.querySelectorAll<HTMLElement>('a[href], button:not([disabled]), input, select')]
	const first = list[0]
	const last = list[list.length - 1]
	if (event.shiftKey && document.activeElement === first) {
		event.preventDefault()
		last.focus()
	} else if (!event.shiftKey && document.activeElement === last) {
		event.preventDefault()
		first.focus()
	}
}

watch([layout, labels], () => {
	saved.value = null
	preview()
})
watch(drafts, (list) => {
	if (!list.some((capsule) => capsule.id === capsuleId.value)) {
		capsuleId.value = list[0]?.id ?? 0
	}
}, { immediate: true })

onMounted(async () => {
	panel.value?.querySelector('input')?.focus()
	capsules.load()
	preview()
	await document.fonts?.load('600 48px Fraunces').catch(() => [])
	preview()
})
onBeforeUnmount(() => returnFocus?.focus?.())
</script>

<style scoped>
.tnk {
	width: min(680px, 100%);
	max-height: 100%;
	overflow: auto;
}

.tnk__preview {
	display: block;
	max-width: 100%;
	max-height: 40vh;
	margin: 4px auto;
	border-radius: 12px;
	background: var(--chronos-ink);
}

.tnk__options {
	display: flex;
	flex-wrap: wrap;
	gap: 6px 22px;
	margin: 0;
	padding: 0;
	border: 0;
}

.tnk__option {
	display: inline-flex;
	align-items: center;
	gap: 8px;
	min-height: 44px;
	cursor: pointer;
}

.tnk__option input {
	width: 18px;
	height: 18px;
	min-height: 0;
	margin: 0;
	accent-color: var(--chronos-amber);
}

.tnk__capsule {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
}

.tnk__capsule select {
	flex: 1 1 200px;
	width: auto;
	margin: 0;
}

.tnk__saved {
	overflow-wrap: anywhere;
}

.tnk__saved a {
	font-weight: 600;
	color: var(--color-main-text);
	text-decoration: underline;
}
</style>
