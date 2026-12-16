<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<fieldset class="chronos-occasion-picker" :disabled="disabled">
		<legend v-if="legend" class="chronos-occasion-picker__legend">
			{{ legend }}
		</legend>
		<div class="chronos-occasion-picker__grid">
			<label
				v-for="o in OCCASIONS"
				:key="o.id"
				class="chronos-occasion-picker__tile"
				:class="[classFor(o.id), { 'is-selected': modelValue === o.id, 'is-disabled': disabled }]">
				<input
					class="chronos-sr-only chronos-occasion-picker__input"
					type="radio"
					:name="name"
					:value="o.id"
					:checked="modelValue === o.id"
					:disabled="disabled"
					@change="pick(o.id)">
				<span class="chronos-occasion-picker__preview">
					<OccasionDecor :occasion="o.id" variant="picker" />
					<span class="chronos-occasion-picker__glyph" aria-hidden="true">{{ o.glyph }}</span>
				</span>
				<span class="chronos-occasion-picker__text">
					<span class="chronos-occasion-picker__name">{{ t(o.label) }}</span>
					<span class="chronos-occasion-picker__blurb">{{ t(o.blurb) }}</span>
				</span>
				<span class="chronos-occasion-picker__check" aria-hidden="true">
					<svg
						viewBox="0 0 24 24"
						width="14"
						height="14"
						fill="none"
						stroke="currentColor"
						stroke-width="3"
						stroke-linecap="round"
						stroke-linejoin="round">
						<path d="m5 12 5 5 9-10" />
					</svg>
				</span>
			</label>
		</div>
		<p v-if="hint" class="chronos-hint chronos-occasion-picker__hint">
			{{ hint }}
		</p>
	</fieldset>
</template>

<script setup lang="ts">
import { useId } from 'vue'
import OccasionDecor from '@/components/OccasionDecor.vue'
import { t } from '@/i18n'
import { occasionClass as occasionClassOf, OCCASIONS } from '@/utils/occasion'

const props = withDefaults(defineProps<{
	modelValue?: string
	legend?: string
	hint?: string
	disabled?: boolean
}>(), { modelValue: 'classic', legend: '', hint: '', disabled: false })
const emit = defineEmits<{ (e: 'update:modelValue', value: string): void }>()

const name = 'chronos-occasion-' + useId()

/**
 * @param id whitelisted occasion id of the clicked tile
 */
function pick(id: string): void {
	if (!props.disabled && id !== props.modelValue) {
		emit('update:modelValue', id)
	}
}

/**
 * @param id occasion id
 */
function classFor(id: string): string {
	return occasionClassOf(id)
}
</script>
