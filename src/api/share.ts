/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ShareLink, ShareList } from '@/utils/shareFilm'

import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

const url = (id: number, path = ''): string => generateOcsUrl('/apps/chronos/api/v1/projects/{id}/shares' + path, { id })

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
 * @param error axios error
 */
export function shareError(error: unknown): string {
	const e = error as { response?: { data?: { ocs?: { data?: { error?: string }, meta?: { message?: string } } } } }
	return e?.response?.data?.ocs?.data?.error ?? e?.response?.data?.ocs?.meta?.message ?? ''
}

export const shareApi = {
	async list(projectId: number): Promise<ShareList> {
		return unwrap(await axios.get(url(projectId)))
	},

	async create(projectId: number, payload: { days: number, password?: string, maxViews?: number | null }): Promise<ShareLink> {
		return unwrap(await axios.post(url(projectId), payload))
	},

	async revoke(projectId: number, linkId: number): Promise<void> {
		await axios.delete(url(projectId, '/' + linkId))
	},
}
