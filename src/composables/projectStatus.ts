/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@/i18n'

/**
 * Human label for a film/timelapse project status.
 *
 * @param status raw status from the server
 */
export function projectStatusLabel(status: string): string {
	switch (status) {
		case 'done':
			return t('Rendered')
		case 'queued':
			return t('Queued')
		case 'rendering':
			return t('Rendering…')
		case 'failed':
			return t('Failed')
		default:
			return t('Preview only')
	}
}
