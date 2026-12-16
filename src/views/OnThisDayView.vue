<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="otdp" :class="{ 'otdp--still': reduced.active() }" aria-labelledby="otdp-title">
		<header class="otdp__head">
			<div class="otdp__title">
				<p class="otdp__eyebrow">
					{{ t('On this day') }}
				</p>
				<h1 id="otdp-title">
					{{ label }}
				</h1>
				<p v-if="state" class="otdp__sub">
					<template v-if="state.years.length">
						{{ n('%n photo or video', '%n photos and videos', state.total) }} ·
						{{ n('%n year', '%n years', state.years.length) }}
					</template>
					<template v-else>
						{{ t('No memories to show for this day yet.') }}
					</template>
				</p>
			</div>
			<div class="otdp__nav" role="group" :aria-label="t('Choose a day')">
				<button
					type="button"
					class="otdp__step"
					:aria-label="t('Previous day')"
					@click="go(-1)">
					<svg
						viewBox="0 0 24 24"
						width="20"
						height="20"
						aria-hidden="true"
						focusable="false">
						<path
							d="m15 5-7 7 7 7"
							fill="none"
							stroke="currentColor"
							stroke-width="2.2"
							stroke-linecap="round"
							stroke-linejoin="round" />
					</svg>
				</button>
				<button
					v-if="state && !state.isToday"
					type="button"
					class="otdp__today"
					@click="goToday">
					{{ t('Today') }}
				</button>
				<button
					type="button"
					class="otdp__step"
					:aria-label="t('Next day')"
					@click="go(1)">
					<svg
						viewBox="0 0 24 24"
						width="20"
						height="20"
						aria-hidden="true"
						focusable="false">
						<path
							d="m9 5 7 7-7 7"
							fill="none"
							stroke="currentColor"
							stroke-width="2.2"
							stroke-linecap="round"
							stroke-linejoin="round" />
					</svg>
				</button>
			</div>
		</header>

		<p v-if="error" class="chronos-alert" role="alert">
			{{ error }}
		</p>
		<p v-if="loading" class="chronos-status" role="status">
			{{ t('Loading…') }}
		</p>

		<template v-if="state && !loading">
			<div v-if="state.years.length" class="otdp__film">
				<div class="otdp__film-text">
					<h2>{{ t('A film of this day') }}</h2>
					<p>
						{{ state.rendererAvailable
							? t('Chronos picks the best of every year and renders it with music, in the background.')
							: t('This server cannot render videos, but you get a film you can watch in Chronos.') }}
					</p>
					<p v-if="block === 'wait'" class="otdp__note">
						{{ n('You can make one film per hour. Available again in %n minute.', 'You can make one film per hour. Available again in %n minutes.', waitMinutes(state.filmWaitSeconds)) }}
					</p>
					<p v-else-if="block === 'busy'" class="otdp__note">
						{{ t('Another film of yours is still being made.') }}
					</p>
				</div>
				<button
					type="button"
					class="otdp__cta"
					:disabled="making || block !== null"
					@click="makeFilm">
					<svg
						viewBox="0 0 24 24"
						width="20"
						height="20"
						aria-hidden="true"
						focusable="false">
						<path d="M4 6.5A2.5 2.5 0 0 1 6.5 4h11A2.5 2.5 0 0 1 20 6.5v11a2.5 2.5 0 0 1-2.5 2.5h-11A2.5 2.5 0 0 1 4 17.5zM9.5 8.5v7l6-3.5z" fill="currentColor" />
					</svg>
					{{ making ? t('Making the film…') : t('Make a film of this day') }}
				</button>
			</div>

			<section
				v-for="(year, yi) in state.years"
				:key="year.year"
				class="otdp__year"
				:style="{ '--y': yi }"
				:aria-labelledby="'otdp-y-' + year.year">
				<header class="otdp__year-head">
					<h2 :id="'otdp-y-' + year.year">
						{{ year.year }}
					</h2>
					<p>
						{{ n('%n year ago', '%n years ago', year.yearsAgo) }} ·
						{{ n('%n photo or video', '%n photos and videos', year.count) }}
					</p>
				</header>
				<ul class="otdp__grid">
					<li v-for="item in year.items" :key="item.fileId">
						<button
							type="button"
							class="otdp__thumb"
							:class="{ 'otdp__thumb--empty': failed.has(item.fileId) }"
							:aria-label="thumbLabel(item, year.year)"
							@click="openViewer(item)">
							<img
								v-if="!failed.has(item.fileId)"
								:src="frameUrl(item.fileId, 400, 400)"
								alt=""
								loading="lazy"
								decoding="async"
								@error="failed.add(item.fileId)">
							<svg
								v-else
								viewBox="0 0 24 24"
								width="30"
								height="30"
								aria-hidden="true"
								focusable="false">
								<path d="M8 5.5v13l11-6.5z" fill="currentColor" />
							</svg>
							<span v-if="item.kind === 'video'" class="otdp__badge">{{ t('Video') }}</span>
						</button>
					</li>
				</ul>
				<p v-if="year.count > year.items.length" class="otdp__more">
					{{ n('And %n more from this year', 'And %n more from this year', year.count - year.items.length) }}
				</p>
			</section>

			<EmptyState
				v-if="!state.years.length"
				kind="photos"
				:hint="t('Chronos shows a year when it has at least %s photos or videos of the day, from the folders you chose.', { s: state.minPerYear })">
				<span>{{ t('Nothing from this day yet.') }}</span>
			</EmptyState>

			<details ref="settingsBox" class="otdp__settings" :open="settingsOpen">
				<summary>{{ t('Settings and daily notification') }}</summary>
				<div class="otdp__settings-body">
					<label class="otdp__switch">
						<input
							type="checkbox"
							:checked="state.settings.card"
							:disabled="saving"
							@change="saveSetting({ card: ($event.target as HTMLInputElement).checked })">
						<span>{{ t('Show “On this day” on the Chronos home page') }}</span>
					</label>
					<label class="otdp__switch">
						<input
							type="checkbox"
							:checked="state.settings.notify"
							:disabled="saving"
							@change="saveSetting({ notify: ($event.target as HTMLInputElement).checked })">
						<span>{{ t('Send me a daily “On this day” notification when there are memories') }}</span>
					</label>
					<p class="otdp__hint">
						{{ t('At most one notification a day, only if you have at least three photos or videos of this day in an earlier year. Chronos only reads its own index for this.') }}
					</p>
					<label class="otdp__field" :class="{ 'otdp__field--off': !state.settings.notify }">
						<span>{{ t('Notify me at') }}</span>
						<select
							class="chronos-select"
							:value="state.settings.hour"
							:disabled="saving || !state.settings.notify"
							@change="saveSetting({ hour: Number(($event.target as HTMLSelectElement).value) })">
							<option v-for="h in 24" :key="h" :value="h - 1">
								{{ hourLabel(h - 1) }}
							</option>
						</select>
						<span class="otdp__hint">{{ t('in your time zone (%s)', { s: state.timeZone }) }}</span>
					</label>

					<div class="otdp__hide">
						<button
							type="button"
							class="otdp__ghost"
							:disabled="saving"
							@click="toggleExclude(!state.excluded)">
							{{ state.excluded ? t('Show this day again') : t('Do not show this day') }}
						</button>
						<span class="otdp__hint">
							{{ state.excluded ? t('This day is hidden from the card and the notification.') : t('Hides %s from the card and the notification.', { s: label }) }}
						</span>
					</div>
					<ul v-if="state.settings.excluded.length" class="otdp__chips" :aria-label="t('Hidden days')">
						<li v-for="key in state.settings.excluded" :key="key">
							<button
								type="button"
								class="otdp__chip"
								:aria-label="t('Show %s again', { s: dayLabel(key, locale) })"
								:disabled="saving"
								@click="toggleExclude(false, key)">
								{{ dayLabel(key, locale) }} <span aria-hidden="true">×</span>
							</button>
						</li>
					</ul>
				</div>
			</details>
		</template>

		<dialog
			ref="viewer"
			class="otdp__viewer"
			:aria-label="t('Photo viewer')"
			@close="viewing = null"
			@click="onViewerClick"
			@keydown="onViewerKey">
			<template v-if="viewing">
				<img
					:key="viewing.fileId"
					class="otdp__viewer-img"
					:src="frameUrl(viewing.fileId, 1280, 960)"
					:alt="t('Photo from %s', { s: new Date(viewing.takenAt * 1000).getFullYear() })">
				<button
					type="button"
					class="otdp__viewer-btn otdp__viewer-close"
					:aria-label="t('Close')"
					@click="closeViewer">
					×
				</button>
				<button
					type="button"
					class="otdp__viewer-btn otdp__viewer-prev"
					:aria-label="t('Previous photo')"
					@click="step(-1)">
					‹
				</button>
				<button
					type="button"
					class="otdp__viewer-btn otdp__viewer-next"
					:aria-label="t('Next photo')"
					@click="step(1)">
					›
				</button>
			</template>
		</dialog>
		<p class="chronos-sr-only" role="status">
			{{ announcement }}
		</p>
	</section>
</template>

<script setup lang="ts">
import type { OtdItem, OtdSettings, OtdState } from '@/utils/onThisDay'

import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import EmptyState from '@/components/EmptyState.vue'
import { frameUrl } from '@/api/client'
import { onThisDayApi, otdError } from '@/api/onthisday'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { n, t } from '@/i18n'
import { adjacentDay, dayLabel, filmBlock, hourLabel, validDayKey, waitMinutes } from '@/utils/onThisDay'

const route = useRoute()
const router = useRouter()
const reduced = useReducedMotion()

const state = ref<OtdState | null>(null)
const loading = ref(true)
const saving = ref(false)
const making = ref(false)
const error = ref('')
const announcement = ref('')
const failed = reactive(new Set<number>())
const viewer = ref<HTMLDialogElement | null>(null)
const viewing = ref<OtdItem | null>(null)
const settingsOpen = ref(route.query.settings === '1')
const settingsBox = ref<HTMLDetailsElement | null>(null)

const locale = (document.documentElement.lang || navigator.language || 'en').replace('_', '-')
const dateParam = computed(() => validDayKey(route.query.date))
const label = computed(() => (state.value ? dayLabel(state.value.date.key, locale) : ''))
const block = computed(() => (state.value ? filmBlock(state.value) : null))
const flat = computed(() => (state.value?.years ?? []).flatMap((y) => y.items))

/**
 * @param item the photo
 * @param year year of the photo
 */
function thumbLabel(item: OtdItem, year: number): string {
	return (item.kind === 'video' ? t('Video from %s', { s: year }) : t('Photo from %s', { s: year }))
}

/**
 * Loads the day shown in the address (today without one).
 */
async function load(): Promise<void> {
	loading.value = true
	error.value = ''
	try {
		state.value = await onThisDayApi.show(dateParam.value ?? undefined, 24)
		announcement.value = t('Memories of %s', { s: label.value })
	} catch (e) {
		const { message } = otdError(e)
		error.value = message !== '' ? t(message) : t('The memories could not be loaded.')
	} finally {
		loading.value = false
	}
}

/**
 * @param delta days to move
 */
function go(delta: number): void {
	if (!state.value) {
		return
	}
	void router.replace({ path: '/onthisday', query: { date: adjacentDay(state.value.date.key, delta) } })
}

/**
 * Back to today: the address carries no date.
 */
function goToday(): void {
	void router.replace({ path: '/onthisday' })
}

/**
 * @param patch settings to change
 */
async function saveSetting(patch: Partial<Pick<OtdSettings, 'card' | 'notify' | 'hour'>>): Promise<void> {
	if (!state.value) {
		return
	}
	saving.value = true
	try {
		const settings = await onThisDayApi.save(patch)
		state.value = { ...state.value, settings }
		announcement.value = t('Saved')
	} catch {
		error.value = t('Something went wrong.')
	} finally {
		saving.value = false
	}
}

/**
 * @param hide hide (true) or show again (false)
 * @param key date to change, the shown day by default
 */
async function toggleExclude(hide: boolean, key?: string): Promise<void> {
	if (!state.value) {
		return
	}
	const target = key ?? state.value.date.key
	saving.value = true
	try {
		const result = await onThisDayApi.exclude(target, !hide)
		state.value = {
			...state.value,
			excluded: result.excluded.includes(state.value.date.key),
			settings: { ...state.value.settings, excluded: result.excluded },
		}
		announcement.value = hide ? t('This day is hidden.') : t('This day is shown again.')
	} catch {
		error.value = t('Something went wrong.')
	} finally {
		saving.value = false
	}
}

/**
 * Builds the film of the day and opens it in the film studio.
 */
async function makeFilm(): Promise<void> {
	if (!state.value) {
		return
	}
	making.value = true
	error.value = ''
	try {
		const project = await onThisDayApi.film(state.value.date.key)
		await router.push({ path: '/films', query: { project: String(project.id) } })
	} catch (e) {
		const { message, status } = otdError(e)
		error.value = message !== '' ? t(message) : t('Something went wrong.')
		if (status === 429 || status === 409) {
			await load()
		}
	} finally {
		making.value = false
	}
}

/**
 * @param item photo to show large
 */
function openViewer(item: OtdItem): void {
	viewing.value = item
	void nextTick(() => viewer.value?.showModal())
}

/**
 *
 */
function closeViewer(): void {
	viewer.value?.close()
}

/**
 * @param delta -1 or 1
 */
function step(delta: number): void {
	const list = flat.value
	const index = list.findIndex((i) => i.fileId === viewing.value?.fileId)
	if (index < 0 || !list.length) {
		return
	}
	viewing.value = list[(index + delta + list.length) % list.length]
}

/**
 * @param event key press inside the viewer
 */
function onViewerKey(event: KeyboardEvent): void {
	if (event.key === 'ArrowLeft') {
		event.preventDefault()
		step(-1)
	} else if (event.key === 'ArrowRight') {
		event.preventDefault()
		step(1)
	}
}

/**
 * A click on the dark backdrop closes the viewer.
 *
 * @param event click inside the dialog
 */
function onViewerClick(event: MouseEvent): void {
	if (event.target === viewer.value) {
		closeViewer()
	}
}

watch(dateParam, () => void load())
watch(() => route.query.settings, (value) => {
	if (value === '1') {
		settingsOpen.value = true
		if (settingsBox.value) {
			settingsBox.value.open = true
		}
	}
})

onMounted(load)
</script>

<style scoped>
.otdp {
	display: flex;
	flex-direction: column;
	gap: 28px;
	max-width: 100%;
	min-width: 0;
}

.otdp *,
.otdp *::before,
.otdp *::after {
	box-sizing: border-box;
}

.otdp__head {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	justify-content: space-between;
	gap: 16px;
}

.otdp__title {
	min-width: 0;
}

.otdp__eyebrow {
	margin: 0 0 4px;
	font-size: 0.78rem;
	font-weight: 700;
	letter-spacing: 0.14em;
	text-transform: uppercase;
	color: var(--color-primary-element, #b4700f);
}

.otdp h1 {
	margin: 0;
	font-family: var(--chronos-serif, serif);
	font-weight: 600;
	font-size: clamp(2.2rem, 6vw, 3.6rem);
	line-height: 1.05;
}

.otdp__sub {
	margin: 6px 0 0;
	color: var(--color-text-maxcontrast);
}

.otdp__nav {
	display: flex;
	align-items: center;
	gap: 6px;
}

.otdp__step,
.otdp__today {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-width: 44px;
	min-height: 44px;
	padding: 0 14px;
	border-radius: var(--border-radius-pill, 999px);
	border: 1px solid var(--color-border-maxcontrast, var(--color-border));
	background: var(--color-main-background);
	color: var(--color-main-text);
	font: inherit;
	font-weight: 600;
	cursor: pointer;
	transition: background-color 160ms ease;
}

.otdp__step:hover,
.otdp__today:hover {
	background: var(--color-background-hover);
}

.otdp__step:focus-visible,
.otdp__today:focus-visible,
.otdp__thumb:focus-visible,
.otdp__cta:focus-visible,
.otdp__ghost:focus-visible,
.otdp__chip:focus-visible,
.otdp__settings summary:focus-visible {
	outline: 3px solid var(--color-primary-element, #0082c9);
	outline-offset: 2px;
}

/* ---- film call to action ---- */
.otdp__film {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 16px 24px;
	padding: clamp(16px, 2.4vw, 24px);
	border-radius: var(--border-radius-large, 12px);
	background:
		radial-gradient(90% 160% at 100% -40%, rgba(242, 165, 65, 0.24), transparent 60%),
		linear-gradient(160deg, #14151f, #2b2d42);
	color: #f7f3ec;
}

.otdp__film-text {
	flex: 1 1 280px;
	min-width: 0;
}

.otdp__film h2 {
	margin: 0 0 4px;
	font-family: var(--chronos-serif, serif);
	font-size: 1.4rem;
	font-weight: 600;
	color: #f7f3ec;
}

.otdp__film p {
	margin: 0;
	color: rgba(247, 243, 236, 0.84);
}

.otdp__film .otdp__note {
	margin-top: 8px;
	color: #ffd08a;
}

.otdp__cta {
	display: inline-flex;
	align-items: center;
	gap: 10px;
	min-height: 48px;
	padding: 0 24px;
	border: 0;
	border-radius: var(--border-radius-pill, 999px);
	background: #f2a541;
	color: #14151f;
	font: inherit;
	font-weight: 700;
	cursor: pointer;
	transition: background-color 160ms ease, transform 160ms ease;
}

.otdp__cta:hover:not(:disabled) {
	background: #ffd08a;
}

.otdp__cta:active:not(:disabled) {
	transform: scale(0.98);
}

.otdp__cta:disabled {
	background: rgba(247, 243, 236, 0.16);
	color: rgba(247, 243, 236, 0.8);
	cursor: default;
}

.otdp__film .otdp__cta:focus-visible {
	outline-color: #ffd08a;
}

/* ---- years ---- */
.otdp__year {
	display: flex;
	flex-direction: column;
	gap: 12px;
	opacity: 0;
	transform: translateY(16px);
	animation: otdp-rise 600ms cubic-bezier(0.2, 0.8, 0.2, 1) calc(var(--y) * 90ms) forwards;
}

.otdp__year-head {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 4px 16px;
	border-bottom: 1px solid var(--color-border);
	padding-bottom: 8px;
}

.otdp__year-head h2 {
	margin: 0;
	font-family: var(--chronos-serif, serif);
	font-weight: 600;
	font-size: clamp(2rem, 5vw, 3rem);
	line-height: 1;
	color: var(--color-main-text);
}

.otdp__year-head p {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.otdp__grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(min(100%, 200px), 1fr));
	gap: 8px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.otdp__thumb {
	position: relative;
	display: grid;
	place-items: center;
	width: 100%;
	aspect-ratio: 1;
	padding: 0;
	border: 0;
	border-radius: 10px;
	overflow: hidden;
	background: linear-gradient(135deg, #3a506b, #b4543a);
	color: rgba(247, 243, 236, 0.8);
	cursor: zoom-in;
	transition: transform 200ms ease, box-shadow 200ms ease;
}

.otdp__thumb:hover {
	transform: translateY(-2px) scale(1.015);
	box-shadow: 0 10px 22px rgba(0, 0, 0, 0.28);
}

.otdp__thumb img {
	position: absolute;
	inset: 0;
	width: 100%;
	height: 100%;
	object-fit: cover;
}

.otdp__badge {
	position: absolute;
	inset-inline-start: 6px;
	inset-block-end: 6px;
	padding: 2px 8px;
	border-radius: 999px;
	background: rgba(20, 21, 31, 0.75);
	color: #f7f3ec;
	font-size: 0.75rem;
	font-weight: 600;
}

.otdp__more {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 0.9rem;
}

/* ---- settings ---- */
.otdp__settings {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	padding: 4px 18px;
	background: var(--color-main-background);
}

.otdp__settings summary {
	min-height: 48px;
	display: flex;
	align-items: center;
	cursor: pointer;
	font-weight: 600;
}

.otdp__settings-body {
	display: flex;
	flex-direction: column;
	gap: 14px;
	padding: 6px 0 18px;
}

.otdp__switch {
	display: flex;
	align-items: flex-start;
	gap: 12px;
	min-height: 32px;
	cursor: pointer;
}

.otdp__switch input {
	flex: none;
	width: 20px;
	height: 20px;
	margin: 2px 0 0;
	accent-color: var(--color-primary-element, #0082c9);
}

.otdp__field {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px 12px;
}

.otdp__field--off {
	opacity: 0.6;
}

.otdp__hint {
	margin: 0;
	font-size: 0.88rem;
	color: var(--color-text-maxcontrast);
}

.otdp__hide {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px 14px;
}

.otdp__ghost {
	min-height: 44px;
	padding: 0 18px;
	border-radius: var(--border-radius-pill, 999px);
	border: 1px solid var(--color-border-maxcontrast, var(--color-border));
	background: transparent;
	color: var(--color-main-text);
	font: inherit;
	font-weight: 600;
	cursor: pointer;
}

.otdp__ghost:hover:not(:disabled) {
	background: var(--color-background-hover);
}

.otdp__chips {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.otdp__chip {
	min-height: 36px;
	padding: 0 14px;
	border-radius: 999px;
	border: 1px solid var(--color-border);
	background: var(--color-background-dark);
	color: var(--color-main-text);
	font: inherit;
	cursor: pointer;
}

/* ---- viewer ---- */
.otdp__viewer {
	position: fixed;
	inset: 0;
	width: 100vw;
	max-width: 100vw;
	height: 100dvh;
	max-height: 100dvh;
	margin: 0;
	padding: 0;
	border: 0;
	background: rgba(8, 8, 12, 0.94);
	color: #f7f3ec;
	overflow: hidden;
}

.otdp__viewer:not([open]) {
	display: none;
}

.otdp__viewer[open] {
	display: grid;
	place-items: center;
	animation: otdp-fade 220ms ease;
}

.otdp__viewer::backdrop {
	background: rgba(8, 8, 12, 0.94);
}

.otdp__viewer-img {
	max-width: min(96vw, 1280px);
	max-height: 88dvh;
	object-fit: contain;
	border-radius: 6px;
}

.otdp__viewer-btn {
	position: absolute;
	display: grid;
	place-items: center;
	width: 48px;
	height: 48px;
	border: 0;
	border-radius: 50%;
	background: rgba(247, 243, 236, 0.14);
	color: #f7f3ec;
	font-size: 1.8rem;
	line-height: 1;
	cursor: pointer;
}

.otdp__viewer-btn:hover {
	background: rgba(247, 243, 236, 0.28);
}

.otdp__viewer-btn:focus-visible {
	outline: 3px solid #ffd08a;
	outline-offset: 2px;
}

.otdp__viewer-close {
	inset-block-start: 14px;
	inset-inline-end: 14px;
}

.otdp__viewer-prev {
	inset-inline-start: 12px;
	inset-block-start: 50%;
	transform: translateY(-50%);
}

.otdp__viewer-next {
	inset-inline-end: 12px;
	inset-block-start: 50%;
	transform: translateY(-50%);
}

@keyframes otdp-rise {
	to {
		opacity: 1;
		transform: none;
	}
}

@keyframes otdp-fade {
	from {
		opacity: 0;
	}

	to {
		opacity: 1;
	}
}

.otdp--still .otdp__year {
	animation: none;
	opacity: 1;
	transform: none;
}

@media (prefers-reduced-motion: reduce) {
	.otdp__year {
		animation: none;
		opacity: 1;
		transform: none;
	}

	.otdp__thumb,
	.otdp__step,
	.otdp__today,
	.otdp__cta {
		transition: none;
	}

	.otdp__viewer[open] {
		animation: none;
	}
}

@media (max-width: 560px) {
	.otdp__grid {
		grid-template-columns: repeat(3, minmax(0, 1fr));
		gap: 6px;
	}

	.otdp__cta {
		width: 100%;
		justify-content: center;
	}

	.otdp__viewer-prev {
		inset-inline-start: 4px;
	}

	.otdp__viewer-next {
		inset-inline-end: 4px;
	}
}
</style>
