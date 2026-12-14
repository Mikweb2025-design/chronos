<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="chronos-seal-stage" role="img" :aria-label="resolvedLabel">
		<div class="chronos-ceremony__capsule" aria-hidden="true">
			<div class="chronos-ceremony__lid" />
			<div class="chronos-ceremony__body" />
			<div class="chronos-ceremony__seal" :class="{ 'chronos-ceremony__seal--pulse': soon }">
				<span>{{ monogram }}</span>
			</div>
		</div>
		<span class="chronos-sr-only">{{ resolvedLabel }}</span>
	</div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { t } from '@/i18n'

const props = withDefaults(defineProps<{ label?: string, title?: string, soon?: boolean }>(), { label: '', title: '', soon: false })
const resolvedLabel = computed(() => props.label || t('A sealed capsule'))
const monogram = computed(() => (props.title.trim()[0] ?? '✦').toUpperCase())
</script>
