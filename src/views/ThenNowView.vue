<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="tn" aria-labelledby="tn-title">
		<header class="tn__head">
			<div>
				<p class="tn__eyebrow">
					{{ t('Then & now') }}
				</p>
				<h1 id="tn-title" aria-live="polite">
					{{ item && then && now ? headline(item, then, now) : t('The same place, years apart') }}
				</h1>
				<p v-if="!item" class="tn__sub">
					{{ t('Chronos finds photos you took at the same place years apart and lays them over each other.') }}
				</p>
			</div>
			<button
				v-if="item"
				type="button"
				class="chronos-button"
				:disabled="picking"
				@click="pick">
				<svg
					viewBox="0 0 24 24"
					width="18"
					height="18"
					aria-hidden="true"
					focusable="false">
					<path
						d="M12 5v14M5 12h14"
						fill="none"
						stroke="currentColor"
						stroke-width="2.2"
						stroke-linecap="round" />
				</svg>
				{{ t('Compare two photos') }}
			</button>
		</header>

		<p v-if="error" class="chronos-alert" role="alert">
			{{ error }}
		</p>
		<p v-if="loading" class="chronos-status" role="status">
			{{ t('Loading…') }}
		</p>
		<template v-if="item && then && now">
			<ThenNowStage
				v-model:position="position"
				:thenId="then.fileId"
				:nowId="now.fileId"
				:thenLabel="labels.then"
				:nowLabel="labels.now"
				:thenDate="longDate(then.date)"
				:nowDate="longDate(now.date)"
				:align="align"
				:editing="editing"
				@update:align="align = $event"
				@ready="onReady" />

			<div class="tn__dates">
				<p v-for="(side, index) in [then, now]" :key="side.fileId" :class="index ? 'tn__side--now' : 'tn__side--then'">
					<span class="tn__date">{{ longDate(side.date) }}</span>
					<a :href="filesUrl(side.fileId)" :aria-label="t('Show the photo from %s in Files', { s: longDate(side.date) })">{{ t('Show in Files') }}</a>
					<small v-if="side.fileDated">{{ t('This date may come from the file, not from the camera.') }}</small>
				</p>
				<div v-if="!editing && (reasons.length || autoAligned)" class="tn__reasons">
					<span v-for="reason in reasons" :key="reason" class="chronos-chip">{{ reason }}</span>
					<span v-if="autoAligned" class="chronos-chip">{{ t('Aligned automatically') }}</span>
				</div>
			</div>

			<div v-if="editing" class="chronos-panel tn__editor">
				<p class="tn__editor-hint">
					{{ t('Drag the newer photo until both views meet. Two fingers zoom and turn it.') }}
				</p>
				<div class="tn__nudge" role="group" :aria-label="t('Move the newer photo')">
					<button
						v-for="move in moves"
						:key="move.label"
						type="button"
						class="chronos-button tn__icon"
						:aria-label="move.label"
						@click="align = clampAlign({ ...align, x: align.x + move.x, y: align.y + move.y })">
						<svg
							viewBox="0 0 24 24"
							width="18"
							height="18"
							aria-hidden="true"
							focusable="false">
							<path
								:d="move.path"
								fill="none"
								stroke="currentColor"
								stroke-width="2.2"
								stroke-linecap="round"
								stroke-linejoin="round" />
						</svg>
					</button>
				</div>
				<label class="tn__range">
					<span>{{ t('Zoom') }}</span>
					<input
						type="range"
						:min="0.7"
						:max="1.8"
						step="0.005"
						:value="align.s"
						:aria-valuetext="Math.round(align.s * 100) + ' %'"
						@input="align = clampAlign({ ...align, s: Number(($event.target as HTMLInputElement).value) })">
					<output>{{ Math.round(align.s * 100) }} %</output>
				</label>
				<label class="tn__range">
					<span>{{ t('Rotate') }}</span>
					<input
						type="range"
						min="-12"
						max="12"
						step="0.1"
						:value="align.r"
						:aria-valuetext="degrees"
						@input="align = clampAlign({ ...align, r: Number(($event.target as HTMLInputElement).value) })">
					<output>{{ degrees }}</output>
				</label>
				<div class="tn__editor-actions">
					<button type="button" class="chronos-button chronos-button--ghost" @click="align = { ...NO_ALIGN }">
						{{ t('Reset') }}
					</button>
					<button type="button" class="chronos-button" @click="autoNow">
						{{ t('Align automatically') }}
					</button>
					<span class="tn__spacer" />
					<button type="button" class="chronos-button chronos-button--ghost" @click="cancelEdit">
						{{ t('Cancel') }}
					</button>
					<button type="button" class="chronos-button chronos-button--primary" @click="saveAlign">
						{{ t('Save') }}
					</button>
				</div>
				<p v-if="autoFailed" class="chronos-hint" role="status">
					{{ t('No clear match was found. Please align the photos by hand.') }}
				</p>
			</div>

			<template v-else>
				<nav v-if="item.stops.length > 2" class="tn__strip" :aria-label="item.kind === 'place' ? t('Years at this place') : t('Years to compare')">
					<button
						type="button"
						class="chronos-button tn__icon"
						:aria-label="t('Step back')"
						:disabled="thenIndex === 0"
						@click="walk(-1)">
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
					<ol class="tn__stops">
						<li v-for="(stop, index) in item.stops" :key="stop.fileId">
							<button
								type="button"
								class="tn__stop"
								:class="{ 'is-then': index === thenIndex, 'is-now': index === nowIndex, 'is-between': index > thenIndex && index < nowIndex }"
								:aria-label="stopLabel(stop, index)"
								:aria-pressed="index === thenIndex || index === nowIndex"
								@click="choose(index)">
								<img :src="frameUrl(stop.fileId, 256, 256)" alt="" loading="lazy">
								<span class="tn__stop-year">{{ stop.date.slice(0, 4) }}</span>
								<span class="tn__stop-role">{{ index === thenIndex ? t('Then') : index === nowIndex ? t('Now') : '' }}</span>
							</button>
						</li>
					</ol>
					<button
						type="button"
						class="chronos-button tn__icon"
						:aria-label="t('Step forward')"
						:disabled="nowIndex === item.stops.length - 1 && thenIndex === nowIndex - 1"
						@click="walk(1)">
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
				</nav>

				<div class="tn__tools">
					<button
						type="button"
						class="chronos-button chronos-button--primary"
						:disabled="!images"
						@click="keeping = true">
						{{ t('Keep this comparison') }}
					</button>
					<button
						type="button"
						class="chronos-button"
						:disabled="!images"
						@click="startEdit">
						{{ t('Fine-tune') }}
					</button>
					<span class="tn__spacer" />
					<button
						type="button"
						class="chronos-button chronos-button--ghost"
						:disabled="deciding"
						@click="dismiss(item.kind === 'own' ? 'own' : 'pair')">
						{{ item.kind === 'own' ? t('Remove this pair') : t('Not a good pair') }}
					</button>
					<button
						v-if="item.kind !== 'own'"
						type="button"
						class="chronos-button chronos-button--ghost"
						:disabled="deciding"
						@click="dismiss(item.kind)">
						{{ item.kind === 'person' ? t('Hide this person') : t('Hide this place') }}
					</button>
				</div>
			</template>
		</template>

		<p v-if="undo" class="tn__undo" role="status">
			<span>{{ undo.scope === 'own' ? t('The pair is removed. Your photos stay where they are.') : t('You will not see this suggestion again.') }}</span>
			<button type="button" class="chronos-button chronos-button--ghost" @click="undoDismiss">
				{{ t('Undo') }}
			</button>
		</p>

		<p v-if="pending > 0 && !loading" class="tn__pending" role="status">
			<span class="chronos-library__spinner" aria-hidden="true" />
			{{ looking
				? n('Comparing how your photos are framed: %n to go.', 'Comparing how your photos are framed: %n left.', pending)
				: n('%n photo is still being compared in the background. Come back later for better pairs.', '%n photos are still being compared in the background. Come back later for better pairs.', pending) }}
		</p>

		<section
			v-for="group in groups"
			:key="group.kind"
			class="chronos-section"
			:aria-labelledby="'tn-group-' + group.kind">
			<h2 :id="'tn-group-' + group.kind" class="tn__group">
				{{ group.title }}
			</h2>
			<ul class="tn__cards">
				<li v-for="entry in group.items" :key="keyOf(entry)">
					<button
						type="button"
						class="tn__card"
						:class="{ 'is-active': item === entry }"
						:aria-pressed="item === entry"
						@click="open(entry)">
						<span class="tn__card-photos" aria-hidden="true">
							<img :src="frameUrl(entry.then, 320, 400)" alt="" loading="lazy">
							<img :src="frameUrl(entry.now, 320, 400)" alt="" loading="lazy">
						</span>
						<span class="tn__card-text">
							<strong>{{ cardYears(entry) }}</strong>
							<span>{{ cardNote(entry) }}</span>
						</span>
					</button>
				</li>
			</ul>
		</section>

		<EmptyState
			v-if="!loading && state && !state.items.length"
			kind="photos"
			rich
			:hint="emptyHint"
			:actionLabel="t('Compare two photos')"
			@action="pick">
			<span>{{ emptyTitle }}</span>
		</EmptyState>

		<footer v-if="state && !loading" class="tn__foot">
			<p class="chronos-hint">
				{{ t('The place of a photo is only used on this server to group your photos. It is never shown and never sent to a map service, and a saved comparison does not contain it.') }}
			</p>
			<button
				v-if="state.dismissed > 0"
				type="button"
				class="chronos-button chronos-button--ghost"
				:disabled="deciding"
				@click="restoreAll">
				{{ t('Bring back hidden suggestions') }}
			</button>
		</footer>

		<ThenNowKeep
			v-if="keeping && images && then && now"
			:thenId="then.fileId"
			:nowId="now.fileId"
			:thenLabel="labels.then"
			:nowLabel="labels.now"
			:images="images"
			:align="align"
			:position="position"
			@close="keeping = false" />
	</section>
</template>

<script setup lang="ts">
import type { ThenNowDecision, ThenNowItem, ThenNowState, ThenNowStop } from '@/api/thennow'
import type { Align } from '@/utils/thennow'

import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import EmptyState from '@/components/EmptyState.vue'
import ThenNowKeep from '@/components/ThenNowKeep.vue'
import ThenNowStage from '@/components/ThenNowStage.vue'
import { frameUrl } from '@/api/client'
import { filesUrl, thenNowApi } from '@/api/thennow'
import { n, t } from '@/i18n'
import { alignFaces, autoAlign, clampAlign, frameAspect, lumaOf, NO_ALIGN, spanBetween } from '@/utils/thennow'

/** Rounds of looking at previews while the page is open; the job does the rest. */
const MAX_LOOKS = 12
const NUDGE = 0.005

const state = shallowRef<ThenNowState | null>(null)
const item = shallowRef<ThenNowItem | null>(null)
const thenIndex = ref(0)
const nowIndex = ref(0)
const images = shallowRef<{ then: HTMLImageElement, now: HTMLImageElement } | null>(null)
const align = ref<Align>({ ...NO_ALIGN })
const autoAligned = ref(false)
const autoFailed = ref(false)
const position = ref(50)
const editing = ref(false)
const keeping = ref(false)
const picking = ref(false)
const deciding = ref(false)
const loading = ref(true)
const looking = ref(false)
const pending = ref(0)
const error = ref('')
const undo = ref<ThenNowDecision | null>(null)
let beforeEdit: { align: Align, auto: boolean } | null = null
let gone = false
/** The two photos the stage shows, whatever item they belong to. */
let onStage = ''

const locale = (document.documentElement.lang || navigator.language || 'en').replace('_', '-')

const then = computed<ThenNowStop | null>(() => item.value?.stops[thenIndex.value] ?? null)
const now = computed<ThenNowStop | null>(() => item.value?.stops[nowIndex.value] ?? null)

const degrees = computed(() => new Intl.NumberFormat(locale, { minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(align.value.r) + '°')

const moves = [
	{ label: t('Move left'), x: -NUDGE, y: 0, path: 'm15 5-7 7 7 7' },
	{ label: t('Move up'), x: 0, y: -NUDGE, path: 'm5 15 7-7 7 7' },
	{ label: t('Move down'), x: 0, y: NUDGE, path: 'm5 9 7 7 7-7' },
	{ label: t('Move right'), x: NUDGE, y: 0, path: 'm9 5 7 7-7 7' },
]

/** What the photo carries: the year, or the date when both are from one year. */
const labels = computed(() => {
	const a = then.value?.date ?? ''
	const b = now.value?.date ?? ''
	if (a.slice(0, 4) !== b.slice(0, 4)) {
		return { then: a.slice(0, 4), now: b.slice(0, 4) }
	}
	const short = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', timeZone: 'UTC' })
	return { then: a ? short.format(new Date(a + 'T12:00:00Z')) : '', now: b ? short.format(new Date(b + 'T12:00:00Z')) : '' }
})

/** Only claims about the suggested pair itself, not about other steps of the strip. */
const reasons = computed(() => {
	const entry = item.value
	if (!entry || then.value?.fileId !== entry.then || now.value?.fileId !== entry.now) {
		return []
	}
	return reasonsOf(entry)
})

const groups = computed(() => {
	const items = state.value?.items ?? []
	return [
		{ kind: 'own', title: t('Your own pairs'), items: items.filter((i) => i.kind === 'own') },
		{ kind: 'place', title: t('Places'), items: items.filter((i) => i.kind === 'place') },
		{ kind: 'person', title: t('People'), items: items.filter((i) => i.kind === 'person') },
	].filter((group) => group.items.length > 0 && items.length > 1)
})

const emptyTitle = computed(() => {
	const s = state.value!
	if (s.photos === 0) {
		return t('There are no photos in the index yet.')
	}
	return s.located === 0 ? t('Your photos do not say where they were taken.') : t('No place with photos from different years yet.')
})

const emptyHint = computed(() => {
	const s = state.value!
	if (s.photos === 0) {
		return t('Choose your photo folders on the overview page, or pick two photos by hand.')
	}
	if (s.located === 0) {
		return t('None of the %s photos carries a location, so Chronos cannot find places by itself. You can still pick any two photos and compare them.', { s: s.photos.toLocaleString(locale) })
	}
	return t('%s photos carry a location, but no two that fit together are at least a year apart. You can pick any two photos and compare them.', { s: s.located.toLocaleString(locale) })
})

/**
 * @param entry
 */
function keyOf(entry: ThenNowItem): string {
	return entry.kind + entry.then + '-' + entry.now
}

/**
 * @param entry
 */
function reasonsOf(entry: ThenNowItem): string[] {
	return [
		entry.view === 'close' ? t('Very similar view') : entry.view === 'similar' ? t('Similar view') : '',
		entry.season === 'same' ? t('Same time of year') : entry.season === 'opposite' ? t('Opposite season') : '',
	].filter((text) => text !== '')
}

/**
 * @param iso 'YYYY-MM-DD'
 */
function longDate(iso: string): string {
	return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(iso + 'T12:00:00Z'))
}

/**
 * @param entry
 * @param a
 * @param b
 */
function headline(entry: ThenNowItem, a: ThenNowStop, b: ThenNowStop): string {
	const span = spanBetween(a.date, b.date)
	if (span.unit === 'years') {
		if (entry.kind === 'place') {
			return n('One place, %n year apart', 'One place, %n years apart', span.count)
		}
		if (entry.kind === 'person' && entry.person?.name) {
			return n('{name}, %n year apart', '{name}, %n years apart', span.count, { name: entry.person.name })
		}
	}
	return spanText(a.date, b.date)
}

/**
 * @param from
 * @param to
 */
function spanText(from: string, to: string): string {
	const span = spanBetween(from, to)
	if (span.unit === 'years') {
		return n('%n year in between', '%n years in between', span.count)
	}
	if (span.unit === 'months') {
		return n('%n month in between', '%n months in between', span.count)
	}
	return span.count === 0 ? t('Taken on the same day') : n('%n day in between', '%n days in between', span.count)
}

/**
 * @param entry
 */
function pairOf(entry: ThenNowItem): [ThenNowStop, ThenNowStop] {
	return [entry.stops.find((s) => s.fileId === entry.then)!, entry.stops.find((s) => s.fileId === entry.now)!]
}

/**
 * @param entry
 */
function cardYears(entry: ThenNowItem): string {
	const [a, b] = pairOf(entry).map((stop) => stop.date.slice(0, 4))
	return a === b ? a : `${a} – ${b}`
}

/**
 * @param entry
 */
function cardNote(entry: ThenNowItem): string {
	const [a, b] = pairOf(entry)
	const parts = [entry.person?.name || spanText(a.date, b.date)]
	if (entry.stops.length > 2) {
		parts.push(n('%n year to walk through', '%n years to walk through', entry.stops.length))
	} else {
		parts.push(...reasonsOf(entry).slice(0, 1))
	}
	return parts.join('\n')
}

/**
 * @param stop
 * @param index
 */
function stopLabel(stop: ThenNowStop, index: number): string {
	const role = index === thenIndex.value ? t('Then') : index === nowIndex.value ? t('Now') : ''
	return role ? `${longDate(stop.date)}, ${role}` : longDate(stop.date)
}

// ----- choosing what is on stage ------------------------------------------

/**
 * @param a index of the older stop
 * @param b index of the newer stop
 */
function show(a: number, b: number): void {
	thenIndex.value = a
	nowIndex.value = b
	editing.value = false
	autoFailed.value = false
	const key = `${then.value?.fileId}-${now.value?.fileId}`
	if (key !== onStage) {
		onStage = key
		images.value = null
		autoAligned.value = false
		align.value = { ...storedAlign() ?? NO_ALIGN }
	}
}

/**
 * @param entry
 */
function select(entry: ThenNowItem | null): void {
	item.value = entry
	if (!entry) {
		onStage = ''
	} else {
		show(entry.stops.findIndex((s) => s.fileId === entry.then), entry.stops.findIndex((s) => s.fileId === entry.now))
	}
}

/**
 * @param entry
 */
function open(entry: ThenNowItem): void {
	select(entry)
	undo.value = null
	document.getElementById('tn-title')?.scrollIntoView({ block: 'center', behavior: 'auto' })
}

/**
 * A step of the strip: earlier than "then" replaces it, later becomes "now".
 *
 * @param index
 */
function choose(index: number): void {
	if (index < thenIndex.value) {
		show(index, nowIndex.value)
	} else if (index > thenIndex.value) {
		show(thenIndex.value, index)
	}
}

/**
 * Walk through the years, always two neighbours at a time.
 *
 * @param direction
 */
function walk(direction: 1 | -1): void {
	const last = item.value!.stops.length - 1
	const neighbours = nowIndex.value - thenIndex.value === 1
	const start = direction === 1 ? (neighbours ? thenIndex.value + 1 : 0) : thenIndex.value - 1
	const a = Math.min(last - 1, Math.max(0, start))
	show(a, a + 1)
}

// ----- alignment ----------------------------------------------------------

/**
 * What the user saved for the two photos on stage.
 */
function storedAlign(): Align | undefined {
	return state.value?.align[`${then.value?.fileId}-${now.value?.fileId}`]
}

/**
 * Suggest an alignment: faces for a person, lines for everything else.
 */
function suggestAlign(): Align | null {
	if (!images.value) {
		return null
	}
	const { then: a, now: b } = images.value
	const aspectA = a.naturalWidth / a.naturalHeight
	if (then.value?.face && now.value?.face) {
		return alignFaces(then.value.face, now.value.face, aspectA, b.naturalWidth / b.naturalHeight)
	}
	const lumaA = lumaOf(a, frameAspect(aspectA))
	const lumaB = lumaOf(b, frameAspect(aspectA))
	return lumaA && lumaB ? autoAlign(lumaA, lumaB) : null
}

/**
 * @param loaded
 * @param loaded.then
 * @param loaded.now
 */
function onReady(loaded: { then: HTMLImageElement, now: HTMLImageElement }): void {
	images.value = loaded
	if (!storedAlign()) {
		const suggestion = suggestAlign()
		if (suggestion) {
			align.value = suggestion
			autoAligned.value = true
		}
	}
}

/**
 * Open the editor.
 */
function startEdit(): void {
	beforeEdit = { align: { ...align.value }, auto: autoAligned.value }
	autoFailed.value = false
	editing.value = true
}

/**
 * Leave the editor without keeping anything.
 */
function cancelEdit(): void {
	if (beforeEdit) {
		align.value = beforeEdit.align
		autoAligned.value = beforeEdit.auto
	}
	editing.value = false
}

/**
 * The button inside the editor.
 */
function autoNow(): void {
	const suggestion = suggestAlign()
	autoFailed.value = suggestion === null
	if (suggestion) {
		align.value = suggestion
	}
}

/**
 * Remember the alignment of this pair.
 */
async function saveAlign(): Promise<void> {
	const [a, b] = [then.value!.fileId, now.value!.fileId]
	const value = { ...align.value }
	try {
		await thenNowApi.align(a, b, value)
	} catch (e) {
		error.value = message(e)
		return
	}
	error.value = ''
	state.value!.align[`${a}-${b}`] = value
	autoAligned.value = false
	editing.value = false
}

// ----- decisions ----------------------------------------------------------

/**
 * @param e
 */
function message(e: unknown): string {
	return e instanceof Error && e.message ? e.message : t('Something went wrong.')
}

/**
 * @param scope
 */
async function dismiss(scope: ThenNowDecision['scope']): Promise<void> {
	const entry = item.value!
	// "not a good pair" is about the two photos on stage, wherever the strip stands
	const [a, b] = scope === 'pair' ? [then.value!.fileId, now.value!.fileId] : [entry.then, entry.now]
	const decision = { scope, a, b, person: entry.person?.id ?? 0 }
	const place = state.value!.items.indexOf(entry)
	await decide(async () => {
		await thenNowApi.dismiss(decision)
		undo.value = decision
		await refresh()
		const items = state.value!.items
		// the same place may have a better pair to offer, else the next suggestion
		const same = items.find((i) => i.kind === entry.kind && i.stops.some((s) => s.fileId === a || s.fileId === b))
		select((scope === 'pair' && same) || (items[Math.min(place, items.length - 1)] ?? null))
	})
}

/**
 * Take the last decision back.
 */
async function undoDismiss(): Promise<void> {
	const decision = undo.value!
	await decide(async () => {
		await thenNowApi.restore(decision)
		undo.value = null
		await refresh()
		select(state.value!.items.find((i) => i.stops.some((s) => s.fileId === decision.a) && i.stops.some((s) => s.fileId === decision.b)) ?? state.value!.items[0] ?? null)
	})
}

/**
 * Forget every "no".
 */
async function restoreAll(): Promise<void> {
	await decide(async () => {
		await thenNowApi.restore()
		undo.value = null
		await refresh()
		select(state.value!.items[0] ?? null)
	})
}

/**
 * @param action
 */
async function decide(action: () => Promise<void>): Promise<void> {
	deciding.value = true
	error.value = ''
	try {
		await action()
	} catch (e) {
		error.value = message(e)
	} finally {
		deciding.value = false
	}
}

/**
 * Let the user choose two photos in Files.
 */
async function pick(): Promise<void> {
	picking.value = true
	error.value = ''
	try {
		const { getFilePickerBuilder } = await import('@nextcloud/dialogs')
		let chosen: number[] = []
		try {
			await getFilePickerBuilder(t('Choose two photos'))
				.setMultiSelect(true)
				.setMimeTypeFilter(['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'image/avif', 'image/tiff', 'image/gif'])
				.setButtonFactory((nodes) => [{
					label: nodes.length === 2 ? t('Compare these two') : t('Choose two photos'),
					variant: 'primary',
					disabled: nodes.length !== 2,
					callback: (picked) => {
						chosen = picked.map((node) => Number(node.fileid))
					},
				}])
				.build()
				.pick()
		} catch {
			return // closed without choosing
		}
		if (chosen.length !== 2) {
			return
		}
		const added = await thenNowApi.add(chosen[0], chosen[1])
		undo.value = null
		await refresh()
		open(state.value!.items.find((i) => keyOf(i) === keyOf(added)) ?? added)
	} catch (e) {
		error.value = message(e)
	} finally {
		picking.value = false
	}
}

// ----- loading ------------------------------------------------------------

/**
 * Fetch the list without touching what is on stage.
 */
async function refresh(): Promise<void> {
	state.value = await thenNowApi.show()
	pending.value = state.value.pending
}

/**
 * Look at the photos nobody looked at yet, a few seconds per request, then
 * show the better pairs. What the user has open stays open.
 */
async function look(): Promise<void> {
	looking.value = true
	try {
		for (let round = 0; round < MAX_LOOKS && pending.value > 0 && !gone; round++) {
			pending.value = (await thenNowApi.look()).pending
		}
		if (gone) {
			return
		}
		const first = item.value === (state.value?.items[0] ?? null)
		const shown = [then.value?.fileId, now.value?.fileId]
		await refresh()
		if (editing.value || keeping.value) {
			return
		}
		const items = state.value!.items
		const same = items.find((i) => shown.every((id) => i.stops.some((s) => s.fileId === id)))
		if (first || !same) {
			select(items[0] ?? null)
		} else {
			item.value = same
			show(same.stops.findIndex((s) => s.fileId === shown[0]), same.stops.findIndex((s) => s.fileId === shown[1]))
		}
	} catch {
		// the pairs found so far stay usable, the background job goes on
	} finally {
		looking.value = false
	}
}

onMounted(async () => {
	try {
		await refresh()
		select(state.value!.items[0] ?? null)
	} catch (e) {
		error.value = message(e)
	} finally {
		loading.value = false
	}
	if (pending.value > 0) {
		await look()
	}
})

onBeforeUnmount(() => {
	gone = true
})
</script>

<style scoped>
.tn {
	display: flex;
	flex-direction: column;
	gap: 18px;
	min-width: 0;
}

.tn__head {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	justify-content: space-between;
	gap: 16px;
}

.tn__eyebrow {
	margin: 0 0 4px;
	font-size: 0.78rem;
	font-weight: 600;
	letter-spacing: 0.08em;
	text-transform: uppercase;
	color: var(--color-text-maxcontrast);
}

.tn h1 {
	margin: 0;
	font-family: var(--chronos-serif);
	font-size: clamp(1.8rem, 4vw, 2.6rem);
	font-weight: 600;
	line-height: 1.1;
	text-wrap: balance;
}

.tn__sub {
	max-width: 60ch;
	margin: 8px 0 0;
	color: var(--color-text-maxcontrast);
}

.tn__undo {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 6px 16px;
	margin: 0;
	padding: 8px 8px 8px 18px;
	border: 1px solid var(--chronos-line);
	border-radius: var(--chronos-r-md);
	background: var(--chronos-surface);
}

.tn__dates {
	display: flex;
	justify-content: space-between;
	gap: 16px;
}

.tn__dates p {
	display: flex;
	flex-direction: column;
	gap: 2px;
	max-width: 48%;
	margin: 0;
}

/* the reasons sit between the two dates, below them on a phone */
.tn__reasons {
	display: flex;
	flex: 1 1 auto;
	flex-wrap: wrap;
	align-content: flex-start;
	justify-content: center;
	gap: 8px;
}

.tn__side--now {
	order: 1;
}

.tn__dates .tn__side--now {
	align-items: flex-end;
	text-align: end;
}

.tn__date {
	font-weight: 600;
}

.tn__dates a {
	display: inline-block;
	padding: 4px 0;
	color: var(--color-text-maxcontrast);
	text-decoration: underline;
	text-underline-offset: 3px;
}

.tn__dates a:hover {
	color: var(--color-main-text);
}

.tn__dates small {
	color: var(--color-text-maxcontrast);
}

.tn__icon.chronos-button {
	flex: none;
	width: 44px;
	min-height: 44px;
	margin: 0;
	padding: 0;
}

.tn__strip {
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 10px;
	min-width: 0;
}

.tn__stops {
	display: flex;
	flex: 0 1 auto;
	gap: 10px;
	min-width: 0;
	margin: 0;
	padding: 6px 4px 8px;
	overflow-x: auto;
	list-style: none;
}

.tn__stops li {
	flex: 0 0 auto;
}

.tn__stop {
	display: grid;
	justify-items: center;
	width: 96px;
	min-height: 0;
	margin: 0;
	padding: 0;
	border: 0;
	background: none;
	color: var(--color-main-text);
	cursor: pointer;
}

.tn__stop img {
	width: 96px;
	height: 72px;
	object-fit: cover;
	border-radius: 12px;
	outline: 1px solid var(--chronos-line);
	outline-offset: -1px;
	opacity: 0.75;
	transition: opacity 160ms ease, box-shadow 160ms ease;
}

.tn__stop:hover,
.tn__stop:active {
	background: none;
}

.tn__stop:hover img,
.tn__stop.is-then img,
.tn__stop.is-now img {
	opacity: 1;
}

.tn__stop.is-then img,
.tn__stop.is-now img {
	box-shadow: 0 0 0 3px var(--chronos-amber);
}

.tn__stop:focus-visible {
	outline: none;
}

.tn__stop:focus-visible img {
	outline: 3px solid var(--color-main-text);
	outline-offset: 4px;
}

.tn__stop-year {
	margin-top: 8px;
	font-family: var(--chronos-serif);
	font-size: 1.05rem;
	font-weight: 600;
	line-height: 1.2;
}

.tn__stop-role {
	min-height: 1.3em;
	font-size: 0.78rem;
	font-weight: 600;
	line-height: 1.3;
	color: var(--color-text-maxcontrast);
}

.tn__tools,
.tn__editor-actions {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
}

.tn__tools .chronos-button,
.tn__editor-actions .chronos-button {
	margin: 0;
}

.tn__spacer {
	flex: 1 1 auto;
}

.tn__editor {
	display: grid;
	grid-template-columns: auto 1fr 1fr;
	align-items: center;
	gap: 14px 28px;
}

.tn__editor-hint,
.tn__editor-actions,
.tn__editor > .chronos-hint {
	grid-column: 1 / -1;
	margin: 0;
}

.tn__nudge {
	display: flex;
	gap: 6px;
}

.tn__range {
	display: grid;
	grid-template-columns: auto minmax(0, 1fr) 3.6em;
	align-items: center;
	gap: 12px;
}

.tn__range input {
	width: 100%;
	min-width: 0;
	min-height: 32px;
	margin: 0;
	accent-color: var(--chronos-amber);
}

.tn__range output {
	font-variant-numeric: tabular-nums;
	text-align: end;
}

.tn__pending {
	display: flex;
	align-items: center;
	gap: 10px;
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.tn__group {
	margin: 14px 0 0;
	font-size: 1.4rem;
}

.tn__cards {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
	gap: 16px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.tn__card {
	display: flex;
	flex-direction: column;
	width: 100%;
	height: 100%;
	margin: 0;
	padding: 0;
	overflow: hidden;
	border: 1px solid var(--chronos-line);
	border-radius: var(--chronos-r-md);
	background: var(--chronos-surface);
	color: var(--color-main-text);
	text-align: start;
	font-weight: 400;
	cursor: pointer;
	transition: box-shadow 200ms ease;
}

.tn__card:hover {
	box-shadow: var(--chronos-elev-2);
}

.tn__card.is-active {
	box-shadow: 0 0 0 2px var(--chronos-amber);
}

.tn__card:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: 3px;
}

.tn__card-photos {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 3px;
	width: 100%;
	aspect-ratio: 8 / 5;
	background: #fff;
}

.tn__card-photos img {
	width: 100%;
	height: 100%;
	min-width: 0;
	min-height: 0;
	object-fit: cover;
	background: var(--chronos-ink);
}

.tn__card-text {
	display: flex;
	flex-direction: column;
	gap: 2px;
	padding: 12px 16px 14px;
}

.tn__card-text strong {
	font-family: var(--chronos-serif);
	font-size: 1.25rem;
	font-weight: 600;
}

.tn__card-text span {
	white-space: pre-line;
	color: var(--color-text-maxcontrast);
}

.tn__foot {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 12px 24px;
}

.tn__foot .chronos-hint {
	flex: 1 1 320px;
	max-width: 76ch;
}

@media (max-width: 720px) {
	.tn__editor {
		grid-template-columns: minmax(0, 1fr);
	}

	.tn__strip > .tn__icon {
		display: none;
	}

	.tn__stop,
	.tn__stop img {
		width: 80px;
	}

	.tn__stop img {
		height: 60px;
	}

	.tn__cards {
		grid-template-columns: repeat(2, minmax(0, 1fr));
		gap: 12px;
	}

	.tn__dates {
		flex-wrap: wrap;
	}

	.tn__dates p {
		flex: 1 1 40%;
	}

	.tn__reasons {
		order: 2;
		flex-basis: 100%;
		justify-content: flex-start;
	}

	.tn__tools .tn__spacer,
	.tn__editor-actions .tn__spacer {
		flex-basis: 100%;
		height: 0;
	}

	.tn__tools .chronos-button {
		flex: 1 1 auto;
	}
}

@media (prefers-reduced-motion: reduce) {
	.tn__stop img,
	.tn__card {
		transition: none;
	}
}
</style>
