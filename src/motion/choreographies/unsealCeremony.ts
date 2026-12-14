/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Unseal ceremony (plan §10.3). The timeline is plain data so it can be
 * unit-tested and reused; `playUnseal` drives it with Motion.
 */

import { animate } from 'motion'
import { duration, ease, spring } from '@/motion/tokens'

/** How long the "break the seal" button must be held, in ms. */
export const HOLD_MS = 1200

export interface UnsealStep {
	at: number
	name: 'crack' | 'lid' | 'cards' | 'letter' | 'done'
}

/** Offsets after the hold completes. */
export const UNSEAL_TIMELINE: readonly UnsealStep[] = [
	{ at: 0, name: 'crack' },
	{ at: 500, name: 'lid' },
	{ at: 1300, name: 'cards' },
	{ at: 2200, name: 'letter' },
	{ at: 2600, name: 'done' },
]

/** Reduced motion: a single 200 ms crossfade, no particles. */
export const UNSEAL_TIMELINE_REDUCED: readonly UnsealStep[] = [
	{ at: 0, name: 'crack' },
	{ at: 200, name: 'done' },
]

export interface UnsealElements {
	seal?: HTMLElement | null
	lid?: HTMLElement | null
	glow?: HTMLElement | null
	cards?: HTMLElement[]
	letter?: HTMLElement | null
	particles?: HTMLElement[]
}

/**
 * Fan layout for n cards: rotation and offset per card, centred.
 *
 * @param count number of cards
 * @param spread total angle in degrees
 */
export function fanLayout(count: number, spread = 36): Array<{ rotate: number, x: number, y: number }> {
	if (count <= 0) {
		return []
	}
	const step = count === 1 ? 0 : spread / (count - 1)
	return Array.from({ length: count }, (_, i) => {
		const rotate = count === 1 ? 0 : -spread / 2 + step * i
		const rad = (rotate * Math.PI) / 180
		return { rotate, x: Math.sin(rad) * 220, y: (1 - Math.cos(rad)) * 220 }
	})
}

const wait = (ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms))

/**
 * Plays the ceremony. Resolves when it is finished or aborted.
 *
 * @param el target elements
 * @param reduced reduced-motion variant
 * @param signal abort (Esc / skip)
 * @param onStep called with each step name, used for aria-live
 */
export async function playUnseal(el: UnsealElements, reduced: boolean, signal: AbortSignal, onStep: (step: UnsealStep['name']) => void | Promise<void>): Promise<void> {
	const timeline = reduced ? UNSEAL_TIMELINE_REDUCED : UNSEAL_TIMELINE
	let elapsed = 0
	for (const step of timeline) {
		if (signal.aborted) {
			break
		}
		await wait(step.at - elapsed)
		elapsed = step.at
		if (signal.aborted) {
			break
		}
		await onStep(step.name)
		if (reduced) {
			continue
		}
		switch (step.name) {
			case 'crack':
				if (el.seal) {
					animate(el.seal, { scale: [1, 1.12, 0.9], opacity: [1, 1, 0], rotate: [0, -6, 12] }, { duration: 0.5, ease: [...ease.cinematic] as [number, number, number, number] })
				}
				for (const [i, p] of (el.particles ?? []).entries()) {
					const angle = (i / Math.max(1, el.particles!.length)) * Math.PI * 2
					const dist = 60 + (i % 5) * 18
					animate(p, { x: [0, Math.cos(angle) * dist], y: [0, Math.sin(angle) * dist + 40], opacity: [1, 0], scale: [1, 0.4] }, { duration: 0.7, ease: 'easeOut' })
				}
				break
			case 'lid':
				if (el.lid) {
					animate(el.lid, { rotateX: [0, -110], y: [0, -24] }, { type: 'spring', ...spring.soft })
				}
				if (el.glow) {
					animate(el.glow, { opacity: [0, 1], scale: [0.6, 1.4] }, { duration: duration.scene / 1000, ease: [...ease.cinematic] as [number, number, number, number] })
				}
				break
			case 'cards': {
				const layout = fanLayout(el.cards?.length ?? 0)
				for (const [i, card] of (el.cards ?? []).entries()) {
					const target = layout[i]
					animate(card, { opacity: [0, 1], y: [80, target.y], x: [0, target.x], rotate: [0, target.rotate], scale: [0.6, 1] }, { type: 'spring', ...spring.soft, delay: i * 0.08 })
				}
				break
			}
			case 'letter':
				if (el.letter) {
					animate(el.letter, { opacity: [0, 1], rotateX: [80, 0], y: [24, 0] }, { duration: duration.slow / 1000, ease: [...ease.emphasized] as [number, number, number, number] })
				}
				break
			default:
				break
		}
	}
}
