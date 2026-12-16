<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="cv" :class="occasionClass">
		<main class="cv__card" :aria-busy="sending">
			<OccasionDecor v-if="info.occasion && info.occasion !== 'classic'" :occasion="info.occasion" variant="page" />
			<div class="cv__brand" aria-hidden="true">
				<ChronosMark />
			</div>

			<template v-if="done">
				<div class="cv__done" role="status">
					<svg class="cv__check" viewBox="0 0 52 52" aria-hidden="true">
						<circle
							cx="26"
							cy="26"
							r="24"
							fill="none"
							stroke="currentColor"
							stroke-width="2.5" />
						<path
							d="M15 27l8 8 15-17"
							fill="none"
							stroke="currentColor"
							stroke-width="3.5"
							stroke-linecap="round"
							stroke-linejoin="round" />
					</svg>
					<h1>{{ t('Thank you, %s!', { s: sentName }) }}</h1>
					<p>{{ t('Your memory was sent. It will be shown to %s, who decides what goes into the capsule.', { s: info.owner }) }}</p>
					<button type="button" class="cv__button cv__button--primary" @click="again">
						{{ t('Send another memory') }}
					</button>
				</div>
			</template>

			<template v-else>
				<p class="cv__eyebrow">
					{{ t(occasion.eyebrow) }}
				</p>
				<p v-if="!done && info.occasion && info.occasion !== 'classic'" class="cv__occasion">
					<span class="cv__occasion-glyph" aria-hidden="true">{{ occasion.glyph }}</span>
					{{ t(occasion.label) }}
				</p>
				<h1>{{ info.title || t('a special day') }}</h1>
				<p v-if="info.occasion && info.occasion !== 'classic'" class="cv__tagline">
					{{ t(occasion.tagline) }}
				</p>
				<p class="cv__lead">
					{{ t('%s is collecting memories. Leave a few words, photos or videos. It only takes a minute.', { s: info.owner }) }}
				</p>

				<form class="cv__form" novalidate @submit.prevent="submit">
					<div class="cv__field">
						<label for="cv-name">{{ t('Your name') }}</label>
						<input
							id="cv-name"
							ref="nameInput"
							v-model="name"
							class="cv__input"
							type="text"
							name="name"
							autocomplete="name"
							:maxlength="limits.name"
							required
							:aria-invalid="fieldError === 'name'"
							:aria-describedby="fieldError === 'name' ? 'cv-error' : undefined">
					</div>

					<div class="cv__field">
						<label for="cv-text">{{ t('Your message') }} <span class="cv__optional">{{ t('(optional)') }}</span></label>
						<textarea
							id="cv-text"
							v-model="text"
							class="cv__input cv__textarea"
							name="text"
							rows="6"
							:maxlength="limits.text"
							aria-describedby="cv-text-count" />
						<p id="cv-text-count" class="cv__hint" :class="{ 'cv__hint--warn': left < 100 }">
							{{ n('%n character left', '%n characters left', left) }}
						</p>
					</div>

					<div class="cv__field">
						<span id="cv-photos-label" class="cv__label">{{ t('Photos and videos') }} <span class="cv__optional">{{ t('(optional)') }}</span></span>
						<label class="cv__picker" :class="{ 'cv__picker--full': mediaFull || preparing }">
							<input
								ref="fileInput"
								class="cv__file"
								type="file"
								multiple
								:accept="ACCEPT_ATTRIBUTE"
								aria-labelledby="cv-photos-label"
								:disabled="mediaFull || preparing"
								@change="onPick">
							<svg
								viewBox="0 0 24 24"
								width="26"
								height="26"
								fill="none"
								stroke="currentColor"
								stroke-width="1.8"
								stroke-linecap="round"
								stroke-linejoin="round"
								aria-hidden="true">
								<rect
									x="3"
									y="5"
									width="18"
									height="14"
									rx="3" />
								<circle cx="9" cy="11" r="2" />
								<path d="M21 16l-5-5-8 8" />
							</svg>
							<span>{{ photos.length ? t('Add more photos or videos') : t('Choose photos or videos') }}</span>
							<small>{{ t('Up to %s photos (max %s each) and %s videos (max %s each)', { s: [limits.files, formatBytes(limits.fileBytes), limits.videos, formatBytes(limits.videoBytes)] }) }}</small>
						</label>

						<div class="cv__capture-row">
							<label class="cv__capture" :class="{ 'cv__capture--full': photoFull || preparing }">
								<input
									class="cv__capture-input"
									type="file"
									:accept="ACCEPT_PHOTO"
									capture="environment"
									:disabled="photoFull || preparing"
									@change="onPick">
								<svg
									viewBox="0 0 24 24"
									width="22"
									height="22"
									fill="none"
									stroke="currentColor"
									stroke-width="1.8"
									stroke-linecap="round"
									stroke-linejoin="round"
									aria-hidden="true">
									<path d="M4 8h3l1.5-2h7L17 8h3v11H4z" />
									<circle cx="12" cy="13.5" r="3.5" />
								</svg>
								<span>{{ t('Take a photo') }}</span>
							</label>
							<label class="cv__capture" :class="{ 'cv__capture--full': videoFull || preparing }">
								<input
									class="cv__capture-input"
									type="file"
									:accept="ACCEPT_VIDEO"
									capture="environment"
									:disabled="videoFull || preparing"
									@change="onPick">
								<svg
									viewBox="0 0 24 24"
									width="22"
									height="22"
									fill="none"
									stroke="currentColor"
									stroke-width="1.8"
									stroke-linecap="round"
									stroke-linejoin="round"
									aria-hidden="true">
									<rect
										x="3"
										y="6"
										width="13"
										height="12"
										rx="3" />
									<path d="m16 11 5-3v8l-5-3z" />
								</svg>
								<span>{{ t('Record a video') }}</span>
							</label>
						</div>

						<p class="cv__hint">
							{{ t('Photos are resized on this device before upload to make sending faster.') }}
						</p>

						<p v-if="preparing" class="cv__note cv__note--busy" role="status">
							<span class="cv__spinner" aria-hidden="true" />
							{{ t('Preparing photos…') }}
						</p>
						<p v-else-if="pickNote" class="cv__note" role="status">
							{{ pickNote }}
						</p>

						<ul v-if="photos.length" class="cv__previews">
							<li v-for="photo in photos" :key="photo.id" class="cv__preview">
								<video
									v-if="photo.kind === 'video'"
									:src="photo.url"
									:aria-label="t('Preview of %s', { s: photo.file.name })"
									controls
									muted
									playsinline
									preload="metadata" />
								<img
									v-else-if="!photo.broken"
									:src="photo.url"
									:alt="t('Preview of %s', { s: photo.file.name })"
									@error="photo.broken = true">
								<span v-else class="cv__preview-fallback">
									<svg
										viewBox="0 0 24 24"
										width="22"
										height="22"
										fill="none"
										stroke="currentColor"
										stroke-width="1.8"
										aria-hidden="true"><rect
											x="3"
											y="5"
											width="18"
											height="14"
											rx="3" /><path d="M21 16l-5-5-8 8" /></svg>
									{{ shortName(photo.file.name) }}
								</span>
								<button
									type="button"
									class="cv__remove"
									:aria-label="t('Remove %s', { s: photo.file.name })"
									@click="remove(photo.id)">
									<svg
										viewBox="0 0 24 24"
										width="16"
										height="16"
										fill="none"
										stroke="currentColor"
										stroke-width="2.4"
										stroke-linecap="round"
										aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
								</button>
								<span class="cv__size">{{ formatBytes(photo.file.size) }}</span>
							</li>
						</ul>
					</div>

					<div v-if="info.requiresPassword" class="cv__field">
						<label for="cv-password">{{ t('Password') }}</label>
						<input
							id="cv-password"
							v-model="password"
							class="cv__input"
							type="password"
							name="password"
							autocomplete="off"
							required
							:aria-invalid="fieldError === 'password'"
							:aria-describedby="fieldError === 'password' ? 'cv-error' : undefined">
						<p class="cv__hint">
							{{ t('You can find the password in your invitation.') }}
						</p>
					</div>

					<p
						v-if="error"
						id="cv-error"
						ref="errorBox"
						class="cv__error"
						role="alert"
						tabindex="-1">
						{{ error }}
					</p>

					<div v-if="sending" class="cv__progress">
						<progress :value="progress" max="100" :aria-label="t('Sending…')" />
						<span>{{ t('Sending…') }} {{ progress }}%</span>
					</div>

					<button type="submit" class="cv__button cv__button--primary cv__submit" :disabled="sending || preparing">
						{{ preparing ? t('Preparing…') : sending ? t('Sending…') : t('Send my memory') }}
					</button>

					<p class="cv__privacy">
						{{ t('Only %s will see what you send. Nothing is published, and nothing about you is stored except your name, your message, your photos and your videos.', { s: info.owner }) }}
					</p>
				</form>
			</template>
		</main>
	</div>
</template>

<script setup lang="ts">
import type { ContributeLimits } from '@/utils/contribute'

import { loadState } from '@nextcloud/initial-state'
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import ChronosMark from '@/components/ChronosMark.vue'
import OccasionDecor from '@/components/OccasionDecor.vue'
import { n, t } from '@/i18n'
import {
	ACCEPT_ATTRIBUTE,
	ACCEPT_PHOTO,
	ACCEPT_VIDEO,
	charsLeft,
	DEFAULT_LIMITS,
	errorSource,
	formatBytes,
	looksLikeVideo,
	pickMedia,
} from '@/utils/contribute'
import { occasionClass as occasionClassOf, occasionMeta } from '@/utils/occasion'
import { isOptimizablePhoto, optimizePhoto } from '@/utils/uploadOptimize'

interface ContributeInfo {
	title: string
	owner: string
	occasion?: string
	requiresPassword: boolean
	expiresAt: number
	limits: ContributeLimits
}

interface Photo {
	id: number
	/** original picked file, kept for duplicate detection even after shrinking */
	original: File
	/** file that will be uploaded (possibly optimized) */
	file: File
	url: string
	broken: boolean
	kind: 'image' | 'video'
}

const info = loadState<ContributeInfo>('chronos', 'contribute', {
	title: '',
	owner: '',
	requiresPassword: false,
	expiresAt: 0,
	limits: DEFAULT_LIMITS,
})
const limits = { ...DEFAULT_LIMITS, ...info.limits }
const occasion = computed(() => occasionMeta(info.occasion))
const occasionClass = computed(() => occasionClassOf(info.occasion))

const name = ref('')
const text = ref('')
const password = ref('')
const photos = ref<Photo[]>([])
const preparing = ref(false)
const videoCount = computed(() => photos.value.filter((p) => p.kind === 'video').length)
const photoCount = computed(() => photos.value.length - videoCount.value)
const photoFull = computed(() => photoCount.value >= limits.files)
const videoFull = computed(() => videoCount.value >= limits.videos)
const mediaFull = computed(() => photoFull.value && videoFull.value)
const sending = ref(false)
const progress = ref(0)
const done = ref(false)
const sentName = ref('')
const error = ref<string | null>(null)
const fieldError = ref<'name' | 'password' | null>(null)
const pickNote = ref<string | null>(null)
const nameInput = ref<HTMLInputElement | null>(null)
const fileInput = ref<HTMLInputElement | null>(null)
const errorBox = ref<HTMLElement | null>(null)
let counter = 0

const left = computed(() => charsLeft(text.value, limits.text))

/**
 * @param value file name
 */
function shortName(value: string): string {
	return value.length > 18 ? value.slice(0, 15) + '…' : value
}

/**
 * @param event change event of the file input
 */
async function onPick(event: Event): Promise<void> {
	const input = event.target as HTMLInputElement
	const picked = Array.from(input.files ?? [])
	input.value = ''
	if (picked.length === 0) {
		return
	}
	const { accepted, problems } = pickMedia(photos.value.map((p) => p.original), picked, limits)
	const first = problems[0]
	if (!first) {
		pickNote.value = null
	} else if (first.problem === 'too_many_photos') {
		pickNote.value = t('You can add up to %s photos.', { s: limits.files })
	} else if (first.problem === 'too_many_videos') {
		pickNote.value = t('You can add up to %s videos.', { s: limits.videos })
	} else if (first.problem === 'too_large') {
		pickNote.value = t('“%s” is larger than %s and was left out.', { s: [first.name, formatBytes(first.maxBytes ?? limits.fileBytes)] })
	} else if (first.problem === 'not_media') {
		pickNote.value = t('“%s” is not a photo or video and was left out.', { s: first.name })
	} else {
		pickNote.value = t('“%s” is already in the list.', { s: first.name })
	}
	if (accepted.length === 0) {
		return
	}
	preparing.value = true
	try {
		for (const original of accepted) {
			if (photos.value.some((p) => p.original === original)) {
				continue
			}
			const video = looksLikeVideo(original)
			// Shrink phone photos one at a time to keep memory use low on mobile.
			const file = !video && isOptimizablePhoto(original) ? await optimizePhoto(original) : original
			photos.value.push({
				id: ++counter,
				original,
				file,
				url: URL.createObjectURL(file),
				broken: false,
				kind: video ? 'video' : 'image',
			})
		}
	} finally {
		preparing.value = false
	}
}

/**
 * @param id preview id
 */
function remove(id: number): void {
	const photo = photos.value.find((p) => p.id === id)
	if (photo) {
		URL.revokeObjectURL(photo.url)
	}
	photos.value = photos.value.filter((p) => p.id !== id)
	pickNote.value = null
	void nextTick(() => fileInput.value?.focus())
}

/**
 * @param message already translated
 * @param field input to blame
 */
async function fail(message: string, field: 'name' | 'password' | null = null): Promise<void> {
	error.value = message
	fieldError.value = field
	await nextTick()
	errorBox.value?.focus()
}

/**
 *
 */
async function submit(): Promise<void> {
	error.value = null
	fieldError.value = null
	if (name.value.trim() === '') {
		await fail(t(errorSource('name_required')), 'name')
		nameInput.value?.focus()
		return
	}
	if (text.value.trim() === '' && photos.value.length === 0) {
		await fail(t(errorSource('empty')))
		return
	}
	if (info.requiresPassword && password.value === '') {
		await fail(t(errorSource('password')), 'password')
		return
	}

	const form = new FormData()
	form.append('name', name.value.trim())
	form.append('text', text.value)
	if (info.requiresPassword) {
		form.append('password', password.value)
	}
	photos.value.forEach((photo, index) => form.append('photo' + index, photo.file, photo.file.name))

	sending.value = true
	progress.value = 0
	const result = await post(form)
	sending.value = false

	if (result.ok) {
		sentName.value = name.value.trim()
		clearPhotos()
		text.value = ''
		password.value = ''
		done.value = true
		return
	}
	await fail(t(errorSource(result.code)), result.code === 'password' ? 'password' : null)
}

/**
 * @param form the fields to send; the page's own address is the endpoint
 */
function post(form: FormData): Promise<{ ok: boolean, code?: string }> {
	return new Promise((resolve) => {
		const request = new XMLHttpRequest()
		request.open('POST', window.location.pathname)
		request.setRequestHeader('Accept', 'application/json')
		request.upload.onprogress = (event) => {
			if (event.lengthComputable) {
				progress.value = Math.round((event.loaded / event.total) * 100)
			}
		}
		request.onerror = () => resolve({ ok: false, code: 'network' })
		request.ontimeout = () => resolve({ ok: false, code: 'network' })
		request.onload = () => {
			if (request.status >= 200 && request.status < 300) {
				resolve({ ok: true })
				return
			}
			let code: string | undefined
			try {
				code = JSON.parse(request.responseText)?.code
			} catch {
				code = undefined
			}
			if (code === undefined) {
				code = request.status === 429 ? 'rate' : request.status === 413 ? 'file_too_large' : undefined
			}
			resolve({ ok: false, code })
		}
		request.send(form)
	})
}

/**
 *
 */
function clearPhotos(): void {
	photos.value.forEach((p) => URL.revokeObjectURL(p.url))
	photos.value = []
	pickNote.value = null
}

/**
 *
 */
function again(): void {
	done.value = false
	error.value = null
	void nextTick(() => document.getElementById('cv-text')?.focus())
}

// An error about one field disappears as soon as the person starts fixing it.
watch([name, password], () => {
	if (fieldError.value !== null) {
		error.value = null
		fieldError.value = null
	}
})

onBeforeUnmount(clearPhotos)
</script>

<style>
.chronos-contribute,
#chronos-contribute {
	display: block;
	min-height: 100vh;
}
</style>

<style scoped>
.cv {
	--cv-bg: #14151f;
	--cv-glow: rgba(242, 165, 65, 0.22);
	--cv-card: rgba(31, 33, 50, 0.92);
	--cv-text: #f7f3ec;
	--cv-muted: rgba(247, 243, 236, 0.74);
	--cv-line: rgba(255, 255, 255, 0.16);
	--cv-field: rgba(255, 255, 255, 0.07);
	--cv-accent: #f2a541;
	--cv-accent-text: #1a1305;
	--cv-error: #ffb4a8;
	--cv-error-bg: rgba(255, 99, 71, 0.14);
	--cv-accent: #f2a541;
	--cv-glow: rgba(242, 165, 65, 0.22);
	/* Cover the Nextcloud guest layout (logo, footer, blue backdrop): this page is a card of its own. */
	position: fixed;
	inset: 0;
	z-index: 100;
	overflow-y: auto;
	display: flex;
	justify-content: center;
	align-items: flex-start;
	padding: calc(20px + env(safe-area-inset-top)) 14px calc(48px + env(safe-area-inset-bottom));
	background:
		radial-gradient(80% 50% at 50% -8%, var(--cv-glow), transparent 70%),
		var(--cv-bg);
	color: var(--cv-text);
	font-family: var(--font-face, system-ui, -apple-system, 'Segoe UI', sans-serif);
	box-sizing: border-box;
}

@media (prefers-color-scheme: light) {
	.cv {
		--cv-bg: #f4eee2;
		--cv-glow: rgba(242, 165, 65, 0.3);
		--cv-card: #fffdf8;
		--cv-text: #23253a;
		--cv-muted: #55586e;
		--cv-line: rgba(35, 37, 58, 0.2);
		--cv-field: #ffffff;
		--cv-error: #a02514;
		--cv-error-bg: #fdeae6;
	}
}

.cv *,
.cv *::before,
.cv *::after {
	box-sizing: border-box;
}

.cv__card {
	width: min(560px, 100%);
	margin-top: clamp(0px, 4vh, 40px);
	padding: 26px 20px 24px;
	border: 1px solid var(--cv-line);
	border-radius: 24px;
	background: var(--cv-card);
	box-shadow: 0 24px 60px rgba(0, 0, 0, 0.28);
	display: flex;
	flex-direction: column;
	gap: 14px;
}

.cv__brand {
	width: 34px;
	height: 34px;
	color: var(--cv-accent);
}

.cv__brand :deep(svg) {
	width: 100%;
	height: 100%;
}

.cv__occasion {
	display: inline-flex;
	align-items: center;
	gap: 8px;
	align-self: flex-start;
	margin: -4px 0 -4px;
	padding: 5px 12px;
	border: 1px solid color-mix(in srgb, var(--cv-accent) 55%, transparent);
	border-radius: 999px;
	background: color-mix(in srgb, var(--cv-accent) 14%, transparent);
	color: var(--cv-accent);
	font-size: 0.82rem;
	font-weight: 700;
	letter-spacing: 0.04em;
}

.cv__occasion-glyph {
	font-size: 1rem;
	line-height: 1;
}

.cv__eyebrow {
	margin: 4px 0 -8px;
	font-size: 0.78rem;
	letter-spacing: 0.14em;
	text-transform: uppercase;
	color: var(--cv-accent);
	font-weight: 700;
}

.cv h1 {
	margin: 0;
	font-family: var(--chronos-serif, Georgia, serif);
	font-size: clamp(1.7rem, 7vw, 2.4rem);
	line-height: 1.12;
	font-weight: 600;
	overflow-wrap: anywhere;
	color: var(--cv-text);
}

.cv__lead {
	margin: 0;
	color: var(--cv-muted);
	line-height: 1.5;
}

.cv__form {
	display: flex;
	flex-direction: column;
	gap: 18px;
	margin-top: 6px;
}

.cv__field {
	display: flex;
	flex-direction: column;
	gap: 7px;
	min-width: 0;
}

.cv__field label,
.cv__label {
	font-weight: 650;
	font-size: 0.95rem;
}

.cv__optional {
	font-weight: 400;
	color: var(--cv-muted);
	font-size: 0.85rem;
}

.cv__input {
	width: 100%;
	min-height: 48px;
	padding: 11px 14px;
	border: 1px solid var(--cv-line);
	border-radius: 14px;
	background: var(--cv-field);
	color: var(--cv-text);
	font: inherit;
	font-size: 1rem;
}

.cv__textarea {
	min-height: 140px;
	resize: vertical;
	line-height: 1.5;
}

.cv__input:focus-visible,
.cv__button:focus-visible,
.cv__remove:focus-visible,
.cv__error:focus-visible {
	outline: 3px solid var(--cv-accent);
	outline-offset: 2px;
}

.cv__input[aria-invalid='true'] {
	border-color: var(--cv-error);
}

.cv__hint {
	margin: 0;
	font-size: 0.82rem;
	color: var(--cv-muted);
}

.cv__hint--warn {
	color: var(--cv-accent);
	font-weight: 600;
}

.cv__picker {
	position: relative;
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 4px;
	padding: 18px 14px;
	min-height: 96px;
	border: 2px dashed var(--cv-line);
	border-radius: 16px;
	background: var(--cv-field);
	text-align: center;
	font-weight: 650;
	cursor: pointer;
	transition: border-color 150ms ease, background-color 150ms ease;
}

.cv__picker svg {
	color: var(--cv-accent);
}

.cv__picker small {
	font-weight: 400;
	color: var(--cv-muted);
}

.cv__picker:hover,
.cv__picker:focus-within {
	border-color: var(--cv-accent);
}

.cv__capture-row {
	display: none;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 10px;
}

.cv__capture {
	position: relative;
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 8px;
	min-height: 52px;
	padding: 10px 12px;
	border: 1px solid var(--cv-line);
	border-radius: 14px;
	background: var(--cv-field);
	color: var(--cv-text);
	font-weight: 650;
	font-size: 0.92rem;
	text-align: center;
	cursor: pointer;
	touch-action: manipulation;
}

.cv__capture svg {
	flex: 0 0 auto;
	color: var(--cv-accent);
}

.cv__capture:focus-within {
	outline: 3px solid var(--cv-accent);
	outline-offset: 2px;
}

.cv__capture--full {
	opacity: 0.5;
	cursor: not-allowed;
}

.cv__capture-input {
	position: absolute;
	inset: 0;
	width: 100%;
	height: 100%;
	opacity: 0;
	cursor: pointer;
	font-size: 0;
}

.cv__picker:focus-within {
	outline: 3px solid var(--cv-accent);
	outline-offset: 2px;
}

.cv__picker--full {
	opacity: 0.55;
	cursor: not-allowed;
}

.cv__file {
	position: absolute;
	inset: 0;
	width: 100%;
	height: 100%;
	opacity: 0;
	cursor: pointer;
	font-size: 0;
}

.cv__note {
	margin: 0;
	font-size: 0.88rem;
	color: var(--cv-accent);
}

.cv__note--busy {
	display: flex;
	align-items: center;
	gap: 8px;
}

.cv__spinner {
	width: 14px;
	height: 14px;
	flex: 0 0 auto;
	border: 2px solid color-mix(in srgb, var(--cv-accent) 30%, transparent);
	border-top-color: var(--cv-accent);
	border-radius: 50%;
	animation: cv-spin 700ms linear infinite;
}

@keyframes cv-spin {
	to {
		transform: rotate(360deg);
	}
}

.cv__previews {
	list-style: none;
	margin: 4px 0 0;
	padding: 0;
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 10px;
}

.cv__preview {
	position: relative;
	aspect-ratio: 1;
	border-radius: 14px;
	overflow: hidden;
	border: 1px solid var(--cv-line);
	background: var(--cv-field);
}

.cv__preview img,
.cv__preview video {
	width: 100%;
	height: 100%;
	object-fit: cover;
	display: block;
}

.cv__preview-fallback {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	gap: 4px;
	height: 100%;
	padding: 6px;
	font-size: 0.74rem;
	text-align: center;
	color: var(--cv-muted);
	overflow-wrap: anywhere;
}

.cv__remove {
	position: absolute;
	top: 4px;
	right: 4px;
	width: 36px;
	height: 36px;
	display: grid;
	place-items: center;
	border: 0;
	border-radius: 50%;
	background: rgba(15, 16, 26, 0.82);
	color: #fff;
	cursor: pointer;
	touch-action: manipulation;
}

.cv__remove::after {
	content: '';
	position: absolute;
	inset: -4px;
}

.cv__size {
	position: absolute;
	left: 6px;
	bottom: 6px;
	padding: 2px 8px;
	border-radius: 999px;
	background: rgba(15, 16, 26, 0.78);
	color: #fff;
	font-size: 0.72rem;
}

.cv__error {
	margin: 0;
	padding: 12px 14px;
	border-radius: 12px;
	border-left: 4px solid var(--cv-error);
	background: var(--cv-error-bg);
	color: var(--cv-error);
	font-weight: 600;
	line-height: 1.4;
}

.cv__progress {
	display: flex;
	flex-direction: column;
	gap: 6px;
	font-size: 0.88rem;
	color: var(--cv-muted);
}

.cv__progress progress {
	width: 100%;
	height: 10px;
	accent-color: var(--cv-accent);
}

.cv__button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-height: 52px;
	padding: 12px 24px;
	border: 1px solid var(--cv-line);
	border-radius: 999px;
	background: transparent;
	color: var(--cv-text);
	font: inherit;
	font-weight: 700;
	font-size: 1.02rem;
	cursor: pointer;
	transition: transform 120ms ease, box-shadow 160ms ease;
}

.cv__button--primary {
	background: linear-gradient(180deg, #ffd08a -40%, var(--cv-accent) 60%, #d98a1f);
	border-color: transparent;
	color: var(--cv-accent-text);
	box-shadow: 0 8px 22px rgba(242, 165, 65, 0.3);
}

.cv__button:hover:not([disabled]) {
	transform: translateY(-1px);
}

.cv__button:active:not([disabled]) {
	transform: scale(0.98);
}

.cv__button[disabled] {
	opacity: 0.6;
	cursor: progress;
}

.cv__submit {
	width: 100%;
}

.cv__privacy {
	margin: 0;
	font-size: 0.82rem;
	line-height: 1.45;
	color: var(--cv-muted);
	text-align: center;
}

.cv__done {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 14px;
	padding: 18px 0 8px;
	text-align: center;
}

.cv__done p {
	margin: 0;
	color: var(--cv-muted);
	line-height: 1.5;
	max-width: 36ch;
}

.cv__check {
	width: 84px;
	height: 84px;
	color: var(--cv-accent);
}

.cv__check circle,
.cv__check path {
	stroke-dasharray: 160;
	stroke-dashoffset: 160;
	animation: cv-draw 700ms ease-out 100ms forwards;
}

.cv__check path {
	stroke-dasharray: 50;
	stroke-dashoffset: 50;
	animation-delay: 500ms;
}

@keyframes cv-draw {
	to {
		stroke-dashoffset: 0;
	}
}

@media (min-width: 420px) {
	.cv__previews {
		grid-template-columns: repeat(3, minmax(0, 1fr));
	}
}

@media (hover: none), (pointer: coarse) {
	.cv__capture-row {
		display: grid;
	}

	.cv__picker {
		min-height: 104px;
	}

	.cv__button,
	.cv__picker,
	.cv__capture {
		touch-action: manipulation;
	}
}

@media (min-width: 560px) {
	.cv {
		padding-top: calc(32px + env(safe-area-inset-top));
	}

	.cv__card {
		padding: 36px 36px 30px;
	}

	.cv__previews {
		grid-template-columns: repeat(5, minmax(0, 1fr));
	}
}

/* Occasion templates: each occasion gives the page its own warm glow and accent. */
.cv.chronos-occasion--wedding {
	--cv-accent: #f0b7c0;
	--cv-glow: rgba(240, 183, 192, 0.28);
}

.cv.chronos-occasion--baptism {
	--cv-accent: #9ed8ef;
	--cv-glow: rgba(158, 216, 239, 0.28);
}

.cv.chronos-occasion--anniversary {
	--cv-accent: #f3d9a4;
	--cv-glow: rgba(243, 217, 164, 0.28);
}

.cv.chronos-occasion--birthday {
	--cv-accent: #ffb37a;
	--cv-glow: rgba(255, 179, 122, 0.3);
}

.cv.chronos-occasion--graduation {
	--cv-accent: #9fe0c0;
	--cv-glow: rgba(159, 224, 192, 0.28);
}

@media (prefers-reduced-motion: reduce) {
	.cv__check circle,
	.cv__check path,
	.cv__spinner {
		animation: none;
		stroke-dashoffset: 0;
	}

	.cv__button,
	.cv__picker,
	.cv__capture {
		transition: none;
	}
}
</style>
