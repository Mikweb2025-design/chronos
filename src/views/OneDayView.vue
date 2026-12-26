<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="day" aria-labelledby="day-title">
		<header>
			<h1 id="day-title">
				{{ t('One day') }}
			</h1>
			<p class="day__sub">
				{{ t('All your years, folded into a single day: every photo at the time on the camera clock.') }}
			</p>
		</header>

		<p v-if="error" class="chronos-alert" role="alert">
			{{ error }}
		</p>
		<p v-if="loading" class="chronos-status" role="status">
			{{ t('Winding your clock…') }}
		</p>

		<template v-if="state">
			<div v-if="state.photos === 0" class="day__empty">
				<svg viewBox="0 0 120 120" aria-hidden="true">
					<circle cx="60" cy="60" r="46" />
					<path d="M60 30v30l20 12" />
				</svg>
				<h2>{{ t('Your clock is still empty') }}</h2>
				<p>{{ t('A photo needs the time the camera wrote into it. Choose your photo folders on the overview page, then come back.') }}</p>
				<p v-if="state.untimed > 0">
					{{ n('%n photo has no camera time and is not on the clock.', '%n photos have no camera time and are not on the clock.', state.untimed) }}
				</p>
				<RouterLink class="day__button day__button--primary" to="/">
					{{ t('Overview') }}
				</RouterLink>
			</div>

			<div v-else class="day__stage" :style="{ '--sky': sky(minute) }">
				<div class="day__dial">
					<svg
						ref="dial"
						viewBox="0 0 600 600"
						role="slider"
						tabindex="0"
						:aria-label="t('Time of day. Arrow keys move by a quarter of an hour.')"
						aria-valuemin="0"
						aria-valuemax="95"
						:aria-valuenow="hand"
						:aria-valuetext="valueText"
						@pointerdown="press"
						@pointermove="drag"
						@keydown="key">
						<circle
							class="day__track"
							cx="300"
							cy="300"
							r="168" />
						<g class="day__bars">
							<line
								v-for="bar in bars"
								:key="bar.slot"
								:class="{ 'is-empty': !bar.filled, 'is-hand': bar.slot === hand }"
								:x1="bar.from.x"
								:y1="bar.from.y"
								:x2="bar.to.x"
								:y2="bar.to.y"
								:style="bar.colour ? { stroke: bar.colour } : undefined" />
						</g>
						<g class="day__hours" aria-hidden="true">
							<text
								v-for="mark in marks"
								:key="mark.hour"
								:x="mark.x"
								:y="mark.y">{{ mark.label }}</text>
						</g>
						<line
							class="day__hand"
							:x1="handFrom.x"
							:y1="handFrom.y"
							:x2="handTo.x"
							:y2="handTo.y" />
						<circle
							class="day__knob"
							:cx="handTo.x"
							:cy="handTo.y"
							r="8" />
					</svg>
					<div class="day__face">
						<a
							v-if="shownPhoto"
							:href="fileUrl(shownPhoto.fileId)"
							target="_blank"
							rel="noopener"
							:aria-label="t('Photo from %s', { s: dayText(shownPhoto.date) })">
							<Transition name="day-photo">
								<img :key="shownPhoto.fileId" :src="previewUrl(shownPhoto.fileId, 640)" alt="">
							</Transition>
						</a>
						<p class="day__clock" :class="{ 'is-bare': !shownPhoto }" aria-hidden="true">
							<strong>{{ timeText(shownPhoto ? shownPhoto.minute : hand * 15) }}</strong>
							<span>{{ shownPhoto ? shownPhoto.date.slice(0, 4) : t('No photo') }}</span>
						</p>
					</div>
				</div>

				<div class="day__panel">
					<p class="day__hero">
						<strong>{{ number(state.slots.length) }}</strong>
						<span>{{ t('of 96 quarter hours of your day have a photo') }}</span>
					</p>
					<p class="day__muted">
						{{ n('%n photo', '%n photos', state.photos) }} · {{ state.first === state.last ? state.first : state.first + '–' + state.last }}
					</p>

					<div class="day__actions">
						<button type="button" class="day__button day__button--primary" @click="playing ? stop() : play()">
							{{ playing ? t('Pause') : t('Play the day') }}
						</button>
						<button
							type="button"
							class="day__button"
							:disabled="loading"
							@click="another">
							{{ t('Another day') }}
						</button>
						<button
							type="button"
							class="day__button"
							:disabled="making"
							@click="makeFilm">
							{{ making ? t('Making the film…') : t('Film of this day') }}
						</button>
					</div>

					<div class="day__now" aria-live="polite">
						<h2>{{ timeText(hand * 15) }}–{{ timeText(hand * 15 + 14) }}</h2>
						<template v-if="current">
							<p>{{ shownPhoto ? dayText(shownPhoto.date) : '' }}</p>
							<p class="day__muted">
								{{ n('%n photo', '%n photos', current.count) }} · {{ n('from %n year', 'from %n different years', current.years) }}
							</p>
						</template>
						<p v-else>
							{{ t('You have never taken a photo at this time.') }}
						</p>
					</div>
					<ul v-if="current && current.photos.length > 1" class="day__strip">
						<li v-for="(photo, i) in current.photos" :key="photo.fileId">
							<button
								type="button"
								:class="{ 'is-on': i === choice }"
								:aria-pressed="i === choice"
								:aria-label="t('Photo from %s', { s: dayText(photo.date) })"
								@click="stop(); choice = i">
								<img :src="previewUrl(photo.fileId, 160)" alt="" loading="lazy">
							</button>
						</li>
					</ul>

					<dl class="day__facts">
						<div v-if="state.busiest">
							<dt>{{ t('Busiest hour') }}</dt>
							<dd>
								<button type="button" @click="jump(busiestSlot)">
									{{ timeText(state.busiest.hour * 60) }} · {{ n('%n photo', '%n photos', state.busiest.count) }}
								</button>
							</dd>
						</div>
						<div v-if="state.earliest">
							<dt>{{ t('Earliest morning') }}</dt>
							<dd>
								<button type="button" @click="show(state.earliest)">
									{{ timeText(state.earliest.minute) }} · {{ dayText(state.earliest.date) }}
								</button>
							</dd>
						</div>
						<div v-if="state.latest">
							<dt>{{ t('Latest night') }}</dt>
							<dd>
								<button type="button" @click="show(state.latest)">
									{{ timeText(state.latest.minute) }} · {{ dayText(state.latest.date) }}
								</button>
							</dd>
						</div>
						<div>
							<dt>{{ t('Never photographed') }}</dt>
							<dd v-if="state.quiet">
								<button type="button" @click="jump(state.quiet.from * 4)">
									{{ timeText(state.quiet.from * 60) }}–{{ timeText((state.quiet.from + state.quiet.hours) * 60) }}
								</button>
							</dd>
							<dd v-else>
								{{ t('No full hour is missing.') }}
							</dd>
						</div>
					</dl>
				</div>
			</div>
			<p v-if="state.photos > 0 && state.untimed > 0" class="day__note">
				{{ n('%n photo has no camera time and is not on the clock.', '%n photos have no camera time and are not on the clock.', state.untimed) }}
			</p>
		</template>
	</section>
</template>

<script setup lang="ts">
import type { DayPhoto, DayState } from '@/utils/oneday'

import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { fileUrl, frameUrl } from '@/api/client'
import { oneDayApi } from '@/api/oneday'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { n, t } from '@/i18n'
import { glow, nextInDay, point, share, sky, slotAt, SLOTS, turnBy } from '@/utils/oneday'

const router = useRouter()
const motion = useReducedMotion()
const locale = (document.documentElement.lang || navigator.language || 'en').replace('_', '-')

const state = ref<DayState | null>(null)
const loading = ref(true)
const error = ref('')
const making = ref(false)
const playing = ref(false)
const hand = ref(48)
const choice = ref(0)
const seed = ref(0)
const dial = ref<SVGSVGElement | null>(null)
const colours = reactive(new Map<number, string>())
let timer = 0
let alive = true

const bySlot = computed(() => new Map(state.value?.slots.map((s) => [s.slot, s]) ?? []))
const current = computed(() => bySlot.value.get(hand.value) ?? null)
const shownPhoto = computed(() => current.value?.photos[choice.value] ?? current.value?.photos[0] ?? null)
const minute = computed(() => hand.value * 15 + 7)
const bars = computed(() => {
	const max = Math.max(0, ...(state.value?.slots.map((s) => s.count) ?? []))
	return Array.from({ length: SLOTS }, (_, slot) => {
		const found = bySlot.value.get(slot)
		const length = found ? 82 * share(found.count, max) : 2
		return {
			slot,
			filled: !!found,
			from: point(slot * 15 + 7.5, 176),
			to: point(slot * 15 + 7.5, 176 + length),
			colour: found ? colours.get(found.photos[0]!.fileId) : undefined,
		}
	})
})
const marks = computed(() => [0, 3, 6, 9, 12, 15, 18, 21].map((hour) => ({
	hour,
	label: String(hour).padStart(2, '0'),
	...point(hour * 60, 286),
})))
const handFrom = computed(() => point(minute.value, 153))
const handTo = computed(() => point(minute.value, 260))
const busiestSlot = computed(() => {
	const hour = state.value?.busiest?.hour ?? 12
	const inside = state.value?.slots.filter((s) => Math.floor(s.slot / 4) === hour) ?? []
	return inside.sort((a, b) => b.count - a.count)[0]?.slot ?? hour * 4
})
const valueText = computed(() => {
	const time = timeText(hand.value * 15)
	return shownPhoto.value
		? time + ', ' + t('Photo from %s', { s: dayText(shownPhoto.value.date) })
		: time + ', ' + t('No photo')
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
 * @param at minute of the day
 */
function timeText(at: number): string {
	return new Intl.DateTimeFormat(locale, { hour: '2-digit', minute: '2-digit', timeZone: 'UTC' })
		.format(new Date((at % 1440) * 60000))
}

/**
 * @param fileId photo
 * @param size square preview
 */
function previewUrl(fileId: number, size: number): string {
	return frameUrl(fileId, size, size)
}

/**
 * @param slot quarter hour
 */
function move(slot: number): void {
	if (slot !== hand.value) {
		hand.value = slot
		choice.value = 0
	}
}

/**
 * @param slot quarter hour
 */
function jump(slot: number): void {
	stop()
	move(slot)
}

/**
 * @param photo one of the records of the day
 */
function show(photo: DayPhoto): void {
	jump(Math.floor(photo.minute / 15))
	const at = current.value?.photos.findIndex((p) => p.fileId === photo.fileId) ?? -1
	choice.value = Math.max(0, at)
}

/**
 * @param event pointer on the dial
 */
function turnTo(event: PointerEvent): void {
	const box = dial.value!.getBoundingClientRect()
	move(slotAt(event.clientX - box.left - box.width / 2, event.clientY - box.top - box.height / 2))
}

/**
 * @param event pointer down
 */
function press(event: PointerEvent): void {
	stop()
	dial.value?.setPointerCapture(event.pointerId)
	turnTo(event)
}

/**
 * @param event pointer move
 */
function drag(event: PointerEvent): void {
	if (dial.value?.hasPointerCapture(event.pointerId)) {
		turnTo(event)
	}
}

/**
 * @param event keyboard
 */
function key(event: KeyboardEvent): void {
	const steps: Record<string, number> = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1, PageUp: 4, PageDown: -4 }
	const by = steps[event.key]
	if (by !== undefined) {
		event.preventDefault()
		jump(turnBy(hand.value, by))
	} else if (event.key === 'Home' || event.key === 'End') {
		event.preventDefault()
		jump(event.key === 'Home' ? 16 : 15)
	}
}

/** From where the hand stands through the rest of the day; from the morning when it is over. */
function play(): void {
	const filled = state.value?.slots.map((s) => s.slot) ?? []
	if (nextInDay(filled, hand.value) === null) {
		move(nextInDay(filled, null) ?? hand.value)
	}
	playing.value = true
	const tick = () => {
		const next = nextInDay(filled, hand.value)
		if (next === null) {
			stop()
			return
		}
		// the coming picture is fetched before the hand gets there
		const after = nextInDay(filled, next)
		if (after !== null) {
			new Image().src = previewUrl(bySlot.value.get(after)!.photos[0]!.fileId, 640)
		}
		move(next)
		timer = window.setTimeout(tick, 900)
	}
	timer = window.setTimeout(tick, 900)
}

/**
 *
 */
function stop(): void {
	window.clearTimeout(timer)
	playing.value = false
}

/**
 * @param fileId photo that stands for a quarter hour
 * @param attempt earlier tries
 */
function paint(fileId: number, attempt = 0): Promise<void> {
	return new Promise((resolve) => {
		const image = new Image()
		image.onload = () => {
			const canvas = document.createElement('canvas')
			canvas.width = canvas.height = 8
			const context = canvas.getContext('2d')
			if (context) {
				context.drawImage(image, 0, 0, 8, 8)
				colours.set(fileId, glow(context.getImageData(0, 0, 8, 8).data))
			}
			resolve()
		}
		image.onerror = () => {
			if (attempt < 3 && alive) {
				window.setTimeout(() => paint(fileId, attempt + 1).then(resolve), 800 * (attempt + 1))
			} else {
				resolve()
			}
		}
		image.src = previewUrl(fileId, 64) + (attempt ? `&retry=${attempt}` : '')
	})
}

/** Colours the bars, four previews at a time. */
async function colour(): Promise<void> {
	const queue = (state.value?.slots ?? []).map((s) => s.photos[0]!.fileId).filter((id) => !colours.has(id))
	const worker = async () => {
		while (alive && queue.length) {
			await paint(queue.shift()!)
		}
	}
	await Promise.all([worker(), worker(), worker(), worker()])
}

/**
 *
 */
async function load(): Promise<void> {
	error.value = ''
	loading.value = true
	try {
		const first = state.value === null
		state.value = await oneDayApi.show(seed.value)
		choice.value = 0
		if (first && state.value.busiest) {
			hand.value = busiestSlot.value
		}
		colour()
	} catch (e) {
		report(e)
	}
	loading.value = false
}

/** The same clock with other photos in front. */
function another(): void {
	stop()
	seed.value++
	load()
}

/**
 *
 */
async function makeFilm(): Promise<void> {
	stop()
	making.value = true
	try {
		const project = await oneDayApi.film(seed.value, t('One day'), locale)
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

onMounted(() => {
	if (motion.active()) {
		stop()
	}
	load()
})
onBeforeUnmount(() => {
	alive = false
	stop()
})
</script>

<style scoped>
.day {
	max-width: 1180px;
	width: 100%;
	margin: 0 auto;
}

.day h1 {
	margin: 0;
	font-family: var(--chronos-serif);
	font-size: clamp(1.9rem, 4vw, 2.6rem);
	line-height: 1.15;
}

.day__sub {
	margin: 4px 0 18px;
	color: var(--color-text-maxcontrast);
}

.day__stage {
	display: grid;
	grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr);
	align-items: start;
	gap: 16px 32px;
	padding: clamp(10px, 2.6vw, 32px);
	border-radius: var(--border-radius-large, 18px);
	background:
		radial-gradient(75% 70% at 30% 30%, var(--sky), transparent 75%),
		linear-gradient(170deg, var(--chronos-ink), var(--chronos-dusk));
	color: #f7f3ec;
}

.day__dial {
	position: relative;
	width: 100%;
	max-width: 620px;
	margin: 0 auto;
}

.day__dial svg {
	display: block;
	width: 100%;
	height: auto;
	cursor: grab;
	touch-action: pan-y;
	border-radius: 50%;
}

.day__track {
	fill: none;
	stroke: rgba(247, 243, 236, 0.16);
	stroke-width: 1;
}

.day__bars line {
	stroke: rgba(247, 243, 236, 0.55);
	stroke-width: 8;
	stroke-linecap: round;
	transition: stroke 0.5s;
}

.day__bars line.is-empty {
	stroke: rgba(247, 243, 236, 0.22);
	stroke-width: 4;
}

.day__bars line.is-hand {
	stroke-width: 11;
	filter: drop-shadow(0 0 6px rgba(255, 208, 138, 0.9));
}

.day__hours text {
	fill: rgba(247, 243, 236, 0.75);
	font-size: 21px;
	text-anchor: middle;
	dominant-baseline: central;
}

.day__hand {
	stroke: var(--chronos-amber-glow);
	stroke-width: 2;
}

.day__knob {
	fill: var(--chronos-amber-glow);
	stroke: #14151f;
	stroke-width: 3;
}

/* the inner circle of the dial: radius 150 of 600 */
.day__face {
	position: absolute;
	inset: 25%;
	overflow: hidden;
	border-radius: 50%;
	background: rgba(8, 9, 18, 0.55);
}

.day__face a {
	position: absolute;
	inset: 0;
	border-radius: 50%;
}

.day__face img {
	position: absolute;
	inset: 0;
	width: 100%;
	height: 100%;
	object-fit: cover;
}

.day__clock {
	position: absolute;
	inset: auto 0 0;
	display: flex;
	flex-direction: column;
	align-items: center;
	margin: 0;
	padding: 24px 0 9%;
	background: linear-gradient(transparent, rgba(8, 9, 18, 0.8));
	line-height: 1.15;
	pointer-events: none;
}

.day__clock.is-bare {
	inset: 0;
	justify-content: center;
	padding: 0;
	background: none;
}

.day__clock strong {
	font-family: var(--chronos-serif);
	font-size: clamp(1.4rem, 4vw, 2.6rem);
}

.day__clock span {
	font-size: 0.85rem;
	opacity: 0.85;
}

.day__panel {
	min-width: 0;
}

.day__hero {
	display: flex;
	align-items: center;
	gap: 14px;
	margin: 0;
}

.day__hero strong {
	color: var(--chronos-amber-glow);
	font-family: var(--chronos-serif);
	font-size: clamp(2.6rem, 6vw, 4rem);
	line-height: 1;
}

.day__muted {
	margin: 0;
	color: rgba(247, 243, 236, 0.7);
}

.day__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin: 14px 0 18px;
}

.day__button {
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

.day__button--primary,
.day__button--primary:hover {
	border-color: var(--chronos-amber);
	background: var(--chronos-amber);
	color: #1c1407;
}

.day__button:not(.day__button--primary):hover {
	background: rgba(255, 255, 255, 0.1);
}

.day__now {
	min-height: 5.6em;
}

.day__now h2 {
	margin: 0;
	color: inherit;
	font-family: var(--chronos-serif);
	font-size: 1.4rem;
}

.day__now p {
	margin: 0;
}

.day__strip {
	display: grid;
	grid-template-columns: repeat(4, minmax(0, 1fr));
	gap: 6px;
	max-width: 340px;
	margin: 10px 0 0;
	padding: 0;
	list-style: none;
}

.day__strip button {
	display: block;
	width: 100%;
	min-height: 0;
	aspect-ratio: 1;
	margin: 0;
	padding: 0;
	overflow: hidden;
	border: 2px solid transparent;
	border-radius: 10px;
	background: rgba(247, 243, 236, 0.1);
	cursor: pointer;
}

.day__strip button.is-on {
	border-color: var(--chronos-amber-glow);
}

.day__strip img {
	display: block;
	width: 100%;
	height: 100%;
	object-fit: cover;
}

.day__facts {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 12px 16px;
	margin: 18px 0 0;
}

.day__facts dt,
.day__facts dd {
	display: block;
	width: auto;
	margin: 0;
	padding: 0;
	text-align: start;
}

.day__facts dt {
	color: rgba(247, 243, 236, 0.66);
	font-size: 0.8rem;
}

.day__facts button {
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
	white-space: normal;
	cursor: pointer;
}

.day__stage :focus-visible {
	outline: 2px solid var(--chronos-amber-glow);
	outline-offset: 3px;
}

.day__note {
	margin: 10px 0;
	color: var(--color-text-maxcontrast);
}

.day__empty .day__button {
	margin-top: 8px;
}

.day__empty h2 {
	margin: 12px 0 4px;
}

.day__empty {
	max-width: 520px;
	margin: 24px auto;
	text-align: center;
}

.day__empty svg {
	width: 120px;
	height: 120px;
	fill: none;
	stroke: var(--chronos-amber);
	stroke-width: 4;
	stroke-linecap: round;
}

.day-photo-enter-active,
.day-photo-leave-active {
	transition: opacity 0.45s;
}

.day-photo-enter-from,
.day-photo-leave-to {
	opacity: 0;
}

@media (max-width: 900px) {
	.day__stage {
		grid-template-columns: minmax(0, 1fr);
	}
}

@media (max-width: 480px) {
	.day__actions .day__button {
		flex: 1 1 100%;
	}

	.day__clock {
		padding-top: 14px;
	}

	.day__clock span {
		font-size: 0.75rem;
	}
}

@media (prefers-reduced-motion: reduce) {
	.day__bars line,
	.day-photo-enter-active,
	.day-photo-leave-active {
		transition: none;
	}
}
</style>
