<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="chronos-section">
		<div class="chronos-section__head">
			<h1>{{ t('Timelapse') }}</h1>
			<span v-if="app.caps && !app.caps.recognize" class="chronos-chip">
				{{ t('Recognize required for faces') }}
			</span>
		</div>
		<p class="chronos-hint">
			{{ t('Pick one photo per month and align them by the eyes, so a face grows up in place instead of jumping around.') }}
		</p>

		<form class="chronos-panel" @submit.prevent="build">
			<div class="chronos-form">
				<div class="chronos-field">
					<label for="tl-source">{{ t('Source') }}</label>
					<select id="tl-source" v-model="form.source" class="chronos-select">
						<option value="person" :disabled="!app.peopleAvailable">
							{{ t('A person') }}
						</option>
						<option value="folder">
							{{ t('A folder') }}
						</option>
					</select>
				</div>

				<div v-if="form.source === 'person'" class="chronos-field">
					<label for="tl-person">{{ t('Person') }}</label>
					<select id="tl-person" v-model.number="form.clusterId" class="chronos-select">
						<option v-for="person in app.people" :key="person.clusterId" :value="person.clusterId">
							{{ person.title }} ({{ person.count }})
						</option>
					</select>
				</div>

				<div v-else class="chronos-field">
					<label for="tl-folder">{{ t('Folder') }}</label>
					<select id="tl-folder" v-model="form.folder" class="chronos-select">
						<option v-for="folder in app.folders" :key="folder.path" :value="folder.path">
							{{ folder.path }} ({{ folder.count }})
						</option>
					</select>
				</div>

				<div class="chronos-field">
					<label for="tl-interval">{{ t('One frame per') }}</label>
					<select id="tl-interval" v-model="form.interval" class="chronos-select">
						<option value="week">
							{{ t('Week') }}
						</option>
						<option value="month">
							{{ t('Month') }}
						</option>
						<option value="year">
							{{ t('Year') }}
						</option>
					</select>
				</div>

				<div class="chronos-field">
					<label for="tl-birthday">{{ t('Birthday (optional)') }}</label>
					<input
						id="tl-birthday"
						v-model="form.birthday"
						class="chronos-input"
						type="date">
				</div>

				<div class="chronos-field chronos-field--wide">
					<label for="tl-title">{{ t('Title (optional)') }}</label>
					<input
						id="tl-title"
						v-model="form.title"
						class="chronos-input"
						type="text"
						:placeholder="t('Growing up')">
				</div>
			</div>

			<p v-if="error" class="chronos-alert" role="alert">
				{{ error }}
			</p>
			<div class="chronos-link-row">
				<button type="submit" class="chronos-button chronos-button--primary" :disabled="building">
					{{ building ? t('Building the plan…') : t('Build the timelapse') }}
				</button>
				<span v-if="plan" class="chronos-chip">{{ n('%n frame', '%n frames', plan.frames.length) }}</span>
			</div>
		</form>

		<template v-if="plan">
			<div class="chronos-section__head">
				<h2>{{ lastProject?.title || t('Timelapse plan') }}</h2>
				<span class="chronos-chip">{{ intervalLabel(plan.interval) }}</span>
			</div>
			<TimelapsePlayer :plan="plan" />
			<div class="chronos-link-row">
				<button
					v-if="app.caps?.ffmpeg || app.caps?.exapp"
					type="button"
					class="chronos-button chronos-button--primary"
					:disabled="rendering || plan.frames.length === 0"
					@click="render">
					{{ rendering ? t('Rendering…') : t('Render the timelapse') }}
				</button>
				<a
					v-if="lastProject?.outputFileId"
					class="chronos-button"
					:href="fileUrl(lastProject.outputFileId)"
					target="_blank"
					rel="noopener">
					{{ t('Download the video') }}
				</a>
				<button type="button" class="chronos-button chronos-button--ghost" @click="remove">
					{{ t('Delete the project') }}
				</button>
			</div>
			<div v-if="lastProject && (lastProject.status === 'rendering' || lastProject.status === 'queued')" class="chronos-progress">
				<div class="chronos-progress__value" :style="{ width: lastProject.progress + '%' }" />
			</div>
			<p v-if="lastProject?.status === 'failed'" class="chronos-alert" role="alert">
				{{ lastProject.error || t('The render failed.') }}
			</p>
		</template>

		<section class="chronos-section">
			<div class="chronos-section__head">
				<h2>{{ t('Saved timelapses') }}</h2>
			</div>
			<div v-if="timelapseProjects.length" class="chronos-list">
				<article v-for="project in timelapseProjects" :key="project.id" class="chronos-panel chronos-project">
					<strong class="chronos-project__title">{{ project.title }}</strong>
					<span class="chronos-chip" :class="'chronos-chip--' + project.status">{{ projectStatusLabel(project.status) }}</span>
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
				</article>
			</div>
			<EmptyState
				v-else
				kind="timelapse"
				:hint="t('Choose a person or a folder and Chronos lines the photos up, one frame per month.')"
				:actionLabel="t('Make the first timelapse')"
				@action="scrollToForm">
				<span>{{ t('No saved timelapses yet.') }}</span>
			</EmptyState>
		</section>
	</section>
</template>

<script setup lang="ts">
import type { Project, TimelapsePlan } from '@/types'

import { computed, onBeforeUnmount, onMounted, reactive, ref, watchEffect } from 'vue'
import EmptyState from '@/components/EmptyState.vue'
import TimelapsePlayer from '@/components/TimelapsePlayer.vue'
import { api, fileUrl } from '@/api/client'
import { projectStatusLabel } from '@/composables/projectStatus'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { n, t } from '@/i18n'
import { useAppStore } from '@/stores/app'
import { useProjectsStore } from '@/stores/projects'

const app = useAppStore()
const projects = useProjectsStore()
const building = ref(false)
const rendering = ref(false)
const error = ref<string | null>(null)
const lastProject = ref<Project | null>(null)
let poll: number | undefined

const form = reactive({
	source: 'person',
	clusterId: 0,
	folder: '',
	interval: 'month',
	birthday: '',
	title: '',
})

// without Recognize (no face clusters) the person source is disabled:
// fall back to a folder so the form works out of the box
watchEffect(() => {
	if (!app.peopleAvailable && form.source === 'person') {
		form.source = 'folder'
	}
	if (form.source === 'folder' && !form.folder && app.folders.length > 0) {
		form.folder = app.folders[0].path
	}
})

const plan = computed<TimelapsePlan | null>(() => {
	const storyboard = lastProject.value?.storyboard
	if (storyboard && 'frames' in storyboard && Array.isArray(storyboard.frames)) {
		return storyboard
	}
	return null
})

const timelapseProjects = computed(() => projects.timelapses)

/**
 * Human label for the plan interval.
 *
 * @param interval week, month or year
 */
function intervalLabel(interval: string): string {
	return ({ week: t('One per week'), month: t('One per month'), year: t('One per year') } as Record<string, string>)[interval] ?? interval
}

/**
 *
 */
function params(): Record<string, unknown> {
	const base: Record<string, unknown> = {
		interval: form.interval,
		locale: navigator.language.slice(0, 2),
	}
	if (form.source === 'person' && form.clusterId > 0) {
		base.clusterId = form.clusterId
	} else if (form.folder) {
		base.folder = form.folder
	}
	if (form.birthday) {
		base.birthdayTs = Math.floor(new Date(form.birthday + 'T00:00:00').getTime() / 1000)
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
		lastProject.value = await projects.create({
			type: 'timelapse',
			template: form.source,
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
 *
 * @param project
 */
function select(project: Project): void {
	lastProject.value = project
	rendering.value = project.status === 'rendering' || project.status === 'queued'
	if (rendering.value) {
		poll = window.setInterval(pollProgress, 2000)
	}
}

/**
 *
 */
async function remove(): Promise<void> {
	if (!lastProject.value) {
		return
	}
	await projects.remove(lastProject.value.id)
	lastProject.value = null
}

onMounted(async () => {
	await Promise.all([app.load(), app.loadPickers(), projects.load('timelapse')])
})

onBeforeUnmount(stopPolling)
</script>
