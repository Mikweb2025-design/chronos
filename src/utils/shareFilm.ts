/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export type ShareState = 'active' | 'expired' | 'revoked' | 'exhausted'

export interface ShareLink {
	id: number
	url: string | null
	state: ShareState
	createdAt: number
	expiresAt: number
	maxViews: number
	views: number
	lastViewAt: number
	hasPassword: boolean
}

export interface ShareList {
	links: ShareLink[]
	activeTotal: number
	limit: number
	shareable: boolean
}

export const EXPIRY_CHOICES = [1, 7, 30, 0] as const
export const DEFAULT_EXPIRY_DAYS = 7

/**
 * @param value text of the "limit of visits" field; empty or invalid means no limit
 */
export function parseMaxViews(value: string): number | null {
	const number = Math.floor(Number(String(value).trim()))
	if (!Number.isFinite(number) || number <= 0) {
		return null
	}
	return Math.min(number, 100000)
}

/**
 * Which links are worth showing first: usable ones, newest first.
 *
 * @param links links of one film
 */
export function sortLinks(links: ShareLink[]): ShareLink[] {
	return [...links].sort((a, b) => {
		const rank = (link: ShareLink): number => (link.state === 'active' ? 0 : 1)
		return rank(a) - rank(b) || b.createdAt - a.createdAt
	})
}

/**
 * Whether the viewer may still be told the address (dead links have none).
 *
 * @param link a link of the list
 */
export function canCopy(link: ShareLink): boolean {
	return link.state === 'active' && typeof link.url === 'string' && link.url !== ''
}

/**
 * A film can be shared once it is rendered as a video the browser plays.
 *
 * @param project the film
 * @param project.status render status
 * @param project.outputFileId rendered file, if any
 * @param project.outputFormat container of the rendered file
 */
export function isShareable(project: { status: string, outputFileId: number | null, outputFormat: string }): boolean {
	return project.status === 'done' && project.outputFileId !== null && (project.outputFormat === 'mp4' || project.outputFormat === 'webm')
}
