/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Clip, Storyboard } from '@/types'

import { describe, expect, it } from 'vitest'
import {
	History,
	MAX_CLIP_MS,
	MIN_CLIP_MS,
	moveClip,
	nudgeClipDuration,
	removeClip,
	setClipDuration,
	setMusic,
	setTitle,
	titleText,
	totalMs,
} from './filmEditor.ts'

/**
 * @param id clip id
 * @param fileId file id
 * @param startMs start
 * @param durationMs duration
 */
function clip(id: string, fileId: number, startMs: number, durationMs = 3000): Clip {
	return {
		id,
		fileId,
		kind: 'image',
		startMs,
		durationMs,
		motion: { type: 'kenburns', from: { x: 0.5, y: 0.5, scale: 1 }, to: { x: 0.5, y: 0.5, scale: 1.1 }, ease: 'easeInOutSine' },
		focus: { x: 0.5, y: 0.5 },
		transitionIn: { type: 'crossfade', durationMs: 600 },
		video: null,
		alt: '',
	}
}

/**
 *
 */
function board(): Storyboard {
	return {
		version: 1,
		canvas: { w: 1920, h: 1080, fps: 30 },
		style: 'cinema',
		music: { trackId: 'golden-hour', startMs: 0, gainDb: -3 },
		clips: [clip('c0', 1, 0), clip('c1', 2, 3000), clip('c2', 3, 6000)],
		overlays: [
			{ type: 'title', text: '2025', subtitle: '', startMs: 0, durationMs: 2800, anim: 'letterRise' },
			{ type: 'chapter', text: 'May', startMs: 3200, durationMs: 1800, anim: 'fadeSlide' },
			{ type: 'credits', text: '2025', subtitle: 'x', startMs: 5800, durationMs: 3200, anim: 'fade' },
		],
		grade: { lut: null, grain: 0, vignette: 0.1, warmth: 0 },
	}
}

describe('moveClip', () => {
	it('reorders and retimes without gaps', () => {
		const out = moveClip(board(), 2, 0)
		expect(out.clips.map((c) => c.fileId)).toEqual([3, 1, 2])
		expect(out.clips.map((c) => c.startMs)).toEqual([0, 3000, 6000])
		expect(out.clips[0].transitionIn).toEqual({ type: 'cut', durationMs: 0 })
	})

	it('does not mutate the input and ignores no-ops', () => {
		const original = board()
		const snapshot = JSON.stringify(original)
		moveClip(original, 0, 2)
		expect(JSON.stringify(original)).toBe(snapshot)
		expect(moveClip(original, 1, 1)).toBe(original)
		expect(moveClip(original, 9, 0)).toBe(original)
	})

	it('clamps the target and keeps the chapter with its clip', () => {
		const out = moveClip(board(), 1, 99)
		expect(out.clips.map((c) => c.fileId)).toEqual([1, 3, 2])
		const chapter = out.overlays.find((o) => o.type === 'chapter')
		expect(chapter?.startMs).toBe(out.clips[2].startMs + 200)
	})
})

describe('removeClip', () => {
	it('drops the clip, its chapter and closes the gap', () => {
		const out = removeClip(board(), 1)
		expect(out.clips.map((c) => c.fileId)).toEqual([1, 3])
		expect(out.clips[1].startMs).toBe(3000)
		expect(out.overlays.some((o) => o.type === 'chapter')).toBe(false)
		expect(totalMs(out)).toBe(6000)
	})

	it('keeps the credits at the end', () => {
		const out = removeClip(board(), 0)
		expect(out.overlays.find((o) => o.type === 'credits')?.startMs).toBe(6000 - 3200)
	})

	it('never removes the last clip', () => {
		let sb = removeClip(board(), 0)
		sb = removeClip(sb, 0)
		expect(removeClip(sb, 0)).toBe(sb)
		expect(sb.clips).toHaveLength(1)
	})
})

describe('clip duration', () => {
	it('sets and shifts the following clips', () => {
		const out = setClipDuration(board(), 0, 5000)
		expect(out.clips.map((c) => c.startMs)).toEqual([0, 5000, 8000])
	})

	it('clamps to the sane range', () => {
		expect(setClipDuration(board(), 0, 10).clips[0].durationMs).toBe(MIN_CLIP_MS)
		expect(setClipDuration(board(), 0, 10 ** 9).clips[0].durationMs).toBe(MAX_CLIP_MS)
	})

	it('nudges by a step and is a no-op at the limit', () => {
		expect(nudgeClipDuration(board(), 1, 500).clips[1].durationMs).toBe(3500)
		const atMin = setClipDuration(board(), 1, MIN_CLIP_MS)
		expect(nudgeClipDuration(atMin, 1, -500)).toBe(atMin)
	})

	it('moves chapters along with their clip when an earlier clip grows', () => {
		const out = setClipDuration(board(), 0, 4000)
		expect(out.overlays.find((o) => o.type === 'chapter')?.startMs).toBe(4200)
	})
})

describe('title and music', () => {
	it('edits title and credits together', () => {
		const out = setTitle(board(), 'Summer')
		expect(titleText(out)).toBe('Summer')
		expect(out.overlays.find((o) => o.type === 'credits')?.text).toBe('Summer')
	})

	it('adds a title card when there is none, removes it when emptied', () => {
		const bare = { ...board(), overlays: [] }
		const added = setTitle(bare, 'Hi')
		expect(added.overlays.map((o) => o.type)).toEqual(['title', 'credits'])
		expect(setTitle(added, '  ').overlays).toEqual([])
	})

	it('swaps and mutes music, keeping the gain', () => {
		const sb = { ...board(), music: { trackId: 'a', startMs: 0, gainDb: -9 } }
		expect(setMusic(sb, 'b').music).toEqual({ trackId: 'b', startMs: 0, gainDb: -9 })
		expect(setMusic(sb, null).music).toBeNull()
		expect(setMusic(sb, 'a')).toBe(sb)
	})
})

describe('History', () => {
	it('undoes and redoes', () => {
		const h = new History(board())
		const a = moveClip(h.value, 0, 2)
		h.push(a)
		const b = removeClip(a, 0)
		h.push(b)
		expect(h.undo()).toBe(a)
		expect(h.canRedo).toBe(true)
		expect(h.redo()).toBe(b)
		expect(h.undo()).toBe(a)
		h.push(setTitle(a, 'x'))
		expect(h.canRedo).toBe(false)
	})

	it('keeps at least 20 steps', () => {
		const h = new History(0)
		for (let i = 1; i <= 60; i++) {
			h.push(i)
		}
		expect(h.undoDepth).toBeGreaterThanOrEqual(20)
		for (let i = 0; i < 60; i++) {
			h.undo()
		}
		expect(h.value).toBeLessThan(60)
		expect(h.canUndo).toBe(false)
	})

	it('ignores pushing the identical state', () => {
		const sb = board()
		const h = new History(sb)
		expect(h.push(sb)).toBe(false)
		expect(h.canUndo).toBe(false)
	})
})
