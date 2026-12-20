import type { CalendarMonth } from '../api/calendar.ts'

import { describe, expect, it } from 'vitest'
import { dateKey, heatLevel, monthCells } from './calendar.ts'

describe('monthCells', () => {
	it('pads Monday-first grids before day 1', () => {
		const june2024: CalendarMonth = { month: 6, days: 30, firstWeekday: 6 }
		const cells = monthCells(june2024)
		expect(cells.slice(0, 7)).toEqual([null, null, null, null, null, 1, 2])
		expect(cells.filter((c) => c !== null)).toHaveLength(30)
		expect(monthCells({ month: 1, days: 31, firstWeekday: 1 })[0]).toBe(1)
		expect(monthCells({ month: 12, days: 31, firstWeekday: 7 }).slice(0, 7)).toEqual([null, null, null, null, null, null, 1])
	})

	it('builds zero padded date keys', () => {
		expect(dateKey(2026, 3, 5)).toBe('2026-03-05')
		expect(dateKey(987, 12, 31)).toBe('0987-12-31')
	})
})

describe('heatLevel', () => {
	it('scales with the busiest day', () => {
		expect(heatLevel(0, 10)).toBe(0)
		expect(heatLevel(5, 0)).toBe(0)
		expect(heatLevel(1, 10)).toBe(1)
		expect(heatLevel(3, 10)).toBe(2)
		expect(heatLevel(5, 10)).toBe(3)
		expect(heatLevel(8, 10)).toBe(4)
		expect(heatLevel(10, 10)).toBe(4)
	})
})
