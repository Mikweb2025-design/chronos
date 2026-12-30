/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Project } from '@/types'
import type { JourneyState } from '@/utils/journeys'

import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

const base = (path = ''): string => generateOcsUrl('/apps/chronos/api/v1/journeys' + path)

export const journeysApi = {
	async show(): Promise<JourneyState> {
		return (await axios.get(base())).data.ocs.data
	},

	async film(id: number, title: string, locale: string): Promise<Project> {
		return (await axios.post(base(`/${id}/film`), { title, locale })).data.ocs.data
	},
}
