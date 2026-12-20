/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AxiosInstance } from '@nextcloud/axios'
import type {
	Capabilities,
	CapsuleDetail,
	CapsuleEchoes,
	CapsuleSummary,
	MediaItem,
	MusicTrack,
	Person,
	Project,
	PublicInfo,
	PublicUnlock,
} from '@/types'

import axios from '@nextcloud/axios'
import { confirmPassword } from '@nextcloud/password-confirmation'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'
import { t } from '@/i18n'

const client: AxiosInstance = axios

/**
 * Turns server errors into readable messages: Chronos returns
 * `{ error: '...' }` (inside OCS data or as plain JSON).
 */
client.interceptors.response.use(undefined, (error) => {
	const data = error?.response?.data
	const message = data?.ocs?.data?.error ?? data?.error ?? data?.ocs?.meta?.message ?? data?.message
	if (typeof message === 'string' && message.trim() !== '') {
		const wrapped = new Error(t(message.trim()))
		;(wrapped as Error & { status?: number }).status = error?.response?.status
		return Promise.reject(wrapped)
	}
	if (error?.response?.status === 403) {
		return Promise.reject(new Error(t('This capsule is still sealed')))
	}
	return Promise.reject(error)
})

/**
 *
 * @param response axios response
 * @param response.data body: OCS envelope or plain JSON
 */
function unwrap<T>(response: { data: { ocs?: { data?: T } } | T }): T {
	// OCS controllers wrap the payload, plain controllers (public pages) do not.
	const body = response.data as { ocs?: { data?: T } } | T | undefined
	const data = body && typeof body === 'object' && 'ocs' in body ? (body as { ocs?: { data?: T } }).ocs?.data : body as T
	if (data === undefined || data === null || (data as unknown) === '') {
		throw new Error('Unexpected OCS response')
	}
	return data as T
}

const base = (path: string): string => generateOcsUrl('/apps/chronos/api/v1' + path)

export const api = {
	async capabilities(): Promise<Capabilities> {
		return unwrap<Capabilities>(await client.get(base('/capabilities')))
	},

	async settings(): Promise<{ user: Record<string, unknown>, admin: Record<string, unknown> }> {
		return unwrap(await client.get(base('/settings')))
	},

	async saveSettings(payload: Record<string, unknown>): Promise<Record<string, unknown>> {
		return unwrap(await client.post(base('/settings'), payload))
	},

	async indexStatus(): Promise<Record<string, unknown>> {
		return unwrap(await client.get(base('/index/status')))
	},

	async rebuildIndex(): Promise<Record<string, unknown>> {
		return unwrap(await client.post(base('/index/rebuild')))
	},

	async saveIndexFolders(folders: string[]): Promise<Record<string, unknown>> {
		return unwrap(await client.put(base('/index/folders'), { folders }))
	},

	async albums(): Promise<{
		stats: Record<string, number>
		years: Array<{ year: number, count: number }>
		folders: Array<{ path: string, count: number }>
		favorites: number
		memories: boolean
		recognize: boolean
	}> {
		return unwrap(await client.get(base('/albums')))
	},

	async people(): Promise<{ available: boolean, people: Person[] }> {
		return unwrap(await client.get(base('/people')))
	},

	async contacts(): Promise<{ available: boolean, birthdays: Array<Record<string, unknown>> }> {
		return unwrap(await client.get(base('/contacts')))
	},

	async tracks(): Promise<{ tracks: MusicTrack[] }> {
		return unwrap(await client.get(base('/music')))
	},

	async highlights(): Promise<{ reel: MediaItem[], onThisDay: MediaItem[] }> {
		return unwrap(await client.get(base('/media/highlights')))
	},

	async candidates(params: Record<string, string | number | boolean | undefined>): Promise<{ items: MediaItem[], hasMore: boolean }> {
		return unwrap(await client.get(base('/media/candidates'), { params }))
	},

	async projects(type?: 'film' | 'timelapse'): Promise<{ projects: Project[] }> {
		return unwrap(await client.get(base('/projects'), { params: type ? { type } : {} }))
	},

	async createProject(payload: Record<string, unknown>): Promise<Project> {
		return unwrap(await client.post(base('/projects'), payload))
	},

	async project(id: number): Promise<Project> {
		return unwrap(await client.get(base('/projects/' + id)))
	},

	async updateProject(id: number, payload: Record<string, unknown>): Promise<Project> {
		return unwrap(await client.put(base('/projects/' + id), payload))
	},

	async deleteProject(id: number): Promise<{ deleted: boolean }> {
		return unwrap(await client.delete(base('/projects/' + id)))
	},

	async renderProject(id: number): Promise<Project> {
		return unwrap(await client.post(base('/projects/' + id + '/render')))
	},

	async projectProgress(id: number): Promise<{ id: number, status: string, progress: number, outputFileId: number | null, error: string | null }> {
		return unwrap(await client.get(base('/projects/' + id + '/progress')))
	},

	async cancelProject(id: number): Promise<Project> {
		return unwrap(await client.post(base('/projects/' + id + '/cancel')))
	},

	async rescueProject(id: number): Promise<Project> {
		return unwrap(await client.post(base('/projects/' + id + '/rescue')))
	},

	async capsules(role: 'all' | 'owner' | 'incoming' = 'all'): Promise<{ own: CapsuleSummary[], incoming: CapsuleSummary[] }> {
		return unwrap(await client.get(base('/capsules'), { params: { role } }))
	},

	async createCapsule(payload: Record<string, unknown>): Promise<CapsuleSummary> {
		return unwrap(await client.post(base('/capsules'), payload))
	},

	async capsule(id: number): Promise<CapsuleDetail> {
		return unwrap(await client.get(base('/capsules/' + id)))
	},

	async updateCapsule(id: number, payload: Record<string, unknown>): Promise<CapsuleSummary> {
		return unwrap(await client.patch(base('/capsules/' + id), payload))
	},

	async deleteCapsule(id: number): Promise<{ deleted: boolean }> {
		return unwrap(await client.delete(base('/capsules/' + id)))
	},

	async addCapsuleFile(id: number, fileId: number, kind?: string): Promise<Record<string, unknown>> {
		return unwrap(await client.post(base('/capsules/' + id + '/items'), { fileId, kind }))
	},

	async saveCapsuleLetter(id: number, text: string): Promise<Record<string, unknown>> {
		return unwrap(await client.post(base('/capsules/' + id + '/letter'), { text }))
	},

	async uploadToCapsule(id: number, file: File): Promise<Record<string, unknown>> {
		const form = new FormData()
		form.append('file', file)
		return unwrap(await client.post(base('/capsules/' + id + '/upload'), form, {
			headers: { 'Content-Type': 'multipart/form-data' },
		}))
	},

	async deleteCapsuleItem(id: number, itemId: number): Promise<{ deleted: boolean }> {
		return unwrap(await client.delete(base('/capsules/' + id + '/items/' + itemId)))
	},

	async sealCapsule(id: number): Promise<CapsuleSummary> {
		return unwrap(await client.post(base('/capsules/' + id + '/seal'), { confirm: true }))
	},

	async breakCapsule(id: number): Promise<CapsuleSummary> {
		// The server requires a recent password confirmation for breaking a seal.
		await confirmPassword()
		return unwrap(await client.post(base('/capsules/' + id + '/break'), { confirm: true }))
	},

	async openCapsule(id: number): Promise<CapsuleDetail> {
		return unwrap(await client.get(base('/capsules/' + id + '/open')))
	},

	async capsuleEchoes(id: number): Promise<CapsuleEchoes> {
		return unwrap(await client.get(base('/capsules/' + id + '/echoes')))
	},

	async adoptCapsule(id: number): Promise<{ path: string, files: number }> {
		return unwrap(await client.post(base('/capsules/' + id + '/adopt')))
	},

	async createCapsuleLink(id: number, payload: { password?: string, email?: string, label?: string }): Promise<{ token: string, url: string, recipientId: number }> {
		return unwrap(await client.post(base('/capsules/' + id + '/link'), payload))
	},

	async revokeCapsuleLink(id: number, recipientId: number): Promise<{ revoked: boolean }> {
		return unwrap(await client.delete(base('/capsules/' + id + '/link/' + recipientId)))
	},

	async publicInfo(token: string): Promise<PublicInfo> {
		return unwrap(await client.get(base('/public/' + encodeURIComponent(token))))
	},

	async publicUnlock(token: string, password?: string): Promise<PublicUnlock> {
		return unwrap(await client.post(base('/public/' + encodeURIComponent(token) + '/unlock'), { password }))
	},
}

/**
 *
 * @param fileId
 * @param width
 * @param height
 */
export function frameUrl(fileId: number, width = 960, height = 540): string {
	return generateUrl('/apps/chronos/api/stream/' + fileId + '/frame') + `?width=${width}&height=${height}`
}

/**
 *
 * @param fileId
 */
export function fileUrl(fileId: number): string {
	return generateUrl('/apps/chronos/api/stream/' + fileId)
}

/**
 *
 * @param file
 */
export function musicUrl(file: string): string {
	return generateUrl('/apps/chronos/api/stream/music/' + encodeURIComponent(file))
}
