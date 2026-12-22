/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Align, FaceBox } from '@/utils/thennow'

import axios from '@nextcloud/axios'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'

export interface ThenNowStop {
	fileId: number
	/** 'YYYY-MM-DD', the calendar date at the place */
	date: string
	/** the date equals the file date, so it may not come from the camera */
	fileDated: boolean
	face: FaceBox | null
}

export interface ThenNowItem {
	kind: 'place' | 'person' | 'own'
	person: { id: number, name: string } | null
	then: number
	now: number
	view: '' | 'similar' | 'close'
	season: '' | 'same' | 'opposite'
	stops: ThenNowStop[]
}

export interface ThenNowState {
	items: ThenNowItem[]
	align: Record<string, Align>
	photos: number
	located: number
	places: number
	people: number
	pending: number
	dismissed: number
}

export interface ThenNowDecision {
	scope: 'pair' | 'place' | 'person' | 'own'
	a: number
	b: number
	person: number
}

const url = (path = ''): string => generateOcsUrl('/apps/chronos/api/v1/thennow' + path)

export const thenNowApi = {
	async show(): Promise<ThenNowState> {
		return (await axios.get(url())).data.ocs.data
	},

	async look(): Promise<{ looked: number, pending: number }> {
		return (await axios.post(url('/look'))).data.ocs.data
	},

	async add(a: number, b: number): Promise<ThenNowItem> {
		return (await axios.post(url('/pairs'), { a, b })).data.ocs.data
	},

	async dismiss(decision: ThenNowDecision): Promise<void> {
		await axios.post(url('/dismiss'), decision)
	},

	async restore(decision?: ThenNowDecision): Promise<void> {
		await axios.post(url('/restore'), decision ?? { scope: 'all' })
	},

	async align(then: number, now: number, align: Align | null): Promise<void> {
		await axios.put(url('/align'), { then, now, ...(align ?? {}) })
	},

	async save(then: number, now: number, image: Blob): Promise<{ fileId: number, path: string }> {
		const form = new FormData()
		form.append('image', image, 'comparison.jpg')
		form.append('then', String(then))
		form.append('now', String(now))
		return (await axios.post(url('/save'), form)).data.ocs.data
	},
}

/**
 * The whole photo (not cropped), scaled to fit a square of `size` pixels.
 *
 * @param fileId
 * @param size
 */
export function photoUrl(fileId: number, size: number): string {
	return generateUrl('/apps/chronos/api/stream/' + fileId + '/frame') + `?width=${size}&height=${size}&crop=0`
}

/**
 * The file in the Files app.
 *
 * @param fileId
 */
export function filesUrl(fileId: number): string {
	return generateUrl('/f/' + fileId)
}
