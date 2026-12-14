/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Seal ceremony (plan §10.3), about 2.4 s. Timeline as data, played with Motion.
 */

import { animate } from 'motion'
import { duration, ease, spring } from '@/motion/tokens'

export interface SealStep {
	at: number
	name: 'dim' | 'approach' | 'lid' | 'wax' | 'emboss' | 'sweep' | 'caption'
}

export const SEAL_TIMELINE: readonly SealStep[] = [
	{ at: 0, name: 'dim' },
	{ at: 200, name: 'approach' },
	{ at: 600, name: 'lid' },
	{ at: 1100, name: 'wax' },
	{ at: 1500, name: 'emboss' },
	{ at: 1800, name: 'sweep' },
	{ at: 2400, name: 'caption' },
]

export const SEAL_TIMELINE_REDUCED: readonly SealStep[] = [
	{ at: 0, name: 'dim' },
	{ at: 200, name: 'caption' },
]

export interface SealElements {
	stage?: HTMLElement | null
	capsule?: HTMLElement | null
	lid?: HTMLElement | null
	wax?: HTMLElement | null
	monogram?: HTMLElement | null
	sweep?: HTMLElement | null
	particles?: HTMLElement[]
	letters?: HTMLElement[]
}

const wait = (ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms))

/**
 * @param el target elements
 * @param reduced reduced-motion variant
 * @param signal abort (Esc / skip)
 * @param onStep step callback
 */
export async function playSeal(el: SealElements, reduced: boolean, signal: AbortSignal, onStep: (step: SealStep['name']) => void | Promise<void>): Promise<void> {
	const timeline = reduced ? SEAL_TIMELINE_REDUCED : SEAL_TIMELINE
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
		const cine = [...ease.cinematic] as [number, number, number, number]
		switch (step.name) {
			case 'dim':
				if (el.stage) {
					animate(el.stage, { opacity: [0, 1] }, { duration: duration.base / 1000 })
				}
				break
			case 'approach':
				if (el.capsule) {
					animate(el.capsule, { scale: [1, 1.35] }, { duration: duration.scene / 1000, ease: cine })
				}
				break
			case 'lid':
				if (el.lid) {
					animate(el.lid, { rotateX: [-100, 0] }, { type: 'spring', ...spring.soft })
				}
				break
			case 'wax':
				if (el.wax) {
					animate(el.wax, { y: [-160, 0], opacity: [0, 1], scaleY: [1, 0.85, 1] }, { duration: 0.4, ease: 'easeIn' })
				}
				for (const [i, p] of (el.particles ?? []).entries()) {
					const angle = Math.PI + (i / Math.max(1, el.particles!.length)) * Math.PI
					const dist = 40 + (i % 6) * 12
					animate(p, { x: [0, Math.cos(angle) * dist], y: [0, Math.sin(angle) * dist * 0.6 + 30], opacity: [1, 0] }, { duration: 0.7, delay: 0.35, ease: 'easeOut' })
				}
				break
			case 'emboss':
				if (el.monogram) {
					animate(el.monogram, { opacity: [0, 1], scale: [0.8, 1] }, { duration: duration.slow / 1000 })
				}
				break
			case 'sweep':
				if (el.sweep) {
					animate(el.sweep, { x: ['-120%', '120%'], opacity: [0, 0.9, 0] }, { duration: 0.6, ease: cine })
				}
				break
			case 'caption':
				for (const [i, letter] of (el.letters ?? []).entries()) {
					animate(letter, { opacity: [0, 1], y: [12, 0] }, { duration: duration.base / 1000, delay: i * 0.018, ease: [...ease.emphasized] as [number, number, number, number] })
				}
				break
		}
	}
}
