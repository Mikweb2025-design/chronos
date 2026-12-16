/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { charsLeft, DEFAULT_LIMITS, errorSource, formatBytes, looksLikeImage, pickPhotos } from './contribute.ts'

const file = (name: string, size = 1000, type = 'image/jpeg') => ({ name, size, type })

describe('looksLikeImage', () => {
	it('accepts the supported types', () => {
		for (const type of ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/heic', 'IMAGE/HEIF']) {
			expect(looksLikeImage(file('a', 1, type))).toBe(true)
		}
	})

	it('falls back to the extension only when the browser gives no type', () => {
		expect(looksLikeImage(file('IMG_0001.HEIC', 1, ''))).toBe(true)
		expect(looksLikeImage(file('x.pdf', 1, ''))).toBe(false)
		expect(looksLikeImage(file('x.jpg', 1, 'application/pdf'))).toBe(false)
	})

	it('rejects svg and html', () => {
		expect(looksLikeImage(file('a.svg', 1, 'image/svg+xml'))).toBe(false)
		expect(looksLikeImage(file('a.html', 1, 'text/html'))).toBe(false)
	})
})

describe('pickPhotos', () => {
	it('stops at five photos', () => {
		const picked = Array.from({ length: 7 }, (_, i) => file(`p${i}.jpg`))
		const { accepted, problems } = pickPhotos([], picked)
		expect(accepted).toHaveLength(5)
		expect(problems.map((p) => p.problem)).toEqual(['too_many', 'too_many'])
	})

	it('checks the size per photo (15 MB inclusive)', () => {
		const { accepted, problems } = pickPhotos([], [file('ok.jpg', DEFAULT_LIMITS.fileBytes), file('big.jpg', DEFAULT_LIMITS.fileBytes + 1)])
		expect(accepted.map((f) => f.name)).toEqual(['ok.jpg'])
		expect(problems).toEqual([{ name: 'big.jpg', problem: 'too_large' }])
	})

	it('adds to the current selection and skips duplicates', () => {
		const first = pickPhotos([], [file('a.jpg', 10)])
		const second = pickPhotos(first.accepted, [file('a.jpg', 10), file('b.jpg', 20)])
		expect(second.accepted.map((f) => f.name)).toEqual(['a.jpg', 'b.jpg'])
		expect(second.problems).toEqual([{ name: 'a.jpg', problem: 'duplicate' }])
	})

	it('rejects non-images', () => {
		expect(pickPhotos([], [file('doc.pdf', 5, 'application/pdf')]).problems[0].problem).toBe('not_image')
	})
})

describe('helpers', () => {
	it('formats sizes', () => {
		expect(formatBytes(512)).toBe('512 B')
		expect(formatBytes(2048)).toBe('2 KB')
		expect(formatBytes(5 * 1024 * 1024)).toBe('5.0 MB')
	})

	it('counts characters like the server (code points)', () => {
		expect(charsLeft('abc', 10)).toBe(7)
		expect(charsLeft('😀😀', 10)).toBe(8)
	})

	it('maps unknown server codes to the generic upload error', () => {
		expect(errorSource('password')).toContain('password')
		expect(errorSource('weird')).toBe(errorSource('upload'))
		expect(errorSource(undefined)).toBe(errorSource('upload'))
	})
})
