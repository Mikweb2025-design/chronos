<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="tns" :class="{ 'tns--ready': ready, 'tns--editing': editing }">
		<div class="tns__backdrop" aria-hidden="true">
			<img :src="frameUrl(thenId, 256, 256)" alt="">
			<img :src="frameUrl(nowId, 256, 256)" alt="">
		</div>
		<div
			ref="frame"
			class="tns__frame"
			:style="{ '--tns-aspect': aspect }"
			@pointerdown="onDown"
			@pointermove="onMove"
			@pointerup="onUp"
			@pointercancel="onUp">
			<div class="tns__layer">
				<img
					ref="thenImage"
					class="tns__photo"
					:src="thenSrc"
					:style="photoStyle(NO_ALIGN, thenAspect)"
					:alt="t('Then: %s', { s: thenDate })"
					draggable="false"
					@load="onLoad"
					@error="failed = true">
				<span class="tns__shade" />
				<span v-if="!editing" class="tns__year tns__year--then" aria-hidden="true">{{ thenLabel }}</span>
			</div>
			<div class="tns__layer tns__layer--now" :style="{ clipPath: editing ? 'none' : `inset(0 0 0 ${position}%)` }">
				<img
					ref="nowImage"
					class="tns__photo"
					:src="nowSrc"
					:style="photoStyle(align, nowAspect)"
					:alt="t('Now: %s', { s: nowDate })"
					draggable="false"
					@load="onLoad"
					@error="failed = true">
				<span class="tns__shade" />
				<span v-if="!editing" class="tns__year tns__year--now" aria-hidden="true">{{ nowLabel }}</span>
			</div>

			<div v-if="editing" class="tns__guides" aria-hidden="true" />
			<div
				v-else-if="ready"
				ref="handle"
				class="tns__divider"
				:style="{ left: position + '%' }"
				role="slider"
				tabindex="0"
				:aria-label="t('Divider between then and now')"
				aria-valuemin="0"
				aria-valuemax="100"
				:aria-valuenow="Math.round(position)"
				:aria-valuetext="t('%s percent then, %s percent now', { s: [Math.round(position), 100 - Math.round(position)] })"
				@keydown="onKey">
				<span class="tns__knob">
					<svg
						viewBox="0 0 24 24"
						width="22"
						height="22"
						aria-hidden="true"
						focusable="false">
						<path
							d="m9 6-6 6 6 6M15 6l6 6-6 6"
							fill="none"
							stroke="currentColor"
							stroke-width="2.2"
							stroke-linecap="round"
							stroke-linejoin="round" />
					</svg>
				</span>
			</div>
			<p v-if="failed" class="tns__failed" role="status">
				{{ t('One of the photos cannot be shown.') }}
			</p>
		</div>
	</div>
</template>

<script setup lang="ts">
import type { Ref } from 'vue'
import type { Align } from '@/utils/thennow'

import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { frameUrl } from '@/api/client'
import { photoUrl } from '@/api/thennow'
import { useReducedMotion } from '@/composables/useReducedMotion'
import { t } from '@/i18n'
import { clampAlign, coverSize, coverZoom, frameAspect, NO_ALIGN } from '@/utils/thennow'

const position = defineModel<number>('position', { required: true })
const props = defineProps<{
	thenId: number
	nowId: number
	thenLabel: string
	nowLabel: string
	thenDate: string
	nowDate: string
	align: Align
	editing: boolean
}>()
const emit = defineEmits<{
	(e: 'update:align', align: Align): void
	(e: 'ready', images: { then: HTMLImageElement, now: HTMLImageElement }): void
}>()

/** First paint, then the size a large or dense screen needs. */
const FIRST_SIZE = 1024
const FULL_SIZE = 2048

const reduced = useReducedMotion()
const frame = ref<HTMLElement | null>(null)
const handle = ref<HTMLElement | null>(null)
const thenImage = ref<HTMLImageElement | null>(null)
const nowImage = ref<HTMLImageElement | null>(null)
const thenSrc = ref('')
const nowSrc = ref('')
const thenAspect = ref(1.5)
const nowAspect = ref(1.5)
const ready = ref(false)
const failed = ref(false)
let sweep = 0

const aspect = computed(() => frameAspect(thenAspect.value))
const zoom = computed(() => (props.editing ? 1 : coverZoom(props.align, nowAspect.value, aspect.value)))

/**
 * CSS twin of drawPhoto(): cover the frame, then shift, turn and zoom.
 *
 * @param align
 * @param photoAspect
 */
function photoStyle(align: Readonly<Align>, photoAspect: number): Record<string, string> {
	const size = coverSize(photoAspect, aspect.value)
	return {
		width: size.w / aspect.value * 100 * zoom.value + '%',
		height: size.h * 100 * zoom.value + '%',
		left: 50 + align.x * 100 * zoom.value + '%',
		top: 50 + align.y * 100 * zoom.value + '%',
		transform: `translate(-50%, -50%) rotate(${align.r}deg) scale(${align.s})`,
	}
}

watch(() => [props.thenId, props.nowId], () => {
	cancelAnimationFrame(sweep)
	ready.value = false
	failed.value = false
	thenSrc.value = photoUrl(props.thenId, FIRST_SIZE)
	nowSrc.value = photoUrl(props.nowId, FIRST_SIZE)
}, { immediate: true })

/**
 * Both photos are here: measure them, tell the page, sharpen in the background.
 */
function onLoad(): void {
	const a = thenImage.value
	const b = nowImage.value
	if (ready.value || !a?.complete || !b?.complete || !a.naturalWidth || !b.naturalWidth) {
		return
	}
	// a cached older source can still fire: wait for the ones asked for
	if (!a.src.endsWith(thenSrc.value) || !b.src.endsWith(nowSrc.value)) {
		return
	}
	thenAspect.value = a.naturalWidth / a.naturalHeight
	nowAspect.value = b.naturalWidth / b.naturalHeight
	ready.value = true
	emit('ready', { then: a, now: b })
	intro()
	sharpen(props.thenId, thenSrc)
	sharpen(props.nowId, nowSrc)
}

/**
 * @param fileId
 * @param target the source to replace once the larger picture has arrived
 */
function sharpen(fileId: number, target: Ref<string>): void {
	const before = target.value
	const image = new Image()
	image.onload = () => {
		if (target.value === before) {
			target.value = image.src
		}
	}
	image.src = photoUrl(fileId, FULL_SIZE)
}

/**
 * The divider travels once from the old photo to the middle.
 */
function intro(): void {
	if (reduced.active() || props.editing) {
		position.value = 50
		return
	}
	const start = performance.now()
	const step = (now: number) => {
		const p = Math.min(1, Math.max(0, now - start) / 1100)
		position.value = 100 - 50 * (1 - (1 - p) ** 3)
		if (p < 1) {
			sweep = requestAnimationFrame(step)
		}
	}
	position.value = 100
	sweep = requestAnimationFrame(step)
}

// ----- pointer: divider or alignment --------------------------------------

const pointers = new Map<number, { x: number, y: number }>()

/**
 * @param event
 */
function moveDivider(event: PointerEvent): void {
	const rect = frame.value!.getBoundingClientRect()
	position.value = Math.min(100, Math.max(0, (event.clientX - rect.left) / rect.width * 100))
}

/**
 * @param event
 */
function onDown(event: PointerEvent): void {
	if (event.button !== 0 || !ready.value) {
		return
	}
	cancelAnimationFrame(sweep)
	frame.value!.setPointerCapture(event.pointerId)
	pointers.set(event.pointerId, { x: event.clientX, y: event.clientY })
	if (!props.editing) {
		moveDivider(event)
		handle.value?.focus({ preventScroll: true })
	}
}

/**
 * @param event
 */
function onMove(event: PointerEvent): void {
	const last = pointers.get(event.pointerId)
	if (!last) {
		return
	}
	if (!props.editing) {
		moveDivider(event)
		return
	}
	const rect = frame.value!.getBoundingClientRect()
	const next = { x: event.clientX, y: event.clientY }
	const other = [...pointers].find(([id]) => id !== event.pointerId)?.[1]
	const align = { ...props.align }
	if (other) {
		// two fingers: their distance zooms, their angle turns, their middle moves
		const before = { x: last.x - other.x, y: last.y - other.y }
		const after = { x: next.x - other.x, y: next.y - other.y }
		align.s *= Math.hypot(after.x, after.y) / Math.max(1, Math.hypot(before.x, before.y))
		let turn = (Math.atan2(after.y, after.x) - Math.atan2(before.y, before.x)) * 180 / Math.PI
		turn = turn > 180 ? turn - 360 : (turn < -180 ? turn + 360 : turn)
		align.r += turn
	}
	const share = other ? 0.5 : 1
	align.x += (next.x - last.x) / rect.width * share
	align.y += (next.y - last.y) / rect.height * share
	pointers.set(event.pointerId, next)
	emit('update:align', clampAlign(align))
}

/**
 * @param event
 */
function onUp(event: PointerEvent): void {
	pointers.delete(event.pointerId)
}

/**
 * @param event
 */
function onKey(event: KeyboardEvent): void {
	const step = event.shiftKey ? 10 : 2
	const target: Record<string, number> = {
		ArrowLeft: position.value - step,
		ArrowDown: position.value - step,
		ArrowRight: position.value + step,
		ArrowUp: position.value + step,
		PageDown: position.value - 10,
		PageUp: position.value + 10,
		Home: 0,
		End: 100,
	}
	if (!(event.key in target)) {
		return
	}
	event.preventDefault()
	cancelAnimationFrame(sweep)
	position.value = Math.min(100, Math.max(0, target[event.key]))
}

watch(() => props.editing, () => {
	pointers.clear()
	cancelAnimationFrame(sweep)
	position.value = 50
})

onBeforeUnmount(() => cancelAnimationFrame(sweep))
</script>

<style scoped>
.tns {
	position: relative;
	display: flex;
	justify-content: center;
	overflow: hidden;
	border-radius: var(--chronos-r-lg, 22px);
	background: radial-gradient(90% 120% at 50% 0%, var(--chronos-dusk), var(--chronos-ink));
	box-shadow: var(--chronos-elev-2);
}

/* beside a tall photo each half glows in the light of its own year */
.tns__backdrop {
	position: absolute;
	inset: 0;
	display: grid;
	grid-template-columns: 1fr 1fr;
	overflow: hidden;
}

.tns__backdrop img {
	width: 100%;
	height: 100%;
	min-width: 0;
	min-height: 0;
	object-fit: cover;
	filter: blur(36px) brightness(0.62) saturate(1.2);
	transform: scale(1.3);
}

.tns__frame {
	position: relative;
	container-type: inline-size;
	/* full width, unless a tall photo would not fit on the screen */
	width: min(100%, calc(74vh * var(--tns-aspect)));
	aspect-ratio: var(--tns-aspect);
	overflow: hidden;
	cursor: ew-resize;
	user-select: none;
	-webkit-user-select: none;
	/* sideways belongs to the divider, up and down still scrolls the page */
	touch-action: pan-y;
}

.tns--editing .tns__frame {
	cursor: move;
	touch-action: none;
}

.tns__layer {
	position: absolute;
	inset: 0;
	overflow: hidden;
	opacity: 0;
	transition: opacity 320ms ease;
}

.tns--ready .tns__layer {
	opacity: 1;
}

.tns__layer--now {
	background: var(--chronos-ink);
}

.tns--editing .tns__layer--now {
	background: none;
	opacity: 0.55;
}

.tns__photo {
	position: absolute;
	max-width: none;
	pointer-events: none;
}

.tns__shade {
	position: absolute;
	inset: auto 0 0;
	height: 38%;
	background: linear-gradient(transparent, rgba(10, 10, 18, 0.62));
	pointer-events: none;
}

.tns--editing .tns__shade {
	display: none;
}

.tns__year {
	position: absolute;
	bottom: 0.32em;
	font-family: var(--chronos-serif);
	font-size: clamp(2.2rem, 13cqw, 6.5rem);
	font-weight: 600;
	line-height: 1;
	letter-spacing: -0.02em;
	color: #fff;
	text-shadow: 0 2px 24px rgba(0, 0, 0, 0.45);
	pointer-events: none;
}

.tns__year--then {
	left: 0.36em;
}

.tns__year--now {
	right: 0.36em;
}

.tns__divider {
	position: absolute;
	inset-block: 0;
	width: 3px;
	margin-left: -1.5px;
	background: #fff;
	box-shadow: 0 0 18px rgba(0, 0, 0, 0.5);
	outline: none;
}

.tns__knob {
	position: absolute;
	top: 50%;
	left: 50%;
	display: grid;
	place-items: center;
	width: 48px;
	height: 48px;
	border-radius: 50%;
	background: linear-gradient(180deg, var(--chronos-amber-glow), var(--chronos-amber));
	color: #1d1204;
	box-shadow: 0 6px 22px rgba(0, 0, 0, 0.45), inset 0 1px 0 rgba(255, 255, 255, 0.5);
	transform: translate(-50%, -50%);
	transition: transform 160ms ease;
}

.tns__frame:hover .tns__knob {
	transform: translate(-50%, -50%) scale(1.06);
}

.tns__divider:focus-visible .tns__knob {
	outline: 3px solid #fff;
	outline-offset: 3px;
}

.tns__guides {
	position: absolute;
	inset: 0;
	pointer-events: none;
	background:
		linear-gradient(90deg, transparent calc(33.33% - 0.5px), rgba(255, 255, 255, 0.55) 0 calc(33.33% + 0.5px), transparent 0 calc(66.66% - 0.5px), rgba(255, 255, 255, 0.55) 0 calc(66.66% + 0.5px), transparent 0),
		linear-gradient(transparent calc(33.33% - 0.5px), rgba(255, 255, 255, 0.55) 0 calc(33.33% + 0.5px), transparent 0 calc(66.66% - 0.5px), rgba(255, 255, 255, 0.55) 0 calc(66.66% + 0.5px), transparent 0);
}

.tns__failed {
	position: absolute;
	inset: 0;
	display: grid;
	place-items: center;
	margin: 0;
	padding: 24px;
	text-align: center;
	color: #f7f3ec;
	background: var(--chronos-ink);
}

@media (prefers-reduced-motion: reduce) {
	.tns__layer,
	.tns__knob {
		transition: none;
	}
}
</style>
