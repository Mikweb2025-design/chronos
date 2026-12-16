/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createApp } from 'vue'
import PublicApp from './PublicApp.vue'
import ContributeView from './views/ContributeView.vue'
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

// "Collect memories": the contributor page has its own mount point and no
// capsule payload; everything else is the capsule link page below.
const contribute = document.getElementById('chronos-contribute')
const container = document.getElementById('chronos-public')
if (contribute) {
	document.body.classList.add('chronos-body', 'chronos-body--contribute')
	void loadFont()
	createApp(ContributeView).mount(contribute)
} else if (container) {
	document.body.classList.add('chronos-body', 'chronos-body--public')
	void loadFont()
	createApp(PublicApp).mount(container)
}
