/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** Geometry and colours of the 24 hour dial: noon is up, midnight down, the day runs clockwise. */

export const SLOTS = 96
export const SLOT_MINUTES = 15
export const DAY_STARTS = 4 * 60

export interface DayPhoto { fileId: number, date: string, minute: number }
export interface DaySlot { slot: number, count: number, years: number, photos: DayPhoto[] }
export interface DayState {
	slots: DaySlot[]
	photos: number
	untimed: number
	years: number
	first: number
	last: number
	busiest: { hour: number, count: number } | null
	earliest: DayPhoto | null
	latest: DayPhoto | null
	quiet: { from: number, hours: number } | null
}

/**
 * @param minute of the day
 * @param radius distance from the centre
 * @param centre middle of the square dial
 */
export function point(minute: number, radius: number, centre = 300): { x: number, y: number } {
	const angle = (minute / 1440 + 0.5) * 2 * Math.PI
	return {
		x: Math.round((centre + radius * Math.sin(angle)) * 100) / 100,
		y: Math.round((centre - radius * Math.cos(angle)) * 100) / 100,
	}
}

/**
 * The quarter hour under a pointer.
 *
 * @param dx to the right of the centre
 * @param dy below the centre
 */
export function slotAt(dx: number, dy: number): number {
	const turn = Math.atan2(dx, -dy) / (2 * Math.PI)
	const share = ((turn - 0.5) % 1 + 1) % 1
	return Math.floor(share * SLOTS) % SLOTS
}

/**
 * @param slot quarter hour
 * @param by steps, may be negative
 */
export function turnBy(slot: number, by: number): number {
	return ((slot + by) % SLOTS + SLOTS) % SLOTS
}

/**
 * The next quarter hour with a photo, going through the day from 04:00 to
 * 03:59; null when the day is over.
 *
 * @param filled quarter hours with photos
 * @param from where the hand stands; null for the first of the day
 */
export function nextInDay(filled: number[], from: number | null): number | null {
	const start = DAY_STARTS / SLOT_MINUTES
	const since = (slot: number) => turnBy(slot, -start)
	const after = from === null ? -1 : since(from)
	const later = filled.filter((slot) => since(slot) > after).sort((a, b) => since(a) - since(b))
	return later[0] ?? null
}

/**
 * Length of a bar: the square root keeps a single photo visible next to a party.
 *
 * @param count photos of the quarter hour
 * @param max photos of the fullest one
 */
export function share(count: number, max: number): number {
	return count > 0 && max > 0 ? 0.18 + 0.82 * Math.sqrt(count / max) : 0
}

/**
 * Average colour of some pixels, pushed a little so that it shows on a dark sky.
 *
 * @param pixels RGBA bytes
 */
export function glow(pixels: ArrayLike<number>): string {
	const sum = [0, 0, 0]
	const count = Math.floor(pixels.length / 4)
	for (let i = 0; i < count; i++) {
		for (let c = 0; c < 3; c++) {
			sum[c]! += pixels[i * 4 + c]!
		}
	}
	const mean = sum.map((v) => v / Math.max(1, count))
	const grey = (mean[0]! + mean[1]! + mean[2]!) / 3
	const rich = mean.map((v) => grey + (v - grey) * 1.5)
	const lift = Math.max(0, 130 - grey)
	const [r, g, b] = rich.map((v) => Math.round(Math.min(255, Math.max(0, v + lift))))
	return `rgb(${r}, ${g}, ${b})`
}

/** minute, colour above the horizon */
const SKY: Array<[number, [number, number, number]]> = [
	[0, [14, 16, 34]],
	[300, [38, 32, 70]],
	[420, [126, 66, 84]],
	[600, [46, 82, 124]],
	[780, [40, 96, 140]],
	[1020, [58, 78, 122]],
	[1170, [138, 74, 62]],
	[1290, [48, 36, 76]],
	[1440, [14, 16, 34]],
]

/**
 * @param minute of the day
 */
export function sky(minute: number): string {
	const i = SKY.findIndex(([at]) => at > minute)
	const [a, from] = SKY[i - 1] ?? SKY[0]!
	const [b, to] = SKY[i] ?? SKY[SKY.length - 1]!
	const part = b === a ? 0 : (minute - a) / (b - a)
	return `rgb(${from.map((v, c) => Math.round(v + (to[c]! - v) * part)).join(', ')})`
}
