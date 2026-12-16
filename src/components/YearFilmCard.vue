<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section
		class="yf"
		:class="[`yf--${view}`, { 'yf--busy': busy }]"
		aria-labelledby="yf-title">
		<div class="yf__art" aria-hidden="true">
			<span
				v-for="frame in 4"
				:key="frame"
				class="yf__frame"
				:style="{ '--f': frame }" />
			<span class="yf__year">{{ artYear }}</span>
		</div>

		<div class="yf__body">
			<p class="yf__eyebrow">
				{{ t('Year in review') }}
			</p>
			<h2 id="yf-title">
				{{ title }}
			</h2>

			<p v-if="loading" class="yf__muted" role="status">
				{{ t('Loading…') }}
			</p>

			<template v-else-if="state">
				<!-- OFF -->
				<template v-if="view === 'off'">
					<p class="yf__lead">
						{{ t('Chronos can turn your photos and videos of the year into a short film with music by itself, and tell you when it is ready.') }}
					</p>
				</template>

				<!-- RUNNING -->
				<template v-else-if="view === 'running'">
					<p class="yf__lead">
						{{ t('This takes a few minutes. You can leave this page, you get a notification when the film is ready.') }}
					</p>
					<div
						class="yf__bar"
						role="progressbar"
						:aria-valuemin="0"
						:aria-valuemax="100"
						:aria-valuenow="percent"
						:aria-label="t('Progress of your film')">
						<span class="yf__bar-fill" :style="{ width: percent + '%' }" />
					</div>
					<p class="yf__muted">
						{{ state.last?.status === 'queued' ? t('Waiting for its turn…') : t('Rendering… %s%', { s: percent }) }}
					</p>
				</template>

				<!-- READY / PREVIEW -->
				<template v-else-if="view === 'ready' || view === 'preview'">
					<p class="yf__lead">
						{{ view === 'ready'
							? t('Chronos made your year in review. Watch it, change it or share it.')
							: t('This server cannot render videos, but you can watch the film in Chronos.') }}
					</p>
					<div class="yf__actions">
						<RouterLink :to="filmLink" class="yf__button yf__button--primary">
							{{ view === 'ready' ? t('Play') : t('Open preview') }}
						</RouterLink>
						<a
							v-if="view === 'ready' && state.last?.outputFileId"
							class="yf__button"
							:href="filesLink(state.last.outputFileId)">
							{{ t('Open in Files') }}
						</a>
					</div>
				</template>

				<!-- ERROR -->
				<template v-else-if="view === 'error'">
					<p class="yf__error" role="alert">
						{{ state.last?.error || t('The render failed.') }}
					</p>
					<div class="yf__actions">
						<button
							type="button"
							class="yf__button yf__button--primary"
							:disabled="busy"
							@click="retry">
							{{ t('Try again') }}
						</button>
						<RouterLink :to="filmLink" class="yf__button">
							{{ t('Open the film') }}
						</RouterLink>
					</div>
				</template>

				<!-- ON -->
				<template v-else>
					<p class="yf__lead">
						<template v-if="state.next">
							{{ state.next.overdue
								? t('Your %s film is waiting for enough photos.', { s: state.next.year })
								: t('Next film: %s', { s: nextText }) }}
						</template>
					</p>
					<p v-if="skipped" class="yf__muted">
						{{ t('No film this year, as you asked. It continues next year.') }}
					</p>
					<p v-else-if="notEnough" class="yf__hint">
						{{ t('So far %s photos and videos from %s are indexed. A film needs at least %s.', { s: [state.nextMedia ?? 0, state.next?.year ?? '', state.minMedia] }) }}
					</p>
				</template>

				<p v-if="view !== 'on' && state.enabled && state.next" class="yf__muted">
					{{ t('Next film: %s', { s: nextText }) }}
				</p>

				<!-- the switch: always there, so the card can be turned off from every face -->
				<div class="yf__switch">
					<button
						id="yf-switch"
						type="button"
						class="yf__toggle"
						role="switch"
						:aria-checked="state.enabled"
						:disabled="busy"
						@click="toggle">
						<span class="yf__toggle-track" aria-hidden="true">
							<span class="yf__toggle-thumb" />
						</span>
						<span>{{ state.enabled ? t('Automatic year film is on') : t('Make my year film automatically') }}</span>
					</button>
				</div>

				<details v-if="state.enabled" class="yf__settings">
					<summary>{{ t('Settings') }}</summary>
					<div class="yf__date">
						<label for="yf-day" class="yf__label">{{ t('Make it on') }}</label>
						<input
							id="yf-day"
							v-model.number="day"
							class="yf__input yf__input--day"
							type="number"
							inputmode="numeric"
							min="1"
							:max="maxDay(month)"
							:disabled="busy"
							@change="saveDate">
						<label for="yf-month" class="yf__label yf__label--hidden">{{ t('Month') }}</label>
						<select
							id="yf-month"
							v-model.number="month"
							class="yf__input"
							:disabled="busy"
							@change="saveDate">
							<option v-for="m in 12" :key="m" :value="m">
								{{ monthName(m) }}
							</option>
						</select>
					</div>
				</details>

				<div class="yf__actions yf__actions--secondary">
					<button
						type="button"
						class="yf__button"
						:disabled="!canGenerate(state, busy)"
						:aria-describedby="generateHint ? 'yf-generate-hint' : undefined"
						@click="generate">
						{{ generating ? t('Making your film…') : t('Generate my %s film now', { s: state.manualYear }) }}
					</button>
					<button
						v-if="state.enabled && !skipped && view === 'on' && state.next"
						type="button"
						class="yf__button yf__button--ghost"
						:disabled="busy"
						@click="skip(false)">
						{{ t('Not this year') }}
					</button>
					<button
						v-if="state.enabled && skipped"
						type="button"
						class="yf__button yf__button--ghost"
						:disabled="busy"
						@click="skip(true)">
						{{ t('Undo') }}
					</button>
				</div>
				<p v-if="generateHint" id="yf-generate-hint" class="yf__muted">
					{{ generateHint }}
				</p>

				<p class="yf__privacy">
					{{ t('Only your own photos and videos from your indexed folders are used. Nothing leaves this server.') }}
				</p>
			</template>

			<p v-if="error" class="yf__error" role="alert">
				{{ error }}
			</p>
		</div>
		<p class="yf__sr" role="status">
			{{ announcement }}
		</p>
	</section>
</template>

<script setup lang="ts">
import type { YearFilmState } from '@/utils/yearFilm'

import { generateUrl } from '@nextcloud/router'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { api } from '@/api/client'
import { errorMessage, yearFilmApi } from '@/api/yearfilm'
import { n, t } from '@/i18n'
import {
	barPercent,
	canGenerate,
	cardView,
	clampDay,
	formatFilmDay,
	maxDay,
	showMediaHint,
	waitMinutes,
} from '@/utils/yearFilm'

const state = ref<YearFilmState | null>(null)
const loading = ref(true)
const busy = ref(false)
const error = ref<string | null>(null)
const announcement = ref('')
const generating = ref(false)
const day = ref(15)
const month = ref(12)
let timer: ReturnType<typeof setInterval> | null = null
let queue: Promise<void> = Promise.resolve()

const view = computed(() => cardView(state.value))
const percent = computed(() => barPercent(state.value?.last?.status ?? '', state.value?.last?.progress ?? 0))
const skipped = computed(() => Boolean(state.value && state.value.skipYear > 0 && state.value.next && state.value.skipYear < state.value.next.year && state.value.skipYear >= new Date().getFullYear()))
const notEnough = computed(() => Boolean(state.value && showMediaHint(state.value, new Date().getFullYear())))
const artYear = computed(() => state.value?.last?.year || state.value?.next?.year || state.value?.manualYear || new Date().getFullYear())
const filmLink = computed(() => ({ path: '/films', query: { project: String(state.value?.last?.projectId ?? '') } }))

const nextText = computed(() => state.value?.next
	? formatFilmDay(state.value.next.year, state.value.month, state.value.day)
	: '')

const title = computed(() => {
	switch (view.value) {
		case 'running':
			return t('Making your %s film…', { s: artYear.value })
		case 'ready':
			return t('Your %s film is ready', { s: artYear.value })
		case 'preview':
			return t('Your %s film is ready to preview', { s: artYear.value })
		case 'error':
			return t('Your %s film could not be made', { s: artYear.value })
		case 'on':
			return t('Your year in review is on')
		default:
			return t('Your year, made into a film')
	}
})

const generateHint = computed(() => {
	const s = state.value
	if (!s) {
		return ''
	}
	if (s.manualWaitSeconds > 0) {
		const minutes = waitMinutes(s.manualWaitSeconds)
		return n('You can make one film per hour. Available again in %n minute.', 'You can make one film per hour. Available again in %n minutes.', minutes)
	}
	if (s.manualMedia < s.minMedia && !notEnough.value) {
		return t('So far %s photos and videos from %s are indexed. A film needs at least %s.', { s: [s.manualMedia, s.manualYear, s.minMedia] })
	}
	return ''
})

/**
 * @param m month 1..12
 */
function monthName(m: number): string {
	return new Date(2000, m - 1, 1).toLocaleDateString(undefined, { month: 'long' })
}

/**
 * @param fileId Files file id of the rendered film
 */
function filesLink(fileId: number): string {
	return generateUrl('/f/' + fileId)
}

/**
 * @param next fresh server state
 */
function apply(next: YearFilmState): void {
	state.value = next
	day.value = next.day
	month.value = next.month
	const running = cardView(next) === 'running'
	if (running && timer === null) {
		timer = setInterval(() => void refresh(true), 3000)
	} else if (!running && timer !== null) {
		clearInterval(timer)
		timer = null
	}
}

/**
 * @param quiet do not show the loading line
 */
async function refresh(quiet = false): Promise<void> {
	try {
		const wasRunning = view.value === 'running'
		apply(await yearFilmApi.state())
		if (wasRunning && view.value !== 'running') {
			announcement.value = view.value === 'ready' ? t('Your film is ready') : t('Your film is done')
		}
	} catch (e) {
		if (!quiet) {
			error.value = e instanceof Error ? e.message : t('Something went wrong.')
		}
	} finally {
		loading.value = false
	}
}

/**
 * @param action request to run; failures become a readable line in the card
 */
async function run(action: () => Promise<YearFilmState>): Promise<void> {
	// one request at a time: a change of day and month in a row must not race on the server
	const previous = queue
	let release: () => void = () => {}
	queue = new Promise<void>((resolve) => {
		release = resolve
	})
	await previous
	busy.value = true
	error.value = null
	try {
		apply(await action())
	} catch (e) {
		const { message, status } = errorMessage(e)
		error.value = message !== '' ? t(message) : t('Something went wrong.')
		if (status === 429 || status === 409) {
			await refresh(true)
		}
	} finally {
		busy.value = false
		release()
	}
}

/**
 *
 */
async function toggle(): Promise<void> {
	if (!state.value) {
		return
	}
	const turnOn = !state.value.enabled
	await run(() => yearFilmApi.save({ enabled: turnOn }))
	announcement.value = turnOn ? t('Automatic year film is on') : t('Automatic year film is off')
}

/**
 *
 */
async function saveDate(): Promise<void> {
	day.value = clampDay(month.value, Number(day.value))
	await run(() => yearFilmApi.save({ month: month.value, day: day.value }))
}

/**
 * @param undo take back an earlier "not this year"
 */
async function skip(undo: boolean): Promise<void> {
	await run(() => yearFilmApi.skip(undo))
	announcement.value = undo ? t('The film for this year is back on') : t('No film this year')
}

/**
 *
 */
async function generate(): Promise<void> {
	generating.value = true
	try {
		await run(() => yearFilmApi.generate(state.value?.manualYear))
	} finally {
		generating.value = false
	}
	announcement.value = t('Your film is being made')
}

/**
 *
 */
async function retry(): Promise<void> {
	const id = state.value?.last?.projectId
	if (!id) {
		return
	}
	await run(async () => {
		await api.rescueProject(id)
		return yearFilmApi.state()
	})
}

onMounted(() => void refresh())
onBeforeUnmount(() => {
	if (timer !== null) {
		clearInterval(timer)
	}
})
</script>

<style scoped>
.yf {
	position: relative;
	display: grid;
	grid-template-columns: minmax(0, 220px) minmax(0, 1fr);
	gap: 24px;
	align-items: start;
	padding: 24px;
	margin-block: 24px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	box-sizing: border-box;
	max-width: 100%;
	overflow: hidden;
}

.yf *,
.yf *::before,
.yf *::after {
	box-sizing: border-box;
}

.yf__art {
	position: relative;
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 6px;
	padding: 14px 10px;
	border-radius: 12px;
	background: #14151f;
	aspect-ratio: 4 / 3;
	overflow: hidden;
}

.yf__art::before,
.yf__art::after {
	content: '';
	position: absolute;
	inset-block: 0;
	width: 6px;
	background: repeating-linear-gradient(to bottom, rgba(247, 243, 236, 0.28) 0 6px, transparent 6px 14px);
}

.yf__art::before {
	inset-inline-start: 2px;
}

.yf__art::after {
	inset-inline-end: 2px;
}

.yf__frame {
	border-radius: 4px;
	background: linear-gradient(135deg, #f2a541 0%, #b4543a 55%, #2b2d42 100%);
	opacity: 0.85;
}

.yf__frame:nth-child(2) {
	background: linear-gradient(160deg, #ffd08a, #6c7a89);
}

.yf__frame:nth-child(3) {
	background: linear-gradient(200deg, #3a506b, #f2a541);
}

.yf__frame:nth-child(4) {
	background: linear-gradient(120deg, #b4543a, #ffd08a);
}

.yf__year {
	position: absolute;
	inset: 0;
	display: grid;
	place-items: center;
	font-family: var(--chronos-serif, serif);
	font-size: 2.2rem;
	font-weight: 600;
	letter-spacing: 0.04em;
	color: #fff7e8;
	text-shadow: 0 2px 14px rgba(0, 0, 0, 0.65);
	background: radial-gradient(circle at center, rgba(20, 21, 31, 0.55), transparent 70%);
}

.yf__body {
	display: flex;
	flex-direction: column;
	gap: 12px;
	min-width: 0;
}

.yf__eyebrow {
	margin: 0;
	font-size: 0.78rem;
	font-weight: 700;
	letter-spacing: 0.12em;
	text-transform: uppercase;
	color: var(--color-primary-element, #b4700f);
}

.yf h2 {
	margin: 0;
	font-family: var(--chronos-serif, inherit);
	font-size: 1.5rem;
	line-height: 1.2;
	overflow-wrap: anywhere;
}

.yf__lead,
.yf__muted,
.yf__hint,
.yf__privacy {
	margin: 0;
	line-height: 1.5;
	overflow-wrap: anywhere;
}

.yf__lead {
	font-size: 1rem;
}

.yf__muted,
.yf__privacy {
	color: var(--color-text-maxcontrast);
	font-size: 0.9rem;
}

.yf__hint {
	padding: 10px 14px;
	border-left: 3px solid var(--color-primary-element, #f2a541);
	border-radius: var(--border-radius, 8px);
	background: var(--color-background-hover);
	font-size: 0.9rem;
}

.yf__error {
	margin: 0;
	padding: 10px 14px;
	border-left: 3px solid var(--color-element-error, #c90000);
	border-radius: var(--border-radius, 8px);
	background: var(--color-error, #ffe7e7);
	color: var(--color-error-text, inherit);
	overflow-wrap: anywhere;
}

.yf__bar {
	height: 10px;
	border-radius: 999px;
	background: var(--color-background-darker, rgba(128, 128, 128, 0.25));
	overflow: hidden;
}

.yf__bar-fill {
	display: block;
	height: 100%;
	border-radius: inherit;
	background: var(--color-primary-element, #f2a541);
	transition: width 600ms ease;
}

.yf__switch {
	margin-top: 4px;
}

.yf__toggle {
	display: inline-flex;
	align-items: center;
	gap: 12px;
	min-height: 44px;
	padding: 4px 0;
	border: 0;
	background: none;
	color: inherit;
	font: inherit;
	font-weight: 600;
	text-align: start;
	cursor: pointer;
}

.yf__toggle-track {
	position: relative;
	flex: none;
	width: 48px;
	height: 28px;
	border-radius: 999px;
	background: var(--color-border-dark, #8a8a8a);
	transition: background-color 160ms ease;
}

.yf__toggle[aria-checked='true'] .yf__toggle-track {
	background: var(--color-primary-element);
}

.yf__toggle-thumb {
	position: absolute;
	top: 3px;
	left: 3px;
	width: 22px;
	height: 22px;
	border-radius: 50%;
	background: #fff;
	box-shadow: 0 1px 3px rgba(0, 0, 0, 0.35);
	transition: transform 160ms ease;
}

.yf__toggle[aria-checked='true'] .yf__toggle-thumb {
	transform: translateX(20px);
}

.yf__settings summary {
	min-height: 44px;
	display: flex;
	align-items: center;
	gap: 8px;
	cursor: pointer;
	font-weight: 600;
	list-style: none;
}

.yf__settings summary::-webkit-details-marker {
	display: none;
}

.yf__settings summary::after {
	content: '';
	width: 8px;
	height: 8px;
	border-right: 2px solid currentColor;
	border-bottom: 2px solid currentColor;
	transform: rotate(45deg) translateY(-2px);
	transition: transform 160ms ease;
}

.yf__settings[open] summary::after {
	transform: rotate(-135deg) translateY(-2px);
}

.yf__date {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 10px;
	padding-block: 6px 2px;
}

.yf__label {
	font-size: 0.9rem;
	font-weight: 600;
}

.yf__label--hidden {
	position: absolute;
	width: 1px;
	height: 1px;
	overflow: hidden;
	clip-path: inset(50%);
	white-space: nowrap;
}

.yf__input {
	min-height: 44px;
	padding: 0 12px;
	border: 2px solid var(--color-border-maxcontrast);
	border-radius: var(--border-radius-element, 8px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font: inherit;
}

.yf__input--day {
	width: 5.5em;
}

.yf__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
}

.yf__actions--secondary {
	margin-top: 2px;
}

.yf__button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-height: 44px;
	padding: 0 18px;
	border: 2px solid var(--color-border-maxcontrast);
	border-radius: var(--border-radius-element, 8px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font: inherit;
	font-weight: 600;
	text-decoration: none;
	cursor: pointer;
	transition: background-color 160ms ease, transform 160ms ease;
}

.yf__button:hover:not(:disabled) {
	background: var(--color-background-hover);
}

.yf__button--primary {
	border-color: var(--color-primary-element);
	background: var(--color-primary-element);
	color: var(--color-primary-element-text, #fff);
}

.yf__button--primary:hover:not(:disabled) {
	background: var(--color-primary-element-hover, var(--color-primary-element));
}

.yf__button--ghost {
	border-color: transparent;
	background: transparent;
	color: var(--color-text-maxcontrast);
}

.yf__button:disabled,
.yf__toggle:disabled {
	opacity: 0.55;
	cursor: not-allowed;
}

.yf__button:focus-visible,
.yf__toggle:focus-visible,
.yf__input:focus-visible,
.yf__settings summary:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: 2px;
}

.yf__sr {
	position: absolute;
	width: 1px;
	height: 1px;
	margin: 0;
	overflow: hidden;
	clip-path: inset(50%);
	white-space: nowrap;
}

.yf--running .yf__frame {
	animation: yf-pulse 1.6s ease-in-out infinite;
	animation-delay: calc(var(--f) * 0.18s);
}

@keyframes yf-pulse {
	50% {
		opacity: 0.4;
	}
}

@media (prefers-reduced-motion: reduce) {
	.yf *,
	.yf *::before,
	.yf *::after {
		animation: none !important;
		transition: none !important;
	}
}

@media (max-width: 720px) {
	.yf {
		grid-template-columns: minmax(0, 1fr);
		padding: 18px;
		gap: 16px;
	}

	.yf__art {
		aspect-ratio: 16 / 7;
		grid-template-columns: repeat(4, 1fr);
	}

	.yf__year {
		font-size: 1.8rem;
	}

	.yf__actions .yf__button {
		flex: 1 1 100%;
	}
}
</style>
