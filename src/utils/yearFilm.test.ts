/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { YearFilmState } from './yearFilm.ts'

import { describe, expect, it } from 'vitest'
import { barPercent, canGenerate, cardView, clampDay, formatFilmDay, hasEnough, maxDay, showMediaHint, waitMinutes } from './yearFilm.ts'

function base(over: Partial<YearFilmState> = {}): YearFilmState {
	return {
		enabled: false,
		month: 12,
		day: 15,
		skipYear: 0,
		next: null,
		nextMedia: null,
		manualYear: 2026,
		manualMedia: 40,
		minMedia: 12,
		rendererAvailable: true,
		manualWaitSeconds: 0,
		last: null,
		lastError: '',
		timeZone: 'Europe/Berlin',
		...over,
	}
}

function last(status: string, over: Record<string, unknown> = {}) {
	return {
		projectId: 7,
		year: 2026,
		source: 'auto',
		status,
		progress: 0,
		outputFileId: null,
		error: null,
		createdAt: 1,
		...over,
	}
}

describe('cardView', () => {
	it('is off while loading and when the switch is off', () => {
		expect(cardView(null)).toBe('off')
		expect(cardView(base())).toBe('off')
	})

	it('is on when the switch is on and no film exists', () => {
		expect(cardView(base({ enabled: true }))).toBe('on')
	})

	it('shows a running film even if the switch is off (manual run)', () => {
		expect(cardView(base({ last: last('queued') }))).toBe('running')
		expect(cardView(base({ enabled: true, last: last('rendering', { progress: 40 }) }))).toBe('running')
	})

	it('shows ready only with a file', () => {
		expect(cardView(base({ last: last('done', { outputFileId: 9 }) }))).toBe('ready')
		expect(cardView(base({ enabled: true, last: last('done') }))).toBe('on')
	})

	it('shows the preview state when no renderer exists', () => {
		expect(cardView(base({ rendererAvailable: false, last: last('draft') }))).toBe('preview')
		expect(cardView(base({ rendererAvailable: true, enabled: true, last: last('draft') }))).toBe('on')
	})

	it('shows an error for a failed film', () => {
		expect(cardView(base({ last: last('failed', { error: 'x' }) }))).toBe('error')
	})
})

describe('manual button', () => {
	it('is locked while the hour is not over, with too few photos or while running', () => {
		expect(canGenerate(base(), false)).toBe(true)
		expect(canGenerate(base(), true)).toBe(false)
		expect(canGenerate(base({ manualWaitSeconds: 1 }), false)).toBe(false)
		expect(canGenerate(base({ manualMedia: 11 }), false)).toBe(false)
		expect(canGenerate(base({ manualMedia: 12 }), false)).toBe(true)
		expect(canGenerate(base({ last: last('rendering') }), false)).toBe(false)
	})

	it('rounds the wait up to whole minutes', () => {
		expect(waitMinutes(0)).toBe(0)
		expect(waitMinutes(-5)).toBe(0)
		expect(waitMinutes(1)).toBe(1)
		expect(waitMinutes(60)).toBe(1)
		expect(waitMinutes(61)).toBe(2)
		expect(waitMinutes(3600)).toBe(60)
	})

	it('treats an unknown count as enough', () => {
		expect(hasEnough(null, 12)).toBe(true)
		expect(hasEnough(11, 12)).toBe(false)
		expect(hasEnough(12, 12)).toBe(true)
	})
})

describe('date helpers', () => {
	it('knows the longest month', () => {
		expect(maxDay(2)).toBe(29)
		expect(maxDay(4)).toBe(30)
		expect(maxDay(12)).toBe(31)
	})

	it('clamps typed days', () => {
		expect(clampDay(2, 31)).toBe(29)
		expect(clampDay(6, 0)).toBe(1)
		expect(clampDay(6, Number.NaN)).toBe(1)
		expect(clampDay(12, 15.7)).toBe(15)
	})

	it('shows 29 February as 28 February in a year without one', () => {
		expect(formatFilmDay(2027, 2, 29, 'en-GB')).toBe('28 February 2027')
		expect(formatFilmDay(2028, 2, 29, 'en-GB')).toBe('29 February 2028')
		expect(formatFilmDay(2026, 12, 15, 'en-GB')).toBe('15 December 2026')
	})
})

describe('barPercent', () => {
	it('stays inside 0..100 and shows a sliver for a started render', () => {
		expect(barPercent('queued', 0)).toBe(0)
		expect(barPercent('rendering', 0)).toBe(3)
		expect(barPercent('rendering', 41.6)).toBe(42)
		expect(barPercent('rendering', 250)).toBe(100)
		expect(barPercent('done', 0)).toBe(100)
	})
})

describe('showMediaHint', () => {
	const next = (year: number) => ({ year, timestamp: 1, overdue: false })

	it('warns about too few photos only for a year that has started', () => {
		expect(showMediaHint(base({ enabled: true, next: next(2026), nextMedia: 5 }), 2026)).toBe(true)
		expect(showMediaHint(base({ enabled: true, next: next(2027), nextMedia: 0 }), 2026)).toBe(false)
	})

	it('stays quiet with enough photos, when off, or without a next film', () => {
		expect(showMediaHint(base({ enabled: true, next: next(2026), nextMedia: 12 }), 2026)).toBe(false)
		expect(showMediaHint(base({ enabled: false, next: next(2026), nextMedia: 1 }), 2026)).toBe(false)
		expect(showMediaHint(base({ enabled: true, next: null }), 2026)).toBe(false)
	})
})
