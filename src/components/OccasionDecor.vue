<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div
		class="chronos-decor"
		:class="[occasionClass, 'chronos-decor--' + variant]"
		aria-hidden="true">
		<span class="chronos-decor__glow" />
		<svg
			class="chronos-decor__emblem"
			viewBox="0 0 120 120"
			fill="none"
			stroke="currentColor"
			stroke-linecap="round"
			stroke-linejoin="round">
			<template v-if="occasion.id === 'wedding'">
				<circle
					cx="46"
					cy="62"
					r="22"
					stroke-width="4" />
				<circle
					cx="74"
					cy="62"
					r="22"
					stroke-width="4"
					class="chronos-decor__ink-soft" />
				<path
					d="M60 43c-11-8-13-19-4-21 4-1 5 3 4 5 0-2 1-6 5-5 9 2 7 13-5 21Z"
					class="chronos-decor__fill-particle"
					stroke="none" />
				<path
					d="M97 22l2.2 5.8L105 30l-5.8 2.2L97 38l-2.2-5.8L89 30l5.8-2.2zM17 84l1.6 4.4L23 90l-4.4 1.6L17 96l-1.6-4.4L11 90l4.4-1.6z"
					class="chronos-decor__fill-particle"
					stroke="none" />
			</template>
			<template v-else-if="occasion.id === 'baptism'">
				<path
					d="M39 63c8-15 28-19 44-14-6 4-11 8-13 12 8 0 16 2 24 8-12 2-24 2-34-2-6 6-14 8-22 8 4-4 5-8 1-12Z"
					class="chronos-decor__fill-accent"
					stroke="none" />
				<path
					d="M55 55c-7-15-18-23-30-25 8 12 14 23 22 30Z"
					class="chronos-decor__fill-particle"
					stroke="none" />
				<circle
					cx="80"
					cy="53"
					r="1.8"
					class="chronos-decor__fill-ink"
					stroke="none" />
				<path
					d="M22 86c10-6 20-6 30 0s20 6 30 0 14-5 20-1M28 96c8-4 16-4 24 0s16 4 24 0 10-3 16-1"
					class="chronos-decor__stroke-soft"
					stroke-width="3" />
				<path
					d="M32 30l2 5 5 2-5 2-2 5-2-5-5-2 5-2zM90 34l1.6 4 4 1.6-4 1.6-1.6 4-1.6-4-4-1.6 4-1.6z"
					class="chronos-decor__fill-particle"
					stroke="none" />
			</template>
			<template v-else-if="occasion.id === 'anniversary'">
				<path
					d="M60 60C48 39 21 39 21 60s27 21 39 0c12-21 39-21 39 0s-27 21-39 0Z"
					stroke-width="5" />
				<path
					d="M60 60C48 39 21 39 21 60s27 21 39 0c12-21 39-21 39 0s-27 21-39 0Z"
					class="chronos-decor__stroke-soft"
					stroke-width="1.6"
					transform="scale(.9) translate(6.5 6.5)" />
				<path
					d="M60 20l3.4 9.6L73 33l-9.6 3.4L60 46l-3.4-9.6L47 33l9.6-3.4zM96 82l2.4 6.6 6.6 2.4-6.6 2.4L96 100l-2.4-6.6L87 91l6.6-2.4zM22 78l1.8 5.2L29 85l-5.2 1.8L22 92l-1.8-5.2L15 85l5.2-1.8z"
					class="chronos-decor__fill-particle"
					stroke="none" />
			</template>
			<template v-else-if="occasion.id === 'birthday'">
				<g>
					<circle
						cx="43"
						cy="45"
						r="15"
						class="chronos-decor__fill-particle"
						stroke="none" />
					<circle
						cx="68"
						cy="32"
						r="16"
						class="chronos-decor__fill-accent"
						stroke="none" />
					<circle
						cx="86"
						cy="56"
						r="13"
						class="chronos-decor__fill-particle"
						stroke="none" />
					<ellipse
						cx="38"
						cy="38"
						rx="3.5"
						ry="5"
						fill="#fff"
						opacity=".45"
						stroke="none" />
					<ellipse
						cx="63"
						cy="25"
						rx="3.8"
						ry="5.4"
						fill="#fff"
						opacity=".45"
						stroke="none" />
					<path
						d="M43 60l-4 5h8zM68 48l-4 5h8zM86 69l-4 5h8z"
						class="chronos-decor__fill-accent"
						stroke="none" />
					<path
						d="M43 65c-4 12 4 20 2 34M68 53c5 12-2 24 1 40M86 74c4 9-3 16-1 26"
						class="chronos-decor__stroke-soft"
						stroke-width="2" />
				</g>
				<path
					d="M20 30l2 5 5 2-5 2-2 5-2-5-5-2 5-2zM99 26l1.6 4 4 1.6-4 1.6-1.6 4-1.6-4-4-1.6 4-1.6zM24 82l1.4 3.6 3.6 1.4-3.6 1.4L24 92l-1.4-3.6L19 87l3.6-1.4z"
					class="chronos-decor__fill-accent"
					stroke="none" />
			</template>
			<template v-else-if="occasion.id === 'graduation'">
				<path
					d="M60 27 103 45 60 63 17 45Z"
					class="chronos-decor__fill-accent"
					stroke="none" />
				<path
					d="M35 54v18c13 9 37 9 50 0V54l-25 10Z"
					class="chronos-decor__fill-particle"
					stroke="none" />
				<path
					d="M92 50c8 8 9 22 5 32"
					class="chronos-decor__stroke-soft"
					stroke-width="2.6" />
				<circle
					cx="97"
					cy="86"
					r="3.2"
					class="chronos-decor__fill-particle"
					stroke="none" />
				<path
					d="M12 82c5-12 14-19 25-22-4 9-7 18-10 27M8 72c-3-5-4-11-3-17M108 82c-5-12-14-19-25-22 4 9 7 18 10 27"
					class="chronos-decor__stroke-soft"
					stroke-width="2.4" />
				<path
					d="M25 51l2 5 5 2-5 2-2 5-2-5-5-2 5-2zM96 20l1.6 4 4 1.6-4 1.6-1.6 4-1.6-4-4-1.6 4-1.6z"
					class="chronos-decor__fill-particle"
					stroke="none" />
			</template>
			<template v-else>
				<circle
					cx="60"
					cy="60"
					r="43"
					stroke-width="2.4"
					class="chronos-decor__stroke-soft" />
				<circle
					cx="60"
					cy="60"
					r="33"
					stroke-width="1.2"
					class="chronos-decor__stroke-soft" />
				<path
					d="M60 18l9.5 27.5L97 55l-27.5 9.5L60 92l-9.5-27.5L23 55l27.5-9.5z"
					class="chronos-decor__fill-accent"
					stroke="none" />
				<circle
					cx="92"
					cy="30"
					r="3"
					class="chronos-decor__fill-particle"
					stroke="none" />
				<circle
					cx="27"
					cy="84"
					r="2.4"
					class="chronos-decor__fill-particle"
					stroke="none" />
				<circle
					cx="90"
					cy="86"
					r="1.8"
					class="chronos-decor__fill-particle"
					stroke="none" />
			</template>
		</svg>

		<span
			v-for="(p, index) in particles"
			:key="index"
			class="chronos-decor__particle"
			:style="particleStyle(p, index)" />
	</div>
</template>

<script setup lang="ts">
import type { CSSProperties } from 'vue'

import { computed } from 'vue'
import { occasionClass as occasionClassOf, occasionMeta, occasionParticles } from '@/utils/occasion'

const props = withDefaults(defineProps<{
	occasion?: string
	variant?: 'hero' | 'card' | 'page' | 'ceremony' | 'picker'
}>(), { occasion: 'classic', variant: 'hero' })

const COUNTS: Record<NonNullable<typeof props.variant>, number> = {
	hero: 16,
	card: 8,
	page: 12,
	ceremony: 20,
	picker: 6,
}

const occasion = computed(() => occasionMeta(props.occasion))
const occasionClass = computed(() => occasionClassOf(props.occasion))
const particles = computed(() => occasionParticles(props.occasion, COUNTS[props.variant]))

/**
 * CSS custom properties for one particle; all motion lives in main.css so
 * prefers-reduced-motion can switch it off in one place.
 *
 * @param p particle descriptor
 * @param index stable index used for hue/shape alternation
 */
function particleStyle(p: ReturnType<typeof occasionParticles>[number], index: number): CSSProperties {
	return {
		'--dx': p.x + '%',
		'--dy': p.y + '%',
		'--s': p.size + 'px',
		'--delay': p.delay + 's',
		'--dur': p.duration + 's',
		'--drift': p.drift + 'px',
		'--rise': p.rise + 'px',
		'--rot': p.rotation + 'deg',
		'--o': String(p.opacity),
		'--i': String(index),
	} as CSSProperties
}
</script>
