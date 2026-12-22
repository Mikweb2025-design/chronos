/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { LumaMap } from '@/utils/thennow'

import { describe, expect, it } from 'vitest'
import { alignFaces, autoAlign, clampAlign, coverSize, coverZoom, frameAspect, NO_ALIGN, spanBetween } from '@/utils/thennow'

/**
 * A scene with a ridge, a tower and a tree, seen by a camera that is off by `cam`.
 *
 * @param cam shift in pixels, zoom, rotation in degrees
 * @param invert turn day into night
 */
function scene(cam: { x?: number, y?: number, s?: number, r?: number } = {}, invert = false): LumaMap {
	const width = 128
	const height = 85
	const { x: dx = 0, y: dy = 0, s = 1, r = 0 } = cam
	const rad = r * Math.PI / 180
	const data = new Float32Array(width * height)
	for (let y = 0; y < height; y++) {
		for (let x = 0; x < width; x++) {
			const px = x - width / 2 - dx
			const py = y - height / 2 - dy
			const u = (px * Math.cos(rad) + py * Math.sin(rad)) / s + width / 2
			const v = (-px * Math.sin(rad) + py * Math.cos(rad)) / s + height / 2
			let value = v < 45 + 9 * Math.sin(u / 13) ? 210 : 90
			if (u > 30 && u < 40 && v > 14 && v < 50) {
				value = 40
			}
			if ((u - 92) ** 2 + (v - 32) ** 2 < 130) {
				value = 130
			}
			data[y * width + x] = invert ? 255 - value : value
		}
	}
	return { width, height, data }
}

describe('spanBetween', () => {
	it('counts whole calendar years, then months, then days', () => {
		expect(spanBetween('2009-07-18', '2026-07-18')).toEqual({ unit: 'years', count: 17 })
		expect(spanBetween('2009-07-18', '2026-07-17')).toEqual({ unit: 'years', count: 17 })
		expect(spanBetween('2009-07-18', '2026-06-17')).toEqual({ unit: 'years', count: 16 })
		expect(spanBetween('2025-07-18', '2026-07-17')).toEqual({ unit: 'months', count: 11 })
		expect(spanBetween('2026-07-18', '2009-07-18')).toEqual({ unit: 'years', count: 17 })
		expect(spanBetween('2025-12-31', '2026-03-30')).toEqual({ unit: 'months', count: 2 })
		expect(spanBetween('2025-12-31', '2026-01-01')).toEqual({ unit: 'days', count: 1 })
		expect(spanBetween('2025-12-31', '2025-12-31')).toEqual({ unit: 'days', count: 0 })
	})
})

describe('geometry', () => {
	it('covers the frame', () => {
		expect(coverSize(2, 1.5)).toEqual({ w: 2, h: 1 })
		expect(coverSize(1, 1.5)).toEqual({ w: 1.5, h: 1.5 })
		expect(frameAspect(0.3)).toBe(0.6)
		expect(frameAspect(Number.NaN)).toBe(1.5)
	})

	it('tightens the frame only when a corner would stay empty', () => {
		expect(coverZoom(NO_ALIGN, 1.5, 1.5)).toBe(1)
		expect(coverZoom({ x: 0, y: 0, s: 1.4, r: 3 }, 1.5, 1.5)).toBe(1)
		// 5 % to the right leaves a gap of 5 % on the left: half the frame is 45 % now
		expect(coverZoom({ x: 0.05, y: 0, s: 1, r: 0 }, 1.5, 1.5)).toBeCloseTo(1 / 0.9, 3)
		expect(coverZoom({ x: 0, y: 0, s: 0.8, r: 0 }, 1.5, 1.5)).toBeCloseTo(1.25, 3)
		expect(coverZoom({ x: 0.5, y: 0.5, s: 0.5, r: 0 }, 1.5, 1.5)).toBe(2)
	})

	it('keeps alignments in bounds', () => {
		expect(clampAlign({ x: 2, y: -2, s: 9, r: -90 })).toEqual({ x: 0.5, y: -0.5, s: 3, r: -20 })
	})
})

describe('alignFaces', () => {
	it('puts equal faces on each other', () => {
		const face = { x: 0.4, y: 0.3, w: 0.2, h: 0.3 }
		expect(alignFaces(face, face, 1.5, 1.5)).toEqual({ x: 0, y: 0, s: 1, r: 0 })
	})

	it('moves and scales the newer face', () => {
		const align = alignFaces({ x: 0.4, y: 0.35, w: 0.2, h: 0.3 }, { x: 0.45, y: 0.4, w: 0.15, h: 0.25 }, 1.5, 1.5)
		expect(align.s).toBeCloseTo(1.2, 5)
		// the centre of the newer face lands on the centre of the older one
		expect((0.45 + 0.075 - 0.5) * align.s + align.x).toBeCloseTo(0, 5)
		expect((0.4 + 0.125 - 0.5) * align.s + align.y).toBeCloseTo(0, 5)
	})

	it('gives up on faces in opposite corners', () => {
		expect(alignFaces({ x: 0, y: 0, w: 0.1, h: 0.1 }, { x: 0.9, y: 0.9, w: 0.1, h: 0.1 }, 1.5, 1.5)).toEqual(NO_ALIGN)
	})
})

describe('autoAlign', () => {
	it('finds a moved, zoomed and turned camera', () => {
		const found = autoAlign(scene(), scene({ x: 9, y: -5, s: 1.05, r: 2 }))
		expect(found).not.toBeNull()
		// the correction undoes the camera: p = R(r) s q + t  =>  q = R(-r) p / s - R(-r) t / s
		expect(found!.s).toBeCloseTo(1 / 1.05, 1)
		expect(Math.abs(found!.r + 2)).toBeLessThan(0.8)
		expect(Math.abs(found!.x * 128 + 8.4)).toBeLessThan(1.5)
		expect(Math.abs(found!.y * 85 - 5.1)).toBeLessThan(1.5)
	})

	it('works between day and night', () => {
		const found = autoAlign(scene(), scene({ x: 8 }, true))
		expect(found).not.toBeNull()
		expect(Math.abs(found!.x * 128 + 8)).toBeLessThan(1.5)
	})

	it('leaves photos alone that already fit, and blank ones', () => {
		expect(autoAlign(scene(), scene())).toBeNull()
		const blank = { width: 128, height: 85, data: new Float32Array(128 * 85) }
		expect(autoAlign(scene(), blank)).toBeNull()
	})
})
