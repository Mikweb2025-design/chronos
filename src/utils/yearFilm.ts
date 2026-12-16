/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export interface YearFilmLast {
	projectId: number
	year: number
	source: string
	status: string
	progress: number
	outputFileId: number | null
	error: string | null
	createdAt: number
}

export interface YearFilmState {
	enabled: boolean
	month: number
	day: number
	skipYear: number
	next: { year: number, timestamp: number, overdue: boolean } | null
	nextMedia: number | null
	manualYear: number
	manualMedia: number
	minMedia: number
	rendererAvailable: boolean
	manualWaitSeconds: number
	last: YearFilmLast | null
	lastError: string
	timeZone: string
}

export type YearFilmView = 'off' | 'on' | 'running' | 'ready' | 'preview' | 'error'

/**
 * Which face the Home card shows. A film that is being made wins over
 * everything else, then a failed one, then the finished one; otherwise the
 * switch decides.
 *
 * @param state server state, null while loading
 */
export function cardView(state: YearFilmState | null): YearFilmView {
	if (state === null) {
		return 'off'
	}
	const status = state.last?.status
	if (status === 'queued' || status === 'rendering') {
		return 'running'
	}
	if (status === 'failed') {
		return 'error'
	}
	if (status === 'done' && state.last?.outputFileId) {
		return 'ready'
	}
	if (status === 'draft' && !state.rendererAvailable) {
		return 'preview'
	}
	return state.enabled ? 'on' : 'off'
}

/**
 * Whole minutes to wait, rounded up so "0 minutes" is never shown while the
 * button is still locked.
 *
 * @param seconds seconds left
 */
export function waitMinutes(seconds: number): number {
	return seconds <= 0 ? 0 : Math.ceil(seconds / 60)
}

/**
 * Days in a month for the day input; February allows the 29th (the server
 * uses the 28th in years without one).
 *
 * @param month 1..12
 */
export function maxDay(month: number): number {
	if (month === 2) {
		return 29
	}
	return [4, 6, 9, 11].includes(month) ? 30 : 31
}

/**
 * Keep a typed day inside the month.
 *
 * @param month 1..12
 * @param day typed day, may be NaN
 */
export function clampDay(month: number, day: number): number {
	if (!Number.isFinite(day) || day < 1) {
		return 1
	}
	return Math.min(Math.floor(day), maxDay(month))
}

/**
 * Whether the "generate now" button can be pressed.
 *
 * @param state server state
 * @param busy a request is in flight
 */
export function canGenerate(state: YearFilmState, busy: boolean): boolean {
	return !busy
		&& state.manualWaitSeconds <= 0
		&& state.manualMedia >= state.minMedia
		&& cardView(state) !== 'running'
}

/**
 * Whether the film of a year has enough material.
 *
 * @param count indexed photos and videos of that year
 * @param min minimum the server asks for
 */
export function hasEnough(count: number | null, min: number): boolean {
	return count === null || count >= min
}

/**
 * Local calendar date of the film day, without any time zone arithmetic: the
 * server already decided month and day in the user's time zone.
 *
 * @param year the year
 * @param month 1..12
 * @param day day of the month
 * @param locale BCP 47 tag, undefined for the browser's
 */
export function formatFilmDay(year: number, month: number, day: number, locale?: string): string {
	const lastDay = new Date(year, month, 0).getDate()
	const date = new Date(year, month - 1, Math.min(day, lastDay))
	return date.toLocaleDateString(locale, { day: 'numeric', month: 'long', year: 'numeric' })
}

/**
 * Progress shown in the bar: never below a sliver so a started render does
 * not look idle, never above 100.
 *
 * @param status project status
 * @param progress percent from the server
 */
export function barPercent(status: string, progress: number): number {
	if (status === 'done') {
		return 100
	}
	return Math.max(status === 'rendering' ? 3 : 0, Math.min(100, Math.round(progress)))
}

/**
 * The "so far N photos" hint only makes sense for a year that has started;
 * for next year's film zero photos is simply the beginning of the year.
 *
 * @param state server state
 * @param currentYear the year on the user's calendar
 */
export function showMediaHint(state: YearFilmState, currentYear: number): boolean {
	return state.enabled
		&& state.next !== null
		&& state.next.year <= currentYear
		&& !hasEnough(state.nextMedia, state.minMedia)
}
