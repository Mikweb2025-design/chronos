<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div
		class="chronos-ceremony chronos-ceremony--unseal"
		:class="[occasionClass, 'is-' + phase]"
		role="dialog"
		aria-modal="true"
		:aria-label="t('Open the time capsule')"
		@keydown.esc.prevent="skip">
		<p class="chronos-sr-only" aria-live="assertive">
			{{ liveText }}
		</p>

		<OccasionDecor :occasion="occasion.id" variant="ceremony" />

		<p v-if="phase === 'waiting'" class="chronos-ceremony__intro">
			{{ sealedText }}
		</p>

		<p v-if="occasion.id !== 'classic'" class="chronos-ceremony__occasion">
			<span aria-hidden="true">{{ occasion.glyph }}</span> {{ t(occasion.label) }}
		</p>

		<div class="chronos-ceremony__capsule" aria-hidden="true">
			<div ref="glowEl" class="chronos-ceremony__glow" />
			<div ref="lidEl" class="chronos-ceremony__lid" />
			<div class="chronos-ceremony__body" />
			<div ref="sealEl" class="chronos-ceremony__seal">
				<span>{{ monogram }}</span>
			</div>
			<span
				v-for="i in 28"
				:key="i"
				ref="particleEls"
				class="chronos-ceremony__particle" />
		</div>

		<div v-if="phase !== 'waiting'" class="chronos-ceremony__fan">
			<div
				v-for="item in fanItems"
				:key="item.id"
				ref="cardEls"
				class="chronos-ceremony__card"
				:class="{ 'chronos-ceremony__card--photo': item.thumb }">
				<img
					v-if="item.thumb"
					:src="item.thumb"
					alt=""
					draggable="false"
					decoding="async">
				<span class="chronos-ceremony__card-label">{{ item.label }}</span>
			</div>
		</div>

		<article
			v-if="letter && (phase === 'letter' || phase === 'done')"
			ref="letterEl"
			class="chronos-ceremony__letter chronos-letter">
			{{ letter }}
		</article>

		<div class="chronos-ceremony__actions">
			<template v-if="phase === 'waiting'">
				<button
					ref="holdButton"
					type="button"
					class="chronos-ceremony__hold"
					:style="{ '--hold': holdProgress }"
					:aria-label="t('Hold to break the seal')"
					@pointerdown="startHold"
					@pointerup="cancelHold"
					@pointerleave="cancelHold"
					@keydown.space.prevent="onSpaceDown"
					@keyup.space.prevent="cancelHold"
					@keydown.enter.prevent="confirmByKeyboard">
					{{ t('Hold to break the seal') }}
				</button>
				<span class="chronos-hint">{{ t('Hold the button, keep Space pressed, or press Enter.') }}</span>
			</template>
			<template v-else-if="phase === 'done'">
				<button
					v-if="!hideAdopt"
					type="button"
					class="chronos-button chronos-button--primary"
					@click="emit('adopt')">
					{{ t('Copy into my files') }}
				</button>
				<button
					v-if="!hideReply"
					type="button"
					class="chronos-button"
					@click="emit('reply')">
					{{ t('Create a reply capsule') }}
				</button>
				<button type="button" class="chronos-button chronos-button--ghost" @click="emit('close')">
					{{ t('Show contents') }}
				</button>
			</template>
			<button
				v-if="phase !== 'done'"
				type="button"
				class="chronos-button chronos-button--ghost"
				@click="skip">
				{{ t('Skip') }}
			</button>
		</div>
	</div>
</template>

<script setup lang="ts">
import type { UnsealStep } from '@/motion/choreographies/unsealCeremony'

import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import OccasionDecor from '@/components/OccasionDecor.vue'
import { askConfirm } from '@/composables/useConfirm'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { n, t } from '@/i18n'
import { HOLD_MS, playUnseal } from '@/motion/choreographies/unsealCeremony'
import { occasionClass as occasionClassOf, occasionMeta } from '@/utils/occasion'

const props = withDefaults(defineProps<{
	title: string
	sealedAt: number | null
	letter: string
	items: Array<{ id: number | string, name: string, kind: string, mime?: string, url?: string, downloadUrl?: string }>
	hideAdopt?: boolean
	hideReply?: boolean
	occasion?: string
}>(), { hideAdopt: false, hideReply: false, occasion: 'classic' })
const emit = defineEmits<{ (e: 'close'): void, (e: 'adopt'): void, (e: 'reply'): void }>()

const reduced = useReducedMotion()
const phase = ref<'waiting' | UnsealStep['name']>('waiting')
const holdProgress = ref(0)
const sealEl = ref<HTMLElement | null>(null)
const lidEl = ref<HTMLElement | null>(null)
const glowEl = ref<HTMLElement | null>(null)
const letterEl = ref<HTMLElement | null>(null)
const holdButton = ref<HTMLButtonElement | null>(null)
const particleEls = ref<HTMLElement[]>([])
const cardEls = ref<HTMLElement[]>([])
const abort = new AbortController()
let holdFrame = 0
let holdStart = 0

const monogram = computed(() => (props.title.trim()[0] ?? '✦').toUpperCase())
const occasion = computed(() => occasionMeta(props.occasion))
const occasionClass = computed(() => occasionClassOf(props.occasion))
const fanItems = computed(() => [
	...(props.letter ? [{ id: 'letter', name: t('Letter'), kind: 'letter' }] : []),
	...props.items.filter((i) => i.kind !== 'letter'),
].slice(0, 9).map((i) => ({
	id: i.id,
	label: i.kind === 'letter' ? t('Letter') : i.name,
	thumb: 'mime' in i && i.mime?.startsWith('image/') ? (i.url || i.downloadUrl || '') : '',
})))

const sealedText = computed(() => {
	if (!props.sealedAt) {
		return t('This capsule was sealed for you.')
	}
	const date = new Date(props.sealedAt * 1000).toLocaleDateString(undefined, { dateStyle: 'long' })
	return t('This capsule was sealed for you on %s.', { s: date })
})

const liveText = computed(() => {
	switch (phase.value) {
		case 'waiting': return sealedText.value
		case 'crack': return t('The seal breaks.')
		case 'lid': return t('The capsule opens.')
		case 'cards': return n('%n item comes out of the capsule.', '%n items come out of the capsule.', fanItems.value.length)
		case 'letter':
		case 'done': return t('The capsule is open.')
		default: return ''
	}
})

/**
 * @param event pointer event
 */
function startHold(event?: PointerEvent): void {
	if (phase.value !== 'waiting' || holdFrame) {
		return
	}
	if (event && holdButton.value) {
		holdButton.value.setPointerCapture?.(event.pointerId)
	}
	holdStart = performance.now()
	const tick = () => {
		holdProgress.value = Math.min(1, (performance.now() - holdStart) / HOLD_MS)
		if (holdProgress.value >= 1) {
			holdFrame = 0
			void run()
			return
		}
		holdFrame = requestAnimationFrame(tick)
	}
	holdFrame = requestAnimationFrame(tick)
}

/**
 * Space starts the hold once; auto-repeat keydowns are ignored.
 *
 * @param event keyboard event
 */
function onSpaceDown(event: KeyboardEvent): void {
	if (!event.repeat) {
		startHold()
	}
}

function cancelHold(): void {
	if (holdFrame) {
		cancelAnimationFrame(holdFrame)
		holdFrame = 0
	}
	if (phase.value === 'waiting') {
		holdProgress.value = 0
	}
}

async function confirmByKeyboard(): Promise<void> {
	if (await askConfirm({ title: t('Break the seal?'), message: t('Break the seal now?'), confirmLabel: t('Break the seal'), cancelLabel: t('Cancel'), danger: false })) {
		void run()
	}
}

async function run(): Promise<void> {
	if (phase.value !== 'waiting') {
		return
	}
	holdProgress.value = 1
	phase.value = 'crack'
	await nextTick()
	await playUnseal({
		get seal() { return sealEl.value },
		get lid() { return lidEl.value },
		get glow() { return glowEl.value },
		get cards() { return cardEls.value },
		get letter() { return letterEl.value },
		get particles() { return particleEls.value },
	}, reduced.active(), abort.signal, async (step) => {
		phase.value = step
		await nextTick()
	})
	phase.value = 'done'
}

function skip(): void {
	abort.abort()
	cancelHold()
	phase.value = 'done'
}

onMounted(() => holdButton.value?.focus())
onBeforeUnmount(() => {
	abort.abort()
	cancelHold()
})
</script>
