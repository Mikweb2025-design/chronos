<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="chronos-echoes" :aria-labelledby="titleId">
		<div class="chronos-echoes__hero">
			<div v-if="echoes && echoes.month > 0" class="chronos-echoes__leaf" aria-hidden="true">
				<span class="chronos-echoes__leaf-month">{{ monthLabel }}</span>
				<span class="chronos-echoes__leaf-day">{{ echoes.day }}</span>
			</div>
			<div class="chronos-echoes__hero-text">
				<h2 :id="titleId">
					{{ t('Echoes') }}
				</h2>
				<p v-if="echoes && echoes.status === 'ok'" class="chronos-hint">
					{{ t('Your photos and videos from this day in other years.') }}
				</p>
				<span v-if="echoes && echoes.status === 'ok' && echoes.total > 0" class="chronos-chip">
					{{ n('%n photo or video', '%n photos and videos', echoes.total) }}
				</span>
			</div>
		</div>
		<ol v-if="echoes && echoes.status === 'ok' && echoes.years.length > 1" class="chronos-echoes__rail">
			<li v-for="year in echoes.years" :key="'rail-' + year.year">
				<a :href="'#chronos-echo-' + year.year" class="chronos-echoes__rail-year">
					<span>{{ year.year }}</span>
					<span class="chronos-echoes__rail-count">{{ year.count }}</span>
				</a>
			</li>
		</ol>

		<p v-if="loading" class="chronos-status" role="status">
			{{ t('Loading…') }}
		</p>
		<p v-else-if="error" class="chronos-alert" role="alert">
			{{ error }}
		</p>
		<template v-else-if="echoes">
			<p v-if="echoes.status !== 'ok'" class="chronos-hint">
				{{ t('Echoes appear once this capsule is open.') }}
			</p>

			<template v-if="echoes.status === 'ok'">
				<div
					v-for="year in echoes.years"
					:id="'chronos-echo-' + year.year"
					:key="year.year"
					class="chronos-echoes__year">
					<div class="chronos-echoes__year-head">
						<h3>{{ year.year }}</h3>
						<span class="chronos-hint">{{ n('%n photo or video', '%n photos and videos', year.count) }}</span>
					</div>
					<ul class="chronos-echoes__grid">
						<li v-for="(item, index) in year.items" :key="item.fileId" :style="{ '--i': Math.min(index, 12) }">
							<a
								class="chronos-echoes__thumb"
								:class="{ 'chronos-echoes__thumb--empty': failed.has(item.fileId) }"
								:href="fileUrl(item.fileId)"
								target="_blank"
								rel="noopener"
								:aria-label="thumbLabel(item, year.year)">
								<img
									v-if="!failed.has(item.fileId)"
									:src="frameUrl(item.fileId, 400, 300)"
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
								<span v-if="item.kind === 'video'" class="chronos-echoes__badge">{{ t('Video') }}</span>
							</a>
						</li>
					</ul>
					<p v-if="year.count > year.items.length" class="chronos-hint">
						{{ n('And %n more from this year', 'And %n more from this year', year.count - year.items.length) }}
					</p>
				</div>

				<EmptyState v-if="echoes.years.length === 0" kind="photos">
					<span>{{ t('No echoes from this day in other years yet.') }}</span>
				</EmptyState>
			</template>
		</template>
	</section>
</template>

<script setup lang="ts">
import type { CapsuleEchoes, EchoItem } from '@/types'

import { computed, onMounted, reactive, ref } from 'vue'
import EmptyState from '@/components/EmptyState.vue'
import { api, fileUrl, frameUrl } from '@/api/client'
import { n, t } from '@/i18n'

const props = defineProps<{ capsuleId: number }>()

const echoes = ref<CapsuleEchoes | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)
const failed = reactive(new Set<number>())
const titleId = 'capsule-echoes-title'

const monthLabel = computed(() => {
	const month = echoes.value?.month ?? 0
	if (month < 1 || month > 12) {
		return ''
	}
	const lang = document.documentElement.lang || undefined
	try {
		return new Intl.DateTimeFormat(lang, { month: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2001, month - 1, 15)))
	} catch {
		return String(month)
	}
})

/**
 * @param item the photo or video
 * @param year year it was taken in
 */
function thumbLabel(item: EchoItem, year: number): string {
	return item.kind === 'video' ? t('Video from %s', { s: year }) : t('Photo from %s', { s: year })
}

/**
 *
 */
async function load(): Promise<void> {
	loading.value = true
	error.value = null
	try {
		echoes.value = await api.capsuleEchoes(props.capsuleId)
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		loading.value = false
	}
}

onMounted(load)
</script>

<style scoped>
.chronos-echoes {
	display: flex;
	flex-direction: column;
	gap: 16px;
	margin-top: 28px;
}

.chronos-echoes__year {
	display: flex;
	flex-direction: column;
	gap: 10px;
}

.chronos-echoes__year-head {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 4px 14px;
	border-bottom: 1px solid var(--color-border);
	padding-bottom: 6px;
}

.chronos-echoes__year-head h3 {
	margin: 0;
	font-family: var(--chronos-serif, serif);
	font-weight: 600;
	font-size: 1.6rem;
	line-height: 1.1;
}

.chronos-echoes__grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(min(100%, 170px), 1fr));
	gap: 10px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.chronos-echoes__thumb {
	position: relative;
	display: grid;
	place-items: center;
	width: 100%;
	aspect-ratio: 4 / 3;
	border-radius: var(--chronos-radius-tile, 10px);
	overflow: hidden;
	border: 1px solid var(--color-border);
	background: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
}

.chronos-echoes__thumb:hover {
	outline: 2px solid var(--color-primary-element, #0082c9);
	outline-offset: -2px;
}

.chronos-echoes__thumb:focus-visible {
	outline: 3px solid var(--color-primary-element, #0082c9);
	outline-offset: 2px;
}

.chronos-echoes__thumb img {
	position: absolute;
	inset: 0;
	width: 100%;
	height: 100%;
	object-fit: cover;
}

.chronos-echoes__badge {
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

.chronos-echoes__hero {
	display: flex;
	align-items: center;
	gap: 18px;
	padding: 16px 18px;
	border-radius: 18px;
	border: 1px solid var(--color-border);
	background:
		radial-gradient(520px 160px at 0% 0%, rgba(245, 190, 80, 0.22), transparent 70%),
		radial-gradient(420px 160px at 100% 100%, rgba(150, 120, 240, 0.16), transparent 70%),
		var(--color-background-hover);
}

.chronos-echoes__hero-text {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 6px;
}

.chronos-echoes__hero-text h2 {
	margin: 0;
	font-family: var(--chronos-serif, serif);
	font-size: 1.7rem;
	line-height: 1.1;
}

.chronos-echoes__leaf {
	flex: none;
	display: flex;
	flex-direction: column;
	align-items: center;
	width: 74px;
	border-radius: 14px;
	overflow: hidden;
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	box-shadow: 0 8px 20px rgba(0, 0, 0, 0.14);
	transform: rotate(-4deg);
}

.chronos-echoes__leaf-month {
	width: 100%;
	padding: 3px 0;
	text-align: center;
	text-transform: uppercase;
	letter-spacing: 0.08em;
	font-size: 0.72rem;
	font-weight: 700;
	color: #fff;
	background: linear-gradient(135deg, #e8a33a, #d9568a);
}

.chronos-echoes__leaf-day {
	padding: 4px 0 6px;
	font-family: var(--chronos-serif, serif);
	font-size: 2.1rem;
	font-weight: 700;
	line-height: 1.1;
}

.chronos-echoes__rail {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.chronos-echoes__rail-year {
	display: inline-flex;
	align-items: center;
	gap: 8px;
	padding: 5px 12px;
	border-radius: 999px;
	border: 1px solid var(--color-border);
	background: var(--color-background-hover);
	color: var(--color-main-text);
	font-weight: 600;
	text-decoration: none;
}

.chronos-echoes__rail-year:hover,
.chronos-echoes__rail-year:focus-visible {
	border-color: var(--color-primary-element, #0082c9);
}

.chronos-echoes__rail-count {
	min-width: 1.6em;
	padding: 0 6px;
	border-radius: 999px;
	text-align: center;
	font-size: 0.78rem;
	background: var(--color-primary-element-light, rgba(0, 130, 201, 0.15));
}

.chronos-echoes__year {
	scroll-margin-top: 80px;
}

.chronos-echoes__grid li {
	animation: chronos-echo-in 0.5s ease both;
	animation-delay: calc(var(--i, 0) * 45ms);
}

@keyframes chronos-echo-in {
	from {
		opacity: 0;
		transform: translateY(8px) scale(0.97);
	}
	to {
		opacity: 1;
		transform: none;
	}
}

.chronos-echoes__thumb {
	transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.chronos-echoes__thumb:hover {
	transform: translateY(-2px);
	box-shadow: 0 10px 22px rgba(0, 0, 0, 0.2);
}

@media (prefers-reduced-motion: reduce) {
	.chronos-echoes__thumb,
	.chronos-echoes__grid li {
		transition: none;
		animation: none;
	}
}
</style>
