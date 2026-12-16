<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div
		ref="stageEl"
		class="chronos-ceremony chronos-ceremony--seal"
		:class="[occasionClass, { 'is-final': phase === 'caption' || phase === 'done' }]"
		role="dialog"
		aria-modal="true"
		:aria-label="t('Sealing the capsule')"
		@keydown.esc.prevent="skip">
		<p class="chronos-sr-only" aria-live="assertive">
			{{ liveText }}
		</p>

		<OccasionDecor :occasion="occasion.id" variant="ceremony" />

		<p v-if="occasion.id !== 'classic'" class="chronos-ceremony__occasion">
			<span aria-hidden="true">{{ occasion.glyph }}</span> {{ t(occasion.label) }}
		</p>

		<div ref="capsuleEl" class="chronos-ceremony__capsule" aria-hidden="true">
			<span class="chronos-ceremony__halo" />
			<div ref="lidEl" class="chronos-ceremony__lid chronos-ceremony__lid--open" />
			<div class="chronos-ceremony__body" />
			<div ref="waxEl" class="chronos-ceremony__seal chronos-ceremony__seal--drop">
				<span ref="monogramEl">{{ monogram }}</span>
			</div>
			<div ref="sweepEl" class="chronos-ceremony__sweep" />
			<span
				v-for="i in 32"
				:key="i"
				ref="particleEls"
				class="chronos-ceremony__particle" />
		</div>

		<h2 class="chronos-ceremony__caption" :aria-label="caption">
			<span
				v-for="(ch, i) in captionChars"
				:key="i"
				ref="letterEls"
				class="chronos-ceremony__char"
				:class="{ 'is-visible': phase === 'caption' || phase === 'done' }"
				aria-hidden="true">{{ ch === ' ' ? ' ' : ch }}</span>
		</h2>

		<div class="chronos-ceremony__actions">
			<button
				v-if="phase === 'caption' || phase === 'done'"
				ref="doneButton"
				type="button"
				class="chronos-button chronos-button--primary"
				@click="emit('close')">
				{{ t('Done') }}
			</button>
			<button
				v-else
				type="button"
				class="chronos-button chronos-button--ghost"
				@click="skip">
				{{ t('Skip') }}
			</button>
		</div>
	</div>
</template>

<script setup lang="ts">
import type { SealStep } from '@/motion/choreographies/sealCeremony'

import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import OccasionDecor from '@/components/OccasionDecor.vue'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { t } from '@/i18n'
import { playSeal } from '@/motion/choreographies/sealCeremony'
import { occasionClass as occasionClassOf, occasionMeta } from '@/utils/occasion'

const props = defineProps<{ title: string, unlockAt: number, occasion?: string }>()
const emit = defineEmits<{ (e: 'close'): void }>()

const reduced = useReducedMotion()
const phase = ref<'start' | SealStep['name'] | 'done'>('start')
const stageEl = ref<HTMLElement | null>(null)
const capsuleEl = ref<HTMLElement | null>(null)
const lidEl = ref<HTMLElement | null>(null)
const waxEl = ref<HTMLElement | null>(null)
const monogramEl = ref<HTMLElement | null>(null)
const sweepEl = ref<HTMLElement | null>(null)
const doneButton = ref<HTMLButtonElement | null>(null)
const particleEls = ref<HTMLElement[]>([])
const letterEls = ref<HTMLElement[]>([])
const abort = new AbortController()

const monogram = computed(() => (props.title.trim()[0] ?? '✦').toUpperCase())
const occasion = computed(() => occasionMeta(props.occasion))
const occasionClass = computed(() => occasionClassOf(props.occasion))
const caption = computed(() => t('Sealed until %s', {
	s: new Date(props.unlockAt * 1000).toLocaleDateString(undefined, { dateStyle: 'long' }),
}))
const captionChars = computed(() => Array.from(caption.value))
const liveText = computed(() => (phase.value === 'caption' || phase.value === 'done') ? t('Capsule sealed.') + ' ' + caption.value : t('Sealing the capsule…'))

function skip(): void {
	abort.abort()
	phase.value = 'done'
	void nextTick(() => doneButton.value?.focus())
}

onMounted(async () => {
	await playSeal({
		stage: stageEl.value,
		capsule: capsuleEl.value,
		lid: lidEl.value,
		wax: waxEl.value,
		monogram: monogramEl.value,
		sweep: sweepEl.value,
		particles: particleEls.value,
		letters: letterEls.value,
	}, reduced.active(), abort.signal, async (step) => {
		phase.value = step
		await nextTick()
	})
	if (!abort.signal.aborted) {
		phase.value = 'done'
		await nextTick()
		doneButton.value?.focus()
	}
})

onBeforeUnmount(() => abort.abort())
</script>
