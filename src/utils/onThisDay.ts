/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export interface OtdItem {
	fileId: number
	kind: 'image' | 'video'
	takenAt: number
}

export interface OtdYear {
	year: number
	yearsAgo: number
	count: number
	items: OtdItem[]
}

export interface OtdSettings {
	card: boolean
	notify: boolean
	hour: number
	excluded: string[]
}

export interface OtdState {
	date: { month: number, day: number, key: string }
	isToday: boolean
	excluded: boolean
	settings: OtdSettings
	years: OtdYear[]
	total: number
	minPerYear: number
	rendererAvailable: boolean
	filmWaitSeconds: number
	busy: boolean
	timeZone: string
}

export interface MosaicTile extends OtdItem {
	year: number
	yearsAgo: number
}

/**
 * The tiles of the Home mosaic: the best photo of the newest year first (it
 * is the big one), then one photo per year in turn, so the mosaic shows as
 * many different years as it can instead of five photos of one.
 *
 * @param years years with their best photos first, newest year first
 * @param max number of tiles
 */
export function mosaicTiles(years: OtdYear[], max = 5): MosaicTile[] {
	const tiles: MosaicTile[] = []
	for (let round = 0; tiles.length < max; round++) {
		let added = false
		for (const year of years) {
			const item = year.items[round]
			if (item) {
				tiles.push({ ...item, year: year.year, yearsAgo: year.yearsAgo })
				added = true
				if (tiles.length >= max) {
					break
				}
			}
		}
		if (!added) {
			break
		}
	}
	return tiles
}

/**
 * The calendar day next to 'MM-DD', wrapping over month and year ends.
 * 29 February is a normal day here (a leap year is used for the arithmetic).
 *
 * @param key 'MM-DD'
 * @param delta days to move, positive or negative
 */
export function adjacentDay(key: string, delta: number): string {
	const [month, day] = key.split('-').map(Number)
	const date = new Date(Date.UTC(2024, month - 1, day + delta))
	return String(date.getUTCMonth() + 1).padStart(2, '0') + '-' + String(date.getUTCDate()).padStart(2, '0')
}

/**
 * "16 December", in the language of the page.
 *
 * @param key 'MM-DD'
 * @param locale BCP 47 tag
 */
export function dayLabel(key: string, locale: string): string {
	const [month, day] = key.split('-').map(Number)
	try {
		return new Intl.DateTimeFormat(locale || undefined, { day: 'numeric', month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2024, month - 1, day)))
	} catch {
		return key
	}
}

/**
 * Valid 'MM-DD' only: anything else from the address bar falls back to today.
 *
 * @param value query value
 */
export function validDayKey(value: unknown): string | null {
	if (typeof value !== 'string' || !/^\d{2}-\d{2}$/.test(value)) {
		return null
	}
	const [month, day] = value.split('-').map(Number)
	if (month < 1 || month > 12 || day < 1) {
		return null
	}
	return day <= new Date(Date.UTC(2024, month, 0)).getUTCDate() ? value : null
}

/**
 * Minutes to wait, rounded up, for the "available again in" line.
 *
 * @param seconds seconds left
 */
export function waitMinutes(seconds: number): number {
	return Math.max(1, Math.ceil(seconds / 60))
}

/**
 * "08:00"
 *
 * @param hour 0 to 23
 */
export function hourLabel(hour: number): string {
	return String(hour).padStart(2, '0') + ':00'
}

/**
 * Whether the film button is usable and, if not, why.
 *
 * @param state server state
 */
export function filmBlock(state: OtdState): 'wait' | 'busy' | 'few' | null {
	if (state.filmWaitSeconds > 0) {
		return 'wait'
	}
	if (state.busy) {
		return 'busy'
	}
	if (state.total < 3) {
		return 'few'
	}
	return null
}
