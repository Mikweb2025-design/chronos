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
	 *
	 */
	async function rebuildIndex(): Promise<void> {
		await api.rebuildIndex()
		const status = await api.indexStatus()
		indexState.value = status
	}

	/**
	 *
	 */
	async function refreshStatus(): Promise<void> {
		const status = await api.indexStatus()
		indexState.value = status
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
