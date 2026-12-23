/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { dayOfYear, dotRadius, dotsPath, polar, ringRadius, sector, unlockAt, WHEEL_CENTRE, WHEEL_INNER, WHEEL_OUTER, wheelYears } from './traditions.ts'

describe('year wheel', () => {
	it('puts 1 January at the top and runs clockwise', () => {
		expect(polar(0, 100)).toEqual({ x: WHEEL_CENTRE, y: WHEEL_CENTRE - 100 })
		expect(polar(365 / 4, 100)).toEqual({ x: WHEEL_CENTRE + 100, y: WHEEL_CENTRE })
	})

	it('spreads rings from inside to outside', () => {
		expect(ringRadius(0, 5)).toBe(WHEEL_INNER)
		expect(ringRadius(4, 5)).toBe(WHEEL_OUTER)
		expect(ringRadius(0, 1)).toBe((WHEEL_INNER + WHEEL_OUTER) / 2)
	})

	it('keeps empty years as rings and limits their number', () => {
		expect(wheelYears({})).toEqual([])
		expect(wheelYears({ 2020: [], 2023: [] })).toEqual([2020, 2021, 2022, 2023])
		expect(wheelYears({ 2000: [], 2023: [] }, 3)).toEqual([2021, 2022, 2023])
	})

	it('draws a sector across New Year as a short arc', () => {
		expect(sector(360, 5, 50, 100)).toContain('0 0 1')
		expect(sector(10, 300, 50, 100)).toContain('0 1 1')
	})

	it('sizes dots gently', () => {
		expect(dotRadius(1)).toBeLessThan(dotRadius(20))
		expect(dotRadius(10000)).toBe(5)
		expect(dotsPath([], 100)).toBe('')
	})

	it('reads dates', () => {
		expect(dayOfYear('2024-01-01')).toBe(0)
		expect(dayOfYear('2024-02-29')).toBe(dayOfYear('2023-03-01'))
		expect(dayOfYear('2025-12-31')).toBe(364)
		expect(unlockAt('2027-06-14')).toBe('2027-06-14T09:00')
	})
})
