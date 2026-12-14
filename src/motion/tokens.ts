/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Motion tokens are the single source of truth for every transition in the
 * app. CSS, the Vue views and the film compositor all read the same values,
 * so the browser preview and the rendered film move identically.
 */

export const duration = {
	instant: 90,
	fast: 160,
	base: 240,
	slow: 420,
	scene: 900,
	ceremony: 2400,
} as const

export const easing = {
	standard: [0.2, 0, 0, 1] as const,
	emphasized: [0.3, 0, 0, 1] as const,
	exit: [0.3, 0, 1, 1] as const,
	cinematic: [0.65, 0, 0.35, 1] as const,
	gentle: [0.25, 0.1, 0.25, 1] as const,
} as const

/** Alias with the name used in the design plan. */
export const ease = easing

export const spring = {
	soft: { stiffness: 170, damping: 26 },
	snappy: { stiffness: 400, damping: 30 },
} as const

export const distance = {
	xs: 4,
	sm: 8,
	md: 16,
	lg: 32,
	xl: 64,
} as const

export const scale = {
	press: 0.98,
	hover: 1.015,
	enter: 0.96,
} as const

export type EaseName = keyof typeof easing

/**
 * Cubic-bezier evaluator shared by CSS strings and the canvas compositor.
 *
 * @param root0
 * @param root0."0"
 * @param root0."1"
 * @param root0."2"
 * @param root0."3"
 * @param t
 */
export function cubicBezier([x1, y1, x2, y2]: readonly [number, number, number, number], t: number): number {
	const cx = 3 * x1
	const bx = 3 * (x2 - x1) - cx
	const ax = 1 - cx - bx
	const cy = 3 * y1
	const by = 3 * (y2 - y1) - cy
	const ay = 1 - cy - by

	const sampleX = (u: number): number => ((ax * u + bx) * u + cx) * u
	const sampleY = (u: number): number => ((ay * u + by) * u + cy) * u

	let low = 0
	let high = 1
	let u = t
	for (let i = 0; i < 8; i++) {
		const x = sampleX(u)
		if (Math.abs(x - t) < 1e-5) {
			return sampleY(u)
		}
		if (x < t) {
			low = u
		} else {
			high = u
		}
		u = (low + high) / 2
	}
	return sampleY(u)
}

/**
 *
 * @param name
 * @param t
 */
export function easeValue(name: string, t: number): number {
	const clamped = Math.max(0, Math.min(1, t))
	switch (name) {
		case 'linear':
			return clamped
		case 'easeInOutSine':
			return 0.5 - Math.cos(Math.PI * clamped) / 2
		case 'easeOutCubic':
			return 1 - Math.pow(1 - clamped, 3)
		case 'easeInCubic':
			return clamped * clamped * clamped
		case 'easeInOutCubic':
			return clamped < 0.5 ? 4 * clamped ** 3 : 1 - Math.pow(-2 * clamped + 2, 3) / 2
		case 'easeOutQuint':
			return 1 - Math.pow(1 - clamped, 5)
		case 'gentle':
			return cubicBezier(easing.gentle, clamped)
		default:
			return cubicBezier(easing.standard, clamped)
	}
}

/**
 *
 * @param name
 */
export function cssEase(name: EaseName): string {
	const value = easing[name]
	return `cubic-bezier(${value.join(', ')})`
}

/**
 *
 * @param token
 */
export function ms(token: keyof typeof duration): string {
	return `${duration[token]}ms`
}
