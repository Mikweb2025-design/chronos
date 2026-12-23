/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The geometry of the year wheel and the wording helpers of "Traditions".
 * Pure: tested in traditions.test.ts.
 */

export interface TraditionYear {
	year: number
	from: string
	to: string
	count: number
	photos: number[]
}

export interface Tradition {
	id: number
	name: string
	folder: string
	home: boolean
	/** day of a 365 day year, 0 = 1 January */
	day: number
	window: number
	count: number
	years: TraditionYear[]
	next: string
	daysLeft: number
	status: 'soon' | 'later' | 'kept' | 'paused'
	streak: number
	missed: number[]
}

export interface TraditionState {
	traditions: Tradition[]
	/** year => [day of year, photos] */
	wheel: Record<string, Array<[number, number]>>
	photos: number
	libraryYears: number
	located: number
	today: string
	hidden: number
}

export const WHEEL_CENTRE = 300
export const WHEEL_INNER = 92
export const WHEEL_OUTER = 250

/**
 * Point of the wheel; 1 January is at the top, the year runs clockwise.
 *
 * @param day day of the year, 0..364 (fractions allowed)
 * @param radius distance from the middle
 */
export function polar(day: number, radius: number): { x: number, y: number } {
	const angle = (day / 365) * 2 * Math.PI - Math.PI / 2
	return {
		x: round(WHEEL_CENTRE + radius * Math.cos(angle)),
		y: round(WHEEL_CENTRE + radius * Math.sin(angle)),
	}
}

function round(value: number): number {
	return Math.round(value * 100) / 100
}

/**
 * Radius of one year's ring: the oldest inside, the newest outside.
 *
 * @param index position of the year, 0 = oldest
 * @param years number of rings
 */
export function ringRadius(index: number, years: number): number {
	if (years <= 1) {
		return (WHEEL_INNER + WHEEL_OUTER) / 2
	}
	return round(WHEEL_INNER + (index * (WHEEL_OUTER - WHEEL_INNER)) / (years - 1))
}

/**
 * The years drawn as rings: every year from the first to the last with photos,
 * so a year without photos stays visible as an empty ring.
 *
 * @param wheel payload of the server
 * @param max rings that fit
 */
export function wheelYears(wheel: TraditionState['wheel'], max = 12): number[] {
	const known = Object.keys(wheel).map(Number).sort((a, b) => a - b)
	if (known.length === 0) {
		return []
	}
	const first = known[0] as number
	const last = known[known.length - 1] as number
	const all = Array.from({ length: last - first + 1 }, (_, i) => first + i)
	return all.slice(-max)
}

/**
 * A filled ring sector from one day to another (may cross New Year).
 *
 * @param from first day
 * @param to last day
 * @param inner inner radius
 * @param outer outer radius
 */
export function sector(from: number, to: number, inner: number, outer: number): string {
	const span = ((to - from) % 365 + 365) % 365
	const large = span > 182.5 ? 1 : 0
	const a = polar(from, outer)
	const b = polar(from + span, outer)
	const c = polar(from + span, inner)
	const d = polar(from, inner)
	return `M${a.x} ${a.y}A${outer} ${outer} 0 ${large} 1 ${b.x} ${b.y}L${c.x} ${c.y}A${inner} ${inner} 0 ${large} 0 ${d.x} ${d.y}Z`
}

/**
 * Dot radius of a day: grows with the number of photos, gently.
 *
 * @param count photos of the day
 */
export function dotRadius(count: number): number {
	return round(Math.min(5, 1.6 + Math.sqrt(count) * 0.5))
}

/**
 * All dots of one ring as one path (thousands of circles would be slow).
 *
 * @param days [day, photos]
 * @param radius ring radius
 */
export function dotsPath(days: Array<[number, number]>, radius: number): string {
	return days.map(([day, count]) => {
		const { x, y } = polar(day, radius)
		const r = dotRadius(count)
		return `M${round(x - r)} ${y}a${r} ${r} 0 1 0 ${round(2 * r)} 0a${r} ${r} 0 1 0 ${round(-2 * r)} 0`
	}).join('')
}

/**
 * Day of the 365 day year of an ISO date; 29 February counts as 1 March.
 *
 * @param iso 'YYYY-MM-DD'
 */
export function dayOfYear(iso: string): number {
	const [, month, day] = iso.split('-').map(Number) as [number, number, number]
	return Math.round((Date.UTC(2001, month - 1, day) - Date.UTC(2001, 0, 1)) / 86400000)
}

/**
 * Month and day of a day of the year, as a date in 2001 (UTC).
 *
 * @param day day of the year
 */
export function dateOfDay(day: number): Date {
	return new Date(Date.UTC(2001, 0, 1 + day, 12))
}

/**
 * Value for a datetime-local input: nine in the morning of a day.
 *
 * @param iso 'YYYY-MM-DD'
 */
export function unlockAt(iso: string): string {
	return `${iso}T09:00`
}
