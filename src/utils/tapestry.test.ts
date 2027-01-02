/*!
 * SPDX-FileCopyrightText: 2027 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Colour, Threads } from './tapestry.ts'

import { describe, expect, it } from 'vitest'
import { hit, loom, shuttle, strand, withResolution } from './loom.ts'
import { colourName, contains, findings, move, oklab, palette, seasonOf, shareOf, weekDays } from './tapestry.ts'

const SEA = '2f7fc0'
const LEAF = '4f8a35'
const SNOW = 'f2f2f2'
const MUD = '6b5038'
const cellOf = (year: number, column: number) => year * 52 + column

/**
 * @param entries
 */
function cloth(entries: Array<[number, Colour[]]>): Threads {
	return new Map(entries.map(([cell, colours]) => [cell, { count: 1, colours }]))
}

describe('tapestry colours', () => {
	it('matches the server: white is light, grey has no hue', () => {
		expect(oklab('ffffff')[0]).toBeCloseTo(1, 4)
		expect(Math.hypot(oklab('808080')[1], oklab('808080')[2])).toBeLessThan(0.001)
	})

	it('calls colours by their everyday names', () => {
		const names: Record<string, string> = {
			ff0000: 'red',
			ff8c1a: 'orange',
			ffe030: 'yellow',
			'4f8a35': 'green',
			'00b0b0': 'teal',
			'87ceeb': 'blue',
			'1d4fa0': 'blue',
			'7a3fc0': 'purple',
			ff9ec4: 'pink',
			'6b5038': 'brown',
			d8c8a8: 'beige',
			ffffff: 'white',
			'8a8a8a': 'grey',
			'050505': 'black',
		}
		for (const [hex, name] of Object.entries(names)) {
			expect(colourName(hex), hex).toBe(name)
		}
	})

	it('adds up names and finds alike colours', () => {
		expect(shareOf([[SEA, 400], ['87ceeb', 200], [LEAF, 400]], 'blue')).toBeCloseTo(0.6)
		expect(contains([[SEA, 400]], '3080c2')).toBe(true)
		expect(contains([[SEA, 20]], SEA)).toBe(false)
		expect(contains([], SEA)).toBe(false)
	})

	it('keeps real thread colours in a palette', () => {
		const threads = [...cloth([[1, [[SEA, 600], [SNOW, 400]]], [2, [['3182c3', 500], [MUD, 500]]]]).values()]
		const colours = palette(threads)
		expect(colours.map(([hex]) => hex)).toEqual([SNOW, SEA, MUD])
		expect(colours.reduce((sum, [, share]) => sum + share, 0)).toBe(1000)
		expect(palette([])).toEqual([])
	})
})

describe('tapestry calendar', () => {
	it('knows the days of a week, also at the end of the year', () => {
		expect(weekDays(cellOf(2024, 51)).map((day) => day.toISOString().slice(0, 10))).toEqual(['2024-12-23', '2024-12-31'])
		expect(weekDays(cellOf(2026, 0)).map((day) => day.toISOString().slice(0, 10))).toEqual(['2026-01-01', '2026-01-07'])
	})

	it('puts a winter into the year it began, and turns the seasons in the south', () => {
		expect(seasonOf(cellOf(2024, 50), false)).toEqual({ season: 0, year: 2024 })
		expect(seasonOf(cellOf(2025, 1), false)).toEqual({ season: 0, year: 2024 })
		expect(seasonOf(cellOf(2025, 1), true)).toEqual({ season: 2, year: 2024 })
		expect(seasonOf(cellOf(2025, 28), false)).toEqual({ season: 2, year: 2025 })
		expect(seasonOf(cellOf(2025, 28), true)).toEqual({ season: 0, year: 2025 })
	})

	it('walks with the arrow keys and stops at the edges', () => {
		expect(move(cellOf(2020, 51), 'ArrowRight', 2020, 2021)).toBe(cellOf(2021, 0))
		expect(move(cellOf(2020, 3), 'ArrowUp', 2020, 2021)).toBe(cellOf(2020, 0))
		expect(move(cellOf(2021, 51), 'ArrowRight', 2020, 2021)).toBe(cellOf(2021, 51))
		expect(move(1, 'Enter', 2020, 2021)).toBeNull()
	})
})

describe('what the tapestry says', () => {
	it('says nothing without enough weeks', () => {
		const nothing = { brightest: null, vivid: null, bluest: null, green: null }
		expect(findings(new Map(), false)).toMatchObject({ woven: 0, ...nothing })
		expect(findings(cloth([[1, [[SEA, 1000]]], [2, []]]), false)).toMatchObject({ woven: 1, ...nothing })
	})

	it('names the bluest summer only when summers can be compared', () => {
		const summer = (year: number, blue: number, weeks = 4): Array<[number, Colour[]]> => Array.from({ length: weeks }, (_, i) => [cellOf(year, 24 + i), [[SEA, blue + i], [MUD, 1000 - blue - i]]])
		const winter: Array<[number, Colour[]]> = [5, 6, 7, 8].map((i) => [cellOf(2021, i), [[SEA, 1000]]])
		expect(findings(cloth([...summer(2020, 300), ...winter]), false).bluest).toBeNull()
		const found = findings(cloth([...summer(2020, 300), ...summer(2021, 600), ...summer(2022, 900, 2), ...winter]), false).bluest!
		expect(found.year).toBe(2021)
		expect(found.share).toBeCloseTo(0.6015)
		expect(found.cells).toEqual([24, 25, 26, 27].map((i) => cellOf(2021, i)))
		expect(found.best).toBe(cellOf(2021, 27))
	})

	it('finds the brightest and the most colourful week, the later one on a tie', () => {
		const grey: Array<[number, Colour[]]> = Array.from({ length: 8 }, (_, i) => [i, [['606060', 1000]]])
		const found = findings(cloth([...grey, [20, [[SNOW, 1000]]], [21, [[SNOW, 1000]]], [22, [['d01818', 1000]]]]), false)
		expect([found.brightest, found.vivid]).toEqual([21, 22])
	})

	it('sees when the year turns green, in both halves of the world', () => {
		const year = (from: number, to: number): Array<[number, Colour[]]> => [2021, 2022].flatMap((y) => Array.from({ length: 52 }, (_, i): [number, Colour[]] => {
			const green = from < to ? i >= from && i <= to : i >= from || i <= to
			return [cellOf(y, i), green ? [[LEAF, 700], [MUD, 300]] : [[MUD, 1000]]]
		}))
		const north = findings(cloth(year(16, 40)), false).green!
		expect(north.column).toBe(16)
		expect(north.years).toBe(2)
		expect(north.cells).toHaveLength(10)
		expect(findings(cloth(year(42, 14)), true).green!.column).toBe(42)
		expect(findings(cloth(year(60, 61)), false).green).toBeNull()
		expect(findings(cloth(year(16, 40).filter(([cell]) => cell % 52 < 20)), false).green).toBeNull()
	})
})

describe('loom', () => {
	it('fits the width and finds the week under a point', () => {
		for (const width of [330, 1116]) {
			const g = loom(width, 12)
			expect(g.label + 52 * g.step).toBeCloseTo(width - 4)
			expect(hit(g, g.label + 1, g.top + 1, 2015)).toBe(cellOf(2015, 0))
			expect(hit(g, width - 5, g.top + 11.5 * g.rowHeight, 2015)).toBe(cellOf(2026, 51))
			expect(hit(g, 3, g.top + 1, 2015)).toBeNull()
			expect(hit(g, g.label + 1, g.top + 12 * g.rowHeight + 1, 2015)).toBeNull()
		}
		expect(loom(1116, 127).rowHeight).toBe(20)
		expect(loom(1116, 1).rowHeight).toBe(112)
	})

	it('gives every colour its share of the passes, light above dark', () => {
		const colours: Colour[] = [[MUD, 500], [SNOW, 300], [SEA, 200]]
		const used = new Map<string, number>()
		for (let end = 0; end < 50; end++) {
			for (let pick = 0; pick < 20; pick++) {
				const hex = strand(colours, 20, pick, end)
				used.set(hex, (used.get(hex) ?? 0) + 1)
			}
			expect(strand(colours, 20, 0, end)).toBe(SNOW)
			expect(strand(colours, 20, 19, end)).toBe(MUD)
		}
		expect(used.get(MUD)! / 1000).toBeCloseTo(0.5, 1)
		expect(used.get(SEA)! / 1000).toBeCloseTo(0.2, 1)
	})

	it('runs the shuttle there and back', () => {
		expect(shuttle(0, 2)).toEqual({ row: 0, from: 0, to: 0, head: 0 })
		expect(shuttle(0.25, 2)).toEqual({ row: 0, from: 0, to: 0.5, head: 0.5 })
		expect(shuttle(0.75, 2)).toEqual({ row: 1, from: 0.5, to: 1, head: 0.5 })
		expect(shuttle(1, 2)).toEqual({ row: 1, from: 0, to: 1, head: 0 })
	})

	it('writes the print size into a PNG', () => {
		const png = withResolution(new Uint8Array(60).fill(9), 72)
		expect(png.length).toBe(81)
		// the well known pHYs chunk of 72 dpi
		expect([...png.subarray(33, 54)]).toEqual([0, 0, 0, 9, 112, 72, 89, 115, 0, 0, 11, 19, 0, 0, 11, 19, 1, 0, 154, 156, 24])
		expect(png[54]).toBe(9)
	})
})
