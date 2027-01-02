/*!
 * SPDX-FileCopyrightText: 2027 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TapestryBatch, TapestryDetail, TapestryState } from '@/utils/tapestry'

import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

const base = (path = ''): string => generateOcsUrl('/apps/chronos/api/v1/tapestry' + path)

export const tapestryApi = {
	async show(): Promise<TapestryState> {
		return (await axios.get(base())).data.ocs.data
	},

	async weave(): Promise<TapestryBatch> {
		return (await axios.post(base('/weave'))).data.ocs.data
	},

	async week(cell: number): Promise<TapestryDetail> {
		return (await axios.get(base('/' + cell))).data.ocs.data
	},
}
