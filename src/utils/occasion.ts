/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Occasion templates for capsules. The ids are whitelisted on the server too,
 * so an old client or a crafted value falls back to "classic" everywhere.
 */

export type OccasionId = 'classic' | 'wedding' | 'baptism' | 'anniversary' | 'birthday' | 'graduation'

export interface OccasionMeta {
	id: OccasionId
	/** English source string, translated with t() at render time */
	label: string
	eyebrow: string
	glyph: string
}

export const OCCASIONS: readonly OccasionMeta[] = [
	{ id: 'classic', label: 'Classic', eyebrow: 'A memory for', glyph: '✦' },
	{ id: 'wedding', label: 'Wedding', eyebrow: 'A wedding memory for', glyph: '♡' },
	{ id: 'baptism', label: 'Baptism', eyebrow: 'A baptism memory for', glyph: '✧' },
	{ id: 'anniversary', label: 'Anniversary', eyebrow: 'An anniversary memory for', glyph: '∞' },
	{ id: 'birthday', label: 'Birthday', eyebrow: 'A birthday memory for', glyph: '✺' },
	{ id: 'graduation', label: 'Graduation', eyebrow: 'A graduation memory for', glyph: '❖' },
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
