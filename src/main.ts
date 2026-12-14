/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPinia } from 'pinia'
import { createApp } from 'vue'
import App from './App.vue'
import frauncesUrl from '../fonts/Fraunces-SemiBold.woff2?url'
import { router } from './router/index.ts'

import './styles/main.css'

/**
 *
 */
async function loadFont(): Promise<void> {
	if (typeof FontFace === 'undefined' || !document.fonts) {
		return
	}
	const face = new FontFace('Fraunces', `url(${frauncesUrl}) format('woff2')`, {
		weight: '600',
		style: 'normal',
		display: 'swap',
	})
	document.fonts.add(face)
	try {
		await face.load()
	} catch {
		// The system serif fallback is good enough; a font failure must never
		// block the studio.
	}
}

const container = document.getElementById('chronos-app')
if (container) {
	document.body.classList.add('chronos-body')
	void loadFont()
	const app = createApp(App)
	app.use(createPinia())
	app.use(router)
	app.mount(container)
}
