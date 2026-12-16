/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Overlay, Storyboard } from '@/types'

/** Pure helpers for the film editor. They never mutate their input. */

export const MIN_CLIP_MS = 1000
export const MAX_CLIP_MS = 15000
export const DURATION_STEP_MS = 500
export const HISTORY_LIMIT = 50
export const CHAPTER_OFFSET_MS = 200
const TITLE_DURATION_MS = 2800
const CREDITS_DURATION_MS = 3200

/**
 * @param at time to look up
 * @param starts old clip starts
 * @param ends old clip ends
 */
function findOwner(at: number, starts: number[], ends: number[]): number {
	for (let i = 0; i < starts.length; i++) {
		if (at >= starts[i] && at < ends[i]) {
			return i
		}
	}
	return -1
}

/**
 * @param storyboard the storyboard
 */
export function totalMs(storyboard: Storyboard): number {
	return storyboard.clips.reduce((sum, clip) => sum + clip.durationMs, 0)
}

/**
 * Moves one clip to a new position.
 *
 * @param storyboard the storyboard
 * @param from index of the clip
 * @param to target index (clamped)
 */
export function moveClip(storyboard: Storyboard, from: number, to: number): Storyboard {
	const count = storyboard.clips.length
	if (from < 0 || from >= count) {
		return storyboard
	}
	const target = Math.max(0, Math.min(count - 1, to))
	if (target === from) {
		return storyboard
	}
	const clips = storyboard.clips.slice()
	const [moved] = clips.splice(from, 1)
	clips.splice(target, 0, moved)
	return retimeKeepingOverlays(storyboard, clips)
}

/**
 * @param storyboard the storyboard
 * @param index clip to drop; the last clip cannot be removed
 */
export function removeClip(storyboard: Storyboard, index: number): Storyboard {
	if (storyboard.clips.length <= 1 || index < 0 || index >= storyboard.clips.length) {
		return storyboard
	}
	const owner = storyboard.clips[index]
	const clips = storyboard.clips.filter((_, i) => i !== index)
	const overlays = storyboard.overlays.filter((overlay) => {
		// a chapter label that sat on the removed clip goes with it
		return !(overlay.type === 'chapter' && overlay.startMs >= owner.startMs && overlay.startMs < owner.startMs + owner.durationMs)
	})
	return retimeKeepingOverlays({ ...storyboard, overlays }, clips)
}

/**
 * @param storyboard the storyboard
 * @param index clip index
 * @param durationMs wanted duration, clamped to MIN..MAX
 */
export function setClipDuration(storyboard: Storyboard, index: number, durationMs: number): Storyboard {
	if (index < 0 || index >= storyboard.clips.length) {
		return storyboard
	}
	const value = Math.round(Math.max(MIN_CLIP_MS, Math.min(MAX_CLIP_MS, durationMs)))
	if (value === storyboard.clips[index].durationMs) {
		return storyboard
	}
	const clips = storyboard.clips.map((clip, i) => (i === index ? { ...clip, durationMs: value } : clip))
	return retimeKeepingOverlays(storyboard, clips)
}

/**
 * @param storyboard the storyboard
 * @param index clip index
 * @param deltaMs change in ms (use DURATION_STEP_MS multiples)
 */
export function nudgeClipDuration(storyboard: Storyboard, index: number, deltaMs: number): Storyboard {
	const clip = storyboard.clips[index]
	return clip ? setClipDuration(storyboard, index, clip.durationMs + deltaMs) : storyboard
}

/**
 * Chapter overlays are re-anchored against the old clip positions, so retime
 * is called with the old storyboard's clip timing.
 *
 * @param before storyboard with the old clip timing
 * @param clips the new clip order
 */
function retimeKeepingOverlays(before: Storyboard, clips: Storyboard['clips']): Storyboard {
	const oldClips = before.clips
	const owners = before.overlays.map((overlay) => findOwner(
		overlay.startMs,
		oldClips.map((c) => c.startMs),
		oldClips.map((c) => c.startMs + c.durationMs),
	))
	let cursor = 0
	const startById = new Map<string, number>()
	const retimed = clips.map((clip, index) => {
		const next = { ...clip, startMs: cursor }
		if (index === 0) {
			next.transitionIn = { type: 'cut', durationMs: 0 }
		}
		startById.set(clip.id, cursor)
		cursor += clip.durationMs
		return next
	})
	const total = cursor
	const overlays: Overlay[] = []
	before.overlays.forEach((overlay, i) => {
		if (overlay.type === 'chapter') {
			const ownerClip = owners[i] === -1 ? undefined : oldClips[owners[i]]
			const start = ownerClip ? startById.get(ownerClip.id) : undefined
			if (start === undefined) {
				return // the clip is gone
			}
			overlays.push({ ...overlay, startMs: start + CHAPTER_OFFSET_MS })
		} else if (overlay.type === 'credits') {
			overlays.push({ ...overlay, startMs: Math.max(0, total - overlay.durationMs) })
		} else if (overlay.startMs < total) {
			overlays.push(overlay)
		}
	})
	return { ...before, clips: retimed, overlays }
}

/**
 * Text of the opening title card ('' when there is none).
 *
 * @param storyboard the storyboard
 */
export function titleText(storyboard: Storyboard): string {
	return storyboard.overlays.find((overlay) => overlay.type === 'title')?.text ?? ''
}

/**
 * Sets the title card (and the matching credits line). An empty text removes
 * both cards.
 *
 * @param storyboard the storyboard
 * @param text new title
 */
export function setTitle(storyboard: Storyboard, text: string): Storyboard {
	const value = text.slice(0, 240)
	if (value === titleText(storyboard)) {
		return storyboard
	}
	const total = totalMs(storyboard)
	const hasTitle = storyboard.overlays.some((overlay) => overlay.type === 'title')
	let overlays: Overlay[]
	if (value.trim() === '') {
		overlays = storyboard.overlays.filter((overlay) => overlay.type !== 'title' && overlay.type !== 'credits')
	} else if (hasTitle) {
		overlays = storyboard.overlays.map((overlay) => (overlay.type === 'title' || overlay.type === 'credits' ? { ...overlay, text: value } : overlay))
	} else {
		overlays = [
			{ type: 'title', text: value, subtitle: '', startMs: 0, durationMs: TITLE_DURATION_MS, anim: 'letterRise' },
			...storyboard.overlays,
			{ type: 'credits', text: value, subtitle: '', startMs: Math.max(0, total - CREDITS_DURATION_MS), durationMs: CREDITS_DURATION_MS, anim: 'fade' },
		]
	}
	return { ...storyboard, overlays }
}

/**
 * @param storyboard the storyboard
 * @param trackId a track id, or null / '' for no music
 */
export function setMusic(storyboard: Storyboard, trackId: string | null): Storyboard {
	if (!trackId) {
		return storyboard.music === null ? storyboard : { ...storyboard, music: null }
	}
	if (storyboard.music?.trackId === trackId) {
		return storyboard
	}
	return { ...storyboard, music: { trackId, startMs: 0, gainDb: storyboard.music?.gainDb ?? -3 } }
}

/** Undo / redo with a bounded history of immutable snapshots. */
export class History<T> {
	private past: T[] = []
	private future: T[] = []
	private present: T

	constructor(initial: T, private limit = HISTORY_LIMIT) {
		this.present = initial
	}

	get value(): T {
		return this.present
	}

	get canUndo(): boolean {
		return this.past.length > 0
	}

	get canRedo(): boolean {
		return this.future.length > 0
	}

	get undoDepth(): number {
		return this.past.length
	}

	/**
	 * Records a new state. Returns false (and records nothing) when the state is
	 * the same object as the current one.
	 *
	 * @param next new state
	 */
	push(next: T): boolean {
		if (next === this.present) {
			return false
		}
		this.past.push(this.present)
		if (this.past.length > this.limit) {
			this.past.shift()
		}
		this.present = next
		this.future = []
		return true
	}

	undo(): T {
		const previous = this.past.pop()
		if (previous !== undefined) {
			this.future.push(this.present)
			this.present = previous
		}
		return this.present
	}

	redo(): T {
		const next = this.future.pop()
		if (next !== undefined) {
			this.past.push(this.present)
			this.present = next
		}
		return this.present
	}

	reset(initial: T): void {
		this.past = []
		this.future = []
		this.present = initial
	}
}

/**
 * Formats a duration like 4.5 s.
 *
 * @param ms milliseconds
 */
export function seconds(ms: number): string {
	return (Math.round(ms / 100) / 10).toString()
}
