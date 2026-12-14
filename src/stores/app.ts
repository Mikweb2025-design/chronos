/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Capabilities, MusicTrack, Person } from '@/types'

import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { api } from '@/api/client'
import { useReducedMotion } from '@/composables/useReducedMotion'

interface Folder {
	path: string
	count: number
}

export const useAppStore = defineStore('app', () => {
	const caps = ref<Capabilities | null>(null)
	const loading = ref(false)
	const error = ref<string | null>(null)
	const people = ref<Person[]>([])
	const peopleAvailable = ref(false)
	const years = ref<Array<{ year: number, count: number }>>([])
	const folders = ref<Folder[]>([])
	const favorites = ref(0)
	const tracks = ref<MusicTrack[]>([])
	const settings = ref<Record<string, unknown>>({})
	const admin = ref<Record<string, unknown>>({})
	const indexState = ref<Record<string, unknown>>({})
	const mediaCount = ref(0)
	const contactsAvailable = ref(false)
	const birthdays = ref<Array<Record<string, unknown>>>([])
	const reduceMotion = useReducedMotion()

	const ready = computed(() => caps.value !== null)

	/**
	 *
	 */
	async function load(): Promise<void> {
		loading.value = true
		error.value = null
		try {
			const [capabilities, preferences] = await Promise.all([
				api.capabilities(),
				api.settings(),
			])
			caps.value = capabilities
			indexState.value = capabilities.index ?? {}
			mediaCount.value = capabilities.mediaCount
			settings.value = preferences.user
			admin.value = preferences.admin
			reduceMotion.setForced(Boolean(preferences.user.reduceEffects))
		} catch (e) {
			error.value = e instanceof Error ? e.message : String(e)
		} finally {
			loading.value = false
		}
	}

	/**
	 *
	 */
	async function loadPickers(): Promise<void> {
		const [albums, peopleResult, tracksResult, contacts] = await Promise.allSettled([
			api.albums(),
			api.people(),
			api.tracks(),
			api.contacts(),
		])
		if (albums.status === 'fulfilled') {
			years.value = albums.value.years
			folders.value = albums.value.folders
			favorites.value = albums.value.favorites
		}
		if (peopleResult.status === 'fulfilled') {
			people.value = peopleResult.value.people
			peopleAvailable.value = peopleResult.value.available
		}
		if (tracksResult.status === 'fulfilled') {
			tracks.value = tracksResult.value.tracks
		}
		if (contacts.status === 'fulfilled') {
			contactsAvailable.value = contacts.value.available
			birthdays.value = contacts.value.birthdays
		}
	}

	/**
	 * Apply an index status (from /index/status or a rebuild/folders call).
	 *
	 * @param status raw status; may wrap the state in `state`
	 */
	function applyStatus(status: Record<string, unknown>): void {
		const state = (status.state && typeof status.state === 'object' ? status.state : status) as Record<string, unknown>
		indexState.value = { ...state, queued: Boolean(status.queued) }
		if (typeof state.media === 'number') {
			mediaCount.value = state.media
		}
	}

	/**
	 * Index now (a few seconds inline, the rest in the background).
	 */
	async function rebuildIndex(): Promise<void> {
		applyStatus(await api.rebuildIndex())
		await loadPickers()
	}

	/**
	 * Choose the folders the index walks; empty means the whole home folder.
	 *
	 * @param list folder paths relative to the user's home
	 */
	async function saveIndexFolders(list: string[]): Promise<void> {
		applyStatus(await api.saveIndexFolders(list))
		await loadPickers()
	}

	/**
	 * Poll-friendly status refresh.
	 */
	async function refreshStatus(): Promise<void> {
		applyStatus(await api.indexStatus())
	}

	/**
	 *
	 * @param payload
	 */
	async function savePreferences(payload: Record<string, unknown>): Promise<void> {
		settings.value = await api.saveSettings(payload)
		reduceMotion.setForced(Boolean(settings.value.reduceEffects))
	}

	return {
		caps,
		loading,
		error,
		ready,
		people,
		peopleAvailable,
		years,
		folders,
		favorites,
		tracks,
		settings,
		admin,
		indexState,
		mediaCount,
		saveIndexFolders,
		contactsAvailable,
		birthdays,
		reduceMotion,
		load,
		loadPickers,
		rebuildIndex,
		refreshStatus,
		savePreferences,
	}
})
