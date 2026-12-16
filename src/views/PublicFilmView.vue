<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="pf">
		<div class="pf__shell">
			<header class="pf__brand">
				<ChronosMark class="pf__mark" />
				<span>Chronos</span>
			</header>

			<main class="pf__main" aria-labelledby="pf-title">
				<p class="pf__eyebrow">
					{{ t('A film for you') }}
				</p>
				<h1 id="pf-title" class="pf__title">
					{{ heading }}
				</h1>

				<div
					class="pf__stage"
					:class="{ 'pf__stage--playing': phase === 'playing', 'pf__stage--locked': info.requiresPassword && phase !== 'playing' }"
					:style="{ '--ratio': ratio, '--ratio-n': ratioN }">
					<span class="pf__edge pf__edge--left" aria-hidden="true" />
					<span class="pf__edge pf__edge--right" aria-hidden="true" />

					<video
						v-if="src"
						ref="video"
						class="pf__video"
						:src="src"
						controls
						playsinline
						preload="metadata"
						controlslist="nodownload"
						disablepictureinpicture
						:aria-label="title || t('The shared film')"
						@loadedmetadata="onMeta"
						@error="onVideoError" />

					<div v-if="phase !== 'playing'" class="pf__cover">
						<form
							v-if="info.requiresPassword"
							class="pf__lock"
							novalidate
							@submit.prevent="start">
							<p id="pf-lock-text" class="pf__lead">
								{{ t('This film is protected by a password.') }}
							</p>
							<label class="pf__label" for="pf-password">{{ t('Password') }}</label>
							<input
								id="pf-password"
								ref="passwordField"
								v-model="password"
								class="pf__input"
								type="password"
								autocomplete="off"
								autocapitalize="off"
								spellcheck="false"
								aria-describedby="pf-lock-text"
								:aria-invalid="error !== ''"
								:disabled="phase === 'loading'">
							<button
								type="submit"
								class="pf__button"
								:disabled="phase === 'loading' || password === ''">
								{{ phase === 'loading' ? t('Opening…') : t('Watch the film') }}
							</button>
						</form>
						<template v-else>
							<button
								type="button"
								class="pf__play"
								:disabled="phase === 'loading'"
								@click="start">
								<svg
									viewBox="0 0 64 64"
									width="64"
									height="64"
									aria-hidden="true"
									focusable="false">
									<circle
										class="pf__play-ring"
										cx="32"
										cy="32"
										r="29"
										fill="none"
										stroke="currentColor"
										stroke-width="2.5" />
									<path d="M26 20v24l20-12z" fill="currentColor" />
								</svg>
								<span>{{ phase === 'loading' ? t('Opening…') : t('Play the film') }}</span>
							</button>
						</template>
					</div>
				</div>

				<p v-if="error" class="pf__error" role="alert">
					{{ error }}
				</p>
			</main>

			<footer class="pf__foot">
				{{ t('Shared with Chronos for Nextcloud. The film plays from the server of the person who sent it.') }}
			</footer>
		</div>
	</div>
</template>

<script setup lang="ts">
import { loadState } from '@nextcloud/initial-state'
import { computed, nextTick, ref } from 'vue'
import ChronosMark from '@/components/ChronosMark.vue'
import { t } from '@/i18n'

interface FilmInfo {
	requiresPassword: boolean
	title: string
	startUrl: string
}

const info = loadState<FilmInfo>('chronos', 'film', { requiresPassword: false, title: '', startUrl: '' })

const phase = ref<'ready' | 'loading' | 'playing'>('ready')
const password = ref('')
const error = ref('')
const src = ref('')
const title = ref(info.title)
const ratio = ref('16 / 9')
const ratioN = ref('1.7778')
const video = ref<HTMLVideoElement | null>(null)
const passwordField = ref<HTMLInputElement | null>(null)

const heading = computed(() => (title.value !== '' ? title.value : t('A film was shared with you')))

/**
 * Starts the film: the server checks the password, counts one visit and
 * answers with the address of the video.
 */
async function start(): Promise<void> {
	if (phase.value === 'loading' || info.startUrl === '') {
		return
	}
	phase.value = 'loading'
	error.value = ''
	try {
		const response = await fetch(info.startUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
			credentials: 'same-origin',
			body: JSON.stringify(info.requiresPassword ? { password: password.value } : {}),
		})
		if (response.status === 403) {
			error.value = t('That password does not match.')
			phase.value = 'ready'
			password.value = ''
			await nextTick()
			passwordField.value?.focus()
			return
		}
		if (response.status === 429) {
			error.value = t('Too many attempts right now. Please wait a few minutes and try again.')
			phase.value = 'ready'
			return
		}
		if (!response.ok) {
			error.value = t('This film is not available any more. Ask the person who sent it for a new link.')
			phase.value = 'ready'
			return
		}
		const data = await response.json() as { src?: string, title?: string }
		if (typeof data.src !== 'string' || data.src === '') {
			throw new Error('no source')
		}
		title.value = data.title ?? title.value
		src.value = data.src
		password.value = ''
		phase.value = 'playing'
		await nextTick()
		// started by a click: browsers allow the sound
		void video.value?.play().catch(() => {
			// the controls are there; the viewer presses play
		})
	} catch {
		error.value = t('No connection. Please try again.')
		phase.value = 'ready'
	}
}

/**
 * The stage takes the shape of the film (16:9, vertical, square).
 */
function onMeta(): void {
	const el = video.value
	if (el && el.videoWidth > 0 && el.videoHeight > 0) {
		ratio.value = `${el.videoWidth} / ${el.videoHeight}`
		ratioN.value = String(el.videoWidth / el.videoHeight)
	}
}

/**
 * A stream that stops working (the link was switched off, a ticket ran out).
 */
function onVideoError(): void {
	src.value = ''
	phase.value = 'ready'
	error.value = t('The film could not be loaded. Reload the page to try again.')
}
</script>

<style>
#chronos-film {
	display: block;
	min-height: 100vh;
}
</style>

<style scoped>
.pf {
	--pf-bg: #14151f;
	--pf-glow: rgba(242, 165, 65, 0.24);
	--pf-text: #f7f3ec;
	--pf-muted: rgba(247, 243, 236, 0.74);
	--pf-line: rgba(255, 255, 255, 0.16);
	--pf-field: rgba(255, 255, 255, 0.08);
	--pf-accent: #f2a541;
	--pf-accent-text: #1a1305;
	--pf-error: #ffb4a8;
	--pf-stage: #000;
	/* Cover the Nextcloud guest layout (logo, footer, blue backdrop): the film page is a stage of its own. */
	position: fixed;
	inset: 0;
	z-index: 100;
	overflow-y: auto;
	background:
		radial-gradient(80% 55% at 50% -10%, var(--pf-glow), transparent 70%),
		var(--pf-bg);
	color: var(--pf-text);
	font-family: var(--font-face, system-ui, -apple-system, 'Segoe UI', sans-serif);
}

@media (prefers-color-scheme: light) {
	.pf {
		--pf-bg: #f4eee2;
		--pf-glow: rgba(242, 165, 65, 0.32);
		--pf-text: #23253a;
		--pf-muted: #55586e;
		--pf-line: rgba(35, 37, 58, 0.22);
		--pf-field: #ffffff;
		--pf-error: #a02514;
	}
}

.pf *,
.pf *::before,
.pf *::after {
	box-sizing: border-box;
}

.pf__shell {
	min-height: 100%;
	display: flex;
	flex-direction: column;
	gap: 18px;
	width: min(1100px, 100%);
	margin: 0 auto;
	padding: 18px clamp(12px, 3vw, 32px) 24px;
}

.pf__brand {
	display: flex;
	align-items: center;
	gap: 10px;
	font-family: var(--chronos-serif, serif);
	font-size: 1.25rem;
	color: var(--pf-muted);
}

.pf__mark {
	width: 26px;
	height: 26px;
	color: var(--pf-accent);
}

.pf__main {
	flex: 1 1 auto;
	display: flex;
	flex-direction: column;
	justify-content: center;
	gap: 12px;
	min-width: 0;
}

.pf__eyebrow {
	margin: 0;
	font-size: 0.78rem;
	font-weight: 700;
	letter-spacing: 0.16em;
	text-transform: uppercase;
	color: var(--pf-accent);
	text-align: center;
}

.pf__title {
	margin: 0 0 6px;
	text-align: center;
	font-family: var(--chronos-serif, serif);
	font-weight: 600;
	font-size: clamp(1.6rem, 4.6vw, 2.8rem);
	line-height: 1.12;
	overflow-wrap: anywhere;
	animation: pf-in 700ms cubic-bezier(0.2, 0.8, 0.2, 1) both;
}

/* ---- the stage ---- */
.pf__stage {
	position: relative;
	width: min(100%, calc(76dvh * var(--ratio-n, 1.7778)));
	aspect-ratio: var(--ratio);
	margin-inline: auto;
	border-radius: 14px;
	overflow: hidden;
	background: var(--pf-stage);
	box-shadow: 0 24px 64px rgba(0, 0, 0, 0.42), 0 0 0 1px rgba(255, 255, 255, 0.08);
	animation: pf-in 800ms cubic-bezier(0.2, 0.8, 0.2, 1) 120ms both;
	min-height: 180px;
}

.pf__stage--locked {
	aspect-ratio: auto;
	min-height: 320px;
}

.pf__stage--locked .pf__cover {
	position: relative;
	min-height: 320px;
}

.pf__edge {
	position: absolute;
	inset-block: 8px;
	width: 5px;
	z-index: 3;
	background: repeating-linear-gradient(to bottom, rgba(247, 243, 236, 0.3) 0 6px, transparent 6px 14px);
	border-radius: 2px;
	pointer-events: none;
	transition: opacity 400ms ease;
}

.pf__edge--left {
	inset-inline-start: 5px;
}

.pf__edge--right {
	inset-inline-end: 5px;
}

.pf__stage--playing .pf__edge {
	opacity: 0;
}

.pf__video {
	position: absolute;
	inset: 0;
	width: 100%;
	height: 100%;
	object-fit: contain;
	background: #000;
	z-index: 1;
}

.pf__cover {
	position: absolute;
	inset: 0;
	z-index: 2;
	display: grid;
	place-items: center;
	padding: 24px;
	background:
		radial-gradient(70% 90% at 50% 40%, rgba(242, 165, 65, 0.3), transparent 70%),
		linear-gradient(160deg, #14151f, #2b2d42);
	color: #f7f3ec;
}

.pf__play {
	display: inline-flex;
	flex-direction: column;
	align-items: center;
	gap: 12px;
	padding: 10px 18px;
	border: 0;
	border-radius: 18px;
	background: transparent;
	color: #f7f3ec;
	font: inherit;
	font-weight: 600;
	font-size: 1.05rem;
	cursor: pointer;
}

.pf__play svg {
	width: clamp(64px, 14vw, 92px);
	height: auto;
	color: #ffd08a;
	filter: drop-shadow(0 6px 18px rgba(0, 0, 0, 0.5));
	transition: transform 220ms ease;
}

.pf__play:hover svg {
	transform: scale(1.07);
}

.pf__play-ring {
	stroke-dasharray: 8 6;
	transform-origin: 32px 32px;
	animation: pf-spin 40s linear infinite;
}

.pf__play:focus-visible,
.pf__button:focus-visible,
.pf__input:focus-visible {
	outline: 3px solid #ffd08a;
	outline-offset: 3px;
}

.pf__play:disabled {
	opacity: 0.7;
	cursor: default;
}

.pf__lock {
	display: flex;
	flex-direction: column;
	gap: 10px;
	width: min(340px, 100%);
}

.pf__lead {
	margin: 0;
	text-align: center;
	font-family: var(--chronos-serif, serif);
	font-size: 1.15rem;
}

.pf__label {
	font-weight: 600;
	font-size: 0.9rem;
}

.pf__input {
	min-height: 46px;
	padding: 0 14px;
	border-radius: 12px;
	border: 1px solid rgba(255, 255, 255, 0.28);
	background: rgba(255, 255, 255, 0.09);
	color: #fff;
	font: inherit;
}

.pf__button {
	min-height: 48px;
	border: 0;
	border-radius: 999px;
	background: var(--pf-accent);
	color: var(--pf-accent-text);
	font: inherit;
	font-weight: 700;
	cursor: pointer;
	transition: background-color 160ms ease, transform 160ms ease;
}

.pf__button:hover:not(:disabled) {
	background: #ffd08a;
}

.pf__button:active:not(:disabled) {
	transform: scale(0.98);
}

.pf__button:disabled {
	opacity: 0.55;
	cursor: default;
}

.pf__error {
	margin: 0 auto;
	max-width: 560px;
	padding: 10px 16px;
	border-radius: 12px;
	background: rgba(255, 99, 71, 0.14);
	color: var(--pf-error);
	text-align: center;
	font-weight: 600;
}

.pf__foot {
	text-align: center;
	font-size: 0.82rem;
	color: var(--pf-muted);
}

@keyframes pf-in {
	from {
		opacity: 0;
		transform: translateY(12px);
	}

	to {
		opacity: 1;
		transform: none;
	}
}

@keyframes pf-spin {
	to {
		transform: rotate(360deg);
	}
}

@media (prefers-reduced-motion: reduce) {
	.pf__title,
	.pf__stage {
		animation: none;
	}

	.pf__play-ring {
		animation: none;
	}

	.pf__play svg,
	.pf__button,
	.pf__edge {
		transition: none;
	}
}

@media (max-width: 560px) {
	.pf__shell {
		padding-top: 12px;
	}

	.pf__stage {
		border-radius: 10px;
	}
}
</style>
