/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Occasion templates for capsules. The ids are whitelisted on the server too,
 * so an old client or a crafted value falls back to "classic" everywhere.
 */

export type OccasionId = 'classic' | 'wedding' | 'baptism' | 'anniversary' | 'birthday' | 'graduation'

/** Decoration family rendered by OccasionDecor and shaped in main.css. */
export type OccasionMotif = 'seal' | 'rings' | 'dove' | 'infinity' | 'balloons' | 'laurel'

export interface OccasionMeta {
	id: OccasionId
	/** English source string, translated with t() at render time */
	label: string
	eyebrow: string
	glyph: string
	/** Poetic one-liner shown on the capsule, guest page and public link */
	tagline: string
	/** Short palette hint shown on the picker tiles */
	blurb: string
	motif: OccasionMotif
}

export const OCCASIONS: readonly OccasionMeta[] = [
	{
		id: 'classic',
		label: 'Classic',
		eyebrow: 'A memory for',
		glyph: '✦',
		tagline: 'For words that should arrive at exactly the right moment.',
		blurb: 'Warm amber, timeless',
		motif: 'seal',
	},
	{
		id: 'wedding',
		label: 'Wedding',
		eyebrow: 'A wedding memory for',
		glyph: '♡',
		tagline: 'For the vows, the tears and every dance of the big day.',
		blurb: 'Blush, rings, rose petals',
		motif: 'rings',
	},
	{
		id: 'baptism',
		label: 'Baptism',
		eyebrow: 'A baptism memory for',
		glyph: '✧',
		tagline: 'For a first light, a name and a blessing to keep.',
		blurb: 'Sky blue, dove, still water',
		motif: 'dove',
	},
	{
		id: 'anniversary',
		label: 'Anniversary',
		eyebrow: 'An anniversary memory for',
		glyph: '∞',
		tagline: 'For all the years behind you and the ones still to come.',
		blurb: 'Gold, infinity, starlight',
		motif: 'infinity',
	},
	{
		id: 'birthday',
		label: 'Birthday',
		eyebrow: 'A birthday memory for',
		glyph: '✺',
		tagline: 'For the wishes, the cake and the year ahead.',
		blurb: 'Coral, balloons, confetti',
		motif: 'balloons',
	},
	{
		id: 'graduation',
		label: 'Graduation',
		eyebrow: 'A graduation memory for',
		glyph: '❖',
		tagline: 'For the late nights, the cap toss and the road ahead.',
		blurb: 'Mint, laurel, cap toss',
		motif: 'laurel',
	},
]

export function normalizeOccasion(value: unknown): OccasionId {
	return OCCASIONS.some((o) => o.id === value) ? (value as OccasionId) : 'classic'
}

export function occasionMeta(value: unknown): OccasionMeta {
	const id = normalizeOccasion(value)
	return OCCASIONS.find((o) => o.id === id) ?? OCCASIONS[0]
}

export function occasionClass(value: unknown): string {
	return 'chronos-occasion--' + normalizeOccasion(value)
}

export interface OccasionParticle {
	/** position in percent of the decorated box */
	x: number
	y: number
	/** size in px */
	size: number
	/** seconds, negative so the motion is already in progress on first paint */
	delay: number
	duration: number
	/** drift in px */
	drift: number
	rise: number
	rotation: number
	opacity: number
}

/**
 * Deterministic particles for the themed decoration. Keeping the layout in
 * plain data (instead of Math.random at render time) makes snapshots, tests
 * and server/client hydration of the same capsule identical.
 *
 * @param value occasion id (unknown values fall back to classic)
 * @param count how many particles to lay out
 */
export function occasionParticles(value: unknown, count = 14): OccasionParticle[] {
	const id = normalizeOccasion(value)
	let seed = 2166136261
	for (const ch of id) {
		seed ^= ch.charCodeAt(0)
		seed = Math.imul(seed, 16777619)
	}
	const next = (): number => {
		seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0
		return seed / 4294967296
	}
	const round = (n: number, step = 1): number => Math.round(n / step) * step
	const total = Math.max(0, Math.min(40, Math.floor(count)))
	return Array.from({ length: total }, () => ({
		x: round(4 + next() * 92),
		y: round(6 + next() * 82),
		size: round(5 + next() * 8),
		delay: -round(next() * 10, 0.1),
		duration: round(5 + next() * 5, 0.1),
		drift: round(-22 + next() * 44),
		rise: round(-26 + next() * 44),
		rotation: round(next() * 360),
		opacity: round(0.35 + next() * 0.5, 0.01),
	}))
}
