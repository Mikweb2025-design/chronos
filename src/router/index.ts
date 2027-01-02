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
		{ path: '/onthisday', name: 'onthisday', component: () => import('@/views/OnThisDayView.vue') },
		{ path: '/calendar', name: 'calendar', component: () => import('@/views/CalendarView.vue') },
		{ path: '/then-and-now', name: 'thennow', component: () => import('@/views/ThenNowView.vue') },
		{ path: '/traditions', name: 'traditions', component: () => import('@/views/TraditionsView.vue') },
		{ path: '/one-day', name: 'oneday', component: () => import('@/views/OneDayView.vue') },
		{ path: '/journeys', name: 'journeys', component: () => import('@/views/JourneysView.vue') },
		{ path: '/tapestry', name: 'tapestry', component: () => import('@/views/TapestryView.vue') },
		{ path: '/weeks', name: 'weeks', component: () => import('@/views/WeeksView.vue') },
		{ path: '/films', name: 'films', component: () => import('@/views/FilmsView.vue') },
		{ path: '/timelapse', name: 'timelapse', component: () => import('@/views/TimelapseView.vue') },
		{ path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('@/views/NotFoundView.vue') },
	],
	scrollBehavior(to, from, saved) {
		return saved ?? { top: 0 }
	},
})

// After an app update an old cached entry file can point at view chunks that
// no longer exist: reload once to pick up the new build instead of leaving
// the navigation dead.
router.onError((error, to) => {
	const message = error instanceof Error ? error.message : String(error)
	if (!/dynamically imported module|Importing a module script failed|error loading dynamically/i.test(message)) {
		return
	}
	const key = 'chronos-chunk-reload'
	if (sessionStorage.getItem(key) === to.fullPath) {
		return
	}
	sessionStorage.setItem(key, to.fullPath)
	window.location.hash = to.fullPath
	window.location.reload()
})
