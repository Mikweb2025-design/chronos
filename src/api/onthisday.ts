/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Project } from '@/types'
import type { OtdSettings, OtdState } from '@/utils/onThisDay'

import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

const url = (path = ''): string => generateOcsUrl('/apps/chronos/api/v1/onthisday' + path)

/**
 * @param response OCS envelope
 * @param response.data body of the response
 * @param response.data.ocs OCS wrapper
 * @param response.data.ocs.data payload
 */
function unwrap<T>(response: { data: { ocs: { data: T } } }): T {
	return response.data.ocs.data
}

/**
 * The server answers errors as `{ error: '...' }` inside the OCS data.
 *
 * @param error axios error
 */
export function otdError(error: unknown): { message: string, status: number } {
	const e = error as { response?: { status?: number, data?: { ocs?: { data?: { error?: string }, meta?: { message?: string } } } } }
	return {
		message: e?.response?.data?.ocs?.data?.error ?? e?.response?.data?.ocs?.meta?.message ?? '',
		status: e?.response?.status ?? 0,
	}
}

export const onThisDayApi = {
	async show(date?: string, perYear = 24): Promise<OtdState> {
		return unwrap(await axios.get(url(), { params: { ...(date ? { date } : {}), perYear } }))
	},

	async save(payload: Partial<Pick<OtdSettings, 'card' | 'notify' | 'hour'>>): Promise<OtdSettings> {
		return unwrap(await axios.put(url(), payload))
	},

	async exclude(date: string, undo = false): Promise<{ excluded: string[] }> {
		return unwrap(await axios.post(url('/exclude'), { date, undo }))
	},

	async film(date?: string): Promise<Project> {
		return unwrap(await axios.post(url('/film'), date ? { date } : {}))
	},
}
