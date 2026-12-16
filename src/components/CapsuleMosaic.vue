<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div
		class="chronos-mosaic"
		:class="['chronos-mosaic--' + count, { 'chronos-mosaic--broken': broken }]"
		role="img"
		:aria-label="label">
		<span
			v-for="(url, index) in shown"
			:key="url + index"
			class="chronos-mosaic__tile"
			:style="{ '--i': index }">
			<img
				v-if="!failed.has(url)"
				:src="url"
				alt=""
				loading="lazy"
				decoding="async"
				draggable="false"
				@error="failed.add(url)">
		</span>
		<span v-if="broken" class="chronos-mosaic__crack" aria-hidden="true">
			<BrokenSeal />
		</span>
	</div>
</template>

<script setup lang="ts">
import { computed, reactive } from 'vue'
import BrokenSeal from '@/components/BrokenSeal.vue'

const props = withDefaults(defineProps<{ urls: string[], label?: string, broken?: boolean }>(), { label: '', broken: false })

const failed = reactive(new Set<string>())
const shown = computed(() => props.urls.slice(0, 4))
// 1 photo fills the cover, 2 split it, 3 = one big and two small, 4 = 2x2
const count = computed(() => Math.max(1, shown.value.length))
</script>
