/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { reactive } from 'vue'

export interface ConfirmRequest {
	title: string
	message: string
	confirmLabel: string
	cancelLabel: string
	danger: boolean
}

interface ConfirmState extends ConfirmRequest {
	open: boolean
	resolve: ((value: boolean) => void) | null
}

export const confirmState = reactive<ConfirmState>({
	open: false,
	title: '',
	message: '',
	confirmLabel: '',
	cancelLabel: '',
	danger: false,
	resolve: null,
})

/**
 * In-app replacement for window.confirm(): resolves true when confirmed.
 *
 * @param request texts and tone of the dialog
 */
export function askConfirm(request: ConfirmRequest): Promise<boolean> {
	confirmState.resolve?.(false)
	Object.assign(confirmState, request, { open: true })
	return new Promise((resolve) => {
		confirmState.resolve = resolve
	})
}

/**
 * Close the dialog with an answer.
 *
 * @param value true for confirm
 */
export function answerConfirm(value: boolean): void {
	const resolve = confirmState.resolve
	confirmState.open = false
	confirmState.resolve = null
	resolve?.(value)
}
