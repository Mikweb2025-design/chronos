/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Geometry of "Then & now". The older photo fills the frame and stays put; the
 * newer one lies on top with a small correction: shift as a fraction of the
 * frame, zoom, rotation in degrees. The stage (CSS), the saved picture
 * (canvas) and the automatic alignment all use the functions below.
 *
 * Lengths are in frame heights unless noted, the origin is the frame centre.
 */

export interface Align {
	x: number
	y: number
	s: number
	r: number
}

export interface FaceBox {
	x: number
	y: number
	w: number
	h: number
}

export const NO_ALIGN: Readonly<Align> = Object.freeze({ x: 0, y: 0, s: 1, r: 0 })
export const ALIGN_LIMITS = { shift: 0.5, minZoom: 0.5, maxZoom: 3, rotation: 20 }
/** How far the frame may be tightened to keep empty corners out of sight. */
const MAX_COVER_ZOOM = 2

const clamp = (value: number, min: number, max: number): number => Math.min(max, Math.max(min, value))

/**
 * Same bounds as the server (ThenNowRules::normalizeAlign).
 *
 * @param align
 */
export function clampAlign(align: Align): Align {
	return {
		x: clamp(align.x, -ALIGN_LIMITS.shift, ALIGN_LIMITS.shift),
		y: clamp(align.y, -ALIGN_LIMITS.shift, ALIGN_LIMITS.shift),
		s: clamp(align.s, ALIGN_LIMITS.minZoom, ALIGN_LIMITS.maxZoom),
		r: clamp(align.r, -ALIGN_LIMITS.rotation, ALIGN_LIMITS.rotation),
	}
}

export type Span = { unit: 'years' | 'months' | 'days', count: number }

/**
 * Whole calendar years between two dates, else months, else days. Less than a
 * month before the anniversary counts as that year: August 9, 2014 to August 1,
 * 2023 is nine years for everybody who looks at the two photos.
 *
 * @param from 'YYYY-MM-DD'
 * @param to 'YYYY-MM-DD'
 */
export function spanBetween(from: string, to: string): Span {
	const [a, b] = from <= to ? [from, to] : [to, from]
	const [ay, am, ad] = a.split('-').map(Number)
	const [by, bm, bd] = b.split('-').map(Number)
	const months = (by - ay) * 12 + bm - am - (bd < ad ? 1 : 0)
	if (months >= 12) {
		return { unit: 'years', count: Math.floor((months + 1) / 12) }
	}
	if (months >= 1) {
		return { unit: 'months', count: months }
	}
	return { unit: 'days', count: Math.round((Date.UTC(by, bm - 1, bd) - Date.UTC(ay, am - 1, ad)) / 86400000) }
}

/**
 * The frame follows the older photo, within what still fits on a screen.
 *
 * @param thenAspect width / height
 */
export function frameAspect(thenAspect: number): number {
	return clamp(thenAspect || 1.5, 0.6, 2.4)
}

/**
 * Size of a photo that just covers the frame.
 *
 * @param photoAspect width / height of the photo
 * @param aspect width / height of the frame
 */
export function coverSize(photoAspect: number, aspect: number): { w: number, h: number } {
	return photoAspect > aspect ? { w: photoAspect, h: 1 } : { w: aspect, h: aspect / photoAspect }
}

/**
 * How much both photos have to be enlarged so the corrected one leaves no
 * empty corner in the frame (1 = nothing to do).
 *
 * @param align
 * @param photoAspect aspect of the newer photo
 * @param aspect aspect of the frame
 */
export function coverZoom(align: Align, photoAspect: number, aspect: number): number {
	const size = coverSize(photoAspect, aspect)
	const rad = align.r * Math.PI / 180
	const cos = Math.cos(rad)
	const sin = Math.sin(rad)
	const covers = (zoom: number): boolean => [[-1, -1], [1, -1], [1, 1], [-1, 1]].every(([cx, cy]) => {
		const px = cx * aspect / 2 / zoom - align.x * aspect
		const py = cy / 2 / zoom - align.y
		const lx = (px * cos + py * sin) / align.s
		const ly = (-px * sin + py * cos) / align.s
		return Math.abs(lx) <= size.w / 2 + 1e-6 && Math.abs(ly) <= size.h / 2 + 1e-6
	})
	if (covers(1)) {
		return 1
	}
	if (!covers(MAX_COVER_ZOOM)) {
		return MAX_COVER_ZOOM
	}
	let low = 1
	let high = MAX_COVER_ZOOM
	for (let i = 0; i < 20; i++) {
		const middle = (low + high) / 2
		if (covers(middle)) {
			high = middle
		} else {
			low = middle
		}
	}
	return high
}

/**
 * Puts the newer face on the older one: same place, same size.
 *
 * @param then face in the older photo, 0..1 of the photo
 * @param now face in the newer photo
 * @param thenAspect
 * @param nowAspect
 */
export function alignFaces(then: FaceBox, now: FaceBox, thenAspect: number, nowAspect: number): Align {
	const aspect = frameAspect(thenAspect)
	const place = (face: FaceBox, photoAspect: number) => {
		const size = coverSize(photoAspect, aspect)
		return {
			x: (face.x + face.w / 2 - 0.5) * size.w,
			y: (face.y + face.h / 2 - 0.5) * size.h,
			h: Math.max(0.01, face.h * size.h),
		}
	}
	const a = place(then, thenAspect)
	const b = place(now, nowAspect)
	const s = clamp(a.h / b.h, 0.67, 1.8)
	const align = clampAlign({ x: (a.x - b.x * s) / aspect, y: a.y - b.y * s, s, r: 0 })
	// faces in opposite corners: lining them up would leave half the frame empty
	return coverZoom(align, nowAspect, aspect) < 1.7 ? align : { ...NO_ALIGN }
}

// ----- automatic alignment ------------------------------------------------

/** Brightness of a photo as it covers the frame. */
export interface LumaMap {
	width: number
	height: number
	data: Float32Array
}

/**
 * Direction (doubled angle) and strength of the edges, two values per pixel.
 * A ridge keeps its direction whether the sky behind it is bright or dark.
 *
 * @param map
 */
function edgeMap(map: LumaMap): Float32Array {
	const { width, height, data } = map
	const raw = new Float32Array(width * height * 2)
	for (let y = 1; y < height - 1; y++) {
		for (let x = 1; x < width - 1; x++) {
			const i = y * width + x
			const gx = data[i + 1] - data[i - 1]
			const gy = data[i + width] - data[i - width]
			const m = Math.sqrt(gx * gx + gy * gy)
			if (m > 1) {
				const scale = m ** 1.5
				raw[i * 2] = (gx * gx - gy * gy) / scale
				raw[i * 2 + 1] = 2 * gx * gy / scale
			}
		}
	}
	// a soft 3 x 3 blur widens the edges, so a near miss still scores
	const out = new Float32Array(raw.length)
	for (let y = 1; y < height - 1; y++) {
		for (let x = 1; x < width - 1; x++) {
			for (let c = 0; c < 2; c++) {
				let sum = 0
				for (let dy = -1; dy <= 1; dy++) {
					for (let dx = -1; dx <= 1; dx++) {
						sum += raw[((y + dy) * width + x + dx) * 2 + c] * (dx === 0 ? 2 : 1) * (dy === 0 ? 2 : 1)
					}
				}
				out[(y * width + x) * 2 + c] = sum / 16
			}
		}
	}
	return out
}

/**
 * Correlation of the edges with the newer photo corrected by `align`, over
 * the part both photos cover. -1 when they overlap too little.
 *
 * @param a edges of the older photo
 * @param b edges of the newer photo
 * @param width
 * @param height
 * @param align
 * @param step pixel stride
 */
function edgeScore(a: Float32Array, b: Float32Array, width: number, height: number, align: Align, step: number): number {
	const rad = align.r * Math.PI / 180
	const cos = Math.cos(rad) / align.s
	const sin = Math.sin(rad) / align.s
	const cx = width / 2
	const cy = height / 2
	let ab = 0
	let aa = 0
	let bb = 0
	let hits = 0
	let total = 0
	for (let y = 1; y < height - 1; y += step) {
		for (let x = 1; x < width - 1; x += step) {
			total++
			const px = x - cx - align.x * width
			const py = y - cy - align.y * height
			const u = px * cos + py * sin + cx
			const v = -px * sin + py * cos + cy
			const u0 = Math.floor(u)
			const v0 = Math.floor(v)
			if (u0 < 0 || v0 < 0 || u0 >= width - 1 || v0 >= height - 1) {
				continue
			}
			hits++
			const fu = u - u0
			const fv = v - v0
			const i = (y * width + x) * 2
			const j = (v0 * width + u0) * 2
			for (let c = 0; c < 2; c++) {
				const value = (b[j + c] * (1 - fu) + b[j + 2 + c] * fu) * (1 - fv)
					+ (b[j + width * 2 + c] * (1 - fu) + b[j + width * 2 + 2 + c] * fu) * fv
				ab += a[i + c] * value
				aa += a[i + c] * a[i + c]
				bb += value * value
			}
		}
	}
	return hits < total * 0.7 || aa === 0 || bb === 0 ? -1 : ab / Math.sqrt(aa * bb)
}

/**
 * Looks for the small shift, zoom and rotation that bring the lines of two
 * photos together: a coarse grid first, then ever smaller steps. Returns null
 * unless the lines really meet clearly better than before.
 *
 * @param then
 * @param now same size as `then`
 */
export function autoAlign(then: LumaMap, now: LumaMap): Align | null {
	const { width, height } = then
	const a = edgeMap(then)
	const b = edgeMap(now)
	const score = (align: Align, step: number): number => edgeScore(a, b, width, height, align, step)

	let best: Align = { ...NO_ALIGN }
	let bestScore = score(best, 2)
	for (const s of [1, 0.92, 1.08]) {
		for (const r of [0, -2.5, 2.5]) {
			for (let y = -0.12; y <= 0.121; y += 0.024) {
				for (let x = -0.12; x <= 0.121; x += 0.024) {
					const value = score({ x, y, s, r }, 2)
					if (value > bestScore) {
						bestScore = value
						best = { x, y, s, r }
					}
				}
			}
		}
	}
	bestScore = score(best, 1)
	const steps: Align = { x: 0.012, y: 0.012, s: 0.03, r: 1 }
	for (let round = 0; round < 24 && steps.x > 0.0008; round++) {
		let improved = false
		for (const key of ['x', 'y', 's', 'r'] as const) {
			for (const sign of [1, -1]) {
				const next = { ...best, [key]: best[key] + sign * steps[key] }
				const value = score(next, 1)
				if (value > bestScore) {
					bestScore = value
					best = next
					improved = true
				}
			}
		}
		if (!improved) {
			steps.x /= 2
			steps.y /= 2
			steps.s /= 2
			steps.r /= 2
		}
	}
	// different scenes reach 0.2 to 0.45 by chance, the same view 0.54 to 0.9
	if (bestScore < 0.5 || bestScore < score({ ...NO_ALIGN }, 1) + 0.05) {
		return null
	}
	const round = (value: number): number => Math.round(value * 10000) / 10000
	return clampAlign({ x: round(best.x), y: round(best.y), s: round(best.s), r: round(best.r) })
}

// ----- drawing ------------------------------------------------------------

/**
 * The brightness of an image laid over the frame, small enough to compare.
 *
 * @param image
 * @param aspect frame aspect
 */
export function lumaOf(image: HTMLImageElement, aspect: number): LumaMap | null {
	const width = aspect >= 1 ? 128 : Math.round(128 * aspect)
	const height = Math.round(width / aspect)
	const canvas = document.createElement('canvas')
	canvas.width = width
	canvas.height = height
	const ctx = canvas.getContext('2d', { willReadFrequently: true })
	if (!ctx) {
		return null
	}
	drawPhoto(ctx, image, { x: 0, y: 0, w: width, h: height }, NO_ALIGN, 1)
	const pixels = ctx.getImageData(0, 0, width, height).data
	const data = new Float32Array(width * height)
	for (let i = 0; i < data.length; i++) {
		data[i] = 0.299 * pixels[i * 4] + 0.587 * pixels[i * 4 + 1] + 0.114 * pixels[i * 4 + 2]
	}
	return { width, height, data }
}

interface Box {
	x: number
	y: number
	w: number
	h: number
}

/**
 * Draws a photo covering `box`, corrected by `align`, enlarged by `zoom`.
 *
 * @param ctx
 * @param image
 * @param box
 * @param align
 * @param zoom
 */
export function drawPhoto(ctx: CanvasRenderingContext2D, image: HTMLImageElement, box: Box, align: Readonly<Align>, zoom: number): void {
	const size = coverSize(image.naturalWidth / image.naturalHeight, box.w / box.h)
	ctx.save()
	ctx.beginPath()
	ctx.rect(box.x, box.y, box.w, box.h)
	ctx.clip()
	ctx.translate(box.x + box.w / 2, box.y + box.h / 2)
	ctx.scale(zoom, zoom)
	ctx.translate(align.x * box.w, align.y * box.h)
	ctx.rotate(align.r * Math.PI / 180)
	ctx.scale(align.s, align.s)
	ctx.drawImage(image, -size.w * box.h / 2, -size.h * box.h / 2, size.w * box.h, size.h * box.h)
	ctx.restore()
}

export interface Comparison {
	then: HTMLImageElement
	now: HTMLImageElement
	thenLabel: string
	nowLabel: string
	align: Align
	layout: 'side' | 'split'
	/** divider position 0..1, used by the split layout */
	position: number
	labels: boolean
}

/**
 * Paints the comparison into a canvas; preview and saved file share this.
 *
 * @param canvas
 * @param comparison
 * @param longSide of one photo, in pixels
 */
export function drawComparison(canvas: HTMLCanvasElement, comparison: Comparison, longSide: number): void {
	const { then, now, align, layout } = comparison
	const aspect = frameAspect(then.naturalWidth / then.naturalHeight)
	const w = Math.round(aspect >= 1 ? longSide : longSide * aspect)
	const h = Math.round(w / aspect)
	const unit = Math.min(w, h)
	const gap = layout === 'side' ? Math.max(2, Math.round(unit / 120)) : 0
	canvas.width = layout === 'side' ? w * 2 + gap : w
	canvas.height = h
	const ctx = canvas.getContext('2d')
	if (!ctx) {
		throw new Error('No canvas')
	}
	ctx.imageSmoothingQuality = 'high'
	ctx.fillStyle = '#14151f'
	ctx.fillRect(0, 0, canvas.width, canvas.height)
	const zoom = coverZoom(align, now.naturalWidth / now.naturalHeight, aspect)
	const thenBox = { x: 0, y: 0, w, h }
	const nowBox = { x: layout === 'side' ? w + gap : 0, y: 0, w, h }
	const cut = layout === 'side' ? nowBox.x : Math.round(w * comparison.position)

	drawPhoto(ctx, then, thenBox, NO_ALIGN, zoom)
	ctx.save()
	ctx.beginPath()
	ctx.rect(cut, 0, canvas.width - cut, h)
	ctx.clip()
	ctx.fillRect(cut, 0, canvas.width - cut, h)
	drawPhoto(ctx, now, nowBox, align, zoom)
	ctx.restore()
	if (layout === 'split') {
		const line = Math.max(2, Math.round(unit / 260))
		ctx.fillStyle = '#ffffff'
		ctx.fillRect(cut - line / 2, 0, line, h)
	}
	if (!comparison.labels) {
		return
	}
	const shade = ctx.createLinearGradient(0, h - unit * 0.32, 0, h)
	shade.addColorStop(0, 'rgba(10,10,18,0)')
	shade.addColorStop(1, 'rgba(10,10,18,.62)')
	ctx.fillStyle = shade
	ctx.fillRect(0, h - unit * 0.32, canvas.width, unit * 0.32)
	const pad = unit * 0.05
	ctx.fillStyle = '#ffffff'
	ctx.textBaseline = 'alphabetic'
	ctx.font = `600 ${Math.round(unit * 0.12)}px Fraunces, "Iowan Old Style", Georgia, serif`
	ctx.textAlign = 'left'
	ctx.fillText(comparison.thenLabel, pad, h - pad)
	ctx.textAlign = 'right'
	ctx.fillText(comparison.nowLabel, canvas.width - pad, h - pad)
}
