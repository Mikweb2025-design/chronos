/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { YearFilmState } from '@/utils/yearFilm'

import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

const url = (path = ''): string => generateOcsUrl('/apps/chronos/api/v1/yearfilm' + path)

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
export function errorMessage(error: unknown): { message: string, status: number } {
	const e = error as { response?: { status?: number, data?: { ocs?: { data?: { error?: string }, meta?: { message?: string } } } } }
	return {
		message: e?.response?.data?.ocs?.data?.error ?? e?.response?.data?.ocs?.meta?.message ?? '',
		status: e?.response?.status ?? 0,
	}
}

export const yearFilmApi = {
	async state(): Promise<YearFilmState> {
		return unwrap(await axios.get(url()))
	},

	async save(payload: { enabled?: boolean, month?: number, day?: number }): Promise<YearFilmState> {
		return unwrap(await axios.put(url(), payload))
	},

	async skip(undo = false): Promise<YearFilmState> {
		return unwrap(await axios.post(url('/skip'), { undo }))
	},

	async generate(year?: number): Promise<YearFilmState> {
		return unwrap(await axios.post(url('/generate'), year ? { year } : {}))
	},
}
