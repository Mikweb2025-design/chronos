<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="trad" aria-labelledby="trad-title">
		<header class="trad__head">
			<h1 id="trad-title">
				{{ t('Traditions') }}
			</h1>
			<p class="trad__sub">
				{{ t('What you do again every year, found in your own photos.') }}
			</p>
		</header>

		<p v-if="error" class="chronos-alert" role="alert">
			{{ error }}
		</p>
		<p v-if="loading" class="chronos-status" role="status">
			{{ t('Reading your years…') }}
		</p>

		<template v-if="state">
			<p v-if="state.photos === 0" class="trad__empty">
				{{ t('There are no photos in your index yet. Choose your photo folders on the overview page.') }}
			</p>

			<template v-else>
				<div class="trad__stage">
					<div class="trad__wheel">
						<TraditionWheel
							:wheel="state.wheel"
							:traditions="state.traditions"
							:selected="selected?.id ?? null"
							:today="state.today"
							:locale="locale"
							:big="centre.big"
							:small="centre.small"
							:label="wheelLabel"
							@select="select" />
					</div>

					<div class="trad__side">
						<article v-if="selected" class="trad__focus" aria-live="polite">
							<p class="trad__status" :class="'trad__status--' + selected.status">
								{{ statusText(selected) }}
							</p>
							<form v-if="editing" class="trad__rename" @submit.prevent="saveName">
								<label class="chronos-sr-only" for="trad-name">{{ t('Name') }}</label>
								<input
									id="trad-name"
									ref="nameInput"
									v-model="draftName"
									class="chronos-input"
									type="text"
									maxlength="80"
									:placeholder="autoTitle(selected)"
									@keydown.esc="editing = false">
								<button type="submit" class="trad__button trad__button--primary">
									{{ t('Save') }}
								</button>
							</form>
							<h2 v-else>
								{{ title(selected) }}
							</h2>
							<p class="trad__facts">
								<template v-if="selected.name || selected.folder">
									{{ dayText(selected) }} ·
								</template>
								{{ n('%n year', '%n years', selected.years.length) }} ·
								{{ n('%n photo', '%n photos', selected.count) }}
							</p>
							<p v-if="selected.streak >= 2 && selected.status !== 'paused'" class="trad__facts">
								{{ n('%n year in a row', '%n years in a row', selected.streak) }}
							</p>
							<p v-if="selected.missed.length" class="trad__facts">
								{{ t('No photos in %s', { s: selected.missed.join(', ') }) }}
							</p>

							<div class="trad__actions">
								<RouterLink class="trad__button trad__button--primary" :to="capsuleLink(selected)">
									{{ t('Seal a capsule for next time') }}
								</RouterLink>
								<button
									type="button"
									class="trad__button"
									:disabled="making"
									@click="makeFilm(selected)">
									{{ making ? t('Making the film…') : t('Film through the years') }}
								</button>
							</div>
							<div class="trad__minor">
								<button type="button" @click="startRename(selected)">
									{{ t('Rename') }}
								</button>
								<button type="button" @click="hide(selected)">
									{{ t('Not a tradition') }}
								</button>
							</div>
						</article>

						<div v-else class="trad__none">
							<h2>{{ t('No tradition found yet') }}</h2>
							<p>
								{{ state.libraryYears < 3
									? t('A tradition needs photos from at least three different years.')
									: t('Nothing in your photos comes back at the same time in three years. Chronos only shows what it can prove.') }}
							</p>
							<p v-if="state.located === 0">
								{{ t('Your photos carry no location, so only days with unusually many photos can be compared.') }}
							</p>
						</div>
					</div>
				</div>

				<section v-if="selected" class="trad__strip" :aria-label="t('Year by year')">
					<ol ref="stripList">
						<li v-for="entry in strip" :key="entry.year" :class="{ 'is-gap': !entry.data }">
							<h3>{{ entry.year }}</h3>
							<template v-if="entry.data">
								<div class="trad__photos">
									<a
										v-for="(fileId, i) in entry.data.photos.slice(0, 3)"
										:key="fileId"
										:class="{ 'is-main': i === 0 }"
										:href="fileUrl(fileId)"
										target="_blank"
										rel="noopener"
										:aria-label="t('Photo from %s', { s: rangeText(entry.data) })">
										<img
											v-if="(failed.get(fileId) ?? 0) < 4"
											:src="thumbUrl(fileId)"
											alt=""
											loading="lazy"
											@error="retry(fileId)">
									</a>
								</div>
								<p>
									{{ rangeText(entry.data) }} · {{ n('%n photo', '%n photos', entry.data.count) }}
								</p>
							</template>
							<template v-else>
								<div class="trad__gap" />
								<p>{{ t('No photos this year') }}</p>
							</template>
						</li>
					</ol>
				</section>

				<nav v-if="state.traditions.length" class="trad__list" :aria-label="t('All traditions')">
					<h2>{{ t('All traditions') }}</h2>
					<ul>
						<li v-for="item in state.traditions" :key="item.id">
							<button
								type="button"
								:class="{ 'is-active': selected?.id === item.id }"
								:aria-pressed="selected?.id === item.id"
								@click="select(item.id)">
								<span class="trad__list-day" aria-hidden="true">
									<strong>{{ usual(item).getUTCDate() }}</strong>
									<span>{{ monthShort(item) }}</span>
								</span>
								<span class="trad__list-text">
									<strong>{{ title(item) }}</strong>
									<span>{{ statusText(item) }}</span>
								</span>
								<span class="trad__list-years">{{ n('%n year', '%n years', item.years.length) }}</span>
							</button>
						</li>
					</ul>
				</nav>

				<p v-if="state.hidden > 0" class="trad__hidden">
					{{ n('%n hidden tradition', '%n hidden traditions', state.hidden) }}
					<button type="button" class="trad__button" @click="restore">
						{{ t('Bring back') }}
					</button>
				</p>
			</template>
		</template>
	</section>
</template>

<script setup lang="ts">
import type { Tradition, TraditionState, TraditionYear } from '@/utils/traditions'

import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import TraditionWheel from '@/components/TraditionWheel.vue'
import { fileUrl, frameUrl } from '@/api/client'
import { traditionsApi } from '@/api/traditions'
import { n, t } from '@/i18n'
import { dateOfDay, unlockAt } from '@/utils/traditions'

const router = useRouter()
const state = ref<TraditionState | null>(null)
const loading = ref(true)
const making = ref(false)
const error = ref('')
const selectedId = ref<number | null>(null)
const editing = ref(false)
const draftName = ref('')
const nameInput = ref<HTMLInputElement | null>(null)
/** failed thumbnail attempts: the server refuses previews while it is busy making others */
const failed = reactive(new Map<number, number>())
const shown = reactive(new Map<number, number>())
const stripList = ref<HTMLOListElement | null>(null)

const locale = (document.documentElement.lang || navigator.language || 'en').replace('_', '-')

const selected = computed(() => state.value?.traditions.find((item) => item.id === selectedId.value)
	?? state.value?.traditions[0] ?? null)

const strip = computed(() => {
	const item = selected.value
	if (!item) {
		return []
	}
	const byYear = new Map<number, TraditionYear>(item.years.map((entry) => [entry.year, entry]))
	return [...item.years.map((entry) => entry.year), ...item.missed]
		.sort((a, b) => a - b)
		.map((year) => ({ year, data: byYear.get(year) ?? null }))
})

// the latest years are what matters: show them first
watch(strip, async () => {
	await nextTick()
	if (stripList.value) {
		stripList.value.scrollLeft = stripList.value.scrollWidth
	}
})

const centre = computed(() => {
	const item = selected.value
	if (!item) {
		return { big: String(Object.keys(state.value?.wheel ?? {}).length), small: t('years of photos') }
	}
	if (item.status === 'paused') {
		return { big: String(item.years[item.years.length - 1]!.year), small: t('last time') }
	}
	if (item.daysLeft === 0) {
		return { big: t('Now'), small: '' }
	}
	return { big: String(item.daysLeft), small: n('day to go', 'days to go', item.daysLeft) }
})

const wheelLabel = computed(() => n(
	'Wheel of your years with %n tradition. The list below describes it.',
	'Wheel of your years with %n traditions. The list below describes them.',
	state.value?.traditions.length ?? 0,
))

/**
 * @param fileId photo
 */
function thumbUrl(fileId: number): string {
	const attempt = shown.get(fileId) ?? 0
	return frameUrl(fileId, 480, 320) + (attempt ? `&retry=${attempt}` : '')
}

/**
 * @param fileId photo whose preview did not come
 */
function retry(fileId: number): void {
	const attempts = (failed.get(fileId) ?? 0) + 1
	failed.set(fileId, attempts)
	window.setTimeout(() => shown.set(fileId, attempts), 700 * attempts + Math.random() * 600)
}

/**
 * @param item tradition
 */
function usual(item: Tradition): Date {
	return dateOfDay(item.day)
}

/**
 * @param item tradition
 */
function dayText(item: Tradition): string {
	return t('around %s', { s: new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', timeZone: 'UTC' }).format(usual(item)) })
}

/**
 * @param item tradition
 */
function monthShort(item: Tradition): string {
	return new Intl.DateTimeFormat(locale, { month: 'short', timeZone: 'UTC' }).format(usual(item))
}

/**
 * The name Chronos can give by itself: the folder, or the time of year.
 *
 * @param item tradition
 */
function autoTitle(item: Tradition): string {
	if (item.folder) {
		return item.folder
	}
	const day = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', timeZone: 'UTC' }).format(usual(item))
	return item.home ? t('At home around %s', { s: day }) : t('Out around %s', { s: day })
}

/**
 * @param item tradition
 */
function title(item: Tradition): string {
	return item.name || autoTitle(item)
}

/**
 * @param item tradition
 */
function statusText(item: Tradition): string {
	if (item.status === 'paused') {
		return t('Not since %s', { s: String(item.years[item.years.length - 1]!.year) })
	}
	if (item.daysLeft === 0) {
		return t('It is that time of the year')
	}
	const due = n('Due again in %n day', 'Due again in %n days', item.daysLeft)
	return item.status === 'kept' ? t('Kept this time.') + ' ' + due : due
}

/**
 * @param entry one year
 */
function rangeText(entry: TraditionYear): string {
	const format = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', timeZone: 'UTC' })
	const from = new Date(entry.from + 'T12:00:00Z')
	return entry.from === entry.to ? format.format(from) : format.formatRange(from, new Date(entry.to + 'T12:00:00Z'))
}

/**
 * @param item tradition
 */
function capsuleLink(item: Tradition) {
	return { path: '/capsules', query: { title: `${title(item)} ${item.next.slice(0, 4)}`, at: unlockAt(item.next) } }
}

/**
 * @param id tradition
 */
function select(id: number): void {
	selectedId.value = id
	editing.value = false
}

/**
 * @param item tradition
 */
async function startRename(item: Tradition): Promise<void> {
	draftName.value = item.name
	editing.value = true
	await nextTick()
	nameInput.value?.focus()
}

/**
 * Runs a change and reports a failure in words.
 *
 * @param action what to do
 */
async function attempt(action: () => Promise<void>): Promise<void> {
	error.value = ''
	try {
		await action()
	} catch (e) {
		error.value = e instanceof Error ? e.message : t('Something went wrong.')
	}
}

/**
 *
 */
async function saveName(): Promise<void> {
	const item = selected.value
	if (!item) {
		return
	}
	await attempt(async () => {
		item.name = await traditionsApi.rename(item.id, draftName.value)
		editing.value = false
	})
}

/**
 * @param item tradition
 */
async function hide(item: Tradition): Promise<void> {
	await attempt(async () => {
		await traditionsApi.hide(item.id)
		selectedId.value = null
		await load()
	})
}

/**
 *
 */
async function restore(): Promise<void> {
	await attempt(async () => {
		await traditionsApi.restore()
		await load()
	})
}

/**
 * @param item tradition
 */
async function makeFilm(item: Tradition): Promise<void> {
	making.value = true
	await attempt(async () => {
		const project = await traditionsApi.film(item.id, title(item), locale)
		await router.push({ path: '/films', query: { project: String(project.id) } })
	})
	making.value = false
}

/**
 *
 */
async function load(): Promise<void> {
	await attempt(async () => {
		state.value = await traditionsApi.show()
	})
	loading.value = false
}

onMounted(load)
</script>

<style scoped>
.trad {
	max-width: 1180px;
	width: 100%;
	margin: 0 auto;
}

.trad__head {
	margin-bottom: 18px;
}

.trad h1 {
	margin: 0;
	font-family: var(--chronos-serif);
	font-size: clamp(1.9rem, 4vw, 2.6rem);
	line-height: 1.15;
}

.trad__sub {
	margin: 4px 0 0;
	color: var(--color-text-maxcontrast);
}

.trad__empty {
	padding: 32px;
	border: 1px dashed var(--color-border-dark);
	border-radius: var(--border-radius-large, 14px);
	text-align: center;
}

.trad__stage {
	display: grid;
	grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
	align-items: center;
	gap: clamp(16px, 3vw, 40px);
	padding: clamp(12px, 3vw, 36px);
	border-radius: var(--border-radius-large, 18px);
	background:
		radial-gradient(90% 120% at 25% 10%, rgba(242, 165, 65, 0.16), transparent 60%),
		linear-gradient(160deg, var(--chronos-ink), var(--chronos-dusk));
	color: #f7f3ec;
}

.trad__wheel {
	max-width: 620px;
	width: 100%;
	margin: 0 auto;
	padding: 8px;
}

.trad__side {
	min-width: 0;
	overflow-wrap: anywhere;
}

.trad__side h2 {
	margin: 6px 0 10px;
	font-family: var(--chronos-serif);
	font-size: clamp(1.6rem, 3vw, 2.2rem);
	line-height: 1.2;
	color: #f7f3ec;
}

.trad__status {
	display: inline-block;
	margin: 0;
	padding: 4px 12px;
	border: 1px solid rgba(255, 208, 138, 0.5);
	border-radius: 999px;
	color: var(--chronos-amber-glow);
	font-size: 0.82rem;
	font-weight: 600;
}

.trad__status--paused {
	border-color: rgba(255, 255, 255, 0.3);
	color: #c9cce4;
}

.trad__facts {
	margin: 0 0 6px;
	color: rgba(247, 243, 236, 0.82);
}

.trad__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
	margin: 20px 0 12px;
}

.trad__button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-height: 42px;
	margin: 0;
	padding: 8px 18px;
	border: 1px solid var(--color-border-dark);
	border-radius: 999px;
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-weight: 600;
	text-decoration: none;
	cursor: pointer;
}

.trad__side .trad__button {
	border-color: rgba(255, 255, 255, 0.35);
	background: transparent;
	color: #f7f3ec;
}

.trad__side .trad__button--primary {
	border-color: var(--chronos-amber);
	background: var(--chronos-amber);
	color: #1c1407;
}

.trad__minor {
	display: flex;
	flex-wrap: wrap;
	gap: 4px;
}

.trad__minor button {
	min-height: 34px;
	margin: 0;
	padding: 4px 10px;
	border: 0;
	background: transparent;
	color: rgba(247, 243, 236, 0.72);
	font-weight: 500;
	text-decoration: underline;
	cursor: pointer;
}

.trad__side :focus-visible {
	outline: 2px solid var(--chronos-amber-glow);
	outline-offset: 2px;
}

.trad__rename {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin: 10px 0;
}

.trad__rename input {
	flex: 1 1 180px;
	min-width: 0;
}

.trad__strip {
	margin-top: 22px;
}

.trad__strip ol {
	display: flex;
	gap: 14px;
	margin: 0;
	padding: 2px 2px 10px;
	list-style: none;
	overflow-x: auto;
	scroll-snap-type: x proximity;
}

.trad__strip li {
	flex: 1 0 210px;
	max-width: 320px;
	scroll-snap-align: start;
}

.trad__strip h3 {
	margin: 0 0 6px;
	font-family: var(--chronos-serif);
	font-size: 1.25rem;
}

.trad__strip p {
	margin: 6px 0 0;
	color: var(--color-text-maxcontrast);
	font-size: 0.86rem;
}

.trad__photos {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 4px;
}

.trad__photos a {
	display: block;
	aspect-ratio: 4 / 3;
	overflow: hidden;
	border-radius: 8px;
	background: var(--color-background-dark);
}

.trad__photos a.is-main {
	grid-column: 1 / -1;
	aspect-ratio: 3 / 2;
}

.trad__photos img {
	width: 100%;
	height: 100%;
	object-fit: cover;
}

.trad__gap {
	aspect-ratio: 3 / 2;
	border: 2px dashed var(--color-border-dark);
	border-radius: 8px;
}

.trad__list {
	margin-top: 26px;
}

.trad__list h2 {
	margin: 0 0 10px;
	font-size: 1.15rem;
}

.trad__list ul {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr));
	gap: 10px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.trad__list button {
	display: flex;
	align-items: center;
	gap: 14px;
	width: 100%;
	height: 100%;
	margin: 0;
	padding: 10px 14px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 14px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-weight: 400;
	text-align: start;
	cursor: pointer;
}

.trad__list button.is-active {
	border-color: var(--chronos-amber);
	box-shadow: inset 0 0 0 1px var(--chronos-amber);
}

.trad__list-day {
	display: flex;
	flex: 0 0 46px;
	flex-direction: column;
	align-items: center;
	line-height: 1.1;
}

.trad__list-day strong {
	font-family: var(--chronos-serif);
	font-size: 1.5rem;
}

.trad__list-day span,
.trad__list-text span,
.trad__list-years {
	color: var(--color-text-maxcontrast);
	font-size: 0.84rem;
}

.trad__list-text {
	display: flex;
	flex: 1;
	min-width: 0;
	flex-direction: column;
	overflow-wrap: anywhere;
}

.trad__list-years {
	white-space: nowrap;
}

.trad__hidden {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 10px;
	color: var(--color-text-maxcontrast);
}

@media (max-width: 820px) {
	.trad__stage {
		grid-template-columns: minmax(0, 1fr);
	}

	.trad__actions .trad__button {
		flex: 1 1 100%;
	}
}
</style>
