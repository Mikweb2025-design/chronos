/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Pure helpers for the "collect memories" pages. The server enforces the same
 * limits; these only give the contributor an early, friendly answer.
 */

export interface ContributeLimits {
	name: number
	text: number
	files: number
	fileBytes: number
}

export const DEFAULT_LIMITS: ContributeLimits = {
	name: 60,
	text: 2000,
	files: 5,
	fileBytes: 15 * 1024 * 1024,
}

export const ACCEPTED_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/heic', 'image/heif']
export const ACCEPT_ATTRIBUTE = '.jpg,.jpeg,.png,.webp,.gif,.heic,.heif,image/jpeg,image/png,image/webp,image/gif,image/heic,image/heif'

export type PhotoProblem = 'too_many' | 'too_large' | 'not_image' | 'duplicate'

export interface PickedFile {
	name: string
	size: number
	type: string
}

export interface PickResult<T extends PickedFile> {
	accepted: T[]
	problems: Array<{ name: string, problem: PhotoProblem }>
}

/**
 * Browsers often report no type for HEIC; fall back to the extension.
 *
 * @param file name and type of the picked file
 */
export function looksLikeImage(file: PickedFile): boolean {
	if (ACCEPTED_TYPES.includes(file.type.toLowerCase())) {
		return true
	}
	return file.type === '' && /\.(jpe?g|png|webp|gif|heic|heif)$/i.test(file.name)
}

/**
 * Adds newly picked files to the ones already chosen and says what was left out.
 * This is a convenience check only; the server sniffs the real content.
 *
 * @param current files chosen so far
 * @param picked files from the file input
 * @param limits maximum count and size
 */
export function pickPhotos<T extends PickedFile>(current: T[], picked: T[], limits: ContributeLimits = DEFAULT_LIMITS): PickResult<T> {
	const accepted = [...current]
	const problems: PickResult<T>['problems'] = []
	for (const file of picked) {
		if (!looksLikeImage(file)) {
			problems.push({ name: file.name, problem: 'not_image' })
		} else if (file.size > limits.fileBytes) {
			problems.push({ name: file.name, problem: 'too_large' })
		} else if (accepted.some((f) => f.name === file.name && f.size === file.size)) {
			problems.push({ name: file.name, problem: 'duplicate' })
		} else if (accepted.length >= limits.files) {
			problems.push({ name: file.name, problem: 'too_many' })
		} else {
			accepted.push(file)
		}
	}
	return { accepted, problems }
}

/**
 * @param bytes size in bytes
 */
export function formatBytes(bytes: number): string {
	if (bytes < 1024) {
		return `${bytes} B`
	}
	if (bytes < 1024 * 1024) {
		return `${Math.round(bytes / 1024)} KB`
	}
	return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

/**
 * Characters left in a text field, counted like the server does (code points).
 *
 * @param value current text
 * @param max maximum length
 */
export function charsLeft(value: string, max: number): number {
	return max - Array.from(value).length
}

/**
 * Server error code -> English source string (translated by the caller).
 */
export const ERROR_MESSAGES: Record<string, string> = {
	name_required: 'Please tell us your name.',
	name_too_long: 'The name is too long.',
	text_too_long: 'The message is too long.',
	empty: 'Write a message or add a photo.',
	too_many_files: 'You can add up to 5 photos.',
	file_too_large: 'A photo is larger than 15 MB.',
	not_image: 'Only photos can be added (JPEG, PNG, WebP, GIF, HEIC).',
	image_too_big: 'A photo has too many pixels. Please choose a smaller one.',
	full: 'This memory box is full for now. Please tell the person who invited you.',
	quota: 'The memory box cannot take more photos right now. Please tell the person who invited you.',
	password: 'That password does not match.',
	unavailable: 'This link is no longer available.',
	upload: 'The upload did not work. Please try again.',
	network: 'No connection. Your message is still here, please try again.',
	rate: 'Too many attempts right now. Please wait a few minutes and try again.',
}

/**
 * @param code machine code sent by the server
 */
export function errorSource(code: string | undefined): string {
	return ERROR_MESSAGES[code ?? ''] ?? ERROR_MESSAGES.upload
}
