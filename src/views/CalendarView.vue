<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="calc" aria-labelledby="calc-title">
		<header class="calc__head">
			<div>
				<p class="calc__eyebrow">
					{{ t('Memory calendar') }}
				</p>
				<h1 id="calc-title">
					{{ state ? state.year : year }}
				</h1>
				<p v-if="state" class="calc__sub">
					<template v-if="state.total > 0">
						{{ n('%n photo or video', '%n photos and videos', state.total) }} ·
						{{ n('%n day with memories', '%n days with memories', state.activeDays) }}
					</template>
					<template v-else>
						{{ t('There are no memories in this year yet.') }}
					</template>
				</p>
			</div>
			<div class="calc__nav" role="group" :aria-label="t('Choose a day')">
				<button
					type="button"
					class="calc__step"
					:aria-label="t('Previous year')"
					:disabled="loading || year <= minYear"
					@click="load(year - 1)">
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
					v-if="state && year !== state.currentYear"
					type="button"
					class="calc__today"
					:disabled="loading"
					@click="load(state.currentYear)">
					{{ t('This year') }}
				</button>
				<button
					type="button"
					class="calc__step"
					:aria-label="t('Next year')"
					:disabled="loading || (state ? year >= state.currentYear : false)"
					@click="load(year + 1)">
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
			<button
				v-if="state.busiest"
				type="button"
				class="calc__busiest"
				@click="selectDay(state.busiest.date)">
				<span class="calc__busiest-label">{{ t('Busiest day') }}</span>
				<span class="calc__busiest-date">{{ shortDate(state.busiest.date) }}</span>
				<span class="calc__busiest-count">
					{{ n('%n photo or video', '%n photos and videos', state.busiest.count) }}
				</span>
			</button>

			<div class="calc__months">
				<article
					v-for="month in state.months"
					:key="month.month"
					class="calc__month"
					:aria-labelledby="'calc-m-' + month.month">
					<h2 :id="'calc-m-' + month.month" class="calc__month-name">
						{{ monthName(month.month) }}
					</h2>
					<div class="calc__weekdays" aria-hidden="true">
						<span v-for="(w, wi) in weekdays" :key="wi" class="calc__weekday">{{ w }}</span>
					</div>
					<div class="calc__grid">
						<template v-for="(cell, ci) in monthCells(month)" :key="ci">
							<span v-if="cell === null" class="calc__cell calc__cell--blank" aria-hidden="true" />
							<button
								v-else-if="dayOf(month.month, cell)"
								type="button"
								class="calc__cell calc__day"
								:class="[
									'calc__day--h' + heatLevel(dayOf(month.month, cell)!.count, state.maxPerDay),
									{ 'is-active': selected === dateKey(state.year, month.month, cell) },
								]"
								:aria-label="dayAria(month.month, cell)"
								:aria-pressed="selected === dateKey(state.year, month.month, cell)"
								@click="selectDay(dateKey(state.year, month.month, cell))">
								<span class="calc__day-num">{{ cell }}</span>
								<span class="calc__day-count" aria-hidden="true">{{ dayOf(month.month, cell)!.count }}</span>
							</button>
							<span v-else class="calc__cell calc__day calc__day--empty" aria-hidden="true">
								<span class="calc__day-num">{{ cell }}</span>
							</span>
						</template>
					</div>
				</article>
			</div>

			<section v-if="selectedDay" class="calc__panel" aria-labelledby="calc-day-title">
				<header class="calc__panel-head">
					<div>
						<h2 id="calc-day-title">
							{{ fullDate(selectedDay.date) }}
						</h2>
						<p>
							{{ n('%n photo or video', '%n photos and videos', selectedDay.day.count) }}
						</p>
					</div>
					<button
						type="button"
						class="calc__close"
						:aria-label="t('Close')"
						@click="selected = ''">
						<svg
							viewBox="0 0 24 24"
							width="18"
							height="18"
							aria-hidden="true"
							focusable="false">
							<path
								d="M6 6l12 12M18 6L6 18"
								fill="none"
								stroke="currentColor"
								stroke-width="2.2"
								stroke-linecap="round" />
						</svg>
					</button>
				</header>
				<ul class="calc__thumbs">
					<li v-for="item in selectedDay.day.items" :key="item.fileId">
						<a
							class="calc__thumb"
							:href="fileUrl(item.fileId)"
							target="_blank"
							rel="noopener"
							:aria-label="item.kind === 'video' ? t('Video from %s', { s: fullDate(selectedDay.date) }) : t('Photo from %s', { s: fullDate(selectedDay.date) })">
							<img
								v-if="!failed.has(item.fileId)"
								:src="frameUrl(item.fileId, 360, 270)"
								:alt="fullDate(selectedDay.date)"
								loading="lazy"
								@error="failed.add(item.fileId)">
							<span v-if="item.kind === 'video'" class="calc__play" aria-hidden="true">▶</span>
						</a>
					</li>
				</ul>
			</section>
		</template>
	</section>
</template>

<script setup lang="ts">
import type { CalendarDay, CalendarState } from '@/api/calendar'

import { computed, onMounted, reactive, ref } from 'vue'
import { calendarApi } from '@/api/calendar'
import { fileUrl, frameUrl } from '@/api/client'
import { n, t } from '@/i18n'
import { dateKey, heatLevel, monthCells } from '@/utils/calendar'

const year = ref(new Date().getFullYear())
const state = ref<CalendarState | null>(null)
const loading = ref(true)
const error = ref('')
const selected = ref('')
const failed = reactive(new Set<number>())

const locale = (document.documentElement.lang || navigator.language || 'en').replace('_', '-')
const minYear = computed(() => (state.value?.years.length ? Math.min(...state.value.years) : 1970))

const weekdays = Array.from({ length: 7 }, (_, i) => new Intl.DateTimeFormat(locale, { weekday: 'narrow' }).format(new Date(Date.UTC(2024, 0, 1 + i))))

const selectedDay = computed(() => {
	if (!state.value || selected.value === '') {
		return null
	}
	const day = state.value.days[selected.value]
	return day ? { date: selected.value, day } : null
})

/**
 * @param month month number 1–12
 */
function monthName(month: number): string {
	return new Intl.DateTimeFormat(locale, { month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2020, month - 1, 1)))
}

/**
 * @param iso 'YYYY-MM-DD'
 */
function shortDate(iso: string): string {
	return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', timeZone: 'UTC' }).format(new Date(iso + 'T12:00:00Z'))
}

/**
 * @param iso 'YYYY-MM-DD'
 */
function fullDate(iso: string): string {
	return new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(iso + 'T12:00:00Z'))
}

/**
 * @param month month number
 * @param day day number
 */
function dayOf(month: number, day: number): CalendarDay | null {
	if (!state.value) {
		return null
	}
	return state.value.days[dateKey(state.value.year, month, day)] ?? null
}

/**
 * @param month month number
 * @param day day number
 */
function dayAria(month: number, day: number): string {
	const found = dayOf(month, day)
	if (!state.value || !found) {
		return ''
	}
	return `${shortDate(dateKey(state.value.year, month, day))}: ${n('%n photo or video', '%n photos and videos', found.count)}`
}

/**
 * @param iso the day to show
 */
function selectDay(iso: string): void {
	selected.value = selected.value === iso ? '' : iso
}

/**
 * @param targetYear the year to load
 */
async function load(targetYear: number): Promise<void> {
	loading.value = true
	error.value = ''
	selected.value = ''
	failed.clear()
	try {
		const data = await calendarApi.show(targetYear)
		state.value = data
		year.value = data.year
	} catch {
		error.value = t('Something went wrong.')
	} finally {
		loading.value = false
	}
}

onMounted(async () => {
	await load(year.value)
})
</script>

<style scoped>
.calc {
	max-width: 1180px;
	margin: 0 auto;
	padding: 24px 20px 64px;
}

.calc__head {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	justify-content: space-between;
	gap: 16px;
	margin-bottom: 20px;
}

.calc__eyebrow {
	margin: 0 0 4px;
	font-size: 0.78rem;
	font-weight: 600;
	letter-spacing: 0.08em;
	text-transform: uppercase;
	color: var(--color-text-maxcontrast);
}

.calc h1 {
	margin: 0;
	font-size: clamp(1.8rem, 4vw, 2.6rem);
	line-height: 1.1;
}

.calc__sub {
	margin: 6px 0 0;
	color: var(--color-text-maxcontrast);
}

.calc__nav {
	display: flex;
	align-items: center;
	gap: 8px;
}

.calc__step,
.calc__today,
.calc__close {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-width: 40px;
	min-height: 40px;
	padding: 0 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-pill, 999px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	cursor: pointer;
}

.calc__step:disabled,
.calc__today:disabled {
	opacity: 0.45;
	cursor: default;
}

.calc__step:hover:not(:disabled),
.calc__today:hover:not(:disabled),
.calc__close:hover {
	background: var(--color-background-hover);
}

.calc__busiest {
	display: inline-flex;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 8px;
	margin: 0 0 20px;
	padding: 10px 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	background: var(--color-primary-element-light);
	color: var(--color-main-text);
	cursor: pointer;
	text-align: left;
}

.calc__busiest-label {
	font-size: 0.78rem;
	font-weight: 600;
	text-transform: uppercase;
	letter-spacing: 0.06em;
	color: var(--color-text-maxcontrast);
}

.calc__busiest-date {
	font-weight: 700;
}

.calc__months {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
	gap: 16px;
}

.calc__month {
	padding: 14px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 14px);
	background: var(--color-main-background);
}

.calc__month-name {
	margin: 0 0 8px;
	font-size: 1rem;
	font-weight: 600;
	text-transform: capitalize;
}

.calc__weekdays,
.calc__grid {
	display: grid;
	grid-template-columns: repeat(7, minmax(0, 1fr));
	gap: 3px;
}

.calc__weekday {
	text-align: center;
	font-size: 0.68rem;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	padding-bottom: 2px;
}

.calc__cell {
	position: relative;
	display: flex;
	align-items: center;
	justify-content: center;
	aspect-ratio: 1;
	border-radius: 6px;
	font-size: 0.76rem;
	color: var(--color-text-maxcontrast);
}

.calc__day {
	border: 0;
	background: transparent;
	cursor: pointer;
	color: var(--color-main-text);
}

.calc__day:hover {
	outline: 2px solid var(--color-primary-element);
	outline-offset: -2px;
}

.calc__day--empty {
	cursor: default;
}

.calc__day--h1 {
	background: color-mix(in srgb, var(--color-primary-element) 18%, transparent);
}

.calc__day--h2 {
	background: color-mix(in srgb, var(--color-primary-element) 34%, transparent);
}

.calc__day--h3 {
	background: color-mix(in srgb, var(--color-primary-element) 55%, transparent);
}

.calc__day--h4 {
	background: var(--color-primary-element);
	color: var(--color-primary-element-text, #fff);
}

.calc__day.is-active {
	outline: 2px solid var(--color-main-text);
	outline-offset: -2px;
}

.calc__day-num {
	line-height: 1;
}

.calc__day-count {
	position: absolute;
	inset-block-end: 1px;
	inset-inline-end: 3px;
	font-size: 0.58rem;
	font-weight: 700;
	line-height: 1;
	opacity: 0.85;
}

.calc__panel {
	margin-top: 24px;
	padding: 18px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 16px);
	background: var(--color-main-background);
}

.calc__panel-head {
	display: flex;
	align-items: flex-start;
	justify-content: space-between;
	gap: 12px;
	margin-bottom: 12px;
}

.calc__panel-head h2 {
	margin: 0;
	font-size: 1.15rem;
	text-transform: capitalize;
}

.calc__panel-head p {
	margin: 4px 0 0;
	color: var(--color-text-maxcontrast);
}

.calc__close {
	border-radius: 50%;
	padding: 0;
}

.calc__thumbs {
	list-style: none;
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
	gap: 10px;
	margin: 0;
	padding: 0;
}

.calc__thumb {
	position: relative;
	display: block;
	aspect-ratio: 4 / 3;
	overflow: hidden;
	border-radius: var(--border-radius-large, 10px);
	background: var(--color-background-dark);
}

.calc__thumb img {
	width: 100%;
	height: 100%;
	object-fit: cover;
	display: block;
}

.calc__play {
	position: absolute;
	inset-block-end: 6px;
	inset-inline-start: 6px;
	padding: 2px 6px;
	border-radius: 6px;
	background: rgba(0, 0, 0, 0.65);
	color: #fff;
	font-size: 0.7rem;
}

@media (prefers-reduced-motion: reduce) {
	.calc__step,
	.calc__today,
	.calc__close,
	.calc__day {
		transition: none;
	}
}

@media (max-width: 560px) {
	.calc {
		padding: 16px 12px 48px;
	}

	.calc__months {
		grid-template-columns: 1fr;
	}
}
</style>
