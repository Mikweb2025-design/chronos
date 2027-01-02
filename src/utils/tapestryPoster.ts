/*!
 * SPDX-FileCopyrightText: 2027 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Colour, Threads } from '@/utils/tapestry'

import { drawCloth, drawWarp, loom, PAPER, withResolution } from '@/utils/loom'

/** 18 × 24 inches (46 × 61 cm); any more pixels and phones refuse the canvas */
const WIDTH = 3456
const HEIGHT = 4608
const DPI = 192

export interface PosterText {
	title: string
	line: string
	months: string[]
	/** name and palette of each season that has photos */
	seasons: Array<{ name: string, colours: Colour[] }>
	/** label and value, at most four */
	facts: Array<[string, string]>
}

/**
 * Text that shrinks until it fits.
 *
 * @param ctx
 * @param text
 * @param x
 * @param y
 * @param width
 * @param size
 * @param font
 */
function fit(ctx: CanvasRenderingContext2D, text: string, x: number, y: number, width: number, size: number, font: string): void {
	let now = size
	do {
		ctx.font = `${now}px ${font}`
		now -= 2
	} while (now > 20 && ctx.measureText(text).width > width)
	ctx.fillText(text, x, y)
}

/**
 * The whole cloth as a print: made in the browser, nothing leaves it.
 *
 * @param threads
 * @param firstYear
 * @param lastYear
 * @param text
 */
export async function poster(threads: Threads, firstYear: number, lastYear: number, text: PosterText): Promise<Blob> {
	const serif = 'Fraunces, Georgia, serif'
	const sans = 'system-ui, sans-serif'
	await document.fonts?.load(`200px ${serif}`).catch(() => [])
	const canvas = document.createElement('canvas')
	canvas.width = WIDTH
	canvas.height = HEIGHT
	const ctx = canvas.getContext('2d')
	if (!ctx) {
		throw new Error('canvas')
	}
	ctx.fillStyle = '#f5efe4'
	ctx.fillRect(0, 0, WIDTH, HEIGHT)

	const margin = 270
	const inner = WIDTH - margin * 2
	ctx.fillStyle = '#231d16'
	fit(ctx, text.title, margin, 480, inner, 220, serif)
	ctx.fillStyle = '#8a5a1c'
	fit(ctx, text.line, margin, 600, inner, 62, sans)

	// the cloth hangs in the room between the title and the legend
	const room = { top: 720, height: 2870 }
	const g = loom(inner, lastYear - firstYear + 1, { label: 190, top: 150, fringe: 110, pick: 14, height: room.height - 260, tallest: 620 })
	const hanging = room.top + Math.max(0, (room.height - g.height) * 0.35)
	ctx.save()
	ctx.translate(margin, hanging)
	drawWarp(ctx, g, PAPER, firstYear, text.months)
	drawCloth(ctx, g, PAPER, firstYear, threads, 1)
	ctx.restore()

	const gap = 70
	const column = (inner - gap * 3) / 4
	text.seasons.forEach(({ name, colours }, i) => {
		const x = margin + i * (column + gap)
		ctx.fillStyle = '#5b5145'
		fit(ctx, name, x, 3760, column, 50, sans)
		let at = x
		const total = colours.reduce((sum, colour) => sum + colour[1], 0)
		for (const [hex, share] of colours) {
			const width = share / total * column
			ctx.fillStyle = '#' + hex
			ctx.fillRect(at, 3800, width + 0.5, 120)
			at += width
		}
	})
	text.facts.forEach(([label, value], i) => {
		const x = margin + i * (column + gap)
		ctx.fillStyle = '#5b5145'
		fit(ctx, label, x, 4110, column, 46, sans)
		ctx.fillStyle = '#231d16'
		fit(ctx, value, x, 4200, column, 72, serif)
	})

	const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/png'))
	canvas.width = 0
	if (!blob) {
		throw new Error('canvas')
	}
	return new Blob([withResolution(new Uint8Array(await blob.arrayBuffer()), DPI)], { type: 'image/png' })
}
