/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { encodeQr, qrPath } from './qr.ts'

describe('encodeQr', () => {
	it('picks the smallest version and a square matrix', () => {
		expect(encodeQr('A')).toHaveLength(21)
		expect(encodeQr('https://example.com/x')).toHaveLength(25)
		expect(encodeQr('x'.repeat(150))).toHaveLength(49)
	})

	it('draws the three finder patterns', () => {
		const m = encodeQr('https://example.com/apps/chronos/contribute/abc')
		const n = m.length
		for (const [x0, y0] of [[0, 0], [n - 7, 0], [0, n - 7]]) {
			expect(m[y0][x0]).toBe(true)
			expect(m[y0 + 3][x0 + 3]).toBe(true)
			expect(m[y0 + 1][x0 + 1]).toBe(false)
			expect(m[y0 + 6][x0 + 6]).toBe(true)
		}
	})

	it('keeps the fixed dark module and the timing pattern', () => {
		const m = encodeQr('timing')
		expect(m[m.length - 8][8]).toBe(true)
		for (let i = 8; i < m.length - 8; i++) {
			expect(m[6][i]).toBe(i % 2 === 0)
			expect(m[i][6]).toBe(i % 2 === 0)
		}
	})

	it('is deterministic', () => {
		expect(encodeQr('same')).toEqual(encodeQr('same'))
	})

	it('refuses text that does not fit', () => {
		expect(() => encodeQr('x'.repeat(400))).toThrow(RangeError)
	})

	it('counts UTF-8 bytes, not characters', () => {
		expect(encodeQr('é'.repeat(20)).length).toBeGreaterThan(encodeQr('e'.repeat(20)).length - 1)
	})
})

describe('qrPath', () => {
	it('merges horizontal runs into one rectangle', () => {
		expect(qrPath([[true, true, false], [false, true, false]])).toBe('M0 0h2v1h-2zM1 1h1v1h-1z')
	})
})
