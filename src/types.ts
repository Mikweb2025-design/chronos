/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export interface Capabilities {
	ffmpeg: boolean
	exapp: boolean
	recognize: boolean
	memories: boolean
	sodium: boolean
	version: string
	index: Record<string, unknown>
	mediaCount: number
	app: { id: string, version: string }
}

export interface Person {
	clusterId: number
	title: string
	count: number
	coverFileId: number | null
}

export interface MediaItem {
	fileId: number
	kind: 'image' | 'video'
	takenAt: number
	width: number
	height: number
	durationMs: number
	quality: number
	path: string
	favorite: boolean
	lat: number | null
	lon: number | null
}

export interface MusicTrack {
	id: string
	title: string
	bpm: number
	durationMs: number
	license: string
	source: string
	mood: string
	file: string
	/** set for the user's own songs from Files */
	fileId?: number
	path?: string
}

export interface MotionPoint {
	x: number
	y: number
	scale: number
}

export interface Clip {
	id: string
	fileId: number
	kind: 'image' | 'video'
	startMs: number
	durationMs: number
	motion: { type: string, from: MotionPoint, to: MotionPoint, ease: string }
	focus: { x: number, y: number }
	transitionIn: { type: string, durationMs: number }
	video: Record<string, unknown> | null
	alt: string
}

export interface Overlay {
	type: 'title' | 'chapter' | 'credits'
	text: string
	subtitle?: string
	startMs: number
	durationMs: number
	anim: string
}

export interface Storyboard {
	version: number
	canvas: { w: number, h: number, fps: number }
	style: string
	music: { trackId: string, startMs: number, gainDb: number } | null
	clips: Clip[]
	overlays: Overlay[]
	grade: { lut: string | null, grain: number, vignette: number, warmth: number }
	meta?: Record<string, unknown>
}

export interface TimelapseFrame {
	fileId: number
	takenAt: number
	age: string
	label: string
	transform: {
		cropX: number
		cropY: number
		cropW: number
		cropH: number
		scale: number
	}
}

export interface TimelapsePlan {
	version: number
	type: 'timelapse'
	canvas: { w: number, h: number, fps: number }
	frames: TimelapseFrame[]
	holdMs: number
	interval: string
	precise: boolean
	skipped: number
	birthdayTs: number | null
	generatedAt: number
}

export interface Project {
	id: number
	type: 'film' | 'timelapse'
	title: string
	template: string
	params: Record<string, unknown>
	storyboard: Storyboard | TimelapsePlan | null
	status: string
	progress: number
	outputFileId: number | null
	outputFormat: string
	error: string | null
	createdAt: number
	updatedAt: number
}

export interface CapsuleRemaining {
	past: boolean
	seconds: number
	years: number
	months: number
	days: number
}

export interface CapsuleSummary {
	id: number
	title: string
	coverStyle: string
	occasion?: string
	unlockAt: number
	unlockTz: string
	unlockRule: Record<string, unknown> | null
	state: 'draft' | 'sealed' | 'opened' | 'broken'
	sealedAt: number | null
	openedAt: number | null
	createdAt: number
	formatVersion: number
	progress: number
	remaining: CapsuleRemaining
	daysUntilUnlock: number
	role?: 'owner' | 'recipient' | 'public'
	itemCount?: number
	recipients?: CapsuleRecipient[]
}

export interface CapsuleRecipient {
	id: number
	type: string
	email: string | null
	label: string
	token: string | null
	openedAt: number | null
	createdAt: number
}

export interface CapsuleItem {
	id: number
	kind: 'letter' | 'file' | 'audio' | 'video' | 'film'
	name: string
	mime: string
	size: number
	originalFileId: number | null
	sort: number
	downloadUrl?: string
	url?: string
	isLetter?: boolean
	text?: string
}

export interface CapsuleDetail {
	capsule: CapsuleSummary
	items: CapsuleItem[]
	recipients: CapsuleRecipient[]
	editable: boolean
	letter?: { id: number, name: string, text: string | null } | null
}

export interface PublicInfo {
	title: string
	coverStyle: string
	occasion?: string
	owner: string
	unlockAt: number
	state: string
	openable: boolean
	opened: boolean
	requiresPassword: boolean
	label: string
	itemCount: number
}

export type PublicUnlock = CapsuleDetail & { public?: boolean }

export interface EchoItem {
	fileId: number
	kind: 'image' | 'video'
	takenAt: number
}

export interface EchoYear {
	year: number
	count: number
	items: EchoItem[]
}

export interface CapsuleEchoes {
	capsuleId: number
	/** 'ok' only for an opened/broken capsule whose day has come; otherwise 'sealed' or 'not_opened' with no years. */
	status: 'ok' | 'sealed' | 'not_opened'
	unlockAt: number
	month: number
	day: number
	unlockYear: number
	timeZone: string
	years: EchoYear[]
	total: number
}
