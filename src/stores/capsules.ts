/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CapsuleDetail, CapsuleSummary } from '@/types'

import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { api } from '@/api/client'

export const useCapsulesStore = defineStore('capsules', () => {
	const own = ref<CapsuleSummary[]>([])
	const incoming = ref<CapsuleSummary[]>([])
	const loading = ref(false)
	const error = ref<string | null>(null)

	const all = computed<CapsuleSummary[]>(() => [...own.value, ...incoming.value])

	/**
	 *
	 */
	async function load(): Promise<void> {
		loading.value = true
		error.value = null
		try {
			const result = await api.capsules('all')
			own.value = result.own
			incoming.value = result.incoming
		} catch (e) {
			error.value = e instanceof Error ? e.message : String(e)
		} finally {
			loading.value = false
		}
	}

	/**
	 *
	 * @param id
	 */
	async function detail(id: number): Promise<CapsuleDetail> {
		return api.capsule(id)
	}

	/**
	 *
	 * @param payload
	 */
	async function create(payload: Record<string, unknown>): Promise<CapsuleSummary> {
		const capsule = await api.createCapsule(payload)
		own.value = [capsule, ...own.value]
		return capsule
	}

	/**
	 *
	 * @param id
	 * @param payload
	 */
	async function update(id: number, payload: Record<string, unknown>): Promise<CapsuleSummary> {
		const capsule = await api.updateCapsule(id, payload)
		replace(capsule)
		return capsule
	}

	/**
	 *
	 * @param id
	 */
	async function seal(id: number): Promise<CapsuleSummary> {
		const capsule = await api.sealCapsule(id)
		replace(capsule)
		return capsule
	}

	/**
	 *
	 * @param id
	 */
	async function breakSeal(id: number): Promise<CapsuleSummary> {
		const capsule = await api.breakCapsule(id)
		replace(capsule)
		return capsule
	}

	/**
	 *
	 * @param id
	 */
	async function remove(id: number): Promise<void> {
		await api.deleteCapsule(id)
		own.value = own.value.filter((c) => c.id !== id)
	}

	/**
	 *
	 * @param capsule
	 */
	function replace(capsule: CapsuleSummary): void {
		own.value = own.value.map((c) => (c.id === capsule.id ? { ...c, ...capsule } : c))
	}

	return { own, incoming, all, loading, error, load, detail, create, update, seal, breakSeal, remove }
})
