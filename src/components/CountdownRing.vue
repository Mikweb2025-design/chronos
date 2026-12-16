<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="chronos-ring" role="img" :aria-label="label">
		<svg viewBox="0 0 120 120" aria-hidden="true" focusable="false">
			<circle
				class="chronos-ring__track"
				cx="60"
				cy="60"
				r="52" />
			<circle
				class="chronos-ring__arc"
				cx="60"
				cy="60"
				r="52"
				pathLength="100"
				:stroke-dasharray="dash" />
			<circle
				v-for="tick in 12"
				:key="tick"
				class="chronos-ring__tick"
				:class="{ 'is-on': tick / 12 <= filled }"
				:cx="60 + 60 * Math.sin((tick / 12) * Math.PI * 2)"
				:cy="60 - 60 * Math.cos((tick / 12) * Math.PI * 2)"
				r="1.6" />
		</svg>
		<div class="chronos-ring__core">
			<slot />
		</div>
	</div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { t } from '@/i18n'

const props = withDefaults(defineProps<{ progress?: number, label?: string }>(), { progress: 0, label: '' })

const filled = computed(() => Math.min(1, Math.max(0, props.progress)))
const dash = computed(() => `${(filled.value * 100).toFixed(2)} 100`)
const label = computed(() => props.label || t('Sealed capsule'))
</script>
