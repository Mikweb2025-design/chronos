/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ShareLink } from './shareFilm.ts'

import { describe, expect, it } from 'vitest'
import { canCopy, DEFAULT_EXPIRY_DAYS, EXPIRY_CHOICES, isShareable, parseMaxViews, sortLinks } from './shareFilm.ts'

function link(over: Partial<ShareLink> = {}): ShareLink {
	return {
		id: 1,
		url: 'https://x/f/abc',
		state: 'active',
		createdAt: 100,
		expiresAt: 0,
		maxViews: 0,
		views: 0,
		lastViewAt: 0,
		hasPassword: false,
		...over,
	}
}

describe('share choices', () => {
	it('defaults to seven days', () => {
		expect(DEFAULT_EXPIRY_DAYS).toBe(7)
		expect(EXPIRY_CHOICES).toContain(DEFAULT_EXPIRY_DAYS)
		expect(EXPIRY_CHOICES).toContain(0)
	})

	it('reads the limit of visits', () => {
		expect(parseMaxViews('')).toBeNull()
		expect(parseMaxViews('0')).toBeNull()
		expect(parseMaxViews('-4')).toBeNull()
		expect(parseMaxViews('abc')).toBeNull()
		expect(parseMaxViews('5')).toBe(5)
		expect(parseMaxViews(' 7.9 ')).toBe(7)
		expect(parseMaxViews('99999999')).toBe(100000)
	})
})

describe('link list', () => {
	it('shows usable links first, newest first', () => {
		const sorted = sortLinks([link({ id: 1, state: 'expired', createdAt: 300 }), link({ id: 2, createdAt: 100 }), link({ id: 3, createdAt: 200 })])
		expect(sorted.map((l) => l.id)).toEqual([3, 2, 1])
	})

	it('only copies the address of an active link', () => {
		expect(canCopy(link())).toBe(true)
		expect(canCopy(link({ state: 'expired' }))).toBe(false)
		expect(canCopy(link({ url: null }))).toBe(false)
	})

	it('shares only finished videos', () => {
		expect(isShareable({ status: 'done', outputFileId: 5, outputFormat: 'mp4' })).toBe(true)
		expect(isShareable({ status: 'done', outputFileId: 5, outputFormat: 'webm' })).toBe(true)
		expect(isShareable({ status: 'done', outputFileId: 5, outputFormat: 'gif' })).toBe(false)
		expect(isShareable({ status: 'draft', outputFileId: 5, outputFormat: 'mp4' })).toBe(false)
		expect(isShareable({ status: 'done', outputFileId: null, outputFormat: 'mp4' })).toBe(false)
	})
})
