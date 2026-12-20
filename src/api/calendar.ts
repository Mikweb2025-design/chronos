/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

export interface CalendarItem {
	fileId: number
	kind: string
	takenAt: number
}

export interface CalendarDay {
	count: number
	items: CalendarItem[]
}

export interface CalendarMonth {
	month: number
	days: number
	firstWeekday: number
}

export interface CalendarState {
	year: number
	currentYear: number
	years: number[]
	timeZone: string
	months: CalendarMonth[]
	total: number
	activeDays: number
	maxPerDay: number
	busiest: { date: string, count: number } | null
	days: Record<string, CalendarDay>
}

export const calendarApi = {
	async show(year?: number): Promise<CalendarState> {
		const response = await axios.get(generateOcsUrl('/apps/chronos/api/v1/calendar'), {
			params: { ...(year !== undefined ? { year } : {}) },
		})
		return response.data.ocs.data as CalendarState
	},
}
