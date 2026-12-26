/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { glow, nextInDay, point, share, sky, slotAt, turnBy } from '@/utils/oneday'

describe('one day dial', () => {
	it('puts noon up, midnight down and the morning on the left', () => {
		expect(point(720, 100)).toEqual({ x: 300, y: 200 })
		expect(point(0, 100)).toEqual({ x: 300, y: 400 })
		expect(point(360, 100)).toEqual({ x: 200, y: 300 })
		expect(point(1080, 100)).toEqual({ x: 400, y: 300 })
	})

	it('reads the quarter hour under the pointer', () => {
		for (let slot = 0; slot < 96; slot++) {
			const p = point(slot * 15 + 7, 100)
			expect(slotAt(p.x - 300, p.y - 300)).toBe(slot)
		}
	})

	it('wraps around midnight', () => {
		expect(turnBy(0, -1)).toBe(95)
		expect(turnBy(95, 4)).toBe(3)
	})

	it('plays from morning into the night and stops', () => {
		const filled = [2, 30, 90]
		expect(nextInDay(filled, 16)).toBe(30)
		expect(nextInDay(filled, 30)).toBe(90)
		expect(nextInDay(filled, 90)).toBe(2)
		expect(nextInDay(filled, 2)).toBeNull()
		expect(nextInDay([], 0)).toBeNull()
		// the first of the day is found also when only the last quarter hour before 04:00 is taken
		expect(nextInDay(filled, null)).toBe(30)
		expect(nextInDay([15, 16], null)).toBe(16)
		expect(nextInDay([], null)).toBeNull()
	})

	it('keeps one photo visible and caps at the fullest', () => {
		expect(share(0, 10)).toBe(0)
		expect(share(10, 10)).toBeCloseTo(1)
		expect(share(1, 10000)).toBeGreaterThan(0.18)
	})

	it('lifts dark colours and follows the sky', () => {
		expect(glow([0, 0, 0, 255])).toBe('rgb(130, 130, 130)')
		expect(glow([200, 160, 120, 255])).toBe('rgb(220, 160, 100)')
		expect(sky(0)).toBe(sky(1440))
		expect(sky(720)).toMatch(/^rgb\(\d+, \d+, \d+\)$/)
	})
})
