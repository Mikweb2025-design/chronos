/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createApp } from 'vue'
import PublicApp from './PublicApp.vue'
import frauncesUrl from '../fonts/Fraunces-SemiBold.woff2?url'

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
		// fallback font
	}
}

const container = document.getElementById('chronos-public')
if (container) {
	document.body.classList.add('chronos-body', 'chronos-body--public')
	void loadFont()
	createApp(PublicApp).mount(container)
}
