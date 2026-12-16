/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { OtdState, OtdYear } from './onThisDay.ts'

import { describe, expect, it } from 'vitest'
import { adjacentDay, dayLabel, filmBlock, hourLabel, mosaicTiles, validDayKey, waitMinutes } from './onThisDay.ts'

const item = (fileId: number) => ({ fileId, kind: 'image' as const, takenAt: 0 })
const year = (y: number, ids: number[]): OtdYear => ({ year: y, yearsAgo: 2026 - y, count: ids.length, items: ids.map(item) })

describe('mosaicTiles', () => {
	it('puts the newest year first and takes turns between years', () => {
		const tiles = mosaicTiles([year(2025, [1, 2, 3]), year(2023, [10, 11]), year(2020, [20])], 5)
		expect(tiles.map((t) => t.fileId)).toEqual([1, 10, 20, 2, 11])
		expect(tiles[0]).toMatchObject({ year: 2025, yearsAgo: 1 })
	})

	it('stops when the photos run out', () => {
		expect(mosaicTiles([year(2025, [1, 2])], 5)).toHaveLength(2)
		expect(mosaicTiles([], 5)).toEqual([])
	})

	it('never returns more than asked for', () => {
		expect(mosaicTiles([year(2025, [1, 2, 3, 4, 5, 6])], 3)).toHaveLength(3)
	})
})

describe('adjacentDay', () => {
	it('moves over month and year ends', () => {
		expect(adjacentDay('12-16', 1)).toBe('12-17')
		expect(adjacentDay('12-31', 1)).toBe('01-01')
		expect(adjacentDay('01-01', -1)).toBe('12-31')
		expect(adjacentDay('02-28', 1)).toBe('02-29')
		expect(adjacentDay('03-01', -1)).toBe('02-29')
	})
})

describe('validDayKey', () => {
	it('accepts real days only', () => {
		expect(validDayKey('12-16')).toBe('12-16')
		expect(validDayKey('02-29')).toBe('02-29')
		for (const bad of ['02-30', '13-01', '00-10', '12-00', '1-1', 'abc', null, undefined, 5, '12-16\n']) {
			expect(validDayKey(bad)).toBeNull()
		}
	})
})

describe('labels', () => {
	it('names the day in the given language', () => {
		expect(dayLabel('12-16', 'en')).toBe('December 16')
		expect(dayLabel('12-16', 'de')).toBe('16. Dezember')
		expect(dayLabel('12-16', 'it')).toBe('16 dicembre')
	})

	it('formats hours and waits', () => {
		expect(hourLabel(8)).toBe('08:00')
		expect(hourLabel(23)).toBe('23:00')
		expect(waitMinutes(1)).toBe(1)
		expect(waitMinutes(61)).toBe(2)
		expect(waitMinutes(3596)).toBe(60)
	})
})

describe('filmBlock', () => {
	const state = (over: Partial<OtdState> = {}): OtdState => ({
		date: { month: 12, day: 16, key: '12-16' },
		isToday: true,
		excluded: false,
		settings: { card: true, notify: false, hour: 8, excluded: [] },
		years: [],
		total: 12,
		minPerYear: 3,
		rendererAvailable: true,
		filmWaitSeconds: 0,
		busy: false,
		timeZone: 'UTC',
		...over,
	})

	it('allows a film when nothing is in the way', () => {
		expect(filmBlock(state())).toBeNull()
	})

	it('explains why not', () => {
		expect(filmBlock(state({ filmWaitSeconds: 600 }))).toBe('wait')
		expect(filmBlock(state({ busy: true }))).toBe('busy')
		expect(filmBlock(state({ total: 2 }))).toBe('few')
	})
})
