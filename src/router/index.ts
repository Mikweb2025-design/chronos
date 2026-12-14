/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createRouter, createWebHashHistory } from 'vue-router'
import HomeView from '@/views/HomeView.vue'

export const router = createRouter({
	history: createWebHashHistory(),
	routes: [
		{ path: '/', name: 'home', component: HomeView },
		{ path: '/capsules', name: 'capsules', component: () => import('@/views/CapsulesView.vue') },
		{ path: '/capsules/:id(\\d+)', name: 'capsule', component: () => import('@/views/CapsuleDetailView.vue'), props: true },
		{ path: '/films', name: 'films', component: () => import('@/views/FilmsView.vue') },
		{ path: '/timelapse', name: 'timelapse', component: () => import('@/views/TimelapseView.vue') },
		{ path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('@/views/NotFoundView.vue') },
	],
	scrollBehavior(to, from, saved) {
		return saved ?? { top: 0 }
	},
})
