<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="chronos-empty" :class="{ 'chronos-empty--still': reduced.active(), 'chronos-empty--rich': rich }">
		<span class="chronos-empty__art" :class="'chronos-empty__art--' + kind" aria-hidden="true">
			<svg
				viewBox="0 0 120 96"
				width="120"
				height="96"
				fill="none">
				<ellipse
					class="chronos-empty__shadow"
					cx="60"
					cy="88"
					rx="30"
					ry="4" />
				<circle
					class="chronos-empty__ring"
					cx="60"
					cy="46"
					r="38" />
				<circle
					class="chronos-empty__ring chronos-empty__ring--dash"
					cx="60"
					cy="46"
					r="30" />
				<g class="chronos-empty__float">
					<!-- capsule: a sealed envelope with wax -->
					<template v-if="kind === 'capsule'">
						<rect
							class="chronos-empty__card"
							x="32"
							y="30"
							width="56"
							height="38"
							rx="6" />
						<path class="chronos-empty__line" d="m34 34 26 19 26-19" />
						<circle
							class="chronos-empty__wax"
							cx="60"
							cy="53"
							r="8" />
						<path class="chronos-empty__glyph" d="M57 53h6M60 50v6" />
					</template>
					<!-- film: a clapper strip with play -->
					<template v-else-if="kind === 'film'">
						<rect
							class="chronos-empty__card"
							x="30"
							y="30"
							width="60"
							height="38"
							rx="6" />
						<path class="chronos-empty__line" d="M30 40h60" />
						<path
							v-for="n in 5"
							:key="n"
							class="chronos-empty__line"
							:d="`M${30 + n * 10} 40 l-6 -10`" />
						<path class="chronos-empty__wax-solid" d="M54 48v14l12-7z" />
					</template>
					<!-- timelapse: stacked frames of a growing figure -->
					<template v-else-if="kind === 'timelapse'">
						<rect
							class="chronos-empty__card chronos-empty__card--back"
							x="26"
							y="36"
							width="34"
							height="34"
							rx="5" />
						<rect
							class="chronos-empty__card chronos-empty__card--mid"
							x="43"
							y="31"
							width="34"
							height="34"
							rx="5" />
						<rect
							class="chronos-empty__card"
							x="60"
							y="26"
							width="34"
							height="34"
							rx="5" />
						<circle
							class="chronos-empty__wax"
							cx="77"
							cy="40"
							r="6" />
						<path class="chronos-empty__line" d="M67 56c2-6 14-6 20 0" />
					</template>
					<!-- photos / generic: two polaroids -->
					<template v-else>
						<rect
							class="chronos-empty__card chronos-empty__card--back"
							x="28"
							y="34"
							width="38"
							height="36"
							rx="5"
							transform="rotate(-8 47 52)" />
						<rect
							class="chronos-empty__card"
							x="52"
							y="28"
							width="40"
							height="38"
							rx="5"
							transform="rotate(6 72 47)" />
						<circle
							class="chronos-empty__wax"
							cx="68"
							cy="42"
							r="6" />
						<path class="chronos-empty__line" d="m56 62 9-8 7 6 6-4 8 6" transform="rotate(6 72 47)" />
					</template>
				</g>
				<g class="chronos-empty__sparks">
					<path class="chronos-empty__spark chronos-empty__spark--a" d="M18 22v8M14 26h8" />
					<path class="chronos-empty__spark chronos-empty__spark--b" d="M102 16v6M99 19h6" />
					<path class="chronos-empty__spark chronos-empty__spark--c" d="M104 62v8M100 66h8" />
				</g>
			</svg>
		</span>
		<p class="chronos-empty__text">
			<slot>
				<span>{{ t('Nothing here yet.') }}</span>
			</slot>
		</p>
		<p v-if="hint" class="chronos-hint chronos-empty__hint">
			{{ hint }}
		</p>
		<RouterLink v-if="to && actionLabel" :to="to" class="chronos-button chronos-button--primary chronos-empty__cta">
			{{ actionLabel }}
		</RouterLink>
		<button
			v-else-if="actionLabel"
			type="button"
			class="chronos-button chronos-button--primary chronos-empty__cta"
			@click="emit('action')">
			{{ actionLabel }}
		</button>
	</div>
</template>

<script setup lang="ts">
import { RouterLink } from 'vue-router'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { t } from '@/i18n'

withDefaults(defineProps<{
	kind?: 'capsule' | 'film' | 'timelapse' | 'photos'
	hint?: string
	actionLabel?: string
	to?: string
	rich?: boolean
}>(), { kind: 'photos', hint: '', actionLabel: '', to: '', rich: false })
const emit = defineEmits<{ (e: 'action'): void }>()
const reduced = useReducedMotion()
</script>
