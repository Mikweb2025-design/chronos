/*!
 * SPDX-FileCopyrightText: 2027 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Pure helpers of the "Tapestry": what the colours of the weeks say. A cell is
 * year * 52 + column, as in "Life in weeks" without a birthday. Every answer
 * names the cells it comes from, so the page can show them.
 */

export const COLUMNS = 52

/** 'rrggbb' and its share of the week in per mille, largest first */
export type Colour = [string, number]

export interface TapestryProgress {
	/** photos that are read for the whole cloth */
	total: number
	pending: number
	/** photos without a preview, or that cannot be opened */
	skipped: number
}

export interface TapestryBatch extends TapestryProgress {
	weeks: Array<[number, number, Colour[]]>
}

export interface TapestryState extends TapestryBatch {
	today: string
	todayCell: number
	firstYear: number
	lastYear: number
	/** most located photos are south of the equator */
	south: boolean
	photos: number
	outside: number
}

export interface TapestryDetail {
	cell: number
	from: string
	to: string
	count: number
	photos: Array<{ fileId: number, colours: Colour[] }>
}

export interface Thread {
	count: number
	colours: Colour[]
}

export type Threads = Map<number, Thread>

export const NAMES = ['red', 'orange', 'yellow', 'green', 'teal', 'blue', 'purple', 'pink', 'brown', 'beige', 'white', 'grey', 'black'] as const
export type ColourName = typeof NAMES[number]

/** 0 winter, 1 spring, 2 summer, 3 autumn */
export type Season = 0 | 1 | 2 | 3

type Lab = [number, number, number]

const labs = new Map<string, Lab>()

/**
 * OKLab of 'rrggbb': distances in it match what the eye sees.
 *
 * @param hex
 */
export function oklab(hex: string): Lab {
	const known = labs.get(hex)
	if (known) {
		return known
	}
	const [r, g, b] = [0, 2, 4].map((i) => {
		const v = parseInt(hex.slice(i, i + 2), 16) / 255
		return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4
	}) as Lab
	const l = Math.cbrt(0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b)
	const m = Math.cbrt(0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b)
	const s = Math.cbrt(0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b)
	const lab: Lab = [
		0.2104542553 * l + 0.7936177850 * m - 0.0040720468 * s,
		1.9779984951 * l - 2.4285922050 * m + 0.4505937099 * s,
		0.0259040371 * l + 0.7827717662 * m - 0.8086757660 * s,
	]
	labs.set(hex, lab)
	return lab
}

/**
 * @param one
 * @param two
 */
export function distance(one: string, two: string): number {
	const a = oklab(one)
	const b = oklab(two)
	return Math.hypot(a[0] - b[0], a[1] - b[1], a[2] - b[2])
}

const chroma = (hex: string): number => Math.hypot(oklab(hex)[1], oklab(hex)[2])

/**
 * The everyday name of a colour.
 *
 * @param hex
 */
export function colourName(hex: string): ColourName {
	const [l, a, b] = oklab(hex)
	const c = Math.hypot(a, b)
	const hue = (Math.atan2(b, a) * 180 / Math.PI + 360) % 360
	if (l < 0.2 || (c < 0.03 && l < 0.3)) {
		return 'black'
	}
	if (c < 0.03) {
		return l > 0.88 ? 'white' : 'grey'
	}
	if (hue >= 25 && hue < 110) {
		if (c < 0.075 && l >= 0.6) {
			return 'beige'
		}
		if (c < 0.14 && l < 0.6) {
			return 'brown'
		}
	}
	if (hue < 12 || hue >= 340) {
		return l > 0.6 ? 'pink' : 'red'
	}
	const edges: Array<[number, ColourName]> = [[42, 'red'], [78, 'orange'], [110, 'yellow'], [166, 'green'], [213, 'teal'], [286, 'blue'], [340, 'purple']]
	return edges.find(([to]) => hue < to)![1]
}

/**
 * How much of a thread carries a colour name, 0..1.
 *
 * @param colours
 * @param name
 */
export function shareOf(colours: Colour[], name: ColourName): number {
	return colours.reduce((sum, [hex, share]) => sum + (colourName(hex) === name ? share : 0), 0) / 1000
}

/**
 * Does a thread visibly contain this colour?
 *
 * @param colours
 * @param hex
 */
export function contains(colours: Colour[], hex: string): boolean {
	return colours.some(([own, share]) => share >= 50 && distance(own, hex) < 0.085)
}

const utc = (year: number, column: number, day: number): Date => new Date(Date.UTC(year, 0, 1 + column * 7 + day, 12))

/**
 * First and last day of a week; the last one of a year takes the days left over.
 *
 * @param cell
 */
export function weekDays(cell: number): [Date, Date] {
	const year = Math.floor(cell / COLUMNS)
	const column = cell % COLUMNS
	return [utc(year, column, 0), column === COLUMNS - 1 ? new Date(Date.UTC(year, 11, 31, 12)) : utc(year, column, 6)]
}

/**
 * The season a week belongs to, by its middle day. The year is the one the
 * season began in.
 *
 * @param cell
 * @param south
 */
export function seasonOf(cell: number, south: boolean): { season: Season, year: number } {
	const year = Math.floor(cell / COLUMNS)
	const month = utc(year, cell % COLUMNS, 3).getUTCMonth()
	const quarter = Math.floor(((month + 1) % 12) / 3)
	return { season: ((quarter + (south ? 2 : 0)) % 4) as Season, year: month < 2 ? year - 1 : year }
}

/**
 * The colours a set of threads is remembered by. Each one is a real thread
 * colour, standing for all that look alike; the shares add up to 1000.
 *
 * @param threads
 * @param limit
 */
export function palette(threads: Thread[], limit = 6): Colour[] {
	const all = threads.flatMap((thread) => thread.colours).sort((a, b) => b[1] - a[1] || (a[0] < b[0] ? -1 : 1))
	const groups: Array<{ hex: string, weight: number }> = []
	for (const [hex, share] of all) {
		const home = groups.find((group) => distance(group.hex, hex) < 0.07)
		if (home) {
			home.weight += share
		} else {
			groups.push({ hex, weight: share })
		}
	}
	groups.sort((a, b) => b.weight * (1 + 6 * chroma(b.hex)) - a.weight * (1 + 6 * chroma(a.hex)))
	const chosen: Array<{ hex: string, weight: number }> = []
	for (const group of groups) {
		if (chosen.length < limit && chosen.every((other) => distance(other.hex, group.hex) >= 0.11)) {
			chosen.push(group)
		}
	}
	const total = chosen.reduce((sum, group) => sum + group.weight, 0)
	return chosen.sort((a, b) => oklab(b.hex)[0] - oklab(a.hex)[0])
		.map(({ hex, weight }) => [hex, Math.round(weight / total * 1000)])
}

export interface Findings {
	/** weeks that have their colours */
	woven: number
	brightest: number | null
	vivid: number | null
	/** share 0..1 of blue; year is the one the summer began in */
	bluest: { year: number, share: number, cells: number[], best: number } | null
	/** the week of the year in which green takes over, and the threads behind it */
	green: { column: number, cells: number[], best: number, years: number } | null
	/** winter, spring, summer, autumn */
	seasons: Array<{ season: Season, weeks: number, colours: Colour[] }>
}

/** Fewer weeks than this say nothing about a life. */
const ENOUGH_WEEKS = 8
/** Weeks a summer needs to be compared. */
const SUMMER_WEEKS = 3

/**
 * The winner; the later week on a tie.
 *
 * @param cells
 * @param value
 */
function top(cells: number[], value: (cell: number) => number): number {
	return cells.reduce((best, cell) => {
		const difference = value(cell) - value(best)
		return difference > 0 || (difference === 0 && cell > best) ? cell : best
	})
}

/**
 * What the cloth says. Parts the photos cannot carry yet are null.
 *
 * @param threads
 * @param south
 */
export function findings(threads: Threads, south: boolean): Findings {
	const cells = [...threads.keys()].filter((cell) => threads.get(cell)!.colours.length > 0).sort((a, b) => a - b)
	const colours = (cell: number) => threads.get(cell)!.colours
	const mean = (cell: number, of: (hex: string) => number) => colours(cell).reduce((sum, [hex, share]) => sum + of(hex) * share, 0) / 1000
	const seasons = ([0, 1, 2, 3] as Season[]).map((season) => {
		const own = cells.filter((cell) => seasonOf(cell, south).season === season)
		return { season, weeks: own.length, colours: palette(own.map((cell) => threads.get(cell)!)) }
	})
	if (cells.length < ENOUGH_WEEKS) {
		return { woven: cells.length, brightest: null, vivid: null, bluest: null, green: null, seasons }
	}
	return {
		woven: cells.length,
		brightest: top(cells, (cell) => mean(cell, (hex) => oklab(hex)[0])),
		vivid: top(cells, (cell) => mean(cell, chroma)),
		bluest: bluest(cells, (cell) => shareOf(colours(cell), 'blue'), south),
		green: greening(cells, (cell) => shareOf(colours(cell), 'green'), south),
		seasons,
	}
}

/**
 * The summer with the most blue, when there are at least two to compare.
 *
 * @param cells
 * @param blue
 * @param south
 */
function bluest(cells: number[], blue: (cell: number) => number, south: boolean): Findings['bluest'] {
	const summers = new Map<number, number[]>()
	for (const cell of cells) {
		const { season, year } = seasonOf(cell, south)
		if (season === 2) {
			summers.set(year, [...(summers.get(year) ?? []), cell])
		}
	}
	const compared = [...summers].filter(([, own]) => own.length >= SUMMER_WEEKS)
		.map(([year, own]) => ({ year, cells: own, share: own.reduce((sum, cell) => sum + blue(cell), 0) / own.length, best: top(own, blue) }))
	if (compared.length < 2) {
		return null
	}
	const winner = compared.reduce((best, summer) => summer.share >= best.share ? summer : best)
	return winner.share >= 0.03 ? winner : null
}

/**
 * When the year turns green: all years laid over each other, the first week
 * in which green is halfway from its low to its high. Needs photos around most
 * of the year and a real difference between the two.
 *
 * @param cells
 * @param green
 * @param south
 */
function greening(cells: number[], green: (cell: number) => number, south: boolean): Findings['green'] {
	const columns = Array.from({ length: COLUMNS }, () => [] as number[])
	for (const cell of cells) {
		columns[cell % COLUMNS]!.push(green(cell))
	}
	if (columns.filter((values) => values.length > 0).length < 30) {
		return null
	}
	// five weeks at a time, so one picnic is not a spring
	const start = south ? 26 : 0
	const smooth = columns.map((_, i) => {
		const near = [-2, -1, 0, 1, 2].flatMap((by) => columns[(start + i + by + COLUMNS) % COLUMNS]!)
		return near.length >= 2 ? near.reduce((a, b) => a + b, 0) / near.length : null
	})
	const known = (from: number, to: number) => smooth.map((value, i) => ({ value, i })).slice(from, to)
		.filter((entry): entry is { value: number, i: number } => entry.value !== null)
	const high = known(8, 40).reduce((best, entry) => entry.value > best.value ? entry : best, { value: -1, i: -1 })
	const low = known(0, Math.max(0, high.i)).reduce((best, entry) => entry.value <= best.value ? entry : best, { value: 2, i: -1 })
	if (high.i < 0 || low.i < 0 || high.value - low.value < 0.06) {
		return null
	}
	const half = low.value + (high.value - low.value) / 2
	const turn = known(low.i, high.i + 1).find((entry) => entry.value >= half)!
	const column = (start + turn.i) % COLUMNS
	const near = cells.filter((cell) => {
		const by = Math.abs(cell % COLUMNS - column)
		return Math.min(by, COLUMNS - by) <= 2
	})
	return { column, cells: near, best: top(near, green), years: new Set(cells.map((cell) => Math.floor(cell / COLUMNS))).size }
}

/**
 * One step with the arrow keys: left and right by week, up and down by year.
 *
 * @param cell
 * @param key
 * @param firstYear
 * @param lastYear
 */
export function move(cell: number, key: string, firstYear: number, lastYear: number): number | null {
	const by: Record<string, number> = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -COLUMNS, ArrowDown: COLUMNS }
	if (by[key] === undefined) {
		return null
	}
	return Math.min((lastYear + 1) * COLUMNS - 1, Math.max(firstYear * COLUMNS, cell + by[key]))
}
