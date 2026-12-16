<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="sf" aria-labelledby="sf-title">
		<header class="sf__head">
			<svg
				class="sf__icon"
				viewBox="0 0 24 24"
				width="26"
				height="26"
				aria-hidden="true"
				focusable="false">
				<path
					d="M15 8a3 3 0 1 0-2.8-4A3 3 0 0 0 15 8zM6 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm9 7a3 3 0 1 0-2.8-4A3 3 0 0 0 15 22zM8.6 10.5l4.8-2.7M8.6 13.5l4.8 2.7"
					fill="none"
					stroke="currentColor"
					stroke-width="1.8"
					stroke-linecap="round"
					stroke-linejoin="round" />
			</svg>
			<div>
				<h2 id="sf-title">
					{{ t('Share this film') }}
				</h2>
				<p class="sf__lead">
					{{ t('Anyone with the link can watch this film, without an account. Only the film is shared, nothing else from your files.') }}
				</p>
			</div>
		</header>

		<p v-if="loading" class="sf__muted" role="status">
			{{ t('Loading…') }}
		</p>

		<template v-else-if="data && data.shareable">
			<form class="sf__form" novalidate @submit.prevent="create">
				<div class="sf__field">
					<label for="sf-days">{{ t('The link works for') }}</label>
					<select
						id="sf-days"
						v-model.number="days"
						class="chronos-select">
						<option v-for="d in EXPIRY_CHOICES" :key="d" :value="d">
							{{ expiryName(d) }}
						</option>
					</select>
				</div>
				<div class="sf__field">
					<label for="sf-password">{{ t('Password') }} <span class="sf__opt">{{ t('(optional)') }}</span></label>
					<input
						id="sf-password"
						v-model="password"
						class="chronos-input"
						type="password"
						autocomplete="new-password"
						autocapitalize="off"
						spellcheck="false"
						minlength="4"
						maxlength="200"
						aria-describedby="sf-password-hint">
					<span id="sf-password-hint" class="sf__hint">{{ t('At least 4 characters. Share it another way than the link.') }}</span>
				</div>
				<div class="sf__field">
					<label for="sf-views">{{ t('Limit of visits') }} <span class="sf__opt">{{ t('(optional)') }}</span></label>
					<input
						id="sf-views"
						v-model="maxViews"
						class="chronos-input"
						type="number"
						inputmode="numeric"
						min="1"
						max="100000"
						:placeholder="t('No limit')"
						aria-describedby="sf-views-hint">
					<span id="sf-views-hint" class="sf__hint">{{ t('Each time the film is started counts as one visit.') }}</span>
				</div>
				<div class="sf__submit">
					<button
						type="submit"
						class="chronos-button chronos-button--primary"
						:disabled="creating || full">
						{{ creating ? t('Creating…') : t('Create link') }}
					</button>
					<span class="sf__hint" :class="{ 'sf__hint--warn': full }">
						{{ t('%s of %s active links used.', { s: [data.activeTotal, data.limit] }) }}
					</span>
				</div>
			</form>

			<p v-if="error" class="sf__error" role="alert">
				{{ error }}
			</p>

			<ul v-if="links.length" class="sf__list" :aria-label="t('Links of this film')">
				<li
					v-for="link in links"
					:key="link.id"
					class="sf__link"
					:class="'sf__link--' + link.state">
					<div class="sf__link-top">
						<span class="sf__state" :class="'sf__state--' + link.state">{{ stateName(link.state) }}</span>
						<span v-if="link.hasPassword" class="sf__state sf__state--lock">
							<svg
								viewBox="0 0 24 24"
								width="13"
								height="13"
								aria-hidden="true"
								focusable="false">
								<path
									d="M7 11V8a5 5 0 0 1 10 0v3M6 11h12v9H6z"
									fill="none"
									stroke="currentColor"
									stroke-width="2"
									stroke-linejoin="round" />
							</svg>
							{{ t('Password') }}
						</span>
						<span class="sf__meta">{{ metaText(link) }}</span>
					</div>
					<div v-if="canCopy(link)" class="sf__url">
						<input
							:id="'sf-url-' + link.id"
							class="chronos-input"
							type="text"
							readonly
							:value="link.url ?? ''"
							:aria-label="t('Link')"
							@focus="($event.target as HTMLInputElement).select()">
						<button
							type="button"
							class="chronos-button"
							@click="copy(link)">
							{{ copiedId === link.id ? t('Copied') : t('Copy link') }}
						</button>
						<button
							type="button"
							class="chronos-button chronos-button--danger"
							:disabled="busyId === link.id"
							@click="revoke(link)">
							{{ t('Revoke') }}
						</button>
					</div>
					<div v-else class="sf__url sf__url--dead">
						<span class="sf__hint">{{ t('This link no longer works.') }}</span>
						<button
							type="button"
							class="chronos-button chronos-button--ghost"
							:disabled="busyId === link.id"
							@click="revoke(link)">
							{{ t('Remove from the list') }}
						</button>
					</div>
				</li>
			</ul>
			<p v-else class="sf__muted">
				{{ t('No links yet. Create one to send this film to someone.') }}
			</p>
		</template>

		<p v-else-if="data" class="sf__muted">
			{{ t('Only a finished mp4 or webm film can be shared.') }}
		</p>
		<p v-else-if="error" class="sf__error" role="alert">
			{{ error }}
		</p>
		<p class="chronos-sr-only" role="status">
			{{ announcement }}
		</p>
	</section>
</template>

<script setup lang="ts">
import type { ShareLink, ShareList, ShareState } from '@/utils/shareFilm'

import { computed, onMounted, ref } from 'vue'
import { shareApi, shareError } from '@/api/share'
import { askConfirm } from '@/composables/useConfirm'
import { n, t } from '@/i18n'
import { canCopy, DEFAULT_EXPIRY_DAYS, EXPIRY_CHOICES, parseMaxViews, sortLinks } from '@/utils/shareFilm'

const props = defineProps<{ projectId: number }>()

const data = ref<ShareList | null>(null)
const loading = ref(true)
const creating = ref(false)
const error = ref('')
const announcement = ref('')
const days = ref<number>(DEFAULT_EXPIRY_DAYS)
const password = ref('')
const maxViews = ref('')
const copiedId = ref<number | null>(null)
const busyId = ref<number | null>(null)

const links = computed(() => sortLinks(data.value?.links ?? []))
const full = computed(() => data.value !== null && data.value.activeTotal >= data.value.limit)
const locale = (document.documentElement.lang || navigator.language || 'en').replace('_', '-')

/**
 * @param d days, 0 = never
 */
function expiryName(d: number): string {
	if (d === 0) {
		return t('Never expires')
	}
	return d === 1 ? t('1 day') : n('%n day', '%n days', d)
}

/**
 * @param state state of a link
 */
function stateName(state: ShareState): string {
	switch (state) {
		case 'active': return t('Active')
		case 'expired': return t('Expired')
		case 'exhausted': return t('Visits used up')
		default: return t('Switched off')
	}
}

/**
 * @param seconds unix time
 */
function dateText(seconds: number): string {
	return new Date(seconds * 1000).toLocaleDateString(locale, { day: 'numeric', month: 'short', year: 'numeric' })
}

/**
 * "Expires 23 Dec 2026 · 3 of 10 visits"
 *
 * @param link a link of the list
 */
function metaText(link: ShareLink): string {
	const parts: string[] = []
	parts.push(link.expiresAt === 0 ? t('Never expires') : t('Until %s', { s: dateText(link.expiresAt) }))
	parts.push(link.maxViews > 0
		? t('%s of %s visits', { s: [link.views, link.maxViews] })
		: n('%n visit', '%n visits', link.views))
	return parts.join(' · ')
}

/**
 *
 */
async function load(): Promise<void> {
	loading.value = true
	try {
		data.value = await shareApi.list(props.projectId)
	} catch (e) {
		const message = shareError(e)
		error.value = message !== '' ? t(message) : t('The links could not be loaded.')
	} finally {
		loading.value = false
	}
}

/**
 *
 */
async function create(): Promise<void> {
	creating.value = true
	error.value = ''
	try {
		const link = await shareApi.create(props.projectId, {
			days: days.value,
			password: password.value !== '' ? password.value : undefined,
			maxViews: parseMaxViews(maxViews.value),
		})
		password.value = ''
		maxViews.value = ''
		await load()
		announcement.value = t('The link is ready.')
		if (link.url) {
			await copy(link)
		}
	} catch (e) {
		const message = shareError(e)
		error.value = message !== '' ? t(message) : t('Something went wrong.')
	} finally {
		creating.value = false
	}
}

/**
 * @param link link whose address is copied
 */
async function copy(link: ShareLink): Promise<void> {
	if (!link.url) {
		return
	}
	try {
		await navigator.clipboard.writeText(link.url)
	} catch {
		// no clipboard access (plain http, old browser): select the address so Ctrl+C works
		const field = document.getElementById('sf-url-' + link.id) as HTMLInputElement | null
		field?.focus()
		field?.select()
		return
	}
	copiedId.value = link.id
	announcement.value = t('Link copied')
	window.setTimeout(() => {
		if (copiedId.value === link.id) {
			copiedId.value = null
		}
	}, 2500)
}

/**
 * @param link link to switch off
 */
async function revoke(link: ShareLink): Promise<void> {
	const dead = link.state !== 'active'
	if (!dead) {
		const ok = await askConfirm({
			title: t('Revoke this link?'),
			message: t('Nobody can open the film with this link any more, right away. This cannot be undone.'),
			confirmLabel: t('Revoke'),
			cancelLabel: t('Cancel'),
			danger: true,
		})
		if (!ok) {
			return
		}
	}
	busyId.value = link.id
	error.value = ''
	try {
		await shareApi.revoke(props.projectId, link.id)
		await load()
		announcement.value = dead ? t('Removed from the list.') : t('The link was revoked.')
	} catch (e) {
		const message = shareError(e)
		error.value = message !== '' ? t(message) : t('Something went wrong.')
	} finally {
		busyId.value = null
	}
}

onMounted(load)
</script>

<style scoped>
.sf {
	display: flex;
	flex-direction: column;
	gap: 16px;
	padding: clamp(16px, 2.4vw, 24px);
	margin-block: 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	max-width: 100%;
	box-sizing: border-box;
}

.sf *,
.sf *::before,
.sf *::after {
	box-sizing: border-box;
}

.sf__head {
	display: flex;
	gap: 14px;
	align-items: flex-start;
}

.sf__icon {
	flex: none;
	margin-top: 2px;
	padding: 10px;
	width: 46px;
	height: 46px;
	border-radius: 14px;
	background: linear-gradient(160deg, #14151f, #2b2d42);
	color: #f2a541;
}

.sf h2 {
	margin: 0 0 2px;
	font-family: var(--chronos-serif, serif);
	font-weight: 600;
	font-size: 1.35rem;
}

.sf__lead,
.sf__muted {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.sf__form {
	display: grid;
	grid-template-columns: repeat(3, minmax(0, 1fr));
	gap: 14px 18px;
	align-items: start;
}

.sf__field {
	display: flex;
	flex-direction: column;
	gap: 6px;
	min-width: 0;
}

.sf__field label {
	font-weight: 600;
}

.sf__field .chronos-input,
.sf__field .chronos-select {
	width: 100%;
	min-height: 44px;
}

.sf__opt,
.sf__hint {
	font-weight: 400;
	font-size: 0.85rem;
	color: var(--color-text-maxcontrast);
}

.sf__hint--warn {
	color: var(--color-error-text, #c0392b);
	font-weight: 600;
}

.sf__submit {
	grid-column: 1 / -1;
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px 16px;
}

.sf__error {
	margin: 0;
	padding: 10px 14px;
	border-radius: 10px;
	background: var(--color-error, #c0392b);
	background: color-mix(in srgb, var(--color-error, #c0392b) 14%, transparent);
	color: var(--color-error-text, #a02514);
	font-weight: 600;
}

.sf__list {
	display: flex;
	flex-direction: column;
	gap: 10px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.sf__link {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 12px 14px;
	border: 1px solid var(--color-border);
	border-radius: 12px;
	background: var(--color-background-hover);
	min-width: 0;
}

.sf__link--active {
	border-inline-start: 4px solid #f2a541;
}

.sf__link-top {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 6px 10px;
}

.sf__state {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	padding: 2px 10px;
	border-radius: 999px;
	font-size: 0.78rem;
	font-weight: 700;
	background: var(--color-background-dark);
	color: var(--color-main-text);
}

.sf__state--active {
	background: #f2a541;
	color: #1a1305;
}

.sf__meta {
	color: var(--color-text-maxcontrast);
	font-size: 0.9rem;
}

.sf__url {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: center;
}

.sf__url .chronos-input {
	flex: 1 1 260px;
	min-width: 0;
	min-height: 44px;
	font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
	font-size: 0.85rem;
}

.sf__url .chronos-button {
	min-height: 44px;
}

@media (max-width: 760px) {
	.sf__form {
		grid-template-columns: minmax(0, 1fr);
	}

	.sf__url .chronos-button {
		flex: 1 1 auto;
	}
}
</style>
