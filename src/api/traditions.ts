/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Project } from '@/types'
import type { TraditionState } from '@/utils/traditions'

import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

const base = (path = ''): string => generateOcsUrl('/apps/chronos/api/v1/traditions' + path)

export const traditionsApi = {
	async show(): Promise<TraditionState> {
		return (await axios.get(base())).data.ocs.data
	},

	async hide(id: number): Promise<void> {
		await axios.post(base('/' + id + '/hide'))
	},

	async restore(): Promise<void> {
		await axios.post(base('/restore'))
	},

	async rename(id: number, name: string): Promise<string> {
		return (await axios.put(base('/' + id + '/name'), { name })).data.ocs.data.name
	},

	async film(id: number, title: string, locale: string): Promise<Project> {
		return (await axios.post(base('/' + id + '/film'), { title, locale })).data.ocs.data
	},
}
