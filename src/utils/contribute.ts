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
	videos: number
	videoBytes: number
}

export const DEFAULT_LIMITS: ContributeLimits = {
	name: 60,
	text: 2000,
	files: 5,
	fileBytes: 15 * 1024 * 1024,
	videos: 2,
	videoBytes: 100 * 1024 * 1024,
}

export const ACCEPTED_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/heic', 'image/heif']
export const ACCEPTED_VIDEO_TYPES = ['video/mp4', 'video/webm', 'video/quicktime']
// Wildcards let phone galleries offer both photos and videos in one picker.
// The client whitelist and the server sniff still decide what is accepted.
export const ACCEPT_PHOTO = 'image/*'
export const ACCEPT_VIDEO = 'video/*'
export const ACCEPT_ATTRIBUTE = [ACCEPT_PHOTO, ACCEPT_VIDEO].join(',')

export type MediaProblem = 'too_many_photos' | 'too_many_videos' | 'too_large' | 'not_media' | 'duplicate'

export interface PickedFile {
	name: string
	size: number
	type: string
}

export interface PickResult<T extends PickedFile> {
	accepted: T[]
	problems: Array<{ name: string, problem: MediaProblem, maxBytes?: number }>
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
 * @param file name and type of the picked file
 */
export function looksLikeVideo(file: PickedFile): boolean {
	if (ACCEPTED_VIDEO_TYPES.includes(file.type.toLowerCase())) {
		return true
	}
	return file.type === '' && /\.(mp4|webm|mov)$/i.test(file.name)
}

/**
 * Adds newly picked photos and videos to the ones already chosen and says
 * what was left out. This is a convenience check only; the server sniffs the
 * real content.
 *
 * @param current files chosen so far
 * @param picked files from the file input
 * @param limits maximum counts and sizes
 */
export function pickMedia<T extends PickedFile>(current: T[], picked: T[], limits: ContributeLimits = DEFAULT_LIMITS): PickResult<T> {
	const accepted = [...current]
	const problems: PickResult<T>['problems'] = []
	let photos = accepted.filter((f) => !looksLikeVideo(f)).length
	let videos = accepted.filter((f) => looksLikeVideo(f)).length
	for (const file of picked) {
		const video = looksLikeVideo(file)
		if (!video && !looksLikeImage(file)) {
			problems.push({ name: file.name, problem: 'not_media' })
		} else if (file.size > (video ? limits.videoBytes : limits.fileBytes)) {
			problems.push({ name: file.name, problem: 'too_large', maxBytes: video ? limits.videoBytes : limits.fileBytes })
		} else if (accepted.some((f) => f.name === file.name && f.size === file.size)) {
			problems.push({ name: file.name, problem: 'duplicate' })
		} else if (video && videos >= limits.videos) {
			problems.push({ name: file.name, problem: 'too_many_videos' })
		} else if (!video && photos >= limits.files) {
			problems.push({ name: file.name, problem: 'too_many_photos' })
		} else {
			accepted.push(file)
			if (video) {
				videos++
			} else {
				photos++
			}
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
	empty: 'Write a message or add a photo or video.',
	too_many_files: 'You can add up to 5 photos.',
	too_many_videos: 'You can add up to 2 videos.',
	file_too_large: 'A photo is larger than 15 MB.',
	video_too_large: 'A video is larger than 100 MB.',
	not_image: 'Only photos and videos can be added (JPEG, PNG, WebP, GIF, HEIC, MP4, WebM, MOV).',
	image_too_big: 'A photo has too many pixels. Please choose a smaller one.',
	full: 'This memory box is full for now. Please tell the person who invited you.',
	quota: 'The memory box cannot take more files right now. Please tell the person who invited you.',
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
