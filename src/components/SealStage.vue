<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div
		ref="host"
		class="chronos-seal-stage"
		role="img"
		:aria-label="resolvedLabel">
		<span class="chronos-sr-only">{{ resolvedLabel }}</span>
	</div>
</template>

<script setup lang="ts">
import type { AnimationItem } from 'lottie-web'

import lottie from 'lottie-web'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import animationData from '@/assets/seal.json'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { t } from '@/i18n'

const props = withDefaults(defineProps<{ label?: string }>(), { label: '' })
const resolvedLabel = computed(() => props.label || t('A sealed capsule'))
const host = ref<HTMLElement | null>(null)
const reduced = useReducedMotion()
let animation: AnimationItem | null = null

onMounted(() => {
	if (!host.value) {
		return
	}
	animation = lottie.loadAnimation({
		container: host.value,
		renderer: 'svg',
		loop: false,
		autoplay: !reduced.active(),
		animationData,
	})
	if (reduced.active()) {
		animation.addEventListener('DOMLoaded', () => animation?.goToAndStop(60, true))
	}
})

onBeforeUnmount(() => {
	animation?.destroy()
	animation = null
})
</script>
