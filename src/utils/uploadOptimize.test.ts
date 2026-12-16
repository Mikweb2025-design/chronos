/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { fitDimensions, isOptimizablePhoto, MAX_PHOTO_EDGE } from './uploadOptimize.ts'

describe('fitDimensions', () => {
	it('keeps small photos untouched', () => {
		expect(fitDimensions(1920, 1080)).toEqual({ width: 1920, height: 1080 })
		expect(fitDimensions(1000, 1000, 2560)).toEqual({ width: 1000, height: 1000 })
	})

	it('scales the longest side down to the limit', () => {
		expect(fitDimensions(4032, 3024)).toEqual({ width: MAX_PHOTO_EDGE, height: 1920 })
		expect(fitDimensions(3024, 4032)).toEqual({ width: 1920, height: MAX_PHOTO_EDGE })
		expect(fitDimensions(8000, 2000, 2560)).toEqual({ width: 2560, height: 640 })
	})

	it('handles degenerate sizes without dividing by zero', () => {
		expect(fitDimensions(0, 0)).toEqual({ width: 0, height: 0 })
	})
})

describe('isOptimizablePhoto', () => {
	it('accepts phone photo types and inert extension fallbacks', () => {
		expect(isOptimizablePhoto({ name: 'a.jpg', type: 'image/jpeg' })).toBe(true)
		expect(isOptimizablePhoto({ name: 'a.HEIC', type: 'image/heic' })).toBe(true)
		expect(isOptimizablePhoto({ name: 'a.heif', type: 'image/heif' })).toBe(true)
		expect(isOptimizablePhoto({ name: 'IMG_0001.JPG', type: '' })).toBe(true)
	})

	it('leaves png, gif, video and unsupported files alone', () => {
		expect(isOptimizablePhoto({ name: 'a.png', type: 'image/png' })).toBe(false)
		expect(isOptimizablePhoto({ name: 'a.gif', type: 'image/gif' })).toBe(false)
		expect(isOptimizablePhoto({ name: 'a.mp4', type: 'video/mp4' })).toBe(false)
		expect(isOptimizablePhoto({ name: 'a.pdf', type: 'application/pdf' })).toBe(false)
	})
})
