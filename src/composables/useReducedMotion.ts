/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { readonly, ref } from 'vue'

const query = typeof window !== 'undefined' && window.matchMedia
	? window.matchMedia('(prefers-reduced-motion: reduce)')
	: null

const forced = ref(false)
const systemReduced = ref(query?.matches ?? false)

if (query) {
	query.addEventListener('change', (event) => {
		systemReduced.value = event.matches
	})
}

/**
 * Reduced motion is honoured globally: system preference or the personal
 * setting. When it is on, no element animates, no particle system runs and
 * the film preview jumps between clips instead of zooming.
 */
export function useReducedMotion() {
	return {
		reduced: readonly(systemReduced),
		forced: readonly(forced),
		active(): boolean {
			return systemReduced.value || forced.value
		},
		setForced(value: boolean): void {
			forced.value = value
		},
	}
}
