<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="cc" aria-labelledby="cc-title">
		<header class="cc__head">
			<span class="cc__icon" aria-hidden="true">
				<svg
					viewBox="0 0 24 24"
					width="24"
					height="24"
					fill="none"
					stroke="currentColor"
					stroke-width="1.8"
					stroke-linecap="round"
					stroke-linejoin="round">
					<path d="M4 5h16v11H9l-5 4z" />
					<path d="M8.5 10h7M8.5 13h4" />
				</svg>
			</span>
			<div class="cc__headline">
				<h2 id="cc-title">
					{{ t('Collect memories') }}
				</h2>
				<p class="cc__lead">
					{{ t('Friends and family can leave a message, photos or videos through a link, without an account. You decide what goes into the capsule.') }}
				</p>
			</div>
			<span v-if="status && status.pendingCount > 0" class="cc__badge" :aria-label="n('%n memory waiting', '%n memories waiting', status.pendingCount)">
				{{ status.pendingCount }}
			</span>
		</header>

		<p v-if="loading" class="cc__muted" role="status">
			{{ t('Loading…') }}
		</p>
		<p v-else-if="error" class="cc__error" role="alert">
			{{ error }}
		</p>

		<template v-if="status">
			<div class="cc__switch">
				<button
					id="cc-switch"
					type="button"
					class="cc__toggle"
					role="switch"
					:aria-checked="status.enabled"
					:disabled="busy"
					@click="toggle">
					<span class="cc__toggle-track" aria-hidden="true">
						<span class="cc__toggle-thumb" />
					</span>
					<span>{{ status.enabled ? t('The link is on') : t('The link is off') }}</span>
				</button>
				<p v-if="status.expired" class="cc__muted">
					{{ t('The link has expired. Turn it on again to get a new one.') }}
				</p>
				<p v-else-if="!status.enabled" class="cc__muted">
					{{ t('Turn it on to get a link you can send around.') }}
				</p>
			</div>

			<div v-if="status.enabled && status.url" class="cc__share">
				<div class="cc__linkbox">
					<label for="cc-link" class="cc__label">{{ t('Link for your guests') }}</label>
					<div class="cc__linkrow">
						<input
							id="cc-link"
							class="cc__input cc__input--mono"
							type="text"
							readonly
							:value="status.url"
							@focus="($event.target as HTMLInputElement).select()">
						<button type="button" class="cc__button" @click="copy">
							{{ copied ? t('Copied') : t('Copy link') }}
						</button>
					</div>
					<p class="cc__muted">
						{{ t('Valid until %s. Anyone who has the link can send a memory, nobody can read the capsule through it.', { s: expiresText }) }}
					</p>
				</div>

				<figure v-if="qr" class="cc__qr">
					<svg
						role="img"
						:aria-label="t('QR code of the link')"
						:viewBox="`-2 -2 ${qr.size + 4} ${qr.size + 4}`"
						shape-rendering="crispEdges">
						<rect
							:x="-2"
							:y="-2"
							:width="qr.size + 4"
							:height="qr.size + 4"
							fill="#fff" />
						<path :d="qr.path" fill="#14151f" />
					</svg>
					<figcaption>
						<button type="button" class="cc__button cc__button--ghost" @click="downloadQr">
							{{ t('Save QR code') }}
						</button>
					</figcaption>
				</figure>
			</div>

			<details v-if="status.enabled" class="cc__settings">
				<summary>{{ t('Settings') }}</summary>
				<div class="cc__grid">
					<div class="cc__field">
						<label for="cc-days" class="cc__label">{{ t('Link stays valid for') }}</label>
						<select
							id="cc-days"
							v-model.number="days"
							class="cc__input"
							:disabled="busy"
							@change="saveSettings">
							<option v-for="d in dayChoices" :key="d" :value="d">
								{{ n('%n day', '%n days', d) }}
							</option>
						</select>
					</div>
					<div class="cc__field">
						<label for="cc-max" class="cc__label">{{ t('Most memories waiting for review') }}</label>
						<input
							id="cc-max"
							v-model.number="maxPending"
							class="cc__input"
							type="number"
							inputmode="numeric"
							:min="1"
							:max="status.limits.maxMaxPending"
							:disabled="busy"
							@change="saveSettings">
					</div>
					<div class="cc__field cc__field--wide">
						<label for="cc-password" class="cc__label">{{ t('Password (optional)') }}</label>
						<div class="cc__linkrow">
							<input
								id="cc-password"
								v-model="password"
								class="cc__input"
								type="password"
								autocomplete="new-password"
								:placeholder="status.hasPassword ? t('A password is set') : t('No password')">
							<button
								type="button"
								class="cc__button"
								:disabled="busy || password.length < 4"
								@click="setPassword">
								{{ t('Set password') }}
							</button>
							<button
								v-if="status.hasPassword"
								type="button"
								class="cc__button cc__button--ghost"
								:disabled="busy"
								@click="removePassword">
								{{ t('Remove') }}
							</button>
						</div>
						<p class="cc__muted">
							{{ t('Share the password separately, for example in the invitation. At least 4 characters.') }}
						</p>
					</div>
				</div>
			</details>

			<div class="cc__pending" aria-live="polite">
				<h3>
					{{ t('To review') }}
					<span v-if="status.pendingCount" class="cc__count">{{ n('%n memory waiting', '%n memories waiting', status.pendingCount) }}</span>
				</h3>

				<p v-if="status.pending.length === 0" class="cc__muted">
					{{ t('Nothing is waiting. New memories show up here, and you can approve or reject each one.') }}
				</p>

				<ul v-else class="cc__list">
					<li v-for="item in status.pending" :key="item.id" class="cc__item">
						<div class="cc__who">
							<strong>{{ item.name }}</strong>
							<time :datetime="isoDate(item.createdAt)">{{ dateText(item.createdAt) }}</time>
						</div>
						<p v-if="item.text" class="cc__text">
							{{ item.text }}
						</p>
						<ul v-if="item.photos.length" class="cc__photos">
							<li v-for="photo in item.photos" :key="photo.index">
								<a :href="photo.url" target="_blank" rel="noopener">
									<video
										v-if="photo.kind === 'video'"
										:src="photo.url"
										:aria-label="t('Video %s from %s', { s: [photo.index + 1, item.name] })"
										controls
										muted
										playsinline
										preload="metadata"
										width="128"
										height="96" />
									<img
										v-else
										:src="photo.url + '?thumb=1'"
										:alt="t('Photo %s from %s', { s: [photo.index + 1, item.name] })"
										loading="lazy"
										width="96"
										height="96">
								</a>
							</li>
						</ul>
						<div class="cc__actions">
							<button
								type="button"
								class="cc__button cc__button--primary"
								:disabled="busyId === item.id"
								@click="approve(item)">
								{{ t('Approve') }}
							</button>
							<button
								type="button"
								class="cc__button cc__button--danger"
								:disabled="busyId === item.id"
								@click="reject(item)">
								{{ t('Reject') }}
							</button>
						</div>
					</li>
				</ul>
				<p v-if="status.pending.length" class="cc__muted">
					{{ t('Approved text is added to the letter under the sender’s name, approved photos and videos become items of the capsule. You have to review everything before you can seal the capsule.') }}
				</p>
			</div>
		</template>
		<p class="cc__sr" role="status">
			{{ announcement }}
		</p>
	</section>
</template>

<script setup lang="ts">
import type { ContributeStatus, PendingContribution } from '@/api/contribute'

import { computed, onMounted, ref } from 'vue'
import { contributeApi } from '@/api/contribute'
import { askConfirm } from '@/composables/useConfirm'
import { n, t } from '@/i18n'
import { encodeQr, qrPath } from '@/utils/qr'

const props = defineProps<{ capsuleId: number }>()
const emit = defineEmits<{ (e: 'changed'): void }>()

const status = ref<ContributeStatus | null>(null)
const loading = ref(true)
const busy = ref(false)
const busyId = ref<number | null>(null)
const error = ref<string | null>(null)
const copied = ref(false)
const announcement = ref('')
const password = ref('')
const days = ref(30)
const maxPending = ref(50)
const dayChoices = [7, 14, 30, 90, 180, 365]

const expiresText = computed(() => status.value?.expiresAt
	? new Date(status.value.expiresAt * 1000).toLocaleDateString(undefined, { dateStyle: 'long' })
	: '')

const qr = computed(() => {
	if (!status.value?.url) {
		return null
	}
	try {
		const matrix = encodeQr(status.value.url)
		return { size: matrix.length, path: qrPath(matrix) }
	} catch {
		// link too long for the built-in encoder: no QR code, the link still works
		return null
	}
})

/**
 * @param value server status
 */
function apply(value: ContributeStatus): void {
	status.value = value
	if (value.expiresAt) {
		const left = Math.max(1, Math.round((value.expiresAt - Date.now() / 1000) / 86400))
		days.value = dayChoices.reduce((best, d) => Math.abs(d - left) < Math.abs(best - left) ? d : best, dayChoices[0])
	}
	maxPending.value = value.maxPending
}

/**
 * @param action what to run; its error is shown in the card
 */
async function run(action: () => Promise<void>): Promise<void> {
	busy.value = true
	error.value = null
	try {
		await action()
	} catch (e) {
		error.value = e instanceof Error ? e.message : t('Something went wrong.')
	} finally {
		busy.value = false
	}
}

/**
 *
 */
async function toggle(): Promise<void> {
	if (!status.value) {
		return
	}
	if (status.value.enabled) {
		const ok = await askConfirm({
			title: t('Turn the link off?'),
			message: t('Nobody can send memories through it anymore. Memories already waiting stay here for you to review.'),
			confirmLabel: t('Turn off'),
			cancelLabel: t('Cancel'),
			danger: true,
		})
		if (!ok) {
			return
		}
		await run(async () => {
			apply(await contributeApi.disable(props.capsuleId))
			announcement.value = t('The link is off')
		})
		return
	}
	await run(async () => {
		apply(await contributeApi.enable(props.capsuleId))
		announcement.value = t('The link is on')
	})
}

/**
 *
 */
async function saveSettings(): Promise<void> {
	await run(async () => {
		apply(await contributeApi.enable(props.capsuleId, { days: days.value, maxPending: Math.max(1, maxPending.value || 1) }))
		announcement.value = t('Saved')
	})
}

/**
 *
 */
async function setPassword(): Promise<void> {
	await run(async () => {
		apply(await contributeApi.enable(props.capsuleId, { password: password.value }))
		password.value = ''
		announcement.value = t('Saved')
	})
}

/**
 *
 */
async function removePassword(): Promise<void> {
	await run(async () => {
		apply(await contributeApi.enable(props.capsuleId, { password: '' }))
		announcement.value = t('Saved')
	})
}

/**
 *
 */
async function copy(): Promise<void> {
	if (!status.value?.url) {
		return
	}
	try {
		await navigator.clipboard.writeText(status.value.url)
	} catch {
		const input = document.getElementById('cc-link') as HTMLInputElement | null
		input?.select()
		document.execCommand('copy')
	}
	copied.value = true
	announcement.value = t('Link copied')
	window.setTimeout(() => {
		copied.value = false
	}, 2500)
}

/**
 *
 */
function downloadQr(): void {
	if (!qr.value) {
		return
	}
	const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="-4 -4 ${qr.value.size + 8} ${qr.value.size + 8}" width="512" height="512" shape-rendering="crispEdges"><rect x="-4" y="-4" width="${qr.value.size + 8}" height="${qr.value.size + 8}" fill="#fff"/><path d="${qr.value.path}" fill="#14151f"/></svg>`
	const href = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' }))
	const a = document.createElement('a')
	a.href = href
	a.download = 'memories-qr.svg'
	a.click()
	window.setTimeout(() => URL.revokeObjectURL(href), 1000)
}

/**
 * @param item the memory to take over
 */
async function approve(item: PendingContribution): Promise<void> {
	busyId.value = item.id
	error.value = null
	try {
		await contributeApi.approve(props.capsuleId, item.id)
		announcement.value = t('Added to the capsule')
		apply(await contributeApi.status(props.capsuleId))
		emit('changed')
	} catch (e) {
		error.value = e instanceof Error ? e.message : t('Something went wrong.')
	} finally {
		busyId.value = null
	}
}

/**
 * @param item the memory to delete
 */
async function reject(item: PendingContribution): Promise<void> {
	const ok = await askConfirm({
		title: t('Reject this memory?'),
		message: t('The message and the photos and videos from %s are deleted for good.', { s: item.name }),
		confirmLabel: t('Delete'),
		cancelLabel: t('Cancel'),
		danger: true,
	})
	if (!ok) {
		return
	}
	busyId.value = item.id
	error.value = null
	try {
		await contributeApi.reject(props.capsuleId, item.id)
		announcement.value = t('Memory deleted')
		apply(await contributeApi.status(props.capsuleId))
	} catch (e) {
		error.value = e instanceof Error ? e.message : t('Something went wrong.')
	} finally {
		busyId.value = null
	}
}

/**
 * @param unix seconds
 */
function dateText(unix: number): string {
	return new Date(unix * 1000).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
}

/**
 * @param unix seconds
 */
function isoDate(unix: number): string {
	return new Date(unix * 1000).toISOString()
}

onMounted(async () => {
	try {
		apply(await contributeApi.status(props.capsuleId))
	} catch (e) {
		error.value = e instanceof Error ? e.message : t('Something went wrong.')
	} finally {
		loading.value = false
	}
})
</script>

<style scoped>
.cc {
	display: flex;
	flex-direction: column;
	gap: 16px;
	padding: 20px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	box-sizing: border-box;
	max-width: 100%;
	margin-block: 24px;
}

.cc *,
.cc *::before,
.cc *::after {
	box-sizing: border-box;
}

.cc__head {
	display: flex;
	gap: 14px;
	align-items: flex-start;
}

.cc__icon {
	flex: none;
	display: grid;
	place-items: center;
	width: 44px;
	height: 44px;
	border-radius: 14px;
	background: var(--color-primary-element-light, rgba(242, 165, 65, 0.16));
	color: var(--color-primary-element, #f2a541);
}

.cc__headline {
	flex: 1 1 auto;
	min-width: 0;
}

.cc h2 {
	margin: 0 0 4px;
	font-family: var(--chronos-serif, inherit);
	font-size: 1.35rem;
	line-height: 1.2;
}

.cc h3 {
	margin: 0 0 8px;
	font-size: 1.05rem;
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: center;
}

.cc__lead,
.cc__muted {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 0.9rem;
	line-height: 1.45;
}

.cc__error {
	margin: 0;
	padding: 10px 14px;
	border-left: 3px solid var(--color-error);
	border-radius: var(--border-radius);
	background: var(--color-error-hover, rgba(255, 0, 0, 0.08));
}

.cc__badge,
.cc__count {
	display: inline-grid;
	place-items: center;
	min-width: 26px;
	height: 26px;
	padding: 0 9px;
	border-radius: 999px;
	background: var(--color-primary-element);
	color: var(--color-primary-element-text, #fff);
	font-size: 0.8rem;
	font-weight: 700;
}

.cc__count {
	font-weight: 600;
}

.cc__toggle {
	display: inline-flex;
	align-items: center;
	gap: 12px;
	min-height: 44px;
	padding: 4px 0;
	border: 0;
	background: none;
	color: inherit;
	font: inherit;
	font-weight: 600;
	cursor: pointer;
}

.cc__toggle-track {
	position: relative;
	width: 48px;
	height: 28px;
	border-radius: 999px;
	background: var(--color-border-dark, #999);
	transition: background-color 160ms ease;
}

.cc__toggle[aria-checked='true'] .cc__toggle-track {
	background: var(--color-primary-element);
}

.cc__toggle-thumb {
	position: absolute;
	top: 3px;
	left: 3px;
	width: 22px;
	height: 22px;
	border-radius: 50%;
	background: #fff;
	box-shadow: 0 1px 3px rgba(0, 0, 0, 0.35);
	transition: transform 160ms ease;
}

.cc__toggle[aria-checked='true'] .cc__toggle-thumb {
	transform: translateX(20px);
}

.cc__share {
	display: grid;
	gap: 16px;
	grid-template-columns: minmax(0, 1fr);
}

.cc__linkbox {
	display: flex;
	flex-direction: column;
	gap: 8px;
	min-width: 0;
}

.cc__linkrow {
	display: flex;
	gap: 8px;
	flex-wrap: wrap;
}

.cc__linkrow .cc__input {
	flex: 1 1 220px;
	min-width: 0;
}

.cc__label {
	font-weight: 600;
	font-size: 0.9rem;
}

.cc__input {
	width: 100%;
	min-height: 44px;
	padding: 9px 12px;
	border: 1px solid var(--color-border-maxcontrast, var(--color-border));
	border-radius: var(--border-radius);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font: inherit;
}

.cc__input--mono {
	font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
	font-size: 0.82rem;
	text-overflow: ellipsis;
}

.cc__button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-height: 44px;
	padding: 9px 18px;
	border: 1px solid var(--color-border-maxcontrast, var(--color-border));
	border-radius: 999px;
	background: var(--color-main-background);
	color: var(--color-main-text);
	font: inherit;
	font-weight: 600;
	cursor: pointer;
	transition: background-color 140ms ease, border-color 140ms ease;
}

.cc__button:hover:not([disabled]) {
	border-color: var(--color-primary-element);
}

.cc__button--primary {
	background: var(--color-primary-element);
	border-color: var(--color-primary-element);
	color: var(--color-primary-element-text, #fff);
}

.cc__button--ghost {
	background: transparent;
}

.cc__button--danger {
	border-color: var(--color-error-text, #b3261e);
	color: var(--color-error-text, #b3261e);
	background: transparent;
}

.cc__button[disabled],
.cc__toggle[disabled] {
	opacity: 0.55;
	cursor: not-allowed;
}

.cc :focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
}

.cc__qr {
	margin: 0;
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 8px;
}

.cc__qr svg {
	width: 168px;
	height: 168px;
	border-radius: 10px;
	border: 1px solid var(--color-border);
}

.cc__settings {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	padding: 4px 16px;
}

.cc__settings summary {
	min-height: 44px;
	display: flex;
	align-items: center;
	font-weight: 600;
	cursor: pointer;
}

.cc__grid {
	display: grid;
	gap: 14px;
	padding-bottom: 14px;
	grid-template-columns: minmax(0, 1fr);
}

.cc__field {
	display: flex;
	flex-direction: column;
	gap: 6px;
}

.cc__list {
	list-style: none;
	margin: 0 0 12px;
	padding: 0;
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.cc__item {
	display: flex;
	flex-direction: column;
	gap: 10px;
	padding: 14px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	background: var(--color-background-hover, transparent);
}

.cc__who {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	gap: 4px 12px;
	align-items: baseline;
}

.cc__who time {
	color: var(--color-text-maxcontrast);
	font-size: 0.82rem;
}

.cc__text {
	margin: 0;
	white-space: pre-wrap;
	overflow-wrap: anywhere;
	line-height: 1.5;
}

.cc__photos {
	list-style: none;
	margin: 0;
	padding: 0;
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.cc__photos img,
.cc__photos video {
	display: block;
	width: 96px;
	height: 96px;
	object-fit: cover;
	border-radius: 10px;
	border: 1px solid var(--color-border);
	background: var(--color-background-dark);
}

.cc__photos video {
	width: 128px;
	background: #000;
}

.cc__actions {
	display: flex;
	gap: 8px;
	flex-wrap: wrap;
}

.cc__actions .cc__button {
	flex: 1 1 140px;
}

.cc__sr {
	position: absolute;
	width: 1px;
	height: 1px;
	overflow: hidden;
	clip: rect(0 0 0 0);
	white-space: nowrap;
	margin: 0;
}

@media (min-width: 720px) {
	.cc {
		padding: 24px 28px;
	}

	.cc__share {
		grid-template-columns: minmax(0, 1fr) auto;
		align-items: start;
	}

	.cc__grid {
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}

	.cc__field--wide {
		grid-column: 1 / -1;
	}

	.cc__actions .cc__button {
		flex: 0 0 auto;
	}
}

@media (prefers-reduced-motion: reduce) {
	.cc__toggle-track,
	.cc__toggle-thumb,
	.cc__button {
		transition: none;
	}
}
</style>
