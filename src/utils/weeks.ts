/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Pure helpers of "Life in weeks". A cell is row * 52 + column; a row is a
 * year of life, or a calendar year without a birthday.
 */

export const COLUMNS = 52

export interface WeekCapsule {
	cell: number
	id: number
	title: string
	date: string
	role: string
	open: boolean
}

export interface WeeksState {
	birthday: string
	today: string
	todayCell: number
	firstRow: number
	lastRow: number
	/** cell, photos, 'rrggbb' of the best photo ('' when unknown) */
	weeks: Array<[number, number, string]>
	capsules: WeekCapsule[]
	photos: number
	outside: number
	weeksSoFar: number
	silence: { cell: number, weeks: number, from: string, to: string } | null
	fullest: { cell: number, count: number } | null
	pending: number
}

export interface WeekDetail {
	cell: number
	from: string
	to: string
	count: number
	photos: Array<{ fileId: number, date: string }>
}

export interface Geometry {
	width: number
	height: number
	label: number
	top: number
	step: number
	size: number
}

/**
 * Where the grid sits inside a canvas of a given width.
 *
 * @param width
 * @param rows
 */
export function geometry(width: number, rows: number): Geometry {
	const label = width < 520 ? 30 : 46
	const top = 16
	const step = (width - label) / COLUMNS
	return { width, height: Math.ceil(top + rows * step + 2), label, top, step, size: Math.max(2, step - Math.max(1, step * 0.2)) }
}

/**
 * The cell under a point, or null outside the grid.
 *
 * @param g
 * @param x
 * @param y
 * @param firstRow
 * @param lastRow
 */
export function hit(g: Geometry, x: number, y: number, firstRow: number, lastRow: number): number | null {
	const column = Math.floor((x - g.label) / g.step)
	const row = Math.floor((y - g.top) / g.step) + firstRow
	return column >= 0 && column < COLUMNS && row >= firstRow && row <= lastRow ? row * COLUMNS + column : null
}

/**
 * One step with the arrow keys: left and right by week, up and down by year.
 *
 * @param cell
 * @param key
 * @param firstRow
 * @param lastRow
 */
export function move(cell: number, key: string, firstRow: number, lastRow: number): number | null {
	const by: Record<string, number> = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -COLUMNS, ArrowDown: COLUMNS }
	if (by[key] === undefined) {
		return null
	}
	return Math.min((lastRow + 1) * COLUMNS - 1, Math.max(firstRow * COLUMNS, cell + by[key]))
}

/**
 * A tile colour that reads on the dark stage: the hue of the photo, with the
 * brightness kept in a visible band. A grey photo stays grey.
 *
 * @param hex
 */
export function tile(hex: string): string {
	if (!/^[0-9a-f]{6}$/i.test(hex)) {
		return '#8d8776'
	}
	const [r, g, b] = [0, 2, 4].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255) as [number, number, number]
	const max = Math.max(r, g, b)
	const min = Math.min(r, g, b)
	const delta = max - min
	const light = (max + min) / 2
	let hue = 0
	if (delta > 0) {
		if (max === r) {
			hue = ((g - b) / delta + 6) % 6
		} else if (max === g) {
			hue = (b - r) / delta + 2
		} else {
			hue = (r - g) / delta + 4
		}
		hue *= 60
	}
	const saturation = delta === 0 ? 0 : delta / (1 - Math.abs(2 * light - 1))
	const s = saturation < 0.08 ? saturation : Math.min(0.9, saturation * 1.25 + 0.08)
	const l = 0.4 + light * 0.38
	return `hsl(${Math.round(hue)} ${Math.round(s * 100)}% ${Math.round(l * 100)}%)`
}

/**
 * Whole weeks between two cells of the same grid.
 *
 * @param from
 * @param to
 */
export function weeksAway(from: number, to: number): number {
	return to - from
}

export interface Scene {
	firstRow: number
	lastRow: number
	todayCell: number
	weeks: Map<number, { count: number, colour: string }>
	capsules: Set<number>
	selected: number | null
	/** 0..1: how far the opening sweep has come */
	reveal: number
}

/**
 * Draws the grid; the same picture on screen and in the poster.
 *
 * @param ctx
 * @param g
 * @param scene
 */
export function draw(ctx: CanvasRenderingContext2D, g: Geometry, scene: Scene): void {
	const rows = scene.lastRow - scene.firstRow + 1
	const radius = Math.max(1, g.size * 0.26)
	ctx.textBaseline = 'middle'
	ctx.textAlign = 'right'
	const every = g.step < 11 ? 5 : 1
	const font = Math.max(9, Math.min(12, g.step * 0.62))
	ctx.font = `${font}px system-ui, sans-serif`
	const box = (x: number, y: number, size: number) => {
		ctx.beginPath()
		ctx.roundRect(x, y, size, size, radius)
	}
	for (let i = 0; i < rows; i++) {
		const row = scene.firstRow + i
		const y = g.top + i * g.step
		if (row % every === 0 || i === 0) {
			// the first label gives way to a regular one right below it
			if (every === 1 || i > 0 || every - (row % every) > 1 || row % every === 0) {
				ctx.fillStyle = 'rgba(247, 243, 236, 0.62)'
				ctx.fillText(String(row), g.label - 7, y + g.size / 2)
			}
		}
		const shown = Math.min(1, Math.max(0, scene.reveal * 1.6 - (i / rows) * 0.6))
		for (let column = 0; column < COLUMNS; column++) {
			const cell = row * COLUMNS + column
			const x = g.label + column * g.step
			const week = scene.weeks.get(cell)
			const future = cell > scene.todayCell
			if (week) {
				ctx.globalAlpha = shown
				ctx.fillStyle = tile(week.colour)
				box(x, y, g.size)
				ctx.fill()
				ctx.globalAlpha = 1
			} else if (future) {
				ctx.strokeStyle = 'rgba(247, 243, 236, 0.16)'
				ctx.lineWidth = 1
				box(x + 0.5, y + 0.5, g.size - 1)
				ctx.stroke()
			} else {
				ctx.fillStyle = 'rgba(247, 243, 236, 0.11)'
				box(x, y, g.size)
				ctx.fill()
			}
			if (scene.capsules.has(cell)) {
				ctx.fillStyle = '#f2a541'
				ctx.shadowColor = '#ffd08a'
				ctx.shadowBlur = g.size
				ctx.beginPath()
				ctx.arc(x + g.size / 2, y + g.size / 2, g.size * 0.34, 0, Math.PI * 2)
				ctx.fill()
				ctx.shadowBlur = 0
				ctx.strokeStyle = '#ffd08a'
				ctx.lineWidth = Math.max(1, g.size * 0.1)
				box(x, y, g.size)
				ctx.stroke()
			}
		}
	}
	const ring = (cell: number, colour: string, grow: number) => {
		const i = Math.floor(cell / COLUMNS) - scene.firstRow
		if (i < 0 || i >= rows) {
			return
		}
		ctx.strokeStyle = colour
		ctx.lineWidth = Math.max(1.5, g.size * 0.13)
		box(g.label + (cell % COLUMNS) * g.step - grow, g.top + i * g.step - grow, g.size + grow * 2)
		ctx.stroke()
	}
	ring(scene.todayCell, '#ffd08a', Math.max(1.5, g.size * 0.14))
	if (scene.selected !== null) {
		ring(scene.selected, '#ffffff', Math.max(2, g.size * 0.2))
	}
}
