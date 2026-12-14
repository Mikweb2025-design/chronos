<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="chronos-empty">
		<span ref="icon" class="chronos-empty__icon" aria-hidden="true" />
		<p>
			<slot>
				<span>{{ t('Nothing here yet.') }}</span>
			</slot>
		</p>
	</div>
</template>

<script setup lang="ts">
import type { AnimationItem } from 'lottie-web'

import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { t } from '@/i18n'

const icon = ref<HTMLElement | null>(null)
const reduced = useReducedMotion()
let animation: AnimationItem | null = null

onMounted(async () => {
	// Loaded lazily: the empty state is rare and lottie is not needed elsewhere.
	const [{ default: lottie }, { default: animationData }] = await Promise.all([
		import('lottie-web/build/player/lottie_light'),
		import('@/assets/seal.json'),
	])
	if (!icon.value) {
		return
	}
	animation = lottie.loadAnimation({
		container: icon.value,
		renderer: 'svg',
		loop: false,
		autoplay: !reduced.active(),
		animationData,
	})
	if (reduced.active()) {
		animation.addEventListener('DOMLoaded', () => animation?.goToAndStop(60, true))
	}
})

onBeforeUnmount(() => animation?.destroy())
</script>
