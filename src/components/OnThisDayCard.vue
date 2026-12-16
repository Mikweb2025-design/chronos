<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section
		v-if="visible"
		class="otd"
		:class="{ 'otd--still': reduced.active() }"
		aria-labelledby="otd-title">
		<RouterLink
			class="otd__mosaic"
			:to="pageLink"
			:aria-label="t('Open your memories of this day')"
			:class="'otd__mosaic--' + tiles.length">
			<span
				v-for="(tile, index) in tiles"
				:key="tile.fileId"
				class="otd__tile"
				:class="{ 'otd__tile--hero': index === 0, 'otd__tile--empty': failed.has(tile.fileId) }"
				:style="{ '--i': index }">
				<img
					v-if="!failed.has(tile.fileId)"
					:src="frameUrl(tile.fileId, index === 0 ? 720 : 360, index === 0 ? 540 : 270)"
					alt=""
					loading="lazy"
					decoding="async"
					@error="failed.add(tile.fileId)">
				<svg
					v-else
					class="otd__play"
					viewBox="0 0 24 24"
					aria-hidden="true"
					focusable="false">
					<path d="M8 5.5v13l11-6.5z" fill="currentColor" />
				</svg>
				<span class="otd__year">{{ tile.year }}</span>
			</span>
		</RouterLink>

		<div class="otd__body">
			<p class="otd__eyebrow">
				{{ t('On this day') }}
			</p>
			<h2 id="otd-title">
				{{ headline }}
			</h2>
			<p class="otd__lead">
				{{ n('%n photo or video from this day', '%n photos and videos from this day', state?.total ?? 0) }}
			</p>
			<p v-if="otherYears" class="otd__years">
				{{ otherYears }}
			</p>
			<div class="otd__actions">
				<RouterLink :to="pageLink" class="otd__button otd__button--primary">
					{{ t('See your memories') }}
				</RouterLink>
				<button
					type="button"
					class="otd__button"
					:disabled="busy"
					@click="hideDay">
					{{ t('Not this day') }}
				</button>
			</div>
			<p class="otd__hint">
				<RouterLink :to="{ path: '/onthisday', query: { settings: '1' } }">
					{{ t('Settings and daily notification') }}
				</RouterLink>
			</p>
		</div>
		<p class="chronos-sr-only" role="status">
			{{ announcement }}
		</p>
	</section>
</template>

<script setup lang="ts">
import type { OtdState } from '@/utils/onThisDay'

import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { frameUrl } from '@/api/client'
import { onThisDayApi } from '@/api/onthisday'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { n, t } from '@/i18n'
import { mosaicTiles } from '@/utils/onThisDay'

const reduced = useReducedMotion()
const state = ref<OtdState | null>(null)
const busy = ref(false)
const announcement = ref('')
// previews that could not be made (a video without a poster, a file gone): they get a calm placeholder
const failed = reactive(new Set<number>())

const visible = computed(() => state.value !== null
	&& state.value.settings.card
	&& !state.value.excluded
	&& state.value.years.length > 0)

const tiles = computed(() => mosaicTiles(state.value?.years ?? [], 5))

const pageLink = computed(() => ({ path: '/onthisday', query: state.value ? { date: state.value.date.key } : {} }))

const headline = computed(() => {
	const first = state.value?.years[0]
	return first ? n('%n year ago today', '%n years ago today', first.yearsAgo) : ''
})

const otherYears = computed(() => {
	const years = (state.value?.years ?? []).slice(1).map((y) => y.year)
	if (!years.length) {
		return ''
	}
	return t('Also: %s', { s: years.slice(0, 5).join(' · ') + (years.length > 5 ? ' …' : '') })
})

/**
 * "Not this day": the date leaves the card and the notification for good.
 */
async function hideDay(): Promise<void> {
	if (!state.value) {
		return
	}
	busy.value = true
	try {
		await onThisDayApi.exclude(state.value.date.key)
		state.value = { ...state.value, excluded: true }
		announcement.value = t('This day is hidden. You can show it again in the settings of “On this day”.')
	} catch {
		// the card stays; nothing was changed
	} finally {
		busy.value = false
	}
}

onMounted(async () => {
	try {
		state.value = await onThisDayApi.show(undefined, 5)
	} catch {
		// the home page works without this card
	}
})
</script>

<style scoped>
.otd {
	--otd-ink: #14151f;
	--otd-dusk: #2b2d42;
	--otd-paper: #f7f3ec;
	--otd-amber: #f2a541;
	--otd-glow: #ffd08a;
	position: relative;
	display: grid;
	grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
	gap: clamp(20px, 3.5vw, 48px);
	align-items: center;
	padding: clamp(20px, 3vw, 36px);
	margin-block: 24px;
	border-radius: var(--border-radius-large, 12px);
	background:
		radial-gradient(90% 140% at 100% -30%, rgba(242, 165, 65, 0.22), transparent 60%),
		linear-gradient(160deg, var(--otd-ink), var(--otd-dusk));
	color: var(--otd-paper);
	overflow: hidden;
	isolation: isolate;
	max-width: 100%;
	box-sizing: border-box;
}

.otd *,
.otd *::before,
.otd *::after {
	box-sizing: border-box;
}

/* ---- mosaic ---- */
.otd__mosaic {
	position: relative;
	display: grid;
	grid-template-columns: repeat(4, minmax(0, 1fr));
	grid-template-rows: repeat(2, minmax(0, 1fr));
	gap: 8px;
	aspect-ratio: 16 / 10;
	padding: 14px 16px;
	border-radius: 14px;
	background: rgba(0, 0, 0, 0.32);
	color: inherit;
	text-decoration: none;
	min-width: 0;
}

/* film perforations on both edges */
.otd__mosaic::before,
.otd__mosaic::after {
	content: '';
	position: absolute;
	inset-block: 8px;
	width: 5px;
	background: repeating-linear-gradient(to bottom, rgba(247, 243, 236, 0.3) 0 6px, transparent 6px 14px);
	border-radius: 2px;
}

.otd__mosaic::before {
	inset-inline-start: 5px;
}

.otd__mosaic::after {
	inset-inline-end: 5px;
}

.otd__mosaic:focus-visible {
	outline: 3px solid var(--otd-glow);
	outline-offset: 3px;
}

.otd__tile {
	position: relative;
	display: block;
	overflow: hidden;
	border-radius: 7px;
	background: linear-gradient(135deg, #3a506b, #b4543a);
	min-width: 0;
	min-height: 0;
	opacity: 0;
	transform: translateY(14px) scale(0.97);
	animation: otd-in 700ms cubic-bezier(0.2, 0.8, 0.2, 1) calc(var(--i) * 110ms + 80ms) forwards;
	transition: transform 220ms ease, box-shadow 220ms ease;
}

.otd__tile--hero {
	grid-column: 1 / span 2;
	grid-row: 1 / span 2;
}

.otd__tile--empty {
	display: grid;
	place-items: center;
}

.otd__tile img {
	position: absolute;
	inset: 0;
	width: 100%;
	height: 100%;
	object-fit: cover;
	display: block;
}

.otd__tile::after {
	content: '';
	position: absolute;
	inset: 0;
	background: linear-gradient(to top, rgba(20, 21, 31, 0.78), rgba(20, 21, 31, 0) 55%);
	pointer-events: none;
}

.otd__tile--hero img {
	animation: otd-drift 18s ease-in-out 900ms infinite alternate;
}

.otd__mosaic:hover .otd__tile,
.otd__mosaic:focus-visible .otd__tile {
	box-shadow: 0 10px 24px rgba(0, 0, 0, 0.35);
}

.otd__play {
	position: relative;
	z-index: 1;
	width: 32%;
	max-width: 44px;
	color: rgba(247, 243, 236, 0.75);
}

.otd__year {
	position: absolute;
	z-index: 1;
	inset-inline-start: 10px;
	inset-block-end: 6px;
	font-family: var(--chronos-serif, serif);
	font-weight: 600;
	font-size: clamp(0.95rem, 1.8vw, 1.25rem);
	letter-spacing: 0.04em;
	line-height: 1;
	color: var(--otd-paper);
	text-shadow: 0 2px 10px rgba(0, 0, 0, 0.7);
}

.otd__tile--hero .otd__year {
	inset-inline-start: 16px;
	inset-block-end: 12px;
	font-size: clamp(2.2rem, 5.4vw, 4.2rem);
	letter-spacing: 0.02em;
}

/* with fewer photos the hero takes the room that is there */
.otd__mosaic--1 .otd__tile--hero,
.otd__mosaic--2 .otd__tile--hero {
	grid-column: 1 / -1;
}

.otd__mosaic--2 .otd__tile--hero {
	grid-row: 1;
}

.otd__mosaic--2 {
	grid-template-rows: 2fr 1fr;
}

.otd__mosaic--2 .otd__tile:nth-child(2) {
	grid-column: 1 / -1;
}

.otd__mosaic--3 .otd__tile--hero {
	grid-column: 1 / span 2;
}

/* ---- text ---- */
.otd__body {
	display: flex;
	flex-direction: column;
	gap: 10px;
	min-width: 0;
}

.otd__eyebrow {
	margin: 0;
	font-size: 0.78rem;
	font-weight: 700;
	letter-spacing: 0.14em;
	text-transform: uppercase;
	color: var(--otd-amber);
}

.otd h2 {
	margin: 0;
	font-family: var(--chronos-serif, serif);
	font-weight: 600;
	font-size: clamp(1.7rem, 3.6vw, 2.6rem);
	line-height: 1.1;
	color: var(--otd-paper);
	overflow-wrap: anywhere;
}

.otd__lead,
.otd__years,
.otd__hint {
	margin: 0;
	color: rgba(247, 243, 236, 0.82);
}

.otd__years {
	font-size: 0.92rem;
	color: var(--otd-glow);
	letter-spacing: 0.03em;
}

.otd__hint {
	font-size: 0.85rem;
}

.otd__hint a {
	color: rgba(247, 243, 236, 0.82);
	text-underline-offset: 3px;
}

.otd__hint a:hover,
.otd__hint a:focus-visible {
	color: #fff;
}

.otd__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
	margin-top: 6px;
}

.otd__button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-height: 44px;
	padding: 0 20px;
	border-radius: var(--border-radius-pill, 999px);
	border: 2px solid rgba(247, 243, 236, 0.45);
	background: transparent;
	color: var(--otd-paper);
	font: inherit;
	font-weight: 600;
	text-decoration: none;
	cursor: pointer;
	transition: background-color 160ms ease, transform 160ms ease, border-color 160ms ease;
}

.otd__button:hover:not(:disabled) {
	background: rgba(247, 243, 236, 0.12);
	border-color: var(--otd-paper);
}

.otd__button:active:not(:disabled) {
	transform: scale(0.98);
}

.otd__button--primary {
	background: var(--otd-amber);
	border-color: var(--otd-amber);
	color: var(--otd-ink);
}

.otd__button--primary:hover:not(:disabled) {
	background: var(--otd-glow);
	border-color: var(--otd-glow);
}

.otd__button:focus-visible,
.otd__hint a:focus-visible {
	outline: 3px solid var(--otd-glow);
	outline-offset: 3px;
}

.otd__button:disabled {
	opacity: 0.55;
	cursor: default;
}

@keyframes otd-in {
	to {
		opacity: 1;
		transform: none;
	}
}

@keyframes otd-drift {
	from {
		transform: scale(1);
	}

	to {
		transform: scale(1.09) translate(-1.5%, -1%);
	}
}

.otd--still .otd__tile {
	animation: none;
	opacity: 1;
	transform: none;
}

.otd--still .otd__tile--hero img {
	animation: none;
}

@media (prefers-reduced-motion: reduce) {
	.otd__tile {
		animation: none;
		opacity: 1;
		transform: none;
		transition: none;
	}

	.otd__tile--hero img {
		animation: none;
	}

	.otd__button {
		transition: none;
	}
}

@media (max-width: 760px) {
	.otd {
		grid-template-columns: minmax(0, 1fr);
	}
}
</style>
