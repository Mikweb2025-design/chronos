/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { translate as nextcloudTranslate, translatePlural } from '@nextcloud/l10n'

/**
 * Thin wrapper around the Nextcloud translation helper.
 *
 * Every user facing string in this app goes through `t()`; the l10n files in
 * `l10n/` map the English source text to German and Italian.
 *
 * @param text
 * @param vars
 */
export function t(text: string, vars?: Record<string, string | number | Array<string | number>>): string {
	return fillPercentS(nextcloudTranslate('chronos', text, vars as Record<string, string | number>), vars)
}

/**
 *
 * @param singular
 * @param plural
 * @param count
 * @param vars
 */
export function n(singular: string, plural: string, count: number, vars?: Record<string, string | number | Array<string | number>>): string {
	return fillPercentS(translatePlural('chronos', singular, plural, count, vars as Record<string, string | number>), vars)
}

/**
 * Source strings share the `%s` convention with the PHP side. `@nextcloud/l10n`
 * only fills `{name}` placeholders, so `%s` is filled here from `vars.s`
 * (a single value or a list used in order).
 *
 * @param text translated text
 * @param vars placeholder values
 */
function fillPercentS(text: string, vars?: Record<string, string | number | Array<string | number>>): string {
	if (vars?.s === undefined || !text.includes('%s')) {
		return text
	}
	const values = Array.isArray(vars.s) ? [...vars.s] : [vars.s]
	return text.replace(/%s/g, () => String(values.length > 0 ? values.shift() : ''))
}
