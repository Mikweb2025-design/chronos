/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Project } from '@/types'
import type { WeekDetail, WeeksState } from '@/utils/weeks'

import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

const base = (path = ''): string => generateOcsUrl('/apps/chronos/api/v1/weeks' + path)

export const weeksApi = {
	async show(): Promise<WeeksState> {
		return (await axios.get(base())).data.ocs.data
	},

	async paint(): Promise<{ weeks: Array<[number, string]>, pending: number }> {
		return (await axios.post(base('/paint'))).data.ocs.data
	},

	async week(cell: number): Promise<WeekDetail> {
		return (await axios.get(base('/' + cell))).data.ocs.data
	},

	async birthday(date: string): Promise<void> {
		await axios.put(base('/birthday'), { date })
	},

	async film(cell: number, title: string, locale: string): Promise<Project> {
		return (await axios.post(base('/' + cell + '/film'), { title, locale })).data.ocs.data
	},
}
