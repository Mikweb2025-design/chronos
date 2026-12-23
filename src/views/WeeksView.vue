<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="weeks" aria-labelledby="weeks-title">
		<header class="weeks__head">
			<div>
				<h1 id="weeks-title">
					{{ t('Life in weeks') }}
				</h1>
				<p class="weeks__sub">
					{{ t('Every week is one tile, in the colour of its best photo.') }}
				</p>
			</div>
			<form v-if="state" class="weeks__birth" @submit.prevent="saveBirthday">
				<label for="weeks-birthday">{{ t('Your birth date') }}</label>
				<div>
					<input
						id="weeks-birthday"
						v-model="draftBirthday"
						type="date"
						min="1910-01-01"
						:max="state.today">
					<button type="submit" :disabled="draftBirthday === state.birthday">
						{{ t('Save') }}
					</button>
				</div>
				<p>{{ state.birthday ? t('One row is one year of your life. Only you can see this date.') : t('Optional. Without it, one row is one calendar year.') }}</p>
			</form>
		</header>

		<p v-if="error" class="chronos-alert" role="alert">
			{{ error }}
		</p>
		<p v-if="loading" class="chronos-status" role="status">
			{{ t('Reading your weeks…') }}
		</p>

		<template v-if="state">
			<p v-if="state.photos === 0" class="weeks__note">
				{{ t('There are no photos in your index yet. Choose your photo folders on the overview page.') }}
			</p>

			<div class="weeks__stage">
				<dl class="weeks__facts">
					<div class="weeks__fact weeks__fact--hero">
						<dt>{{ t('Weeks with photos') }}</dt>
						<dd>{{ number(state.weeks.length) }}<small> {{ t('of %s', { s: number(state.weeksSoFar) }) }}</small></dd>
					</div>
					<div v-if="state.fullest" class="weeks__fact">
						<dt>{{ t('Fullest week') }}</dt>
						<dd>
							<button type="button" @click="select(state.fullest.cell)">
								{{ n('%n photo', '%n photos', state.fullest.count) }}
							</button>
						</dd>
					</div>
					<div v-if="state.silence" class="weeks__fact">
						<dt>{{ t('Longest silence') }}</dt>
						<dd>
							<button type="button" :title="rangeText(state.silence.from, state.silence.to)" @click="select(state.silence.cell)">
								{{ n('%n week', '%n weeks', state.silence.weeks) }}
							</button>
						</dd>
					</div>
					<div v-if="nextCapsule" class="weeks__fact">
						<dt>{{ t('Next capsule') }}</dt>
						<dd>
							<button type="button" @click="select(nextCapsule.cell)">
								{{ nextCapsule.cell === state.todayCell ? t('This week') : n('in %n week', 'in %n weeks', weeksAway(state.todayCell, nextCapsule.cell)) }}
							</button>
						</dd>
					</div>
				</dl>

				<div ref="frame" class="weeks__frame">
					<canvas
						ref="canvas"
						tabindex="0"
						role="application"
						:aria-label="t('Your weeks as a grid. Arrow keys move by week and year.')"
						aria-describedby="weeks-now"
						@click="pick"
						@pointermove="hover"
						@pointerleave="tip = null"
						@keydown="key" />
					<p
						v-if="tip"
						class="weeks__tip"
						:style="{ left: tip.x + 'px', top: tip.y + 'px' }"
						aria-hidden="true">
						{{ tip.text }}
					</p>
				</div>

				<div class="weeks__foot">
					<ul class="weeks__legend">
						<li><i class="is-photo" />{{ t('Photos') }}</li>
						<li><i class="is-quiet" />{{ t('No photos') }}</li>
						<li><i class="is-today" />{{ t('This week') }}</li>
						<li><i class="is-capsule" />{{ t('Time capsule') }}</li>
						<li><i class="is-future" />{{ t('Still to come') }}</li>
					</ul>
					<p v-if="pending > 0" class="weeks__painting" role="status">
						{{ n('Colouring %n more week…', 'Colouring %n more weeks…', pending) }}
					</p>
					<button
						v-else
						type="button"
						class="weeks__button weeks__button--ghost"
						@click="poster">
						{{ t('Download as poster') }}
					</button>
				</div>
			</div>
			<p v-if="state.outside > 0" class="weeks__note">
				{{ n('%n photo is dated before your birth date, before 1900 or in the future and is not shown.', '%n photos are dated before your birth date, before 1900 or in the future and are not shown.', state.outside) }}
			</p>

			<article v-if="selected !== null" class="weeks__detail">
				<div class="weeks__detailhead">
					<button
						type="button"
						class="weeks__step"
						:aria-label="t('Previous week')"
						@click="step('ArrowLeft')">
						‹
					</button>
					<div id="weeks-now" aria-live="polite">
						<h2>{{ detail && detail.cell === selected ? rangeText(detail.from, detail.to) : '…' }}</h2>
						<p>{{ cellText(selected) }}</p>
					</div>
					<button
						type="button"
						class="weeks__step"
						:aria-label="t('Next week')"
						@click="step('ArrowRight')">
						›
					</button>
				</div>

				<ul v-for="capsule in selectedCapsules" :key="capsule.id" class="weeks__capsules">
					<li>
						<RouterLink :to="'/capsules/' + capsule.id">
							{{ capsule.open ? t('Time capsule “%s” opened %s', { s: [capsule.title, dayText(capsule.date)] }) : t('Time capsule “%s” opens %s', { s: [capsule.title, dayText(capsule.date)] }) }}
						</RouterLink>
					</li>
				</ul>

				<template v-if="detail && detail.cell === selected">
					<ul v-if="detail.photos.length" class="weeks__photos">
						<li v-for="photo in detail.photos" :key="photo.fileId">
							<a
								:href="fileUrl(photo.fileId)"
								target="_blank"
								rel="noopener"
								:aria-label="t('Photo from %s', { s: dayText(photo.date) })">
								<img
									v-if="(failed.get(photo.fileId) ?? 0) < 4"
									:src="thumbUrl(photo.fileId)"
									alt=""
									loading="lazy"
									@error="retry(photo.fileId)">
							</a>
						</li>
					</ul>
					<p v-if="detail.count > detail.photos.length" class="weeks__note">
						{{ n('and %n more photo', 'and %n more photos', detail.count - detail.photos.length) }}
					</p>
					<div class="weeks__actions">
						<button
							v-if="detail.count"
							type="button"
							class="weeks__button weeks__button--primary"
							:disabled="making"
							@click="makeFilm">
							{{ making ? t('Making the film…') : t('Film of this week') }}
						</button>
						<RouterLink v-if="detail.to > state.today" class="weeks__button weeks__button--primary" :to="capsuleLink">
							{{ t('Seal a capsule that opens this week') }}
						</RouterLink>
						<p v-else-if="!detail.count">
							{{ t('No photos from this week.') }}
						</p>
					</div>
				</template>
			</article>
		</template>
	</section>
</template>

<script setup lang="ts">
import type { Geometry, Scene, WeekDetail, WeeksState } from '@/utils/weeks'

import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { fileUrl, frameUrl } from '@/api/client'
import { weeksApi } from '@/api/weeks'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { n, t } from '@/i18n'
import { unlockAt } from '@/utils/traditions'
import { COLUMNS, draw, geometry, hit, move, weeksAway } from '@/utils/weeks'

const router = useRouter()
const motion = useReducedMotion()
const locale = (document.documentElement.lang || navigator.language || 'en').replace('_', '-')

const state = ref<WeeksState | null>(null)
const loading = ref(true)
const error = ref('')
const making = ref(false)
const pending = ref(0)
const selected = ref<number | null>(null)
const detail = ref<WeekDetail | null>(null)
const draftBirthday = ref('')
const tip = ref<{ x: number, y: number, text: string } | null>(null)
const canvas = ref<HTMLCanvasElement | null>(null)
const frame = ref<HTMLDivElement | null>(null)
const failed = reactive(new Map<number, number>())
const shown = reactive(new Map<number, number>())

/** the painted weeks; changed in place, then redrawn */
let weeks = new Map<number, { count: number, colour: string }>()
let layout: Geometry | null = null
let reveal = 0
let animation = 0
let observer: ResizeObserver | null = null
let alive = true
let loads = 0

const nextCapsule = computed(() => state.value?.capsules.find((c) => !c.open && c.cell >= state.value!.todayCell) ?? null)
const selectedCapsules = computed(() => state.value?.capsules.filter((c) => c.cell === selected.value) ?? [])
const capsuleLink = computed(() => {
	const to = detail.value?.to ?? ''
	const from = detail.value?.from ?? ''
	const today = state.value?.today ?? ''
	// a day that is still ahead
	const day = from > today ? from : to
	return { path: '/capsules', query: { at: unlockAt(day) } }
})

/**
 * @param value count
 */
function number(value: number): string {
	return new Intl.NumberFormat(locale).format(value)
}

/**
 * @param iso Y-m-d
 */
function dayText(iso: string): string {
	return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' })
		.format(new Date(iso + 'T12:00:00Z'))
}

/**
 * @param from first day
 * @param to last day
 */
function rangeText(from: string, to: string): string {
	return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })
		.formatRange(new Date(from + 'T12:00:00Z'), new Date(to + 'T12:00:00Z'))
}

/**
 * @param cell week
 */
function cellText(cell: number): string {
	const row = String(Math.floor(cell / COLUMNS))
	const week = String((cell % COLUMNS) + 1)
	const place = state.value?.birthday ? t('Age %s, week %s', { s: [row, week] }) : t('%s, week %s', { s: [row, week] })
	const count = weeks.get(cell)?.count ?? 0
	return place + ' · ' + (count ? n('%n photo', '%n photos', count) : t('No photos'))
}

/**
 * @param fileId photo
 */
function thumbUrl(fileId: number): string {
	const attempt = shown.get(fileId) ?? 0
	return frameUrl(fileId, 320, 320) + (attempt ? `&retry=${attempt}` : '')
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
 *
 */
function scene(): Scene {
	return {
		firstRow: state.value!.firstRow,
		lastRow: state.value!.lastRow,
		todayCell: state.value!.todayCell,
		weeks,
		capsules: new Set(state.value!.capsules.filter((c) => !c.open).map((c) => c.cell)),
		selected: selected.value,
		reveal,
	}
}

/**
 *
 */
function render(): void {
	const element = canvas.value
	const holder = frame.value
	if (!element || !holder || !state.value) {
		return
	}
	const width = holder.clientWidth
	layout = geometry(width, state.value.lastRow - state.value.firstRow + 1)
	const ratio = window.devicePixelRatio || 1
	element.width = Math.round(width * ratio)
	element.height = Math.round(layout.height * ratio)
	element.style.height = layout.height + 'px'
	const ctx = element.getContext('2d')
	if (!ctx) {
		return
	}
	ctx.scale(ratio, ratio)
	draw(ctx, layout, scene())
}

/** The years light up one after the other, once. */
function open(): void {
	cancelAnimationFrame(animation)
	if (motion.active()) {
		reveal = 1
		render()
		return
	}
	const start = performance.now()
	const tick = (now: number) => {
		reveal = Math.min(1, Math.max(0, (now - start) / 1300))
		render()
		if (reveal < 1) {
			animation = requestAnimationFrame(tick)
		}
	}
	animation = requestAnimationFrame(tick)
}

/**
 * @param event pointer position
 */
function cellAt(event: MouseEvent): number | null {
	if (!layout || !state.value || !canvas.value) {
		return null
	}
	const box = canvas.value.getBoundingClientRect()
	return hit(layout, event.clientX - box.left, event.clientY - box.top, state.value.firstRow, state.value.lastRow)
}

/**
 * @param event click
 */
function pick(event: MouseEvent): void {
	const cell = cellAt(event)
	if (cell !== null) {
		select(cell)
	}
}

/**
 * @param event pointer
 */
function hover(event: PointerEvent): void {
	const cell = cellAt(event)
	if (cell === null || !frame.value) {
		tip.value = null
		return
	}
	const box = frame.value.getBoundingClientRect()
	const x = Math.min(box.width - 110, Math.max(110, event.clientX - box.left))
	tip.value = { x, y: event.clientY - box.top, text: cellText(cell) }
}

/**
 * @param name arrow key
 */
function step(name: string): void {
	if (!state.value) {
		return
	}
	const cell = move(selected.value ?? state.value.todayCell, name, state.value.firstRow, state.value.lastRow)
	if (cell !== null) {
		select(cell)
	}
}

/**
 * @param event keyboard
 */
function key(event: KeyboardEvent): void {
	if (event.key.startsWith('Arrow')) {
		event.preventDefault()
		step(event.key)
	}
}

/**
 * @param cell week
 */
async function select(cell: number): Promise<void> {
	selected.value = cell
	render()
	try {
		const found = await weeksApi.week(cell)
		if (selected.value === cell) {
			detail.value = found
		}
	} catch (e) {
		report(e)
	}
}

/**
 * @param e what was thrown
 */
function report(e: unknown): void {
	error.value = e instanceof Error ? e.message : t('Something went wrong.')
}

/**
 * Colours the weeks a few seconds at a time.
 *
 * @param run
 */
async function paint(run: number): Promise<void> {
	while (alive && run === loads && pending.value > 0) {
		const done = await weeksApi.paint()
		if (run !== loads) {
			return
		}
		for (const [cell, colour] of done.weeks) {
			const week = weeks.get(cell)
			if (week) {
				week.colour = colour
			}
		}
		pending.value = done.weeks.length ? done.pending : 0
		render()
	}
}

/**
 *
 */
async function load(): Promise<void> {
	const run = ++loads
	error.value = ''
	try {
		const next = await weeksApi.show()
		if (!alive || run !== loads) {
			return
		}
		weeks = new Map(next.weeks.map(([cell, count, colour]) => [cell, { count, colour }]))
		state.value = next
		pending.value = next.pending
		draftBirthday.value = next.birthday
		loading.value = false
		await nextTick()
		if (frame.value && !observer) {
			observer = new ResizeObserver(() => render())
			observer.observe(frame.value)
		}
		// the newest week with photos is the best place to start
		const last = next.weeks[next.weeks.length - 1]
		detail.value = null
		select(last ? last[0] : next.todayCell)
		open()
		await paint(run)
	} catch (e) {
		report(e)
		loading.value = false
	}
}

/**
 *
 */
async function saveBirthday(): Promise<void> {
	error.value = ''
	try {
		await weeksApi.birthday(draftBirthday.value)
		await load()
	} catch (e) {
		report(e)
	}
}

/**
 *
 */
async function makeFilm(): Promise<void> {
	if (!detail.value) {
		return
	}
	making.value = true
	try {
		const project = await weeksApi.film(detail.value.cell, rangeText(detail.value.from, detail.value.to), locale)
		await router.push({ path: '/films', query: { project: String(project.id) } })
	} catch (e) {
		report(e)
	}
	making.value = false
}

/** A print picture of the whole grid, made in the browser. */
function poster(): void {
	if (!state.value) {
		return
	}
	const width = 1600
	const margin = 90
	const grid = geometry(width - margin * 2, state.value.lastRow - state.value.firstRow + 1)
	const element = document.createElement('canvas')
	element.width = width
	element.height = grid.height + 330
	const ctx = element.getContext('2d')
	if (!ctx) {
		return
	}
	ctx.fillStyle = '#14151f'
	ctx.fillRect(0, 0, element.width, element.height)
	ctx.fillStyle = '#f7f3ec'
	ctx.font = '64px Fraunces, Georgia, serif'
	ctx.fillText(t('Life in weeks'), margin, 140)
	ctx.fillStyle = '#ffd08a'
	ctx.font = '26px system-ui, sans-serif'
	ctx.fillText(t('Weeks with photos') + ': ' + number(state.value.weeks.length) + ' ' + t('of %s', { s: number(state.value.weeksSoFar) }) + ' · ' + dayText(state.value.today), margin, 186)
	ctx.translate(margin, 240)
	draw(ctx, grid, { ...scene(), selected: null, reveal: 1 })
	element.toBlob((blob) => {
		if (!blob) {
			return
		}
		const link = document.createElement('a')
		link.href = URL.createObjectURL(blob)
		link.download = 'chronos-life-in-weeks.png'
		link.click()
		window.setTimeout(() => URL.revokeObjectURL(link.href), 1000)
	}, 'image/png')
}

watch(motion.reduced, () => {
	reveal = 1
	render()
})
onMounted(load)
onBeforeUnmount(() => {
	alive = false
	cancelAnimationFrame(animation)
	observer?.disconnect()
})
</script>

<style scoped>
.weeks {
	max-width: 1180px;
	width: 100%;
	margin: 0 auto;
}

.weeks__head {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	justify-content: space-between;
	gap: 12px 32px;
	margin-bottom: 18px;
}

.weeks h1 {
	margin: 0;
	font-family: var(--chronos-serif);
	font-size: clamp(1.9rem, 4vw, 2.6rem);
	line-height: 1.15;
}

.weeks__sub {
	margin: 4px 0 0;
	color: var(--color-text-maxcontrast);
}

.weeks__birth label {
	display: block;
	font-weight: 600;
}

.weeks__birth div {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.weeks__birth input,
.weeks__birth button {
	margin: 4px 0;
}

.weeks__birth p {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 0.82rem;
}

.weeks__stage {
	padding: clamp(10px, 2.6vw, 32px);
	border-radius: var(--border-radius-large, 18px);
	background:
		radial-gradient(70% 60% at 15% 0%, rgba(242, 165, 65, 0.14), transparent 70%),
		linear-gradient(170deg, var(--chronos-ink), var(--chronos-dusk));
	color: #f7f3ec;
}

.weeks__facts {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: 12px 40px;
	margin: 0 0 14px;
}

.weeks__fact dt,
.weeks__fact dd {
	display: block;
	width: auto;
	margin: 0;
	padding: 0;
	text-align: start;
}

.weeks__fact dt {
	color: rgba(247, 243, 236, 0.66);
	font-size: 0.8rem;
}

.weeks__fact dd {
	font-family: var(--chronos-serif);
	font-size: 1.45rem;
	line-height: 1.3;
}

.weeks__fact--hero dd {
	color: var(--chronos-amber-glow);
	font-size: clamp(2.2rem, 5vw, 3.4rem);
	line-height: 1.1;
}

.weeks__fact small {
	color: rgba(247, 243, 236, 0.75);
	font-size: 1rem;
}

.weeks__fact button {
	min-height: 0;
	margin: 0;
	padding: 0;
	border: 0;
	border-bottom: 1px dashed rgba(255, 208, 138, 0.6);
	border-radius: 0;
	background: none;
	color: #f7f3ec;
	font: inherit;
	cursor: pointer;
}

.weeks__frame {
	position: relative;
	width: 100%;
}

.weeks__frame canvas {
	display: block;
	width: 100%;
	cursor: pointer;
	border-radius: 6px;
}

.weeks__stage :focus-visible {
	outline: 2px solid var(--chronos-amber-glow);
	outline-offset: 3px;
}

.weeks__tip {
	position: absolute;
	z-index: 2;
	margin: 0;
	padding: 4px 10px;
	border-radius: 999px;
	background: #f7f3ec;
	color: #14151f;
	font-size: 0.8rem;
	white-space: nowrap;
	pointer-events: none;
	transform: translate(-50%, calc(-100% - 14px));
}

.weeks__foot {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 10px 20px;
	margin-top: 14px;
}

.weeks__legend {
	display: flex;
	flex-wrap: wrap;
	gap: 6px 16px;
	margin: 0;
	padding: 0;
	list-style: none;
	font-size: 0.82rem;
	color: rgba(247, 243, 236, 0.8);
}

.weeks__legend li {
	display: flex;
	align-items: center;
	gap: 6px;
}

.weeks__legend i {
	width: 11px;
	height: 11px;
	border-radius: 3px;
}

.weeks__legend .is-photo {
	background: linear-gradient(135deg, #e8804f, #58a6c9);
}

.weeks__legend .is-quiet {
	background: rgba(247, 243, 236, 0.18);
}

.weeks__legend .is-today {
	border: 2px solid var(--chronos-amber-glow);
}

.weeks__legend .is-capsule {
	border-radius: 50%;
	background: var(--chronos-amber);
	box-shadow: 0 0 6px var(--chronos-amber-glow);
}

.weeks__legend .is-future {
	border: 1px solid rgba(247, 243, 236, 0.4);
}

.weeks__painting {
	margin: 0;
	font-size: 0.86rem;
	color: var(--chronos-amber-glow);
}

.weeks__button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-height: 42px;
	margin: 0;
	padding: 8px 18px;
	border: 1px solid var(--color-border-dark);
	border-radius: 999px;
	font-weight: 600;
	text-align: center;
	text-decoration: none;
	cursor: pointer;
}

.weeks__button--ghost {
	border-color: rgba(255, 255, 255, 0.35);
	background: transparent;
	color: #f7f3ec;
}

.weeks__button--primary {
	border-color: var(--chronos-amber);
	background: var(--chronos-amber);
	color: #1c1407;
}

.weeks__note {
	margin: 10px 0;
	color: var(--color-text-maxcontrast);
}

.weeks__detail {
	margin-top: 22px;
}

.weeks__detailhead {
	display: flex;
	align-items: center;
	gap: 14px;
}

.weeks__detailhead > div {
	min-width: 0;
}

.weeks__detail h2 {
	margin: 0;
	font-family: var(--chronos-serif);
	font-size: clamp(1.2rem, 3vw, 1.6rem);
	line-height: 1.25;
}

.weeks__detailhead p {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.weeks__step {
	flex: 0 0 42px;
	height: 42px;
	margin: 0;
	padding: 0;
	border-radius: 50%;
	font-size: 1.4rem;
	line-height: 1;
}

.weeks__capsules {
	margin: 12px 0 0;
	padding: 0;
	list-style: none;
}

.weeks__capsules a {
	text-decoration: underline;
	overflow-wrap: anywhere;
}

.weeks__photos {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(min(30%, 140px), 1fr));
	gap: 6px;
	margin: 14px 0 0;
	padding: 0;
	list-style: none;
}

.weeks__photos a {
	display: block;
	aspect-ratio: 1;
	overflow: hidden;
	border-radius: 8px;
	background: var(--color-background-dark);
}

.weeks__photos img {
	width: 100%;
	height: 100%;
	object-fit: cover;
}

@media (max-width: 600px) {
	.weeks__facts {
		display: grid;
		grid-template-columns: repeat(2, minmax(0, 1fr));
		gap: 10px 14px;
	}

	.weeks__fact--hero {
		grid-column: 1 / -1;
	}

	.weeks__foot .weeks__button,
	.weeks__actions .weeks__button {
		flex: 1 1 100%;
		width: 100%;
	}
}

.weeks__actions {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 10px;
	margin-top: 14px;
}
</style>
