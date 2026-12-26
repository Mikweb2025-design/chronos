/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Project } from '@/types'
import type { DayState } from '@/utils/oneday'

import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

const base = (path = ''): string => generateOcsUrl('/apps/chronos/api/v1/oneday' + path)

export const oneDayApi = {
	async show(seed: number): Promise<DayState> {
		return (await axios.get(base(), { params: { seed } })).data.ocs.data
	},

	async film(seed: number, title: string, locale: string): Promise<Project> {
		return (await axios.post(base('/film'), { seed, title, locale })).data.ocs.data
	},
}
