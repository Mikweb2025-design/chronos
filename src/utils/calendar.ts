/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CalendarMonth } from '@/api/calendar'

/**
 * Cells of a Monday-first month grid: null before day 1, then 1…days.
 *
 * @param month
 */
export function monthCells(month: CalendarMonth): Array<number | null> {
	const cells: Array<number | null> = []
	for (let i = 1; i < Math.max(1, Math.min(7, month.firstWeekday)); i++) {
		cells.push(null)
	}
	for (let day = 1; day <= month.days; day++) {
		cells.push(day)
	}
	return cells
}

/**
 * 'YYYY-MM-DD' key matching the server's local dates.
 *
 * @param year
 * @param month
 * @param day
 */
export function dateKey(year: number, month: number, day: number): string {
	return `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`
}

/**
 * Heat level 1–4 of a day, relative to the busiest day of the year.
 *
 * @param count
 * @param maxPerDay
 */
export function heatLevel(count: number, maxPerDay: number): number {
	if (count <= 0 || maxPerDay <= 0) {
		return 0
	}
	const ratio = count / maxPerDay
	if (ratio >= 0.75) {
		return 4
	}
	if (ratio >= 0.5) {
		return 3
	}
	if (ratio >= 0.25) {
		return 2
	}
	return 1
}
