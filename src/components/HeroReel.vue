<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="chronos-reel" aria-hidden="true">
		<img
			v-for="(item, index) in shown"
			:key="item.fileId + '-' + index"
			class="chronos-reel__frame"
			:class="{ 'is-active': index === active, 'is-alt': item.fileId % 2 === 0 }"
			:src="frameUrl(item.fileId, 1920, 1080)"
			alt=""
			decoding="async"
			@load="loaded.add(index)">
		<div class="chronos-reel__shade" />
	</div>
</template>

<script setup lang="ts">
import type { MediaItem } from '@/types'

import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { frameUrl } from '@/api/client'

const props = defineProps<{ items: MediaItem[] }>()

const SLIDE_MS = 6500
const active = ref(0)
const loaded = reactive(new Set<number>())
// a handful is enough and keeps the page light
const shown = computed(() => props.items.slice(0, 8))
let timer: number | undefined

onMounted(() => {
	const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
	if (reduce) {
		return
	}
	timer = window.setInterval(() => {
		if (shown.value.length < 2) {
			return
		}
		// only advance to a frame that has already loaded
		const next = (active.value + 1) % shown.value.length
		if (loaded.has(next)) {
			active.value = next
		}
	}, SLIDE_MS)
})

onBeforeUnmount(() => window.clearInterval(timer))
</script>
