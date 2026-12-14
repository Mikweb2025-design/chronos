/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare module '@nextcloud/password-confirmation' {
	export function confirmPassword(): Promise<void>
	export function isPasswordConfirmationRequired(mode?: unknown): boolean
}
