/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { COLUMNS, geometry, hit, move, tile, weeksAway } from './weeks.ts'

describe('life in weeks', () => {
	it('fits 52 weeks into the width', () => {
		for (const width of [358, 1180]) {
			const g = geometry(width, 30)
			expect(g.label + COLUMNS * g.step).toBeCloseTo(width)
			expect(g.size).toBeLessThan(g.step)
		}
	})

	it('finds the week under a point and nothing outside', () => {
		const g = geometry(1086, 3)
		expect(hit(g, g.label + 1, g.top + 1, 2020, 2022)).toBe(2020 * 52)
		expect(hit(g, g.width - 1, g.top + 2 * g.step + 1, 2020, 2022)).toBe(2022 * 52 + 51)
		expect(hit(g, 5, g.top + 1, 2020, 2022)).toBeNull()
		expect(hit(g, g.label + 1, g.top + 3 * g.step + 1, 2020, 2022)).toBeNull()
	})

	it('walks with the arrow keys and stops at the edges', () => {
		expect(move(52, 'ArrowRight', 0, 3)).toBe(53)
		expect(move(52, 'ArrowUp', 0, 3)).toBe(0)
		expect(move(0, 'ArrowLeft', 0, 3)).toBe(0)
		expect(move(4 * 52 - 1, 'ArrowDown', 0, 3)).toBe(4 * 52 - 1)
		expect(move(5, 'Enter', 0, 3)).toBeNull()
		expect(weeksAway(10, 14)).toBe(4)
	})

	it('keeps tile colours visible, grey stays grey', () => {
		expect(tile('000000')).toBe('hsl(0 0% 40%)')
		expect(tile('ffffff')).toBe('hsl(0 0% 78%)')
		expect(tile('ff0000')).toBe('hsl(0 90% 59%)')
		expect(tile('')).toBe('#8d8776')
		expect(tile('zzzzzz')).toBe('#8d8776')
	})
})
