<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later

The year wheel: one ring per year, one dot per day with photos, a golden beam
where something comes back every year. The list below the wheel carries the
same information for keyboard and screen readers.
-->
<template>
	<svg
		class="wheel"
		:class="{ 'wheel--focus': selected !== null }"
		viewBox="0 0 600 600"
		role="img"
		:aria-label="label">
		<g class="wheel__months" aria-hidden="true">
			<template v-for="(month, i) in months" :key="i">
				<line
					:x1="month.line[0].x"
					:y1="month.line[0].y"
					:x2="month.line[1].x"
					:y2="month.line[1].y" />
				<text :x="month.text.x" :y="month.text.y">{{ month.name }}</text>
			</template>
		</g>

		<g class="wheel__beams" aria-hidden="true">
			<path
				v-for="beam in beams"
				:key="beam.id"
				class="wheel__beam"
				:class="{ 'is-selected': selected === beam.id, 'is-paused': beam.paused }"
				:d="beam.d"
				@click="emit('select', beam.id)" />
		</g>

		<g aria-hidden="true">
			<g v-for="(ring, i) in rings" :key="ring.year" :style="{ '--ring': i }">
				<circle
					class="wheel__ring"
					cx="300"
					cy="300"
					:r="ring.radius" />
				<path class="wheel__dots" :d="ring.dots" />
			</g>
		</g>

		<g class="wheel__marks" aria-hidden="true">
			<g
				v-for="beam in beams"
				:key="beam.id"
				:class="{ 'is-selected': selected === beam.id, 'is-paused': beam.paused }">
				<polyline v-if="beam.path" :points="beam.path" />
				<circle
					v-for="star in beam.stars"
					:key="star.key"
					:cx="star.x"
					:cy="star.y"
					r="5.5"
					@click="emit('select', beam.id)" />
			</g>
		</g>

		<g class="wheel__today" aria-hidden="true">
			<line
				:x1="now[0].x"
				:y1="now[0].y"
				:x2="now[1].x"
				:y2="now[1].y" />
			<circle :cx="now[1].x" :cy="now[1].y" r="4" />
		</g>

		<g class="wheel__years" aria-hidden="true">
			<text v-if="rings.length" x="300" :y="300 - rings[0]!.radius + 4">{{ rings[0]!.year }}</text>
			<text v-if="rings.length > 1" x="300" :y="300 - rings[rings.length - 1]!.radius + 4">{{ rings[rings.length - 1]!.year }}</text>
		</g>

		<g class="wheel__middle" aria-hidden="true">
			<circle cx="300" cy="300" r="70" />
			<text class="wheel__big" x="300" :y="big.length > 5 ? 302 : 306">{{ big }}</text>
			<text class="wheel__small" x="300" y="332">{{ small }}</text>
		</g>
	</svg>
</template>

<script setup lang="ts">
import type { Tradition, TraditionState } from '@/utils/traditions'

import { computed } from 'vue'
import { dayOfYear, dotsPath, polar, ringRadius, sector, WHEEL_INNER, WHEEL_OUTER, wheelYears } from '@/utils/traditions'

const props = defineProps<{
	wheel: TraditionState['wheel']
	traditions: Tradition[]
	selected: number | null
	today: string
	locale: string
	big: string
	small: string
	label: string
}>()

const emit = defineEmits<{ select: [id: number] }>()

const years = computed(() => wheelYears(props.wheel))

const rings = computed(() => years.value.map((year, i) => {
	const radius = ringRadius(i, years.value.length)
	return { year, radius, dots: dotsPath(props.wheel[String(year)] ?? [], radius) }
}))

const months = computed(() => Array.from({ length: 12 }, (_, i) => {
	const start = dayOfYear(`2001-${String(i + 1).padStart(2, '0')}-01`)
	return {
		name: new Intl.DateTimeFormat(props.locale, { month: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2001, i, 1))),
		line: [polar(start, WHEEL_INNER - 14), polar(start, WHEEL_OUTER + 14)] as const,
		text: polar(start + 15, WHEEL_OUTER + 30),
	}
}))

const beams = computed(() => props.traditions.map((tradition) => {
	const stars = tradition.years
		.filter((year) => years.value.includes(year.year))
		.map((year) => {
			// the middle of the visit
			const from = dayOfYear(year.from)
			const span = ((dayOfYear(year.to) - from) % 365 + 365) % 365
			const at = polar(from + span / 2, ringRadius(years.value.indexOf(year.year), years.value.length))
			return { key: year.year, ...at }
		})
	const half = Math.max(3.5, Math.min(tradition.window, 6))
	return {
		id: tradition.id,
		paused: tradition.status === 'paused',
		d: sector(tradition.day - half, tradition.day + half, WHEEL_INNER - 10, WHEEL_OUTER + 10),
		stars,
		path: stars.length > 1 ? stars.map((s) => `${s.x},${s.y}`).join(' ') : '',
	}
}))

const now = computed(() => {
	const day = dayOfYear(props.today)
	return [polar(day, WHEEL_INNER - 16), polar(day, WHEEL_OUTER + 14)] as const
})
</script>

<style scoped>
.wheel {
	display: block;
	width: 100%;
	height: auto;
	overflow: visible;
}

.wheel__months line {
	stroke: rgba(255, 255, 255, 0.09);
}

.wheel__months text,
.wheel__years text {
	fill: rgba(247, 243, 236, 0.72);
	font-size: 15px;
	text-anchor: middle;
	dominant-baseline: middle;
}

.wheel__years text {
	font-size: 12px;
	font-weight: 700;
	paint-order: stroke;
	stroke: #171826;
	stroke-width: 5px;
}

.wheel__ring {
	fill: none;
	stroke: rgba(255, 255, 255, 0.1);
}

.wheel__dots {
	fill: #c3caf5;
	opacity: 0.85;
	transition: opacity 240ms ease;
	animation: wheel-in 700ms ease both;
	animation-delay: calc(var(--ring) * 70ms);
}

.wheel__beam {
	fill: var(--chronos-amber);
	opacity: 0.2;
	cursor: pointer;
	transition: opacity 240ms ease;
}

.wheel__beam.is-paused {
	fill: #8b90b8;
}

.wheel__marks polyline {
	fill: none;
	stroke: var(--chronos-amber-glow);
	stroke-width: 1.6;
	stroke-linejoin: round;
	opacity: 0.75;
}

.wheel__marks circle {
	fill: var(--chronos-amber-glow);
	stroke: #171826;
	stroke-width: 2;
	cursor: pointer;
}

.wheel__marks g {
	transition: opacity 240ms ease;
}

.wheel__marks g.is-paused {
	opacity: 0.55;
}

.wheel--focus .wheel__beam {
	opacity: 0.05;
}

.wheel--focus .wheel__beam.is-selected {
	opacity: 0.42;
}

.wheel--focus .wheel__dots {
	opacity: 0.6;
}

.wheel--focus .wheel__marks g {
	opacity: 0.3;
}

.wheel--focus .wheel__marks g.is-selected {
	opacity: 1;
}

.wheel__today line {
	stroke: #f7f3ec;
	stroke-width: 1.4;
	stroke-dasharray: 3 4;
}

.wheel__today circle {
	fill: #f7f3ec;
}

.wheel__middle circle {
	fill: #171826;
	stroke: rgba(242, 165, 65, 0.55);
	stroke-width: 1.5;
}

.wheel__middle text {
	text-anchor: middle;
}

.wheel__big {
	fill: var(--chronos-amber-glow);
	font-family: var(--chronos-serif);
	font-size: 34px;
}

.wheel__small {
	fill: rgba(247, 243, 236, 0.78);
	font-size: 13px;
}

@keyframes wheel-in {
	from {
		opacity: 0;
	}
}

@media (max-width: 560px) {
	.wheel__months text {
		font-size: 22px;
	}

	.wheel__years text {
		font-size: 17px;
	}

	.wheel__small {
		font-size: 17px;
	}
}

@media (prefers-reduced-motion: reduce) {
	.wheel__dots {
		animation: none;
	}

	.wheel__dots,
	.wheel__beam,
	.wheel__marks g {
		transition: none;
	}
}
</style>
