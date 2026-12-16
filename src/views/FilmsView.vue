<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="chronos-section">
		<div class="chronos-section__head">
			<h1>{{ t('Films') }}</h1>
			<span v-if="app.caps && !app.caps.ffmpeg && !app.caps.exapp" class="chronos-chip">
				{{ t('Preview only') }}
			</span>
		</div>
		<p class="chronos-hint">
			{{ t('A film is a storyboard first. Tune it in the browser, then let the server render the same thing.') }}
		</p>

		<form class="chronos-panel" @submit.prevent="build">
			<div class="chronos-form">
				<div class="chronos-field">
					<label for="film-template">{{ t('Story from') }}</label>
					<select id="film-template" v-model="form.template" class="chronos-select">
						<option value="year">
							{{ t('A year') }}
						</option>
						<option value="range">
							{{ t('A period') }}
						</option>
						<option value="favorites">
							{{ t('Favourites') }}
						</option>
						<option value="folder">
							{{ t('A folder') }}
						</option>
						<option value="person" :disabled="!app.peopleAvailable">
							{{ t('A person') }}
						</option>
						<option value="place">
							{{ t('A place') }}
						</option>
					</select>
				</div>

				<div v-if="form.template === 'year' || form.template === 'range'" class="chronos-field">
					<label for="film-year">{{ t('Year') }}</label>
					<select
						v-if="app.years.length"
						id="film-year"
						v-model.number="form.year"
						class="chronos-select">
						<option v-for="y in app.years" :key="y.year" :value="y.year">
							{{ y.year }} ({{ y.count }})
						</option>
					</select>
					<input
						v-else
						id="film-year"
						v-model.number="form.year"
						class="chronos-input"
						type="number"
						min="1900"
						max="2200">
				</div>

				<template v-if="form.template === 'range'">
					<div class="chronos-field">
						<label for="film-from">{{ t('From') }}</label>
						<input
							id="film-from"
							v-model="form.from"
							class="chronos-input"
							type="date">
					</div>
					<div class="chronos-field">
						<label for="film-to">{{ t('To') }}</label>
						<input
							id="film-to"
							v-model="form.to"
							class="chronos-input"
							type="date">
					</div>
				</template>

				<div v-if="form.template === 'person'" class="chronos-field">
					<label for="film-person">{{ t('Person') }}</label>
					<select id="film-person" v-model.number="form.clusterId" class="chronos-select">
						<option v-for="person in app.people" :key="person.clusterId" :value="person.clusterId">
							{{ person.title }} ({{ person.count }})
						</option>
					</select>
				</div>

				<div v-if="form.template === 'folder'" class="chronos-field">
					<label for="film-folder">{{ t('Folder') }}</label>
					<select id="film-folder" v-model="form.folder" class="chronos-select">
						<option v-for="folder in app.folders" :key="folder.path" :value="folder.path">
							{{ folder.path }} ({{ folder.count }})
						</option>
					</select>
				</div>

				<template v-if="form.template === 'place'">
					<div class="chronos-field">
						<label for="film-lat">{{ t('Latitude') }}</label>
						<input
							id="film-lat"
							v-model.number="form.lat"
							class="chronos-input"
							type="number"
							step="0.0001"
							min="-90"
							max="90">
					</div>
					<div class="chronos-field">
						<label for="film-lon">{{ t('Longitude') }}</label>
						<input
							id="film-lon"
							v-model.number="form.lon"
							class="chronos-input"
							type="number"
							step="0.0001"
							min="-180"
							max="180">
					</div>
					<div class="chronos-field">
						<label for="film-radius">{{ t('Radius in km') }}</label>
						<input
							id="film-radius"
							v-model.number="form.radiusKm"
							class="chronos-input"
							type="number"
							min="1"
							max="500">
					</div>
				</template>

				<div class="chronos-field">
					<label for="film-style">{{ t('Look') }}</label>
					<select id="film-style" v-model="form.style" class="chronos-select">
						<option value="cinema">
							{{ t('Cinema') }}
						</option>
						<option value="nostalgia">
							{{ t('Nostalgia') }}
						</option>
						<option value="energy">
							{{ t('Energy') }}
						</option>
					</select>
				</div>

				<div class="chronos-field">
					<label for="film-length">{{ t('Length') }}</label>
					<select id="film-length" v-model.number="form.durationSeconds" class="chronos-select">
						<option :value="30">
							{{ t('30 seconds') }}
						</option>
						<option :value="60">
							{{ t('1 minute') }}
						</option>
						<option :value="90">
							{{ t('1 minute 30') }}
						</option>
						<option :value="120">
							{{ t('2 minutes') }}
						</option>
					</select>
				</div>

				<div class="chronos-field">
					<label for="film-quality">{{ t('Quality') }}</label>
					<select id="film-quality" v-model="form.quality" class="chronos-select">
						<option value="standard">
							{{ t('Standard (720p, fast)') }}
						</option>
						<option value="high">
							{{ t('High (1080p)') }}
						</option>
						<option value="ultra">
							{{ t('Ultra (4K, slow, up to 90 seconds)') }}
						</option>
					</select>
				</div>

				<div class="chronos-field">
					<label for="film-aspect">{{ t('Format') }}</label>
					<select id="film-aspect" v-model="form.aspect" class="chronos-select">
						<option value="16:9">
							{{ t('Landscape 16:9') }}
						</option>
						<option value="9:16">
							{{ t('Vertical 9:16 (phone, stories)') }}
						</option>
						<option value="1:1">
							{{ t('Square 1:1') }}
						</option>
					</select>
				</div>

				<div class="chronos-field">
					<label for="film-track">{{ t('Music') }}</label>
					<select id="film-track" v-model="form.trackId" class="chronos-select">
						<option value="">
							{{ t('Automatic') }}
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

				<div class="chronos-field chronos-field--wide">
					<label for="film-title">{{ t('Title (optional)') }}</label>
					<input
						id="film-title"
						v-model="form.title"
						class="chronos-input"
						type="text"
						:placeholder="t('Summer by the lake')">
				</div>
			</div>

			<p class="chronos-hint chronos-form__hint">
				{{ ownTracks.length ? t('Your own songs from Files are listed first.') : t('Tip: put your own songs (MP3, M4A) anywhere in Files and they appear here.') }}
			</p>
			<p v-if="error" class="chronos-alert" role="alert">
				{{ error }}
			</p>
			<div class="chronos-link-row">
				<button type="submit" class="chronos-button chronos-button--primary" :disabled="building">
					{{ building ? t('Building the storyboard…') : t('Build the film') }}
				</button>
				<span v-if="lastProject?.storyboard && 'clips' in lastProject.storyboard" class="chronos-chip">
					{{ n('%n clip', '%n clips', (lastProject.storyboard as Storyboard).clips.length) }}
				</span>
			</div>
		</form>

		<template v-if="lastProject && lastProject.storyboard && 'clips' in lastProject.storyboard">
			<div class="chronos-section__head">
				<h2>{{ lastProject.title }}</h2>
				<span class="chronos-chip">{{ t('Draft storyboard') }}</span>
			</div>
			<FilmEditor
				v-if="lastProject.type === 'film'"
				:key="editorKey"
				ref="editor"
				:project="lastProject"
				@saved="onSaved"
				@error="(message) => error = message">
				<template #actions>
					<button
						v-if="app.caps?.ffmpeg || app.caps?.exapp"
						type="button"
						class="chronos-button chronos-button--primary"
						:disabled="rendering"
						@click="render">
						{{ rendering ? t('Rendering…') : t('Render the film') }}
					</button>
					<a
						v-if="lastProject.outputFileId"
						class="chronos-button"
						:href="fileUrl(lastProject.outputFileId)"
						target="_blank"
						rel="noopener">
						{{ t('Download the rendered film') }}
					</a>
				</template>
			</FilmEditor>
			<ShareFilmCard
				v-if="lastProject.type === 'film' && isShareable(lastProject)"
				:key="'share-' + lastProject.id + '-' + lastProject.outputFileId"
				:projectId="lastProject.id" />
			<div
				v-if="lastProject.status === 'rendering' || lastProject.status === 'queued'"
				class="chronos-progress"
				role="progressbar"
				:aria-valuenow="lastProject.progress"
				aria-valuemin="0"
				aria-valuemax="100">
				<div class="chronos-progress__value" :style="{ width: lastProject.progress + '%' }" />
			</div>
			<p v-if="lastProject.status === 'failed'" class="chronos-alert" role="alert">
				{{ lastProject.error || t('The render failed.') }}
			</p>
		</template>

		<section class="chronos-section">
			<div class="chronos-section__head">
				<h2>{{ t('Saved films') }}</h2>
			</div>
			<div v-if="projects.films.length" class="chronos-list">
				<article v-for="project in projects.films" :key="project.id" class="chronos-panel chronos-project">
					<strong class="chronos-project__title">{{ project.title }}</strong>
					<span class="chronos-chip" :class="'chronos-chip--' + project.status">{{ projectStatusLabel(project.status) }}</span>
					<span class="chronos-hint">{{ new Date(project.createdAt * 1000).toLocaleDateString() }}</span>
					<a
						v-if="project.outputFileId"
						class="chronos-button chronos-button--ghost"
						:href="fileUrl(project.outputFileId)"
						target="_blank"
						rel="noopener">
						{{ t('Open') }}
					</a>
					<button type="button" class="chronos-button chronos-button--ghost" @click="select(project)">
						{{ t('Preview') }}
					</button>
					<button type="button" class="chronos-button chronos-button--danger" @click="remove(project.id)">
						{{ t('Delete') }}
					</button>
				</article>
			</div>
			<EmptyState
				v-else
				kind="film"
				:hint="t('Pick a year or a folder above and build your first film. You can tune every clip before it renders.')"
				:actionLabel="t('Build the first film')"
				@action="scrollToForm">
				<span>{{ t('No saved films yet.') }}</span>
			</EmptyState>
		</section>
	</section>
</template>

<script setup lang="ts">
import type { Project, Storyboard } from '@/types'

import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import EmptyState from '@/components/EmptyState.vue'
import FilmEditor from '@/components/FilmEditor.vue'
import ShareFilmCard from '@/components/ShareFilmCard.vue'
import { api, fileUrl } from '@/api/client'
import { projectStatusLabel } from '@/composables/projectStatus'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { n, t } from '@/i18n'
import { useAppStore } from '@/stores/app'
import { useProjectsStore } from '@/stores/projects'
import { isShareable } from '@/utils/shareFilm'

const app = useAppStore()
const route = useRoute()
const projects = useProjectsStore()
const building = ref(false)
const rendering = ref(false)
const error = ref<string | null>(null)
const lastProject = ref<Project | null>(null)
const editor = ref<InstanceType<typeof FilmEditor> | null>(null)
const editorSeq = ref(0)
const editorKey = computed(() => `${lastProject.value?.id ?? 0}:${editorSeq.value}`)
let poll: number | undefined

const defaultYear = new Date().getFullYear() - 1
const form = reactive({
	template: 'year',
	year: defaultYear,
	from: '',
	to: '',
	clusterId: 0,
	folder: '',
	style: 'cinema',
	durationSeconds: 60,
	quality: 'high',
	aspect: '16:9',
	trackId: '',
	title: '',
	lat: 0,
	lon: 0,
	radiusKm: 25,
})

// Land on a year that actually has photos instead of an empty select.
watch(() => app.years, (years) => {
	if (years.length && !years.some((y) => y.year === form.year)) {
		form.year = Math.max(...years.map((y) => y.year))
	}
}, { immediate: true })

const ownTracks = computed(() => app.tracks.filter((track) => track.source === 'files'))
const bundledTracks = computed(() => app.tracks.filter((track) => track.source !== 'files'))

/**
 *
 */
function params(): Record<string, unknown> {
	const base: Record<string, unknown> = {
		template: form.template,
		style: form.style,
		durationSeconds: form.durationSeconds,
		quality: form.quality,
		aspect: form.aspect,
		locale: navigator.language.slice(0, 2),
		title: form.title,
	}
	if (form.trackId) {
		base.trackId = form.trackId
	}
	if (form.template === 'range') {
		if (form.from) {
			base.from = form.from
		}
		if (form.to) {
			base.to = form.to
		}
	} else if (form.template !== 'person' && form.template !== 'folder') {
		base.year = form.year
	}
	if (form.template === 'person') {
		base.clusterId = form.clusterId
	}
	if (form.template === 'folder') {
		base.folder = form.folder
	}
	if (form.template === 'place') {
		base.lat = form.lat
		base.lon = form.lon
		base.radiusKm = form.radiusKm
	}
	return base
}

/**
 * Empty-state call to action: bring the form into view and focus its first field.
 */
function scrollToForm(): void {
	const form = document.querySelector<HTMLElement>('form.chronos-panel')
	form?.scrollIntoView({ behavior: useReducedMotion().active() ? 'auto' : 'smooth', block: 'start' })
	form?.querySelector<HTMLElement>('select, input')?.focus({ preventScroll: true })
}

/**
 *
 */
async function build(): Promise<void> {
	building.value = true
	error.value = null
	try {
		editorSeq.value++
		lastProject.value = await projects.create({
			type: 'film',
			template: form.template,
			title: form.title,
			params: params(),
		})
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		building.value = false
	}
}

/**
 *
 */
async function render(): Promise<void> {
	if (!lastProject.value) {
		return
	}
	rendering.value = true
	error.value = null
	try {
		// the server renders what is stored: save pending edits first
		if (editor.value && !(await editor.value.saveFirst())) {
			rendering.value = false
			return
		}
		lastProject.value = await projects.render(lastProject.value.id)
		poll = window.setInterval(pollProgress, 2000)
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
		rendering.value = false
	}
}

/**
 *
 */
async function pollProgress(): Promise<void> {
	if (!lastProject.value) {
		return
	}
	try {
		const state = await api.projectProgress(lastProject.value.id)
		lastProject.value = { ...lastProject.value, status: state.status, progress: state.progress, outputFileId: state.outputFileId, error: state.error }
		if (state.status !== 'queued' && state.status !== 'rendering') {
			stopPolling()
			rendering.value = false
			if (state.status === 'failed') {
				error.value = state.error ?? t('The render failed.')
			}
		}
	} catch {
		stopPolling()
		rendering.value = false
	}
}

/**
 *
 */
function stopPolling(): void {
	if (poll) {
		window.clearInterval(poll)
		poll = undefined
	}
}

/**
 * @param project the saved project returned by the server
 */
function onSaved(project: Project): void {
	// keep the status fields from the server but do not rebuild the editor
	lastProject.value = project
}

/**
 *
 * @param project
 */
function select(project: Project): void {
	editorSeq.value++
	lastProject.value = project
	rendering.value = project.status === 'rendering' || project.status === 'queued'
	if (rendering.value) {
		poll = window.setInterval(pollProgress, 2000)
	}
}

/**
 *
 * @param id
 */
async function remove(id: number): Promise<void> {
	await projects.remove(id)
	if (lastProject.value?.id === id) {
		lastProject.value = null
	}
}

onMounted(async () => {
	await Promise.all([app.load(), app.loadPickers(), projects.load('film')])
	// the year-film notification and card link here with ?project=<id>
	const wanted = Number(route.query.project)
	if (Number.isInteger(wanted) && wanted > 0) {
		const found = projects.films.find((p) => p.id === wanted)
		if (found) {
			select(found)
		}
	}
})

onBeforeUnmount(stopPolling)
</script>
