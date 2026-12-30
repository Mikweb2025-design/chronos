/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from './journeys.ts'

import { describe, expect, it } from 'vitest'
import { byYear, CENTRE, laps, loop, OUTER, polar, radius, scaleFor, sector, yearColour } from './journeys.ts'

describe('journey chart', () => {
	it('picks the rim distance', () => {
		expect(scaleFor(0)).toBe(200)
		expect(scaleFor(200)).toBe(200)
		expect(scaleFor(201)).toBe(500)
		expect(scaleFor(99999)).toBe(20015)
	})

	it('grows with the distance and never leaves the chart', () => {
		expect(radius(0, 1000)).toBe(0)
		expect(radius(100, 1000)).toBeLessThan(radius(500, 1000))
		expect(radius(1000, 1000)).toBe(OUTER)
		expect(radius(5000, 1000)).toBe(OUTER)
	})

	it('keeps north up and east right', () => {
		expect(polar(10, 0)).toEqual({ x: CENTRE, y: CENTRE - 10 })
		expect(polar(10, 90)).toEqual({ x: CENTRE + 10, y: CENTRE })
	})

	it('draws a closed loop from home and back', () => {
		expect(loop([], 1000)).toBe('')
		for (const stops of [[[300, 90]], [[300, 90], [500, 120], [200, 150]]] as [number, number][][]) {
			const path = loop(stops, 1000)
			expect(path.startsWith(`M${CENTRE} ${CENTRE}C`)).toBe(true)
			expect(path.endsWith(`${CENTRE} ${CENTRE}`)).toBe(true)
			expect(path).not.toContain('NaN')
		}
	})

	it('names eight directions', () => {
		expect(sector(0)).toBe(0)
		expect(sector(359)).toBe(0)
		expect(sector(-90)).toBe(6)
		expect(sector(200)).toBe(4)
	})

	it('counts laps of the Earth without rounding up', () => {
		expect(laps(4000)).toBe(0)
		expect(laps(40075)).toBe(1)
		expect(laps(56000)).toBe(1.3)
	})

	it('colours one year and many', () => {
		expect(yearColour(0, 1)).toBe(yearColour(4, 5))
		expect(yearColour(0, 5)).not.toBe(yearColour(4, 5))
	})

	it('groups by the year a journey began, newest first', () => {
		const j = (id: number, from: string) => ({ id, from } as Journey)
		const groups = byYear([j(1, '2019-12-28'), j(2, '2021-05-01'), j(3, '2019-02-01')])
		expect(groups.map((g) => [g.year, g.journeys.map((x) => x.id)])).toEqual([['2021', [2]], ['2019', [1, 3]]])
		expect(byYear([])).toEqual([])
	})
})
