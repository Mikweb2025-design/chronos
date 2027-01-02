<!--
SPDX-FileCopyrightText: 2027 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="tapestry" aria-labelledby="tapestry-title">
		<header class="tapestry__head">
			<h1 id="tapestry-title">
				{{ t('Tapestry') }}
			</h1>
			<p class="tapestry__sub">
				{{ t('The colours of your life, woven from your photos: every row is a year, every thread a week in its real colours.') }}
			</p>
		</header>

		<p v-if="error" class="chronos-alert" role="alert">
			{{ error }}
		</p>
		<p v-if="loading" class="chronos-status" role="status">
			{{ t('Setting up the loom…') }}
		</p>

		<template v-if="state">
			<p v-if="state.photos === 0" class="tapestry__note">
				{{ t('There are no photos in your index yet. Choose your photo folders on the overview page.') }}
			</p>

			<div class="tapestry__stage">
				<dl v-if="found && found.woven > 0" class="tapestry__facts">
					<div class="tapestry__fact tapestry__fact--hero">
						<dt>{{ t('Weeks woven') }}</dt>
						<dd>{{ number(found.woven) }}</dd>
					</div>
					<div v-for="fact in facts" :key="fact.id" class="tapestry__fact">
						<dt>{{ fact.label }}</dt>
						<dd>
							<button type="button" :aria-pressed="spot?.id === fact.id" @click="show(fact)">
								{{ fact.value }}
							</button>
							<small v-if="fact.more">{{ fact.more }}</small>
						</dd>
					</div>
				</dl>

				<div ref="frame" class="tapestry__frame">
					<canvas
						ref="canvas"
						tabindex="0"
						role="application"
						:aria-label="t('Your tapestry. Arrow keys move by week and year.')"
						aria-describedby="tapestry-now"
						@click="pick"
						@pointermove="hover"
						@pointerleave="tip = null"
						@keydown="key" />
					<p
						v-if="tip"
						class="tapestry__tip"
						:style="{ left: tip.x + 'px', top: tip.y + 'px' }"
						aria-hidden="true">
						{{ tip.text }}
					</p>
					<div v-if="untouched" class="tapestry__start">
						<h2>{{ t('The warp is ready') }}</h2>
						<p>{{ n('Chronos takes the colours from a small preview of %n photo, on this server. You can stop at any time and go on later.', 'Chronos takes the colours from small previews of %n photos, on this server. You can stop at any time and go on later.', progress.pending) }}</p>
						<button type="button" class="tapestry__button tapestry__button--primary" @click="weave">
							{{ t('Start weaving') }}
						</button>
					</div>
				</div>

				<p v-if="spot" class="tapestry__spot" role="status">
					<i v-if="spot.hex" :style="{ background: '#' + spot.hex }" />
					<span>{{ spotText }}</span>
					<button type="button" @click="clearSpot">
						{{ t('Show the whole cloth') }}
					</button>
				</p>

				<div v-if="state.photos > 0" class="tapestry__foot">
					<ul class="tapestry__legend">
						<li><i class="is-woven" />{{ t('Woven') }}</li>
						<li v-if="undyed">
							<i class="is-undyed" />{{ t('Photos, no colours yet') }}
						</li>
						<li><i class="is-bare" />{{ t('No photos: bare warp') }}</li>
						<li><i class="is-today" />{{ t('This week') }}</li>
					</ul>
					<div v-if="!untouched && progress.pending > 0" class="tapestry__work">
						<label>
							<span role="status">{{ t('%s of %s photos read', { s: [number(progress.total - progress.pending), number(progress.total)] }) }}</span>
							<progress :value="progress.total - progress.pending" :max="progress.total" />
						</label>
						<button type="button" class="tapestry__button tapestry__button--ghost" @click="weaving ? pause() : weave()">
							{{ weaving ? t('Pause') : t('Continue weaving') }}
						</button>
					</div>
					<div v-if="found && found.woven > 0 && !weaving" class="tapestry__tools">
						<button
							v-if="!still"
							type="button"
							class="tapestry__button tapestry__button--ghost"
							:disabled="playing"
							@click="play">
							{{ t('Weave it again') }}
						</button>
						<button
							type="button"
							class="tapestry__button tapestry__button--ghost"
							:disabled="printing"
							@click="print">
							{{ printing ? t('Preparing the poster…') : t('Download as poster') }}
						</button>
					</div>
				</div>

				<section v-if="seasons.length" class="tapestry__seasons" aria-labelledby="tapestry-seasons">
					<h2 id="tapestry-seasons">
						{{ t('Your seasons') }}
					</h2>
					<div v-for="season in seasons" :key="season.season">
						<h3>{{ seasonNames[season.season] }}</h3>
						<ul>
							<li v-for="[hex, share] in season.colours" :key="hex" :style="{ flexGrow: share }">
								<button
									type="button"
									:style="{ background: '#' + hex }"
									:aria-pressed="spot?.id === hex"
									:aria-label="t('%s: show the weeks with this colour', { s: colourNames[colourName(hex)] })"
									:title="colourNames[colourName(hex)]"
									@click="showColour(hex)" />
							</li>
						</ul>
					</div>
				</section>
			</div>

			<p v-if="progress.skipped > 0" class="tapestry__note">
				{{ n('%n photo has no readable preview and gave no colour.', '%n photos have no readable preview and gave no colour.', progress.skipped) }}
			</p>
			<p v-if="state.outside > 0" class="tapestry__note">
				{{ n('%n photo is dated before 1900 or in the future and is not shown.', '%n photos are dated before 1900 or in the future and are not shown.', state.outside) }}
			</p>

			<article v-if="selected !== null && state.photos > 0" class="tapestry__detail">
				<div class="tapestry__detailhead">
					<button
						type="button"
						class="tapestry__step"
						:aria-label="t('Previous week')"
						@click="step('ArrowLeft')">
						‹
					</button>
					<div id="tapestry-now" aria-live="polite">
						<h2>{{ rangeText(selected) }}</h2>
						<p>{{ threadText(selected) }}</p>
					</div>
					<button
						type="button"
						class="tapestry__step"
						:aria-label="t('Next week')"
						@click="step('ArrowRight')">
						›
					</button>
				</div>

				<ul v-if="selectedColours.length" class="tapestry__thread">
					<li v-for="[hex, share] in selectedColours" :key="hex" :style="{ flexGrow: share }">
						<button
							type="button"
							:style="{ background: '#' + hex }"
							:aria-pressed="spot?.id === hex"
							:aria-label="t('%s: show the weeks with this colour', { s: colourText(hex, share) })"
							:title="colourText(hex, share)"
							@click="showColour(hex)" />
					</li>
				</ul>

				<template v-if="detail && detail.cell === selected && detail.photos.length">
					<p class="tapestry__source">
						{{ detail.count > detail.photos.length
							? t('The colours come from these %s of %s photos, from different days where possible.', { s: [number(detail.photos.length), number(detail.count)] })
							: t('The colours come from these photos.') }}
					</p>
					<ul class="tapestry__photos">
						<li v-for="photo in detail.photos" :key="photo.fileId">
							<a
								:href="fileUrl(photo.fileId)"
								target="_blank"
								rel="noopener"
								:aria-label="photo.colours.length ? t('Open photo: %s', { s: listText(photo.colours) }) : t('Open photo')">
								<img
									v-if="(failed.get(photo.fileId) ?? 0) < 4"
									:src="thumbUrl(photo.fileId)"
									alt=""
									loading="lazy"
									@error="retry(photo.fileId)">
							</a>
							<div class="tapestry__strip" aria-hidden="true">
								<i v-for="[hex, share] in photo.colours" :key="hex" :style="{ flexGrow: share, background: '#' + hex }" />
							</div>
						</li>
					</ul>
				</template>
			</article>
		</template>
	</section>
</template>

<script setup lang="ts">
import type { Loom } from '@/utils/loom'
import type { Colour, ColourName, Findings, TapestryBatch, TapestryDetail, TapestryProgress, TapestryState, Threads } from '@/utils/tapestry'

import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, shallowRef } from 'vue'
import { fileUrl, frameUrl } from '@/api/client'
import { tapestryApi } from '@/api/tapestry'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { n, t } from '@/i18n'
import { DARK, drawCloth, drawWarp, hit, loom, shuttle } from '@/utils/loom'
import { colourName, COLUMNS, contains, findings, move, weekDays } from '@/utils/tapestry'
import { poster } from '@/utils/tapestryPoster'

interface Fact {
	id: string
	label: string
	value: string
	more: string
	cells: number[]
	best: number
}

interface Spot {
	/** fact id or colour */
	id: string
	label: string
	hex: string
	/** fixed weeks; a colour is looked up again while the cloth grows */
	cells: Set<number>
}

const motion = useReducedMotion()
const locale = (document.documentElement.lang || navigator.language || 'en').replace('_', '-')
const colourNames: Record<ColourName, string> = {
	red: t('red'),
	orange: t('orange'),
	yellow: t('yellow'),
	green: t('green'),
	teal: t('teal'),
	blue: t('blue'),
	purple: t('purple'),
	pink: t('pink'),
	brown: t('brown'),
	beige: t('beige'),
	white: t('white'),
	grey: t('grey'),
	black: t('black'),
}
const seasonNames = [t('Winter'), t('Spring'), t('Summer'), t('Autumn')]

const state = ref<TapestryState | null>(null)
const progress = ref<TapestryProgress>({ total: 0, pending: 0, skipped: 0 })
const found = shallowRef<Findings | null>(null)
const loading = ref(true)
const error = ref('')
const weaving = ref(false)
const playing = ref(false)
const printing = ref(false)
const undyed = ref(false)
const spot = shallowRef<Spot | null>(null)
const selected = ref<number | null>(null)
const selectedColours = ref<Colour[]>([])
const detail = ref<TapestryDetail | null>(null)
const tip = ref<{ x: number, y: number, text: string } | null>(null)
const canvas = ref<HTMLCanvasElement | null>(null)
const frame = ref<HTMLDivElement | null>(null)
const failed = reactive(new Map<number, number>())
const shown = reactive(new Map<number, number>())

/** changed in place, then redrawn */
const threads: Threads = new Map()
let g: Loom | null = null
let warp: HTMLCanvasElement | null = null
let cloth: HTMLCanvasElement | null = null
/** the cloth before the latest batch, while the new one fades in */
let before: HTMLCanvasElement | null = null
let fade = 1
let reveal = 1
let animation = 0
let observer: ResizeObserver | null = null
let alive = true

const still = computed(() => motion.reduced.value || motion.forced.value)
const untouched = computed(() => !weaving.value && progress.value.pending > 0 && progress.value.pending === progress.value.total - progress.value.skipped)
const seasons = computed(() => found.value?.seasons.filter((season) => season.colours.length > 0) ?? [])
const spotText = computed(() => spot.value ? spot.value.label + ' · ' + n('%n week', '%n weeks', spot.value.cells.size) : '')

const facts = computed<Fact[]>(() => {
	const now = found.value
	if (!now) {
		return []
	}
	const out: Fact[] = []
	if (now.bluest) {
		const { year, share, cells, best } = now.bluest
		out.push({ id: 'bluest', label: t('Bluest summer'), value: state.value!.south ? year + '/' + String(year + 1).slice(2) : String(year), more: t('%s blue', { s: percent(share) }), cells, best })
	}
	if (now.green) {
		const { column, cells, best } = now.green
		out.push({ id: 'green', label: t('Your year turns green'), value: t('around %s', { s: dayText(weekDays(2026 * COLUMNS + column)[0]) }), more: '', cells, best })
	}
	if (now.brightest !== null) {
		out.push({ id: 'brightest', label: t('Brightest week'), value: rangeText(now.brightest), more: '', cells: [now.brightest], best: now.brightest })
	}
	if (now.vivid !== null) {
		out.push({ id: 'vivid', label: t('Most colourful week'), value: rangeText(now.vivid), more: '', cells: [now.vivid], best: now.vivid })
	}
	return out
})

/**
 * @param value count
 */
function number(value: number): string {
	return new Intl.NumberFormat(locale).format(value)
}

/**
 * @param share 0..1
 */
function percent(share: number): string {
	return new Intl.NumberFormat(locale, { style: 'percent', maximumFractionDigits: 0 }).format(share)
}

/**
 * @param day any year
 */
function dayText(day: Date): string {
	return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', timeZone: 'UTC' }).format(day)
}

/**
 * @param cell week
 */
function rangeText(cell: number): string {
	return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })
		.formatRange(...weekDays(cell))
}

/**
 * @param hex colour
 * @param share per mille
 */
function colourText(hex: string, share: number): string {
	return colourNames[colourName(hex)] + ' ' + percent(share / 1000)
}

/**
 * Colours by name, each name once.
 *
 * @param colours
 */
function listText(colours: Colour[]): string {
	const sums = new Map<ColourName, number>()
	for (const [hex, share] of colours) {
		sums.set(colourName(hex), (sums.get(colourName(hex)) ?? 0) + share)
	}
	// rounded along the way, so the parts add up to 100%
	let before = 0
	return [...sums].sort((a, b) => b[1] - a[1]).map(([name, share]) => {
		const part = Math.round((before + share) / 10) - Math.round(before / 10)
		before += share
		return colourNames[name] + ' ' + percent(part / 100)
	}).join(', ')
}

/**
 * @param cell week
 */
function threadText(cell: number): string {
	const thread = threads.get(cell)
	if (!thread) {
		return cell > (state.value?.todayCell ?? 0) ? t('Still to be woven') : t('No photos from this week.')
	}
	return n('%n photo', '%n photos', thread.count) + ' · ' + (thread.colours.length ? listText(thread.colours) : t('no colours yet'))
}

/**
 * Month names above the cloth.
 *
 * @param style
 */
function months(style: 'short' | 'narrow'): string[] {
	const format = new Intl.DateTimeFormat(locale, { month: style, timeZone: 'UTC' })
	return Array.from({ length: 12 }, (_, month) => format.format(new Date(Date.UTC(2026, month, 15))))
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
 * A layer in device pixels, drawn once and then only copied.
 *
 * @param ratio device pixels per CSS pixel
 * @param paint
 */
function layer(ratio: number, paint: (ctx: CanvasRenderingContext2D) => void): HTMLCanvasElement {
	const element = document.createElement('canvas')
	element.width = Math.round(g!.width * ratio)
	element.height = Math.round(g!.height * ratio)
	const ctx = element.getContext('2d')
	if (ctx) {
		ctx.scale(ratio, ratio)
		paint(ctx)
	}
	return element
}

const pixelRatio = () => Math.min(3, window.devicePixelRatio || 1)

/** New size: everything is drawn again. */
function layout(): void {
	const element = canvas.value
	const width = frame.value?.clientWidth ?? 0
	if (!element || !state.value || width === 0) {
		return
	}
	const { firstYear, lastYear } = state.value
	g = loom(width, lastYear - firstYear + 1)
	const ratio = pixelRatio()
	element.width = Math.round(width * ratio)
	element.height = Math.round(g.height * ratio)
	element.style.height = g.height + 'px'
	warp = layer(ratio, (ctx) => drawWarp(ctx, g!, DARK, firstYear, months(width < 520 ? 'narrow' : 'short')))
	dye()
	before = null
	render()
}

/** The cloth alone, after a batch or a new size. */
function dye(): void {
	const ratio = pixelRatio()
	cloth = layer(ratio, (ctx) => drawCloth(ctx, g!, DARK, state.value!.firstYear, threads, ratio))
}

/**
 * @param ctx
 * @param cell
 * @param colour
 * @param line
 */
function outline(ctx: CanvasRenderingContext2D, cell: number, colour: string, line: number): void {
	const row = Math.floor(cell / COLUMNS) - state.value!.firstYear
	if (!g || row < 0 || row >= g.rows) {
		return
	}
	ctx.strokeStyle = colour
	ctx.lineWidth = line
	ctx.beginPath()
	ctx.roundRect(g.label + (cell % COLUMNS) * g.step - 1, g.top + row * g.rowHeight - 2, g.step + 2, g.rowHeight - g.pick + 4, 3)
	ctx.stroke()
}

/**
 *
 */
function render(): void {
	const ctx = canvas.value?.getContext('2d')
	if (!ctx || !g || !warp || !cloth || !state.value) {
		return
	}
	const { width, height } = g
	const copy = (source: HTMLCanvasElement) => ctx.drawImage(source, 0, 0, width, height)
	const ratio = pixelRatio()
	ctx.setTransform(ratio, 0, 0, ratio, 0, 0)
	ctx.clearRect(0, 0, width, height)
	copy(warp)

	const inner = COLUMNS * g.step
	const at = shuttle(reveal, g.rows)
	const rowTop = g.top + at.row * g.rowHeight
	ctx.save()
	if (reveal < 1) {
		ctx.beginPath()
		ctx.rect(g.label, 0, inner, rowTop)
		ctx.rect(g.label + at.from * inner, rowTop, (at.to - at.from) * inner, g.rowHeight)
		ctx.clip()
	}
	if (before && fade < 1) {
		copy(before)
		ctx.globalAlpha = fade
	}
	// with a spotlight the other weeks step back
	ctx.globalAlpha *= spot.value && reveal >= 1 ? 0.15 : 1
	copy(cloth)
	ctx.restore()

	if (spot.value && reveal >= 1) {
		ctx.save()
		ctx.beginPath()
		for (const cell of spot.value.cells) {
			// the edge of a week that stands alone reaches half a warp end further
			const left = threads.has(cell - 1) && cell % COLUMNS > 0 ? 0 : g.pitch / 2
			const right = threads.has(cell + 1) && cell % COLUMNS < COLUMNS - 1 ? 0 : g.pitch / 2
			const row = Math.floor(cell / COLUMNS) - state.value.firstYear
			ctx.rect(g.label + (cell % COLUMNS) * g.step - left, g.top + row * g.rowHeight, g.step + left + right, g.rowHeight - g.pick + 0.5)
		}
		ctx.clip()
		copy(cloth)
		ctx.restore()
	}
	if (reveal < 1) {
		drawShuttle(ctx, g.label + at.head * inner, rowTop + (g.rowHeight - g.pick) / 2, g.rowHeight)
		return
	}
	outline(ctx, state.value.todayCell, '#ffd08a', 1.5)
	if (selected.value !== null) {
		outline(ctx, selected.value, '#14151f', 5)
		outline(ctx, selected.value, '#ffffff', 2)
	}
}

/**
 * @param ctx
 * @param x
 * @param y
 * @param reach height of the light around it
 */
function drawShuttle(ctx: CanvasRenderingContext2D, x: number, y: number, reach: number): void {
	const glow = ctx.createRadialGradient(x, y, 0, x, y, reach)
	glow.addColorStop(0, 'rgba(255, 208, 138, 0.55)')
	glow.addColorStop(1, 'rgba(255, 208, 138, 0)')
	ctx.fillStyle = glow
	ctx.fillRect(x - reach, y - reach, reach * 2, reach * 2)
	ctx.fillStyle = '#f2a541'
	ctx.beginPath()
	ctx.moveTo(x - 17, y)
	ctx.quadraticCurveTo(x, y - 9, x + 17, y)
	ctx.quadraticCurveTo(x, y + 9, x - 17, y)
	ctx.fill()
	ctx.fillStyle = '#5b3813'
	ctx.fillRect(x - 6, y - 1, 12, 2)
}

/**
 * @param length milliseconds
 * @param frameAt gets 0..1
 */
function animate(length: number, frameAt: (part: number) => void): Promise<void> {
	cancelAnimationFrame(animation)
	return new Promise((resolve) => {
		const start = performance.now()
		const tick = (now: number) => {
			const part = Math.min(1, Math.max(0, (now - start) / length))
			frameAt(part)
			render()
			if (part < 1) {
				animation = requestAnimationFrame(tick)
			} else {
				resolve()
			}
		}
		animation = requestAnimationFrame(tick)
	})
}

/** The shuttle runs through all the years, once. */
async function play(): Promise<void> {
	before = null
	fade = 1
	if (motion.active() || !g || !found.value?.woven) {
		reveal = 1
		render()
		return
	}
	playing.value = true
	reveal = 0
	await animate(Math.min(5200, 900 + g.rows * 330), (part) => {
		reveal = part
	})
	playing.value = false
}

/**
 * @param event pointer position
 */
function cellAt(event: MouseEvent): number | null {
	if (!g || !state.value || !canvas.value) {
		return null
	}
	const box = canvas.value.getBoundingClientRect()
	return hit(g, event.clientX - box.left, event.clientY - box.top, state.value.firstYear)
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
	if (cell === null || !frame.value || event.pointerType === 'touch') {
		tip.value = null
		return
	}
	const box = frame.value.getBoundingClientRect()
	const edge = Math.min(190, box.width / 2)
	const x = Math.min(box.width - edge, Math.max(edge, event.clientX - box.left))
	tip.value = { x, y: event.clientY - box.top, text: rangeText(cell) + ' · ' + threadText(cell) }
}

/**
 * @param name arrow key
 */
function step(name: string): void {
	if (!state.value) {
		return
	}
	const cell = move(selected.value ?? state.value.todayCell, name, state.value.firstYear, state.value.lastYear)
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
	} else if (event.key === 'Escape') {
		clearSpot()
	}
}

/**
 * @param cell week
 */
async function select(cell: number): Promise<void> {
	selected.value = cell
	selectedColours.value = threads.get(cell)?.colours ?? []
	render()
	if (!threads.has(cell)) {
		detail.value = null
		return
	}
	try {
		const week = await tapestryApi.week(cell)
		if (selected.value === cell) {
			detail.value = week
		}
	} catch (e) {
		report(e)
	}
}

/**
 * @param fact what the cloth says
 */
function show(fact: Fact): void {
	if (spot.value?.id === fact.id) {
		clearSpot()
		return
	}
	spot.value = { id: fact.id, label: fact.label, hex: '', cells: new Set(fact.cells) }
	select(fact.best)
}

/**
 * @param hex colour
 */
function showColour(hex: string): void {
	if (spot.value?.id === hex) {
		clearSpot()
		return
	}
	spot.value = { id: hex, label: colourNames[colourName(hex)], hex, cells: withColour(hex) }
	render()
}

/**
 * @param hex colour
 */
function withColour(hex: string): Set<number> {
	return new Set([...threads].filter(([, thread]) => contains(thread.colours, hex)).map(([cell]) => cell))
}

/**
 *
 */
function clearSpot(): void {
	spot.value = null
	render()
}

/**
 * @param e what was thrown
 */
function report(e: unknown): void {
	error.value = e instanceof Error && e.message !== 'canvas' ? e.message : t('Something went wrong.')
}

/**
 * @param batch new threads
 */
function take(batch: TapestryBatch): void {
	for (const [cell, count, colours] of batch.weeks) {
		threads.set(cell, { count, colours })
	}
	progress.value = { total: batch.total, pending: batch.pending, skipped: batch.skipped }
	undyed.value = [...threads.values()].some((thread) => thread.colours.length === 0)
	found.value = findings(threads, state.value!.south)
	if (spot.value?.hex) {
		spot.value = { ...spot.value, cells: withColour(spot.value.hex) }
	}
}

/** Reads photos a few seconds at a time until done, paused or left. */
async function weave(): Promise<void> {
	if (weaving.value || !state.value) {
		return
	}
	const fresh = untouched.value
	error.value = ''
	weaving.value = true
	playing.value = false
	reveal = 1
	try {
		while (alive && weaving.value && progress.value.pending > 0) {
			const left = progress.value.pending
			const batch = await tapestryApi.weave()
			if (!alive) {
				return
			}
			take(batch)
			before = cloth
			dye()
			if (motion.active()) {
				render()
			} else {
				animate(600, (part) => {
					fade = part
				})
			}
			if (selected.value !== null && batch.weeks.some(([cell]) => cell === selected.value)) {
				select(selected.value)
			}
			if (batch.pending >= left) {
				// nothing moved: do not ask for ever
				throw new Error(t('Something went wrong.'))
			}
		}
	} catch (e) {
		report(e)
	}
	const done = progress.value.pending === 0
	weaving.value = false
	if (fresh && done && found.value?.woven) {
		selectNewest()
		await play()
	}
}

/** The batch on its way is kept, then it stops. */
function pause(): void {
	weaving.value = false
}

/** The newest week with colours is the best place to start. */
function selectNewest(): void {
	const woven = [...threads].filter(([, thread]) => thread.colours.length > 0).map(([cell]) => cell)
	if (woven.length) {
		select(Math.max(...woven))
	}
}

/**
 *
 */
async function load(): Promise<void> {
	try {
		const next = await tapestryApi.show()
		if (!alive) {
			return
		}
		state.value = next
		take(next)
		loading.value = false
		await nextTick()
		layout()
		observer = new ResizeObserver(() => {
			if (g && frame.value && frame.value.clientWidth !== g.width) {
				layout()
			}
		})
		observer.observe(frame.value!)
		selectNewest()
		await play()
	} catch (e) {
		report(e)
		loading.value = false
	}
}

/**
 *
 */
async function print(): Promise<void> {
	if (!state.value || !found.value) {
		return
	}
	printing.value = true
	error.value = ''
	// let the button say so before the browser is busy
	await new Promise((resolve) => window.setTimeout(resolve, 60))
	try {
		const { firstYear, lastYear } = state.value
		const blob = await poster(threads, firstYear, lastYear, {
			title: t('Tapestry'),
			line: (firstYear === lastYear ? String(firstYear) : firstYear + ' – ' + lastYear) + ' · ' + n('%n week woven from my photos', '%n weeks woven from my photos', found.value.woven),
			months: months('short'),
			seasons: seasons.value.map(({ season, colours }) => ({ name: seasonNames[season]!, colours })),
			facts: facts.value.map((fact) => [fact.label, fact.value]),
		})
		const link = document.createElement('a')
		link.href = URL.createObjectURL(blob)
		link.download = 'chronos-tapestry.png'
		link.click()
		window.setTimeout(() => URL.revokeObjectURL(link.href), 10000)
	} catch (e) {
		report(e)
	}
	printing.value = false
}

onMounted(load)
onBeforeUnmount(() => {
	alive = false
	cancelAnimationFrame(animation)
	observer?.disconnect()
})
</script>

<style scoped>
.tapestry {
	max-width: 1180px;
	width: 100%;
	margin: 0 auto;
}

.tapestry__head {
	margin-bottom: 18px;
}

.tapestry h1 {
	margin: 0;
	font-family: var(--chronos-serif);
	font-size: clamp(1.9rem, 4vw, 2.6rem);
	line-height: 1.15;
}

.tapestry__sub {
	max-width: 68ch;
	margin: 4px 0 0;
	color: var(--color-text-maxcontrast);
}

.tapestry__stage {
	padding: clamp(12px, 2.6vw, 32px);
	border-radius: var(--border-radius-large, 18px);
	background:
		radial-gradient(70% 60% at 15% 0%, rgba(242, 165, 65, 0.14), transparent 70%),
		linear-gradient(170deg, var(--chronos-ink), var(--chronos-dusk));
	color: #f7f3ec;
}

.tapestry__stage h2,
.tapestry__stage h3 {
	color: #f7f3ec;
}

.tapestry__facts {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: 12px 36px;
	margin: 0 0 20px;
}

.tapestry__fact dt,
.tapestry__fact dd {
	display: block;
	width: auto;
	margin: 0;
	padding: 0;
	text-align: start;
}

.tapestry__fact dt {
	color: rgba(247, 243, 236, 0.72);
	font-size: 0.8rem;
}

.tapestry__fact dd {
	font-family: var(--chronos-serif);
	font-size: 1.2rem;
	line-height: 1.4;
}

.tapestry__fact--hero dd {
	color: var(--chronos-amber-glow);
	font-size: clamp(2.2rem, 5vw, 3.4rem);
	line-height: 1.1;
}

.tapestry__fact small {
	margin-inline-start: 6px;
	color: rgba(247, 243, 236, 0.75);
	font-size: 0.9rem;
}

.tapestry__fact button,
.tapestry__spot button {
	min-height: 0;
	margin: 0;
	padding: 0;
	border: 0;
	border-bottom: 1px dashed rgba(255, 208, 138, 0.6);
	border-radius: 0;
	background: none;
	color: #f7f3ec;
	font: inherit;
	text-align: start;
	cursor: pointer;
}

.tapestry__fact button[aria-pressed='true'] {
	border-bottom: 1px solid var(--chronos-amber-glow);
	color: var(--chronos-amber-glow);
}

.tapestry__frame {
	position: relative;
	width: 100%;
}

.tapestry__frame canvas {
	display: block;
	width: 100%;
	border-radius: 6px;
	cursor: pointer;
}

.tapestry__stage :focus-visible {
	outline: 2px solid var(--chronos-amber-glow);
	outline-offset: 3px;
}

.tapestry__tip {
	position: absolute;
	z-index: 2;
	width: max-content;
	max-width: min(380px, 100%);
	margin: 0;
	padding: 5px 12px;
	border-radius: 14px;
	background: #f7f3ec;
	color: #14151f;
	font-size: 0.8rem;
	line-height: 1.35;
	text-align: center;
	pointer-events: none;
	transform: translate(-50%, calc(-100% - 14px));
}

.tapestry__start {
	position: absolute;
	inset: 50% auto auto 50%;
	width: min(430px, 92%);
	padding: clamp(16px, 4vw, 28px);
	border: 1px solid rgba(255, 208, 138, 0.35);
	border-radius: 18px;
	background: rgba(20, 21, 31, 0.92);
	box-shadow: var(--chronos-shadow-soft);
	text-align: center;
	transform: translate(-50%, -50%);
}

.tapestry__start h2 {
	margin: 0;
	font-family: var(--chronos-serif);
	font-size: 1.5rem;
}

.tapestry__start p {
	margin: 8px 0 16px;
	color: rgba(247, 243, 236, 0.85);
}

.tapestry__spot {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 6px 12px;
	margin: 12px 0 0;
	font-size: 0.92rem;
}

.tapestry__spot i {
	width: 16px;
	height: 16px;
	border: 1px solid rgba(255, 255, 255, 0.5);
	border-radius: 4px;
}

.tapestry__foot {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 12px 20px;
	margin-top: 14px;
}

.tapestry__legend {
	display: flex;
	flex-wrap: wrap;
	gap: 6px 16px;
	margin: 0;
	padding: 0;
	list-style: none;
	font-size: 0.82rem;
	color: rgba(247, 243, 236, 0.85);
}

.tapestry__legend li {
	display: flex;
	align-items: center;
	gap: 6px;
}

.tapestry__legend i {
	width: 13px;
	height: 13px;
	border-radius: 3px;
}

.tapestry__legend .is-woven {
	background: linear-gradient(180deg, #a9cbe0 34%, #7da04f 34% 67%, #8a5a35 67%);
}

.tapestry__legend .is-undyed {
	background: rgba(238, 224, 196, 0.34);
}

.tapestry__legend .is-bare {
	background: repeating-linear-gradient(90deg, rgba(238, 224, 196, 0.6) 0 1px, transparent 1px 4px);
}

.tapestry__legend .is-today {
	border: 2px solid var(--chronos-amber-glow);
}

.tapestry__work,
.tapestry__tools {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 10px 16px;
}

.tapestry__work label {
	display: grid;
	gap: 5px;
	font-size: 0.86rem;
	color: var(--chronos-amber-glow);
}

.tapestry__work progress {
	width: 220px;
	height: 6px;
	border: 0;
	border-radius: 3px;
	overflow: hidden;
	appearance: none;
	background: rgba(255, 255, 255, 0.16);
}

.tapestry__work progress::-webkit-progress-bar {
	background: rgba(255, 255, 255, 0.16);
}

.tapestry__work progress::-webkit-progress-value {
	background: var(--chronos-amber);
}

.tapestry__work progress::-moz-progress-bar {
	background: var(--chronos-amber);
}

.tapestry__button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-height: 42px;
	margin: 0;
	padding: 8px 18px;
	border: 1px solid transparent;
	border-radius: 999px;
	font-weight: 600;
	text-align: center;
	cursor: pointer;
}

.tapestry__button--ghost {
	border-color: rgba(255, 255, 255, 0.35);
	background: transparent;
	color: #f7f3ec;
}

.tapestry__button--primary {
	border-color: var(--chronos-amber);
	background: var(--chronos-amber);
	color: #1c1407;
}

.tapestry__seasons {
	display: grid;
	grid-template-columns: repeat(4, minmax(0, 1fr));
	gap: 8px 24px;
	margin-top: 24px;
	padding-top: 18px;
	border-top: 1px solid rgba(247, 243, 236, 0.16);
}

.tapestry__seasons h2 {
	grid-column: 1 / -1;
	margin: 0;
	font-family: var(--chronos-serif);
	font-size: 1.25rem;
}

.tapestry__seasons h3 {
	margin: 0 0 6px;
	font-size: 0.86rem;
	font-weight: 500;
}

.tapestry__seasons ul,
.tapestry__thread {
	display: flex;
	margin: 0;
	padding: 0;
	border-radius: 10px;
	list-style: none;
}

.tapestry__seasons li,
.tapestry__thread li {
	flex: 1 1 0;
	min-width: 24px;
}

.tapestry__seasons li button,
.tapestry__thread li button {
	display: block;
	width: 100%;
	min-width: 0;
	height: 44px;
	min-height: 0;
	margin: 0;
	padding: 0;
	border: 0;
	border-radius: 0;
	cursor: pointer;
}

.tapestry__seasons li:first-child button,
.tapestry__thread li:first-child button {
	border-start-start-radius: 10px;
	border-end-start-radius: 10px;
}

.tapestry__seasons li:last-child button,
.tapestry__thread li:last-child button {
	border-start-end-radius: 10px;
	border-end-end-radius: 10px;
}

.tapestry__seasons li button[aria-pressed='true'],
.tapestry__thread li button[aria-pressed='true'] {
	box-shadow: inset 0 0 0 2px #14151f, inset 0 0 0 4px #fff;
}

.tapestry__note,
.tapestry__source {
	margin: 10px 0;
	color: var(--color-text-maxcontrast);
}

.tapestry__detail {
	margin-top: 22px;
}

.tapestry__detailhead {
	display: flex;
	align-items: center;
	gap: 14px;
	margin-bottom: 14px;
}

.tapestry__detailhead > div {
	min-width: 0;
}

.tapestry__detail h2 {
	margin: 0;
	font-family: var(--chronos-serif);
	font-size: clamp(1.2rem, 3vw, 1.6rem);
	line-height: 1.25;
}

.tapestry__detailhead p {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.tapestry__step {
	flex: 0 0 42px;
	height: 42px;
	margin: 0;
	padding: 0;
	border-radius: 50%;
	font-size: 1.4rem;
	line-height: 1;
}

.tapestry__photos {
	display: grid;
	grid-template-columns: repeat(4, minmax(0, 1fr));
	gap: 14px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.tapestry__photos a {
	display: block;
	aspect-ratio: 4 / 3;
	overflow: hidden;
	border-radius: 10px 10px 0 0;
	background: var(--color-background-dark);
}

.tapestry__photos img {
	display: block;
	width: 100%;
	height: 100%;
	object-fit: cover;
}

.tapestry__strip {
	display: flex;
	height: 14px;
	overflow: hidden;
	border-radius: 0 0 10px 10px;
	background: var(--color-background-dark);
}

.tapestry__strip i {
	flex: 1 1 0;
}

@media (max-width: 760px) {
	.tapestry__seasons,
	.tapestry__photos {
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}

	.tapestry__facts {
		display: grid;
		grid-template-columns: repeat(2, minmax(0, 1fr));
		gap: 10px 14px;
	}

	.tapestry__fact--hero {
		grid-column: 1 / -1;
	}

	.tapestry__fact dd {
		font-size: 1.05rem;
	}

	.tapestry__fact--hero dd {
		font-size: 2.2rem;
	}
}

@media (max-width: 480px) {
	.tapestry__work,
	.tapestry__work label,
	.tapestry__work progress,
	.tapestry__tools,
	.tapestry__foot .tapestry__button {
		width: 100%;
	}
}
</style>
