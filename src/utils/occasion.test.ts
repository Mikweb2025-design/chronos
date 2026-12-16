/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { normalizeOccasion, occasionClass, occasionMeta, occasionParticles, OCCASIONS } from './occasion.ts'

describe('occasion themes', () => {
	it('defines one full theme per occasion', () => {
		const ids = OCCASIONS.map((o) => o.id)
		expect(ids).toEqual(['classic', 'wedding', 'baptism', 'anniversary', 'birthday', 'graduation'])
		for (const o of OCCASIONS) {
			expect(o.label.length).toBeGreaterThan(0)
			expect(o.eyebrow.length).toBeGreaterThan(0)
			expect(o.glyph.length).toBeGreaterThan(0)
			expect(o.tagline.length).toBeGreaterThan(15)
			expect(o.blurb.length).toBeGreaterThan(8)
			expect(['seal', 'rings', 'dove', 'infinity', 'balloons', 'laurel']).toContain(o.motif)
		}
		expect(new Set(OCCASIONS.map((o) => o.glyph)).size).toBe(OCCASIONS.length)
		expect(new Set(OCCASIONS.map((o) => o.motif)).size).toBe(OCCASIONS.length)
	})

	it('maps wedding to the rings motif and falls back to classic', () => {
		expect(occasionMeta('wedding').motif).toBe('rings')
		expect(occasionMeta('graduation').tagline).toContain('cap toss')
		expect(occasionMeta('nope').id).toBe('classic')
		expect(normalizeOccasion({ toString: () => 'wedding' })).toBe('classic')
		expect(occasionClass('birthday')).toBe('chronos-occasion--birthday')
	})
})

describe('occasionParticles', () => {
	it('lays out a stable, deterministic cloud per occasion', () => {
		const first = occasionParticles('wedding', 16)
		const again = occasionParticles('wedding', 16)
		const other = occasionParticles('baptism', 16)
		expect(first).toHaveLength(16)
		expect(first).toEqual(again)
		expect(first).not.toEqual(other)
		for (const p of first) {
			expect(p.x).toBeGreaterThanOrEqual(4)
			expect(p.x).toBeLessThanOrEqual(96)
			expect(p.y).toBeGreaterThanOrEqual(6)
			expect(p.y).toBeLessThanOrEqual(88)
			expect(p.size).toBeGreaterThanOrEqual(5)
			expect(p.size).toBeLessThanOrEqual(13)
			expect(p.duration).toBeGreaterThanOrEqual(5)
			expect(p.delay).toBeLessThanOrEqual(0)
			expect(p.opacity).toBeGreaterThanOrEqual(0.35)
			expect(p.opacity).toBeLessThanOrEqual(0.85)
		}
	})

	it('clamps counts and falls back to classic for unknown ids', () => {
		expect(occasionParticles('x', 5)).toEqual(occasionParticles('classic', 5))
		expect(occasionParticles('wedding', 0)).toEqual([])
		expect(occasionParticles('wedding', -3)).toEqual([])
		expect(occasionParticles('wedding', 999)).toHaveLength(40)
	})
})
