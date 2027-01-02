/*!
 * SPDX-FileCopyrightText: 2027 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Colour, Threads } from '@/utils/tapestry'

import { COLUMNS, oklab } from '@/utils/tapestry'

/**
 * Draws the "Tapestry": vertical warp ends, and over them the weft of every
 * week in its own colours. As on a real tapestry loom the weft of a week turns
 * back at its edge and interlocks with its neighbour. The same code draws the
 * page and the printed poster.
 */

export interface Loom {
	width: number
	height: number
	/** width kept for the year labels */
	label: number
	/** where the first year begins */
	top: number
	/** width of a week */
	step: number
	rows: number
	rowHeight: number
	/** height of one pass of the weft; the last one of a year stays open */
	pick: number
	picks: number
	/** warp ends in one week, and the distance between them */
	ends: number
	pitch: number
	fringe: number
}

export interface Yarn {
	front: string
	back: string
	/** weft of a week whose photos were not read yet */
	undyed: string
	beam: [string, string]
	text: string
	font: string
}

export const DARK: Yarn = {
	front: 'rgba(238, 224, 196, 0.40)',
	back: 'rgba(238, 224, 196, 0.19)',
	undyed: 'rgba(238, 224, 196, 0.26)',
	beam: ['#c98a3c', '#6d4519'],
	text: 'rgba(247, 243, 236, 0.72)',
	font: 'system-ui, sans-serif',
}

export const PAPER: Yarn = {
	front: 'rgba(126, 104, 70, 0.42)',
	back: 'rgba(126, 104, 70, 0.20)',
	undyed: 'rgba(126, 104, 70, 0.20)',
	beam: ['#b97b33', '#6d4519'],
	text: '#5b5145',
	font: 'system-ui, sans-serif',
}

/**
 * The loom for a given width. Few years give tall rows, many years flat ones.
 *
 * @param width
 * @param rows
 * @param options
 * @param options.label
 * @param options.top
 * @param options.fringe
 * @param options.pick
 * @param options.height
 * @param options.tallest
 */
export function loom(width: number, rows: number, options: { label?: number, top?: number, fringe?: number, pick?: number, height?: number, tallest?: number } = {}): Loom {
	const small = width < 520
	const label = options.label ?? (small ? 34 : 48)
	const top = options.top ?? 34
	const fringe = options.fringe ?? (small ? 16 : 24)
	const wanted = options.pick ?? (small ? 3 : 4)
	const room = options.height ?? (small ? 380 : 600)
	const rowHeight = Math.max(wanted * 5, Math.min(options.tallest ?? (small ? 84 : 112), room / rows))
	const picks = Math.max(5, Math.round(rowHeight / wanted))
	// a little air on the right, for the outline of the last week
	const step = (width - label - 4) / COLUMNS
	const ends = step < 9 ? 2 : 4
	return {
		width,
		height: Math.ceil(top + picks * wanted * rows + fringe),
		label,
		top,
		step,
		rows,
		rowHeight: picks * wanted,
		pick: wanted,
		picks,
		ends,
		pitch: step / ends,
		fringe,
	}
}

/**
 * The week under a point, or null outside the cloth.
 *
 * @param g
 * @param x
 * @param y
 * @param firstYear
 */
export function hit(g: Loom, x: number, y: number, firstYear: number): number | null {
	const column = Math.floor((x - g.label) / g.step)
	const row = Math.floor((y - g.top) / g.rowHeight)
	return column >= 0 && column < COLUMNS && row >= 0 && row < g.rows ? (firstYear + row) * COLUMNS + column : null
}

/**
 * A number in 0..1 that is always the same for the same place.
 *
 * @param a
 * @param b
 */
function grain(a: number, b: number): number {
	let h = Math.imul(a + 1, 374761393) ^ Math.imul(b + 1, 668265263)
	h = Math.imul(h ^ (h >>> 13), 1274126177)
	return ((h ^ (h >>> 16)) >>> 0) / 4294967296
}

/**
 * Which colour each pass of the weft takes: light at the top, dark at the
 * bottom, each as often as its share, with the passes interlocking where two
 * colours meet.
 *
 * @param colours
 * @param picks
 * @param pick
 * @param end
 */
export function strand(colours: Colour[], picks: number, pick: number, end: number): string {
	const ordered = [...colours].sort((a, b) => oklab(b[0])[0] - oklab(a[0])[0])
	let at = ((pick + 0.5) / picks + (grain(end, pick) - 0.5) * 2.4 / picks) * 1000
	for (const [hex, share] of ordered) {
		at -= share
		if (at < 0) {
			return hex
		}
	}
	return ordered[ordered.length - 1]![0]
}

/**
 * Beam, warp, months, years and fringe.
 *
 * @param ctx
 * @param g
 * @param yarn
 * @param firstYear
 * @param months twelve short names, or initials on a narrow screen
 */
export function drawWarp(ctx: CanvasRenderingContext2D, g: Loom, yarn: Yarn, firstYear: number, months: string[]): void {
	const beam = Math.max(4, g.pick * 1.5)
	const beamY = g.top - g.pick * 2.5
	const bottom = g.top + g.rows * g.rowHeight
	const right = g.label + COLUMNS * g.step
	const total = COLUMNS * g.ends
	for (let end = 0; end < total; end++) {
		const x = g.label + (end + 0.5) * g.pitch
		ctx.strokeStyle = end % 2 ? yarn.back : yarn.front
		ctx.lineWidth = Math.max(0.7, g.pitch * 0.3)
		ctx.beginPath()
		ctx.moveTo(x, beamY)
		ctx.lineTo(x, bottom)
		// the fringe: pairs of ends knotted together
		const pair = g.label + (end - end % 2 + 1) * g.pitch
		const length = g.fringe * (0.66 + 0.3 * grain(end, 7))
		ctx.quadraticCurveTo(pair, bottom + g.fringe * 0.2, pair + (end % 2 ? 1 : -1) * g.pitch * 0.35, bottom + length)
		ctx.stroke()
	}
	const wood = ctx.createLinearGradient(0, beamY - beam, 0, beamY)
	wood.addColorStop(0, yarn.beam[0])
	wood.addColorStop(1, yarn.beam[1])
	ctx.fillStyle = wood
	ctx.beginPath()
	ctx.roundRect(g.label - beam, beamY - beam, right - g.label + beam * 1.4, beam, beam / 2)
	ctx.fill()

	ctx.fillStyle = yarn.text
	const size = Math.max(10, Math.min(g.step * 0.85, g.label * 0.3, 44))
	ctx.font = `${size}px ${yarn.font}`
	ctx.textAlign = 'center'
	ctx.textBaseline = 'alphabetic'
	months.forEach((name, month) => ctx.fillText(name, g.label + (month + 0.5) / 12 * (right - g.label), beamY - beam - size * 0.45))
	ctx.textAlign = 'right'
	ctx.textBaseline = 'middle'
	const every = g.rowHeight < size * 1.15 ? 5 : 1
	for (let row = 0; row < g.rows; row++) {
		if ((firstYear + row) % every === 0) {
			ctx.fillText(String(firstYear + row), g.label - g.label * 0.2, g.top + (row + 0.5) * g.rowHeight)
		}
	}
}

/**
 * The light on one pass of the weft over two warp ends.
 *
 * @param width
 * @param height
 */
function sheen(width: number, height: number): HTMLCanvasElement {
	const sprite = document.createElement('canvas')
	sprite.width = Math.max(1, Math.round(width))
	sprite.height = Math.max(1, Math.round(height))
	const ctx = sprite.getContext('2d')!
	const down = ctx.createLinearGradient(0, 0, 0, sprite.height)
	down.addColorStop(0, 'rgba(255, 255, 255, 0.06)')
	down.addColorStop(0.3, 'rgba(255, 255, 255, 0.20)')
	down.addColorStop(0.65, 'rgba(0, 0, 0, 0)')
	down.addColorStop(1, 'rgba(0, 0, 0, 0.34)')
	ctx.fillStyle = down
	ctx.fillRect(0, 0, sprite.width, sprite.height)
	const across = ctx.createLinearGradient(0, 0, sprite.width, 0)
	across.addColorStop(0, 'rgba(0, 0, 0, 0.30)')
	across.addColorStop(0.22, 'rgba(0, 0, 0, 0)')
	across.addColorStop(0.78, 'rgba(0, 0, 0, 0)')
	across.addColorStop(1, 'rgba(0, 0, 0, 0.30)')
	ctx.fillStyle = across
	ctx.fillRect(0, 0, sprite.width, sprite.height)
	return sprite
}

/**
 * The weft of every week with photos.
 *
 * @param ctx
 * @param g
 * @param yarn
 * @param firstYear
 * @param threads
 * @param ratio device pixels per unit
 */
export function drawCloth(ctx: CanvasRenderingContext2D, g: Loom, yarn: Yarn, firstYear: number, threads: Threads, ratio: number): void {
	const light = sheen(g.pitch * 2 * ratio, g.pick * ratio)
	const left = g.label
	const right = g.label + COLUMNS * g.step
	for (const [cell, thread] of threads) {
		const row = Math.floor(cell / COLUMNS) - firstYear
		if (row < 0 || row >= g.rows) {
			continue
		}
		const first = (cell % COLUMNS) * g.ends
		// the lowest pass stays open: the warp between two years
		for (let pick = 0; pick < g.picks - 1; pick++) {
			const y = g.top + row * g.rowHeight + pick * g.pick
			for (let end = first; end < first + g.ends; end++) {
				if ((end + pick) % 2) {
					continue
				}
				const x0 = Math.max(left, g.label + (end - 0.5) * g.pitch)
				const x1 = Math.min(right, x0 + g.pitch * 2)
				ctx.fillStyle = thread.colours.length ? '#' + strand(thread.colours, g.picks - 1, pick, end) : yarn.undyed
				ctx.fillRect(x0, y, x1 - x0 + 0.3, g.pick + 0.2)
				if (thread.colours.length) {
					ctx.drawImage(light, x0, y, x1 - x0, g.pick)
				}
			}
		}
	}
}

/**
 * Where the shuttle is: it crosses one year after the other, there and back.
 *
 * @param reveal 0..1
 * @param rows
 */
export function shuttle(reveal: number, rows: number): { row: number, from: number, to: number, head: number } {
	const at = Math.min(Math.max(reveal, 0) * rows, rows - 1e-9)
	const row = Math.max(0, Math.floor(at))
	const part = reveal >= 1 ? 1 : at - row
	return row % 2 ? { row, from: 1 - part, to: 1, head: 1 - part } : { row, from: 0, to: part, head: part }
}

const crcTable = Array.from({ length: 256 }, (_, n) => {
	let c = n
	for (let k = 0; k < 8; k++) {
		c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1
	}
	return c >>> 0
})

/**
 * Writes the print resolution into a PNG, so it opens at its real size.
 *
 * @param png
 * @param dpi
 */
export function withResolution(png: Uint8Array, dpi: number): Uint8Array<ArrayBuffer> {
	const chunk = new Uint8Array(21)
	const view = new DataView(chunk.buffer)
	const perMetre = Math.round(dpi / 0.0254)
	view.setUint32(0, 9)
	chunk.set([0x70, 0x48, 0x59, 0x73], 4) // pHYs
	view.setUint32(8, perMetre)
	view.setUint32(12, perMetre)
	chunk[16] = 1
	let crc = 0xFFFFFFFF
	for (const byte of chunk.subarray(4, 17)) {
		crc = crcTable[(crc ^ byte) & 0xFF]! ^ (crc >>> 8)
	}
	view.setUint32(17, (crc ^ 0xFFFFFFFF) >>> 0)
	// right after the signature and IHDR
	const out = new Uint8Array(png.length + chunk.length)
	out.set(png.subarray(0, 33))
	out.set(chunk, 33)
	out.set(png.subarray(33), 54)
	return out
}
