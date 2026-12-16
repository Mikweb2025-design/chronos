<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="chronos-hero" :class="{ 'chronos-hero--reel': reel.length > 0 }">
		<HeroReel v-if="reel.length" :items="reel" />
		<span class="chronos-hero__strip chronos-hero__strip--top" aria-hidden="true" />
		<span class="chronos-hero__strip chronos-hero__strip--bottom" aria-hidden="true" />
		<svg
			class="chronos-hero__aperture"
			viewBox="0 0 200 200"
			fill="none"
			stroke="currentColor"
			stroke-width="1.2"
			aria-hidden="true"
			focusable="false">
			<circle
				cx="100"
				cy="100"
				r="92"
				opacity=".5" />
			<circle
				cx="100"
				cy="100"
				r="68"
				opacity=".35"
				stroke-dasharray="2 7" />
			<g class="chronos-hero__blades">
				<path
					v-for="blade in 6"
					:key="blade"
					d="M100 100 L100 14 L158 46 Z"
					:transform="`rotate(${blade * 60} 100 100)`"
					opacity=".55" />
			</g>
			<circle
				cx="100"
				cy="100"
				r="26"
				opacity=".7" />
		</svg>
		<p class="chronos-hero__eyebrow">
			{{ t('Your memories, kept') }}
		</p>
		<h1>{{ t('Give time something to look forward to.') }}</h1>
		<p>
			{{ t('Seal a capsule that nobody can open before its day, turn a year of photos into a film, and watch a face grow up one frame at a time.') }}
		</p>
		<dl v-if="app.mediaCount" class="chronos-hero__stats">
			<div>
				<dt>{{ t('Photos & videos') }}</dt>
				<dd>{{ countUp.toLocaleString() }}</dd>
			</div>
			<div v-if="app.years.length">
				<dt>{{ t('Years of memories') }}</dt>
				<dd>{{ countYears.toLocaleString() }}</dd>
			</div>
			<div v-if="capsules.all.length">
				<dt>{{ t('Capsules') }}</dt>
				<dd>{{ countCapsules.toLocaleString() }}</dd>
			</div>
		</dl>
		<div class="chronos-hero__actions">
			<RouterLink to="/capsules" class="chronos-button chronos-button--primary">
				{{ t('Create a time capsule') }}
			</RouterLink>
			<RouterLink to="/films" class="chronos-button chronos-button--ghost">
				{{ t('Make a film') }}
			</RouterLink>
		</div>
	</section>

	<!-- Chronos 1.3: the year-film card is rendered here, right after the hero -->

	<EmptyState
		v-if="!app.loading && !app.mediaCount && !capsules.all.length"
		kind="photos"
		rich
		:hint="t('Chronos finds your photos in Files by itself. Add a few, or pick the folders below, and your memories show up here.')"
		:actionLabel="t('Create a time capsule')"
		to="/capsules">
		<span>{{ t('Your story starts here.') }}</span>
	</EmptyState>

	<section v-if="onThisDay.length" class="chronos-section chronos-otd">
		<div class="chronos-section__head">
			<h2>{{ t('On this day') }}</h2>
			<RouterLink to="/films" class="chronos-nav__link spacer">
				{{ t('Make a film from it') }}
			</RouterLink>
		</div>
		<ul class="chronos-otd__strip">
			<li
				v-for="(item, index) in onThisDay"
				:key="item.fileId"
				class="chronos-otd__card"
				:style="{ '--i': index }">
				<img :src="frameUrl(item.fileId, 640, 800)" alt="" loading="lazy">
				<span class="chronos-otd__label">{{ yearsAgo(item.takenAt) }}</span>
			</li>
		</ul>
	</section>

	<p v-if="app.loading" class="chronos-status" role="status">
		{{ t('Loading…') }}
	</p>

	<section class="chronos-grid" aria-label="Chronos status">
		<article class="chronos-card">
			<span class="chronos-chip" :class="caps.ffmpeg || caps.exapp ? 'chronos-chip--opened' : ''">
				{{ rendererLabel }}
			</span>
			<h2>{{ t('Studio is ready') }}</h2>
			<p>{{ rendererHint }}</p>
			<RouterLink to="/films" class="chronos-button chronos-button--ghost">
				{{ t('Open the studio') }}
			</RouterLink>
		</article>

		<article class="chronos-card chronos-library">
			<span class="chronos-chip">{{ n('%n photo indexed', '%n photos indexed', app.mediaCount) }}</span>
			<h2>{{ t('Your library at a glance') }}</h2>
			<p v-if="app.years.length">
				{{ t('From %s to %s', { s: [yearRange.from, yearRange.to] }) }}
			</p>
			<p v-else-if="!indexBusy">
				{{ t('No photos found yet. Choose the folders with your photos or update the index.') }}
			</p>

			<p v-if="indexBusy" class="chronos-library__status" role="status">
				<span class="chronos-library__spinner" aria-hidden="true" />
				{{ indexStatusText }}
			</p>
			<p v-else-if="indexError" class="chronos-library__status chronos-library__status--error" role="alert">
				{{ t('The last index run failed: %s', { s: indexError }) }}
			</p>

			<div class="chronos-library__folders">
				<h3>{{ t('Indexed folders') }}</h3>
				<p v-if="!indexFolders.length" class="chronos-muted">
					{{ t('Your whole Files folder') }}
				</p>
				<ul v-else class="chronos-library__folder-list">
					<li v-for="folder in indexFolders" :key="folder">
						<span class="chronos-library__path" :title="folder">{{ folder }}</span>
						<button
							type="button"
							class="chronos-library__remove"
							:aria-label="t('Remove %s', { s: folder })"
							:disabled="indexing"
							@click="removeFolder(folder)">
							×
						</button>
					</li>
				</ul>
			</div>

			<div class="chronos-library__actions">
				<button
					type="button"
					class="chronos-button chronos-button--primary"
					:disabled="indexing"
					@click="chooseFolders">
					{{ t('Choose folders') }}
				</button>
				<button
					type="button"
					class="chronos-button"
					:disabled="indexing"
					@click="rebuild">
					{{ indexing ? t('Indexing…') : t('Update the index') }}
				</button>
				<button
					v-if="indexFolders.length"
					type="button"
					class="chronos-button chronos-button--ghost"
					:disabled="indexing"
					@click="saveFolders([])">
					{{ t('Use the whole Files folder') }}
				</button>
			</div>
		</article>

		<article class="chronos-card">
			<h2>{{ t('Connected apps') }}</h2>
			<ul class="chronos-list">
				<li class="chronos-chip">
					Memories: {{ caps.memories ? t('connected') : t('not found') }}
				</li>
				<li class="chronos-chip">
					Recognize: {{ caps.recognize ? t('connected') : t('not found') }}
				</li>
				<li class="chronos-chip">
					Sodium: {{ caps.sodium ? t('available') : t('missing') }}
				</li>
			</ul>
			<p class="chronos-hint">
				{{ t('Optional integrations only add filters and names. Chronos works without them.') }}
			</p>
		</article>
	</section>

	<section v-if="recent.length" class="chronos-section">
		<div class="chronos-section__head">
			<h2>{{ t('Recent capsules') }}</h2>
			<RouterLink to="/capsules" class="chronos-nav__link spacer">
				{{ t('All capsules') }}
			</RouterLink>
		</div>
		<div class="chronos-capsule-grid">
			<CapsuleCard v-for="capsule in recent" :key="capsule.id" :capsule="capsule" />
		</div>
	</section>
</template>

<script setup lang="ts">
import type { Ref } from 'vue'
import type { MediaItem } from '@/types'

import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import CapsuleCard from '@/components/CapsuleCard.vue'
import EmptyState from '@/components/EmptyState.vue'
import HeroReel from '@/components/HeroReel.vue'
import { api, frameUrl } from '@/api/client'
import { n, t } from '@/i18n'
import { useAppStore } from '@/stores/app'
import { useCapsulesStore } from '@/stores/capsules'

const app = useAppStore()
const capsules = useCapsulesStore()
const indexing = ref(false)
const reel = ref<MediaItem[]>([])
const onThisDay = ref<MediaItem[]>([])
const countUp = ref(0)
const countYears = ref(0)
const countCapsules = ref(0)

/**
 * "3 years ago" label for a photo taken on this calendar day.
 *
 * @param takenAt unix seconds
 */
function yearsAgo(takenAt: number): string {
	const years = new Date().getFullYear() - new Date(takenAt * 1000).getFullYear()
	return n('%n year ago', '%n years ago', Math.max(1, years))
}

/**
 * Count the photo number up once, like a film counter.
 *
 * @param target final value
 * @param out
 */
function animateCount(target: number, out: Ref<number> = countUp): void {
	if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
		out.value = target
		return
	}
	const start = performance.now()
	const step = (now: number) => {
		const p = Math.min(1, (now - start) / 1400)
		out.value = Math.round(target * (1 - Math.pow(1 - p, 3)))
		if (p < 1) {
			requestAnimationFrame(step)
		}
	}
	requestAnimationFrame(step)
}

const caps = computed(() => app.caps ?? {
	ffmpeg: false,
	exapp: false,
	recognize: false,
	memories: false,
	sodium: false,
	version: '',
	index: {},
	mediaCount: 0,
	app: { id: 'chronos', version: '' },
})

const rendererLabel = computed(() => {
	if (caps.value.ffmpeg) {
		return t('Local renderer')
	}
	if (caps.value.exapp) {
		return t('Engine app')
	}
	return t('Preview only')
})

const rendererHint = computed(() => {
	if (caps.value.ffmpeg || caps.value.exapp) {
		return t('Films and timelapses can be rendered on this server.')
	}
	return t('No renderer is configured, so films and timelapses stay as browser previews. Capsules work fully.')
})

const yearRange = computed(() => {
	const years = app.years.map((y) => y.year).sort((a, b) => a - b)
	return { from: years[0] ?? '', to: years[years.length - 1] ?? '' }
})

const recent = computed(() => capsules.all.slice(0, 4))

const indexState = computed(() => app.indexState as Record<string, unknown>)
const indexFolders = computed(() => (Array.isArray(indexState.value.folders) ? indexState.value.folders as string[] : []))
const indexError = computed(() => (indexState.value.phase === 'failed' ? String(indexState.value.lastError ?? '') : ''))
const indexBusy = computed(() => indexing.value
	|| Boolean(indexState.value.running)
	|| Boolean(indexState.value.queued)
	|| indexState.value.phase === 'partial')
const indexStatusText = computed(() => {
	if (indexState.value.running || indexing.value) {
		return t('Looking for photos and videos… %s found so far.', { s: String(app.mediaCount) })
	}
	return t('Indexing continues in the background (%s found so far). This page updates by itself.', { s: String(app.mediaCount) })
})

let poll: ReturnType<typeof setInterval> | null = null

/**
 * Refresh the index status every few seconds while work is pending.
 */
function startPolling(): void {
	if (poll !== null) {
		return
	}
	poll = setInterval(async () => {
		try {
			await app.refreshStatus()
		} catch {
			return
		}
		if (!indexBusy.value) {
			stopPolling()
			await app.loadPickers()
		}
	}, 5000)
}

/**
 * Stop the status polling.
 */
function stopPolling(): void {
	if (poll !== null) {
		clearInterval(poll)
		poll = null
	}
}

/**
 * Run an index action with busy state and error toast.
 *
 * @param action the store call to run
 */
async function runIndex(action: () => Promise<void>): Promise<void> {
	indexing.value = true
	try {
		await action()
	} catch (e) {
		const { showError } = await import('@nextcloud/dialogs')
		showError(e instanceof Error ? e.message : String(e))
	} finally {
		indexing.value = false
	}
	if (indexBusy.value) {
		startPolling()
	}
}

/**
 * Index now: a few seconds right away, the rest in the background.
 */
async function rebuild(): Promise<void> {
	await runIndex(() => app.rebuildIndex())
}

/**
 * Save the folder list and index it.
 *
 * @param list folder paths; empty = whole Files folder
 */
async function saveFolders(list: string[]): Promise<void> {
	await runIndex(() => app.saveIndexFolders(list))
}

/**
 * Remove one folder from the list.
 *
 * @param folder the folder path to drop
 */
async function removeFolder(folder: string): Promise<void> {
	await saveFolders(indexFolders.value.filter((f) => f !== folder))
}

/**
 * Open the Nextcloud folder picker and add the chosen folders.
 */
async function chooseFolders(): Promise<void> {
	const { getFilePickerBuilder } = await import('@nextcloud/dialogs')
	let picked: string[]
	try {
		const result = await getFilePickerBuilder(t('Choose folders with photos'))
			.setMultiSelect(true)
			.allowDirectories(true)
			.setMimeTypeFilter(['httpd/unix-directory'])
			.setButtonFactory((nodes) => [{
				label: nodes.length
					? n('Use %n folder', 'Use %n folders', nodes.length)
					: t('Choose folders'),
				variant: 'primary',
				disabled: nodes.length === 0,
				callback: () => {},
			}])
			.build()
			.pick()
		picked = Array.isArray(result) ? result : [result]
	} catch {
		return // closed without choosing
	}
	picked = picked.filter((p) => typeof p === 'string' && p !== '')
	if (!picked.length) {
		return
	}
	await saveFolders([...indexFolders.value, ...picked])
}

onMounted(async () => {
	await Promise.all([app.load(), app.loadPickers(), capsules.load()])
	animateCount(app.mediaCount)
	animateCount(app.years.length, countYears)
	animateCount(capsules.all.length, countCapsules)
	api.highlights().then((data) => {
		reel.value = data.reel
		onThisDay.value = data.onThisDay
	}).catch(() => {
		// the home screen works without photos
	})
	try {
		await app.refreshStatus()
	} catch {
		// status is optional on the home page
	}
	if (indexBusy.value) {
		startPolling()
	}
})

onBeforeUnmount(stopPolling)
</script>
