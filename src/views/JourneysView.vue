<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="trips" aria-labelledby="trips-title">
		<header>
			<h1 id="trips-title">
				{{ t('Journeys') }}
			</h1>
			<p class="trips__sub">
				{{ t('Every time you left home, drawn from where your photos were taken: each loop is one journey, in its true direction.') }}
			</p>
		</header>

		<p v-if="error" class="chronos-alert" role="alert">
			{{ error }}
		</p>
		<p v-if="loading" class="chronos-status" role="status">
			{{ t('Retracing your steps…') }}
		</p>

		<template v-if="state">
			<div v-if="!state.journeys.length" class="trips__empty">
				<svg viewBox="0 0 120 120" aria-hidden="true">
					<circle cx="60" cy="60" r="6" />
					<path d="M60 60C50 40 58 16 74 18S90 46 60 60" />
					<path d="M60 60C74 72 104 76 100 92S66 92 60 60" />
				</svg>
				<h2>{{ emptyTitle }}</h2>
				<p>{{ emptyText }}</p>
				<p v-if="state.photos > 0">
					{{ n('%s of your %n photo carries a location.', '%s of your %n photos carry a location.', state.photos, { s: number(state.located) }) }}
				</p>
				<RouterLink class="trips__button trips__button--primary" to="/">
					{{ t('Overview') }}
				</RouterLink>
			</div>

			<template v-else>
				<div class="trips__stage">
					<figure class="trips__chart">
						<svg viewBox="0 0 600 600" role="img" :aria-label="chartLabel">
							<g class="trips__grid" aria-hidden="true">
								<line
									x1="300"
									y1="44"
									x2="300"
									y2="556" />
								<line
									x1="44"
									y1="300"
									x2="556"
									y2="300" />
								<circle
									v-for="ring in rings"
									:key="ring.km"
									cx="300"
									cy="300"
									:r="ring.r" />
								<text
									v-for="ring in rings"
									:key="'t' + ring.km"
									:x="ring.label.x"
									:y="ring.label.y">{{ t('%s km', { s: number(ring.km) }) }}</text>
							</g>
							<g class="trips__compass" aria-hidden="true">
								<text x="300" y="24">{{ t('N') }}</text>
								<text x="582" y="300">{{ t('E') }}</text>
								<text x="300" y="580">{{ t('S') }}</text>
								<text x="18" y="300">{{ t('W') }}</text>
							</g>
							<g aria-hidden="true">
								<path
									v-for="line in lines"
									:key="line.id"
									class="trips__loop"
									:class="{ 'is-on': line.id === shownId, 'is-new': playing && line.id === shownId }"
									:d="line.path"
									:style="{ stroke: line.colour }"
									pathLength="1"
									@click="choose(line.id)" />
								<circle
									v-for="line in lines"
									:key="'d' + line.id"
									class="trips__dot"
									:class="{ 'is-on': line.id === shownId }"
									:cx="line.tip.x"
									:cy="line.tip.y"
									:r="line.id === shownId ? 8 : 4.5"
									:style="{ fill: line.colour }"
									@click="choose(line.id)" />
							</g>
							<g class="trips__home" aria-hidden="true">
								<circle cx="300" cy="300" r="13" />
								<path d="M293 300l7-6.5 7 6.5M295.5 299v7h9v-7" />
							</g>
						</svg>
						<figcaption>{{ t('Home is in the middle. The farther out, the more the distances are squeezed together.') }}</figcaption>
					</figure>

					<div class="trips__panel">
						<p class="trips__hero">
							<strong>{{ number(shownKm) }}</strong>
							<span>{{ t('km, at least, on your journeys') }}</span>
						</p>
						<p v-if="laps(shownKm) > 0" class="trips__laps">
							{{ t('Times around the Earth: %s', { s: number(laps(shownKm)) }) }}
						</p>
						<p class="trips__muted">
							{{ n('%n journey', '%n journeys', state.total) }} · {{ n('%n day away', '%n days away', state.days) }}
						</p>

						<div class="trips__actions">
							<button
								v-if="!motion.active()"
								type="button"
								class="trips__button trips__button--primary"
								@click="playing ? stop() : play()">
								{{ playing ? t('Pause') : t('Replay my journeys') }}
							</button>
							<button
								v-if="farthest"
								type="button"
								class="trips__button"
								@click="choose(farthest.id)">
								{{ t('Farthest: %s km', { s: number(farthest.far) }) }}
							</button>
							<button
								v-if="longest"
								type="button"
								class="trips__button"
								@click="choose(longest.id)">
								{{ n('Longest: %n day', 'Longest: %n days', longest.days) }}
							</button>
						</div>

						<div v-if="shown" class="trips__card" aria-live="polite">
							<h2><i :style="{ background: colourOf(shown) }" />{{ title(shown) }}</h2>
							<p>{{ range(shown) }}</p>
							<p class="trips__muted">
								{{ n('%n day', '%n days', shown.days) }} · {{ n('%n photo', '%n photos', shown.count) }} · {{ t('farthest point %s km %s', { s: [number(shown.far), direction(shown)] }) }}
							</p>
							<ul class="trips__strip">
								<li v-for="fileId in shown.photos" :key="fileId">
									<a
										:href="fileUrl(fileId)"
										target="_blank"
										rel="noopener"
										:aria-label="t('Open a photo of this journey')">
										<img :src="frameUrl(fileId, 240, 240)" alt="" loading="lazy">
									</a>
								</li>
							</ul>
							<button
								type="button"
								class="trips__button"
								:disabled="making"
								@click="makeFilm(shown)">
								{{ making ? t('Making the film…') : t('Film of this journey') }}
							</button>
						</div>
					</div>
				</div>

				<section class="trips__log" aria-labelledby="trips-log">
					<h2 id="trips-log">
						{{ t('Logbook') }}
					</h2>
					<div v-for="group in groups" :key="group.year" class="trips__year">
						<h3><i :style="{ background: colourFor(group.year) }" />{{ group.year }}</h3>
						<ul>
							<li v-for="journey in group.journeys" :key="journey.id">
								<button
									type="button"
									:class="{ 'is-on': journey.id === shownId }"
									:aria-pressed="journey.id === shownId"
									@click="choose(journey.id, true)">
									<img :src="frameUrl(journey.photos[0]!, 160, 160)" alt="" loading="lazy">
									<span>
										<strong>{{ title(journey) }}</strong>
										<small>{{ range(journey) }}</small>
										<small>{{ t('%s km', { s: number(journey.far) }) }} · {{ n('%n day', '%n days', journey.days) }}</small>
									</span>
								</button>
							</li>
						</ul>
					</div>
					<p v-if="state.total > state.journeys.length" class="trips__muted">
						{{ t('Older journeys count in the totals but are not listed.') }}
					</p>
				</section>
				<p class="trips__note">
					{{ t('Home is the place with photos on the most days. A journey is time spent more than 60 km from it; distances are straight lines between the places photographed.') }}
				</p>
			</template>
		</template>
	</section>
</template>

<script setup lang="ts">
import type { Journey, JourneyState } from '@/utils/journeys'

import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { fileUrl, frameUrl } from '@/api/client'
import { journeysApi } from '@/api/journeys'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { n, t } from '@/i18n'
import { byYear, laps, loop, polar, radius, scaleFor, sector, tip, yearColour } from '@/utils/journeys'

const router = useRouter()
const motion = useReducedMotion()
const locale = (document.documentElement.lang || navigator.language || 'en').replace('_', '-')

const state = ref<JourneyState | null>(null)
const loading = ref(true)
const error = ref('')
const making = ref(false)
const playing = ref(false)
const selected = ref<number | null>(null)
/** how many journeys the replay has drawn; null shows all */
const drawn = ref<number | null>(null)
let timer = 0

/** oldest first, the order of the replay */
const history = computed(() => [...(state.value?.journeys ?? [])].sort((a, b) => a.from.localeCompare(b.from)))
const years = computed(() => [...new Set(history.value.map((j) => j.from.slice(0, 4)))])
const max = computed(() => scaleFor(Math.max(0, ...history.value.map((j) => j.far))))
const shownId = computed(() => selected.value)
const shown = computed(() => history.value.find((j) => j.id === shownId.value) ?? null)
const farthest = computed(() => history.value.find((j) => j.id === state.value?.farthest) ?? null)
const longest = computed(() => history.value.find((j) => j.id === state.value?.longest) ?? null)
const groups = computed(() => byYear(history.value))
const visible = computed(() => drawn.value === null ? history.value : history.value.slice(0, drawn.value))
const lines = computed(() => {
	const all = visible.value.map((j) => ({ id: j.id, path: loop(j.stops, max.value), colour: colourOf(j), tip: tip(j, max.value) }))
	// the chosen one is painted last, on top
	return all.sort((a, b) => Number(a.id === shownId.value) - Number(b.id === shownId.value))
})
const shownKm = computed(() => drawn.value === null
	? state.value?.km ?? 0
	: visible.value.reduce((sum, j) => sum + j.km, 0))
const rings = computed(() => [100, 500, 2000, 10000].filter((km) => km < max.value * 0.7).concat(max.value)
	.map((km) => ({ km, r: radius(km, max.value), label: polar(radius(km, max.value) - 9, 135) })))
const chartLabel = computed(() => t('Chart of your journeys around home. The logbook below lists each one.'))
const emptyTitle = computed(() => {
	if (state.value?.located === 0) {
		return t('No places yet')
	}
	return state.value?.home ? t('No journey yet') : t('Still looking for your home')
})
const emptyText = computed(() => {
	if (state.value?.located === 0) {
		return t('A journey needs photos with a location. Switch on location in your camera, or choose the folders that have it on the overview page.')
	}
	return state.value?.home
		? t('All your located photos are within 60 km of home, or too few were taken away to call it a journey.')
		: t('Home is found once one place has photos on at least 10 different days.')
})

/**
 * @param value count
 */
function number(value: number): string {
	return new Intl.NumberFormat(locale).format(value)
}

/**
 * @param journey one journey
 */
function range(journey: Journey): string {
	const format = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })
	const date = (iso: string) => new Date(iso + 'T12:00:00Z')
	return journey.from === journey.to
		? format.format(date(journey.from))
		: format.formatRange(date(journey.from), date(journey.to))
}

/**
 * @param journey one journey
 */
function direction(journey: Journey): string {
	return [t('north'), t('northeast'), t('east'), t('southeast'), t('south'), t('southwest'), t('west'), t('northwest')][sector(journey.bearing)]!
}

/**
 * The folder name when it says something, else where the journey led.
 *
 * @param journey one journey
 */
function title(journey: Journey): string {
	return journey.name || [
		t('Off to the north'),
		t('Off to the northeast'),
		t('Off to the east'),
		t('Off to the southeast'),
		t('Off to the south'),
		t('Off to the southwest'),
		t('Off to the west'),
		t('Off to the northwest'),
	][sector(journey.bearing)]!
}

/**
 * @param year four digits
 */
function colourFor(year: string): string {
	return yearColour(years.value.indexOf(year), years.value.length)
}

/**
 * @param journey one journey
 */
function colourOf(journey: Journey): string {
	return colourFor(journey.from.slice(0, 4))
}

/**
 * @param id journey
 * @param reveal bring the chart into view
 */
function choose(id: number, reveal = false): void {
	stop()
	selected.value = id
	if (reveal) {
		document.querySelector('.trips__stage')?.scrollIntoView({ behavior: motion.active() ? 'auto' : 'smooth', block: 'nearest' })
	}
}

/** Draws the journeys one after the other, oldest first, at most 25 seconds in all. */
function play(): void {
	stop()
	const total = history.value.length
	const pause = Math.max(150, Math.min(1100, 25000 / total))
	playing.value = true
	drawn.value = 0
	const tick = () => {
		if (drawn.value === null || drawn.value >= total) {
			stop()
			return
		}
		selected.value = history.value[drawn.value]!.id
		drawn.value++
		timer = window.setTimeout(tick, pause)
	}
	tick()
}

/**
 *
 */
function stop(): void {
	window.clearTimeout(timer)
	playing.value = false
	drawn.value = null
}

/**
 *
 */
async function load(): Promise<void> {
	try {
		state.value = await journeysApi.show()
		selected.value = state.value.farthest
	} catch (e) {
		report(e)
	}
	loading.value = false
}

/**
 * @param journey the one to film
 */
async function makeFilm(journey: Journey): Promise<void> {
	stop()
	making.value = true
	try {
		const project = await journeysApi.film(journey.id, title(journey) + ' ' + journey.from.slice(0, 4), locale)
		await router.push({ path: '/films', query: { project: String(project.id) } })
	} catch (e) {
		report(e)
	}
	making.value = false
}

/**
 * @param e what was thrown
 */
function report(e: unknown): void {
	error.value = e instanceof Error ? e.message : t('Something went wrong.')
}

onMounted(load)
onBeforeUnmount(stop)
</script>

<style scoped>
.trips {
	max-width: 1180px;
	width: 100%;
	margin: 0 auto;
}

.trips h1 {
	margin: 0;
	font-family: var(--chronos-serif);
	font-size: clamp(1.9rem, 4vw, 2.6rem);
	line-height: 1.15;
}

.trips__sub {
	margin: 4px 0 18px;
	color: var(--color-text-maxcontrast);
}

.trips__stage {
	/* the sticky navigation must not cover the chart */
	scroll-margin-top: 90px;
	display: grid;
	grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr);
	align-items: start;
	gap: 16px 32px;
	padding: clamp(10px, 2.4vw, 28px);
	border-radius: var(--border-radius-large, 18px);
	background:
		radial-gradient(60% 55% at 30% 40%, rgba(111, 92, 190, 0.32), transparent 75%),
		linear-gradient(170deg, var(--chronos-ink), var(--chronos-dusk));
	color: #f7f3ec;
}

.trips__chart {
	width: 100%;
	max-width: 640px;
	margin: 0 auto;
}

.trips__chart svg {
	display: block;
	width: 100%;
	height: auto;
}

.trips__chart figcaption {
	color: rgba(247, 243, 236, 0.66);
	font-size: 0.8rem;
	text-align: center;
}

.trips__grid line,
.trips__grid circle {
	fill: none;
	stroke: rgba(247, 243, 236, 0.14);
}

.trips__grid line {
	stroke-dasharray: 2 6;
}

.trips__grid text {
	fill: rgba(247, 243, 236, 0.62);
	font-size: 13px;
	text-anchor: middle;
	paint-order: stroke;
	stroke: #1c1d2c;
	stroke-width: 4px;
}

.trips__compass text {
	fill: rgba(247, 243, 236, 0.8);
	font-family: var(--chronos-serif);
	font-size: 20px;
	text-anchor: middle;
	dominant-baseline: central;
}

.trips__loop {
	fill: none;
	stroke-width: 1.6;
	stroke-linecap: round;
	opacity: 0.5;
	cursor: pointer;
}

.trips__loop.is-on {
	stroke-width: 3.5;
	opacity: 1;
	filter: drop-shadow(0 0 7px currentColor);
}

.trips__loop.is-new {
	stroke-dasharray: 1;
	animation: trips-draw 0.8s ease-out both;
}

@keyframes trips-draw {
	from { stroke-dashoffset: 1; }
	to { stroke-dashoffset: 0; }
}

.trips__dot {
	cursor: pointer;
}

.trips__dot.is-on {
	stroke: #fff;
	stroke-width: 2.5;
}

.trips__home circle {
	fill: #f7f3ec;
}

.trips__home path {
	fill: none;
	stroke: #14151f;
	stroke-width: 2;
	stroke-linecap: round;
	stroke-linejoin: round;
}

.trips__panel {
	min-width: 0;
}

.trips__hero {
	display: flex;
	flex-direction: column;
	margin: 0;
}

.trips__hero strong {
	color: var(--chronos-amber-glow);
	font-family: var(--chronos-serif);
	font-size: clamp(2.8rem, 7vw, 4.4rem);
	font-variant-numeric: tabular-nums;
	line-height: 1;
}

.trips__laps {
	margin: 6px 0 0;
	font-size: 1.15rem;
}

.trips__muted {
	margin: 0;
	color: rgba(247, 243, 236, 0.7);
}

.trips__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin: 14px 0 18px;
}

.trips__button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-height: 42px;
	margin: 0;
	padding: 8px 18px;
	border: 1px solid rgba(255, 255, 255, 0.35);
	border-radius: 999px;
	background: transparent;
	color: #f7f3ec;
	font-weight: 600;
	text-decoration: none;
	cursor: pointer;
}

/* also against the core button states, which would grey it out once clicked */
.trips .trips__button--primary,
.trips .trips__button--primary:hover,
.trips .trips__button--primary:focus,
.trips .trips__button--primary:active {
	border-color: var(--chronos-amber);
	background: var(--chronos-amber);
	color: #1c1407;
}

.trips__button:not(.trips__button--primary):hover {
	background: rgba(255, 255, 255, 0.1);
}

.trips__card {
	padding-top: 16px;
	border-top: 1px solid rgba(247, 243, 236, 0.16);
}

.trips__card h2 {
	display: flex;
	align-items: center;
	gap: 10px;
	margin: 0;
	color: inherit;
	font-family: var(--chronos-serif);
	font-size: 1.5rem;
	line-height: 1.25;
	overflow-wrap: anywhere;
}

.trips__card p {
	margin: 0;
}

.trips i {
	display: inline-block;
	flex: none;
	width: 12px;
	height: 12px;
	border-radius: 50%;
}

.trips__strip {
	display: grid;
	grid-template-columns: repeat(5, minmax(0, 1fr));
	gap: 6px;
	margin: 12px 0;
	padding: 0;
	list-style: none;
}

.trips__strip a {
	display: block;
	aspect-ratio: 1;
	overflow: hidden;
	border-radius: 10px;
	background: rgba(247, 243, 236, 0.1);
}

.trips__strip img {
	display: block;
	width: 100%;
	height: 100%;
	object-fit: cover;
}

.trips__log h2 {
	margin: 28px 0 8px;
	font-family: var(--chronos-serif);
}

.trips__year h3 {
	display: flex;
	align-items: center;
	gap: 8px;
	margin: 16px 0 8px;
	font-size: 1.05rem;
}

.trips__year h3 i {
	/* the light chart colours need an edge on a light page */
	box-shadow: 0 0 0 1px var(--color-text-maxcontrast);
}

.trips__year ul {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(min(100%, 270px), 1fr));
	gap: 8px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.trips__year button {
	display: flex;
	align-items: center;
	gap: 12px;
	width: 100%;
	height: 100%;
	margin: 0;
	padding: 8px;
	border: 2px solid var(--color-border);
	border-radius: 14px;
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-weight: normal;
	text-align: start;
	white-space: normal;
	cursor: pointer;
}

.trips__year button:hover {
	background: var(--color-background-hover);
}

.trips__year button.is-on {
	border-color: var(--chronos-amber);
}

.trips__year img {
	flex: none;
	width: 64px;
	height: 64px;
	border-radius: 9px;
	background: var(--color-background-dark);
	object-fit: cover;
}

.trips__year span {
	display: flex;
	flex-direction: column;
	min-width: 0;
	line-height: 1.35;
	overflow-wrap: anywhere;
}

.trips__year small {
	color: var(--color-text-maxcontrast);
}

.trips__stage :focus-visible,
.trips__year button:focus-visible {
	outline: 2px solid var(--chronos-amber);
	outline-offset: 2px;
}

.trips__note {
	max-width: 70ch;
	margin: 20px 0;
	color: var(--color-text-maxcontrast);
	font-size: 0.85rem;
}

.trips__empty {
	max-width: 520px;
	margin: 24px auto;
	text-align: center;
}

.trips__empty svg {
	width: 120px;
	height: 120px;
	fill: none;
	stroke: var(--chronos-amber);
	stroke-width: 3;
	stroke-linecap: round;
}

.trips__empty h2 {
	margin: 12px 0 4px;
}

.trips__empty .trips__button {
	margin-top: 10px;
}

@media (max-width: 900px) {
	.trips__stage {
		grid-template-columns: minmax(0, 1fr);
	}
}

@media (max-width: 480px) {
	.trips__actions .trips__button {
		flex: 1 1 100%;
	}

	/* the drawing shrinks, its labels must not */
	.trips__grid text {
		font-size: 19px;
	}

	.trips__compass text {
		font-size: 28px;
	}
}

@media (prefers-reduced-motion: reduce) {
	.trips__loop.is-new {
		animation: none;
	}
}
</style>
