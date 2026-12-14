<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<span class="chronos-countdown" role="timer" :aria-label="label">
		<template v-if="remaining.past">
			<strong>{{ t('Open') }}</strong>
		</template>
		<template v-else-if="remaining.years > 0">
			<strong>{{ remaining.years }}</strong> {{ remaining.years === 1 ? t('year') : t('years') }}
			<span v-if="remaining.months > 0"><strong>{{ remaining.months }}</strong> {{ remaining.months === 1 ? t('month') : t('months') }}</span>
		</template>
		<template v-else-if="remaining.months > 0">
			<strong>{{ remaining.months }}</strong> {{ remaining.months === 1 ? t('month') : t('months') }}
			<span v-if="remaining.days > 0"><strong>{{ remaining.days }}</strong> {{ remaining.days === 1 ? t('day') : t('days') }}</span>
		</template>
		<template v-else-if="remaining.days > 0">
			<strong>{{ remaining.days }}</strong> {{ remaining.days === 1 ? t('day') : t('days') }}
			<span v-if="clock.h > 0"><strong>{{ clock.h }}</strong> {{ t('h') }}</span>
		</template>
		<template v-else>
			<strong class="chronos-countdown__clock">{{ clock.text }}</strong>
		</template>
	</span>
</template>

<script setup lang="ts">
import type { CapsuleRemaining } from '@/types'

import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { t } from '@/i18n'

const props = defineProps<{ remaining: CapsuleRemaining, unlockAt: number }>()
const now = ref(Math.floor(Date.now() / 1000))
let timer: number | undefined

const remaining = computed<CapsuleRemaining>(() => {
	if (props.unlockAt <= 0) {
		return props.remaining
	}
	const diff = Math.max(0, props.unlockAt - now.value)
	if (diff === 0) {
		return { past: true, seconds: 0, years: 0, months: 0, days: 0 }
	}
	const days = Math.floor(diff / 86400)
	return {
		past: false,
		seconds: diff,
		years: Math.floor(days / 365),
		months: Math.floor((days % 365) / 30),
		days: (days % 365) % 30,
	}
})

const clock = computed(() => {
	const rest = remaining.value.seconds % 86400
	const h = Math.floor(rest / 3600)
	const m = Math.floor((rest % 3600) / 60)
	const sec = rest % 60
	const pad = (v: number) => String(v).padStart(2, '0')
	return { h, text: `${pad(h)}:${pad(m)}:${pad(sec)}` }
})

const label = computed(() => {
	if (remaining.value.past) {
		return t('This capsule is open')
	}
	return t('Unlocks in %s', {
		s: [
			remaining.value.years > 0 ? `${remaining.value.years} ${t('years')}` : '',
			remaining.value.months > 0 ? `${remaining.value.months} ${t('months')}` : '',
			remaining.value.days > 0 ? `${remaining.value.days} ${t('days')}` : clock.value.text,
		].filter(Boolean).join(', '),
	})
})

onMounted(() => {
	timer = window.setInterval(() => {
		now.value = Math.floor(Date.now() / 1000)
	}, 1000)
})

onBeforeUnmount(() => {
	if (timer) {
		window.clearInterval(timer)
	}
})
</script>
