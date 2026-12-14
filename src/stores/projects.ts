/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Project } from '@/types'

import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { api } from '@/api/client'

export const useProjectsStore = defineStore('projects', () => {
	const projects = ref<Project[]>([])
	const loading = ref(false)
	const error = ref<string | null>(null)

	const films = computed(() => projects.value.filter((p) => p.type === 'film'))
	const timelapses = computed(() => projects.value.filter((p) => p.type === 'timelapse'))

	/**
	 *
	 * @param type
	 */
	async function load(type?: 'film' | 'timelapse'): Promise<void> {
		loading.value = true
		error.value = null
		try {
			const result = await api.projects(type)
			projects.value = type
				? [...projects.value.filter((p) => p.type !== type), ...result.projects]
				: result.projects
		} catch (e) {
			error.value = e instanceof Error ? e.message : String(e)
		} finally {
			loading.value = false
		}
	}

	/**
	 *
	 * @param payload
	 */
	async function create(payload: Record<string, unknown>): Promise<Project> {
		const project = await api.createProject(payload)
		upsert(project)
		return project
	}

	/**
	 *
	 * @param id
	 */
	async function show(id: number): Promise<Project> {
		const project = await api.project(id)
		upsert(project)
		return project
	}

	/**
	 *
	 * @param id
	 */
	async function render(id: number): Promise<Project> {
		const project = await api.renderProject(id)
		upsert(project)
		return project
	}

	/**
	 *
	 * @param id
	 */
	async function remove(id: number): Promise<void> {
		await api.deleteProject(id)
		projects.value = projects.value.filter((p) => p.id !== id)
	}

	/**
	 *
	 * @param project
	 */
	function upsert(project: Project): void {
		const index = projects.value.findIndex((p) => p.id === project.id)
		if (index === -1) {
			projects.value = [project, ...projects.value]
		} else {
			projects.value = projects.value.map((p) => (p.id === project.id ? project : p))
		}
	}

	return { projects, films, timelapses, loading, error, load, create, show, render, remove, upsert }
})
