/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

export interface ContributionPhoto {
	index: number
	kind: 'photo' | 'video'
	mime: string
	size: number
	url: string
}

export interface PendingContribution {
	id: number
	name: string
	text: string
	createdAt: number
	photos: ContributionPhoto[]
}

export interface ContributeStatus {
	available: boolean
	enabled: boolean
	expired: boolean
	url: string | null
	expiresAt: number | null
	maxPending: number
	hasPassword: boolean
	pending: PendingContribution[]
	pendingCount: number
	limits: {
		defaultDays: number
		maxDays: number
		defaultMaxPending: number
		maxMaxPending: number
	}
}

/**
 * @param id capsule id
 */
function base(id: number): string {
	return generateOcsUrl('/apps/chronos/api/v1/capsules/{id}', { id }) + '/contribute'
}

/**
 * @param response OCS envelope
 * @param response.data body of the response
 * @param response.data.ocs
 * @param response.data.ocs.data
 */
function unwrap<T>(response: { data: { ocs: { data: T } } }): T {
	return response.data.ocs.data
}

export const contributeApi = {
	async status(id: number): Promise<ContributeStatus> {
		return unwrap(await axios.get(base(id)))
	},

	/**
	 * @param id capsule id
	 * @param settings password: undefined keeps it, '' removes it
	 * @param settings.password new password
	 * @param settings.days lifetime of the link in days
	 * @param settings.maxPending most memories waiting for review
	 */
	async enable(id: number, settings: { password?: string, days?: number, maxPending?: number } = {}): Promise<ContributeStatus> {
		return unwrap(await axios.post(base(id), settings))
	},

	async disable(id: number): Promise<ContributeStatus> {
		return unwrap(await axios.delete(base(id)))
	},

	async approve(id: number, contributionId: number): Promise<{ photos: number, letter: boolean }> {
		return unwrap(await axios.post(generateOcsUrl('/apps/chronos/api/v1/capsules/{id}/contributions/{cid}/approve', { id, cid: contributionId })))
	},

	async reject(id: number, contributionId: number): Promise<void> {
		await axios.post(generateOcsUrl('/apps/chronos/api/v1/capsules/{id}/contributions/{cid}/reject', { id, cid: contributionId }))
	},
}
