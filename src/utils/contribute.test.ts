/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { charsLeft, DEFAULT_LIMITS, errorSource, formatBytes, looksLikeImage, looksLikeVideo, pickMedia } from './contribute.ts'
import { normalizeOccasion, occasionClass, occasionMeta } from './occasion.ts'

const file = (name: string, size = 1000, type = 'image/jpeg') => ({ name, size, type })
const video = (name: string, size = 1000, type = 'video/mp4') => ({ name, size, type })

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

describe('looksLikeVideo', () => {
	it('accepts MP4, WebM and QuickTime', () => {
		for (const type of ['video/mp4', 'video/webm', 'video/quicktime', 'VIDEO/MP4']) {
			expect(looksLikeVideo(video('a', 1, type))).toBe(true)
		}
	})

	it('falls back to the extension only when the browser gives no type', () => {
		expect(looksLikeVideo(video('clip.MOV', 1, ''))).toBe(true)
		expect(looksLikeVideo(video('clip.mkv', 1, ''))).toBe(false)
		expect(looksLikeVideo(file('x.mp4', 1, 'application/pdf'))).toBe(false)
	})

	it('is not confused with photos', () => {
		expect(looksLikeVideo(file('a.jpg', 1))).toBe(false)
	})
})

describe('pickMedia', () => {
	it('stops at five photos and two videos independently', () => {
		const picked = [
			...Array.from({ length: 7 }, (_, i) => file(`p${i}.jpg`)),
			...Array.from({ length: 3 }, (_, i) => video(`v${i}.mp4`)),
		]
		const { accepted, problems } = pickMedia([], picked)
		expect(accepted).toHaveLength(7)
		expect(problems.map((p) => p.problem)).toEqual(['too_many_photos', 'too_many_photos', 'too_many_videos'])
	})

	it('checks the size per kind', () => {
		const { accepted, problems } = pickMedia([], [
			file('ok.jpg', DEFAULT_LIMITS.fileBytes),
			file('big.jpg', DEFAULT_LIMITS.fileBytes + 1),
			video('ok.mp4', DEFAULT_LIMITS.videoBytes),
			video('big.mp4', DEFAULT_LIMITS.videoBytes + 1),
		])
		expect(accepted.map((f) => f.name)).toEqual(['ok.jpg', 'ok.mp4'])
		expect(problems).toEqual([
			{ name: 'big.jpg', problem: 'too_large', maxBytes: DEFAULT_LIMITS.fileBytes },
			{ name: 'big.mp4', problem: 'too_large', maxBytes: DEFAULT_LIMITS.videoBytes },
		])
	})

	it('adds to the current selection and skips duplicates', () => {
		const first = pickMedia([], [file('a.jpg', 10), video('a.mp4', 20)])
		const second = pickMedia(first.accepted, [file('a.jpg', 10), file('b.jpg', 20)])
		expect(second.accepted.map((f) => f.name)).toEqual(['a.jpg', 'a.mp4', 'b.jpg'])
		expect(second.problems).toEqual([{ name: 'a.jpg', problem: 'duplicate' }])
	})

	it('rejects unsupported files', () => {
		expect(pickMedia([], [file('doc.pdf', 5, 'application/pdf')]).problems[0].problem).toBe('not_media')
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
		expect(errorSource('video_too_large')).toContain('100 MB')
		expect(errorSource('weird')).toBe(errorSource('upload'))
		expect(errorSource(undefined)).toBe(errorSource('upload'))
	})
})

describe('occasions', () => {
	it('falls back to classic for unknown values', () => {
		expect(normalizeOccasion('wedding')).toBe('wedding')
		expect(normalizeOccasion('nope')).toBe('classic')
		expect(normalizeOccasion(undefined)).toBe('classic')
		expect(occasionClass('baptism')).toBe('chronos-occasion--baptism')
	})

	it('has a meta entry for every id', () => {
		expect(occasionMeta('graduation').label).toBe('Graduation')
		expect(occasionMeta('x').eyebrow).toBe('A memory for')
	})
})
