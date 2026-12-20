<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="chronos-section" :class="occasionClass">
		<div class="chronos-section__head">
			<RouterLink to="/capsules" class="chronos-nav__link">{{ t('Back') }}</RouterLink>
			<h1>{{ detail?.capsule.title || t('Untitled capsule') }}</h1>
			<span v-if="detail" class="chronos-chip" :class="stateClass">{{ stateLabel }}</span>
			<span v-if="detail && occasion.id !== 'classic'" class="chronos-chip chronos-chip--occasion">
				<span aria-hidden="true">{{ occasion.glyph }}</span> {{ t(occasion.label) }}
			</span>
		</div>

		<p v-if="loading" class="chronos-status" role="status">
			{{ t('Loading…') }}
		</p>
		<p v-else-if="error" class="chronos-alert" role="alert">
			{{ error }}
		</p>

		<section
			v-if="detail && occasion.id !== 'classic'"
			class="chronos-occasion-hero"
			:class="occasionClass"
			:aria-label="t('%s theme', { s: t(occasion.label) })">
			<OccasionDecor :occasion="detail.capsule.occasion" variant="hero" />
			<div class="chronos-occasion-hero__content">
				<p class="chronos-occasion-hero__theme">
					<span class="chronos-occasion-hero__glyph" aria-hidden="true">{{ occasion.glyph }}</span>
					{{ t(occasion.label) }}
				</p>
				<p class="chronos-occasion-hero__tagline">
					{{ t(occasion.tagline) }}
				</p>
			</div>
		</section>

		<SealCeremony
			v-if="sealCeremony && detail"
			:title="detail.capsule.title"
			:unlockAt="detail.capsule.unlockAt"
			:occasion="detail.capsule.occasion"
			@close="sealCeremony = false" />
		<UnsealCeremony
			v-if="unsealCeremony && detail"
			:title="detail.capsule.title"
			:sealedAt="detail.capsule.sealedAt ?? null"
			:letter="letter"
			:items="items"
			:occasion="detail.capsule.occasion"
			@adopt="adopt"
			@reply="reply"
			@close="unsealCeremony = false" />

		<template v-if="detail">
			<div class="chronos-detail">
				<div class="chronos-panel">
					<div v-if="detail.capsule.state === 'sealed'" class="chronos-seal-stage">
						<SealStage :label="t('Sealed capsule')" :title="detail.capsule.title" :soon="unlockSoon" />
					</div>
					<div v-else-if="detail.capsule.state === 'broken'" class="chronos-broken-banner" role="alert">
						<BrokenSeal class="chronos-broken-banner__seal" />
						<p>{{ t('The seal of this capsule was broken by its creator before the unlock date.') }}</p>
					</div>
					<CapsuleMosaic
						v-if="coverUrls.length && contentVisible"
						class="chronos-mosaic--hero"
						:urls="coverUrls"
						:label="t('Photos in this capsule')" />

					<p class="chronos-hint">
						{{ t('Unlocks on %s', { s: unlockText }) }}
					</p>

					<CountdownClock
						v-if="detail.capsule.state === 'sealed'"
						:remaining="detail.capsule.remaining"
						:unlockAt="detail.capsule.unlockAt" />

					<p v-if="detail.editable" class="chronos-hint">
						{{ t('This is a draft. Nothing is encrypted until you seal it.') }}
					</p>

					<div v-if="detail.editable" class="chronos-field">
						<OccasionPicker
							:modelValue="editOccasion"
							:legend="t('Occasion')"
							:disabled="busyOccasion"
							:hint="t('Choose a theme: colours, ornaments and ceremony animation follow the occasion.')"
							@update:modelValue="onOccasionPicked" />
					</div>

					<div v-if="detail.editable" class="chronos-draft-date">
						<div class="chronos-field">
							<label for="capsule-edit-date">{{ t('Unlock date') }}</label>
							<input
								id="capsule-edit-date"
								v-model="editAt"
								class="chronos-input"
								type="datetime-local"
								:min="minAt">
						</div>
						<button
							type="button"
							class="chronos-button"
							:disabled="busyDate || !editAt"
							@click="saveDate">
							{{ busyDate ? t('Saving…') : t('Change date') }}
						</button>
						<p v-if="unlockDue" class="chronos-alert chronos-draft-date__warn" role="alert">
							{{ t('The unlock date is already in the past. Pick a new one before sealing.') }}
						</p>
					</div>

					<div v-if="detail.editable" class="chronos-field">
						<label for="capsule-letter">{{ t('Letter') }}</label>
						<textarea
							id="capsule-letter"
							v-model="letterText"
							class="chronos-textarea"
							:placeholder="t('Write what you want them to read on that day…')" />
						<div class="chronos-link-row">
							<button
								type="button"
								class="chronos-button"
								:disabled="busyLetter"
								@click="saveLetter">
								{{ busyLetter ? t('Saving…') : t('Save letter') }}
							</button>
						</div>
					</div>

					<div v-if="detail.editable" class="chronos-field">
						<label for="capsule-upload">{{ t('Add files') }}</label>
						<input
							id="capsule-upload"
							class="chronos-input"
							type="file"
							multiple
							@change="upload">
						<p class="chronos-hint">
							{{ t('Photos, videos, voice notes, documents. They are encrypted on seal.') }}
						</p>
					</div>
				</div>

				<aside class="chronos-panel">
					<h2>{{ detail.editable ? t('Seal') : t('Actions') }}</h2>
					<template v-if="detail.editable">
						<p class="chronos-hint">
							{{ t('Sealing encrypts every item with a key only the unlock date can release. After this you cannot add anything.') }}
						</p>
						<button
							type="button"
							class="chronos-button chronos-button--primary"
							:disabled="busySeal"
							@click="seal">
							{{ busySeal ? t('Sealing…') : t('Seal the capsule') }}
						</button>
					</template>
					<template v-else>
						<div v-if="detail.capsule.state === 'sealed' && unlockDue" class="chronos-link-row">
							<button
								type="button"
								class="chronos-button chronos-button--primary"
								:disabled="busyOpen"
								@click="open">
								{{ busyOpen ? t('Trying…') : t('Open the capsule') }}
							</button>
							<span class="chronos-hint">{{ t('The server checks the date, not your device.') }}</span>
						</div>
						<div v-else-if="detail.capsule.state === 'opened'" class="chronos-link-row">
							<button
								type="button"
								class="chronos-button"
								:disabled="busyAdopt"
								@click="adopt">
								{{ busyAdopt ? t('Copying…') : t('Copy into my files') }}
							</button>
						</div>
					</template>

					<div class="chronos-field">
						<label for="capsule-link-email">{{ t('Share link (optional)') }}</label>
						<input
							id="capsule-link-email"
							v-model="linkEmail"
							class="chronos-input"
							type="email"
							:placeholder="t('name@example.com')">
						<input
							v-model="linkPassword"
							class="chronos-input"
							type="password"
							:placeholder="t('Password (optional)')">
						<div class="chronos-link-row">
							<button
								type="button"
								class="chronos-button"
								:disabled="busyLink || detail.editable"
								@click="createLink">
								{{ t('Create a link') }}
							</button>
						</div>
						<p v-if="detail.editable" class="chronos-hint">
							{{ t('Links become available after sealing.') }}
						</p>
					</div>

					<ul v-if="links.length" class="chronos-list">
						<li v-for="link in links" :key="link.id" class="chronos-panel">
							<strong>{{ link.label || t('Link') }}</strong>
							<p class="chronos-hint">
								{{ link.openedAt ? t('Already opened') : t('Not opened yet') }}
							</p>
							<div class="chronos-link-row">
								<code v-if="link.token">{{ publicUrl(link.token) }}</code>
								<button type="button" class="chronos-button chronos-button--ghost" @click="copy(link.token)">
									{{ t('Copy') }}
								</button>
								<button type="button" class="chronos-button chronos-button--danger" @click="revoke(link.id)">
									{{ t('Revoke') }}
								</button>
							</div>
						</li>
					</ul>

					<details v-if="detail.capsule.state === 'sealed' && isOwner" class="chronos-panel">
						<summary>{{ t('Break the seal') }}</summary>
						<p class="chronos-hint">
							{{ t('Breaking the seal lets you read the capsule before its day. This is logged and the capsule keeps a visibly broken seal for everyone.') }}
						</p>
						<button type="button" class="chronos-button chronos-button--danger" @click="breakSeal">
							{{ t('Break the seal') }}
						</button>
					</details>
				</aside>
			</div>

			<ContributeCard v-if="detail.editable" :capsuleId="id" @changed="load" />

			<section class="chronos-section">
				<div class="chronos-section__head">
					<h2>{{ t('Contents') }}</h2>
					<span class="chronos-chip">{{ n('%n item', '%n items', items.length) }}</span>
				</div>

				<template v-if="contentVisible">
					<div v-if="letter" class="chronos-letter">
						{{ letter }}
					</div>
					<div v-if="media.length" class="chronos-media-grid">
						<figure v-for="item in media" :key="item.id" class="chronos-media">
							<img
								v-if="item.kind === 'file' || item.kind === 'film'"
								:src="item.url || item.downloadUrl"
								:alt="item.name"
								loading="lazy">
							<video
								v-else-if="item.kind === 'video'"
								:src="item.url || item.downloadUrl"
								controls
								preload="metadata" />
							<audio
								v-else-if="item.kind === 'audio'"
								:src="item.url || item.downloadUrl"
								controls
								preload="metadata" />
							<figcaption class="chronos-media__meta">
								<span>{{ item.name }}</span>
								<a :href="item.downloadUrl || item.url" :download="item.name">{{ t('Download') }}</a>
							</figcaption>
						</figure>
					</div>
					<EmptyState v-if="!letter && media.length === 0">
						<span>{{ t('The capsule is empty.') }}</span>
					</EmptyState>
				</template>
				<EmptyState v-else>
					<span>{{ t('The contents stay sealed until %s.', { s: unlockText }) }}</span>
				</EmptyState>

				<ul v-if="detail.editable && items.length" class="chronos-list">
					<li v-for="item in items" :key="item.id" class="chronos-link-row chronos-panel">
						<span>{{ item.kind === 'letter' ? t('Letter') : item.name }}</span>
						<span class="chronos-hint">{{ formatSize(item.size) }}</span>
						<button type="button" class="chronos-button chronos-button--danger" @click="removeItem(item.id)">
							{{ t('Remove') }}
						</button>
					</li>
				</ul>
			</section>

			<CapsuleEchoes
				v-if="contentVisible && detail.capsule.role === 'owner' && (detail.capsule.state === 'opened' || detail.capsule.state === 'broken')"
				:capsuleId="id" />
		</template>
	</div>
</template>

<script setup lang="ts">
import type { CapsuleDetail, CapsuleItem } from '@/types'

import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import BrokenSeal from '@/components/BrokenSeal.vue'
import CapsuleEchoes from '@/components/CapsuleEchoes.vue'
import CapsuleMosaic from '@/components/CapsuleMosaic.vue'
import ContributeCard from '@/components/ContributeCard.vue'
import CountdownClock from '@/components/CountdownClock.vue'
import EmptyState from '@/components/EmptyState.vue'
import OccasionDecor from '@/components/OccasionDecor.vue'
import OccasionPicker from '@/components/OccasionPicker.vue'
import SealCeremony from '@/components/SealCeremony.vue'
import SealStage from '@/components/SealStage.vue'
import UnsealCeremony from '@/components/UnsealCeremony.vue'
import { api } from '@/api/client'
import { askConfirm } from '@/composables/useConfirm'
import { n, t } from '@/i18n'
import { useCapsulesStore } from '@/stores/capsules'
import { occasionClass as occasionClassOf, occasionMeta } from '@/utils/occasion'

const route = useRoute()
const router = useRouter()
const sealCeremony = ref(false)
const unsealCeremony = ref(false)
const store = useCapsulesStore()
const id = Number(route.params.id)

const detail = ref<CapsuleDetail | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)
const letterText = ref('')
const linkEmail = ref('')
const linkPassword = ref('')
const busyLetter = ref(false)
const busySeal = ref(false)
const busyOpen = ref(false)
const busyAdopt = ref(false)
const busyLink = ref(false)
const busyDate = ref(false)
const editAt = ref('')
const editOccasion = ref('classic')
const busyOccasion = ref(false)

/**
 * Local "YYYY-MM-DDTHH:mm" for a datetime-local input.
 *
 * @param date the moment to format
 */
function toLocalInput(date: Date): string {
	const pad = (v: number) => String(v).padStart(2, '0')
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

const occasion = computed(() => occasionMeta(detail.value?.capsule.occasion))
const occasionClass = computed(() => occasionClassOf(detail.value?.capsule.occasion))
const items = computed<CapsuleItem[]>(() => detail.value?.items ?? [])
const media = computed(() => items.value.filter((item) => item.kind !== 'letter'))
const coverUrls = computed(() => media.value
	.filter((item) => item.kind === 'file' && item.mime.startsWith('image/') && (item.url || item.downloadUrl))
	.slice(0, 4)
	.map((item) => (item.url || item.downloadUrl) as string))
const links = computed(() => (detail.value?.recipients ?? []).filter((r) => r.token !== null))
const letter = computed(() => detail.value?.letter?.text ?? items.value.find((i) => i.isLetter && i.text)?.text ?? '')
const isOwner = computed(() => detail.value?.editable === true || (detail.value?.capsule as { role?: string } | undefined)?.role !== 'recipient')
const nowSec = ref(Math.floor(Date.now() / 1000))
const clock = window.setInterval(() => {
	nowSec.value = Math.floor(Date.now() / 1000)
}, 1000)
onBeforeUnmount(() => window.clearInterval(clock))
/** Client-side hint only; the server decides whether the capsule opens. */
const minAt = computed(() => toLocalInput(new Date(nowSec.value * 1000 + 60000)))
const unlockDue = computed(() => (detail.value?.capsule.unlockAt ?? Infinity) <= nowSec.value)
const unlockSoon = computed(() => {
	const left = (detail.value?.capsule.unlockAt ?? 0) - nowSec.value
	return left > 0 && left < 7 * 86400
})
const contentVisible = computed(() => ['opened', 'draft', 'broken'].includes(detail.value?.capsule.state ?? ''))

const stateClass = computed(() => 'chronos-chip--' + (detail.value?.capsule.state ?? 'draft'))
const stateLabel = computed(() => {
	switch (detail.value?.capsule.state) {
		case 'draft':
			return t('Draft')
		case 'sealed':
			return t('Sealed')
		case 'opened':
			return t('Open')
		case 'broken':
			return t('Broken seal')
		default:
			return ''
	}
})

const unlockText = computed(() => {
	if (!detail.value) {
		return ''
	}
	const date = new Date(detail.value.capsule.unlockAt * 1000)
	return date.toLocaleString(undefined, { dateStyle: 'long', timeStyle: 'short' })
})

/**
 *
 * @param bytes
 */
function formatSize(bytes: number): string {
	if (!bytes) {
		return ''
	}
	const units = ['B', 'KB', 'MB', 'GB']
	let value = bytes
	let unit = 0
	while (value >= 1024 && unit < units.length - 1) {
		value /= 1024
		unit++
	}
	return `${value.toFixed(value < 10 && unit > 0 ? 1 : 0)} ${units[unit]}`
}

/**
 *
 * @param token
 */
function publicUrl(token: string): string {
	return window.location.origin + window.location.pathname.replace(/\/index\.php.*$/, '') + '/apps/chronos/s/' + token
}

/**
 *
 */
async function load(): Promise<void> {
	loading.value = true
	error.value = null
	try {
		detail.value = await store.detail(id)
		if (['opened', 'broken'].includes(detail.value.capsule.state) && !detail.value.letter && !detail.value.items.some((i) => i.url || i.downloadUrl)) {
			const opened = await api.openCapsule(id)
			detail.value = { ...detail.value, ...opened, recipients: detail.value.recipients, editable: false }
		}
		letterText.value = detail.value.letter?.text ?? detail.value.items.find((i) => i.isLetter)?.text ?? ''
		editAt.value = toLocalInput(new Date(detail.value.capsule.unlockAt * 1000))
		editOccasion.value = detail.value.capsule.occasion ?? 'classic'
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		loading.value = false
	}
}

/**
 * Move the unlock date of a draft.
 */
async function saveDate(): Promise<void> {
	if (!detail.value) {
		return
	}
	busyDate.value = true
	error.value = null
	try {
		const tz = detail.value.capsule.unlockTz || Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'
		const capsule = await store.update(id, { unlockRule: { type: 'fixed', at: editAt.value, tz }, tz })
		detail.value = { ...detail.value, capsule: { ...detail.value.capsule, ...capsule } }
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busyDate.value = false
	}
}

/**
 * Picker change: remember the new value and persist it immediately.
 *
 * @param value occasion id chosen on the tile grid
 */
function onOccasionPicked(value: string): void {
	if (value === editOccasion.value) {
		return
	}
	editOccasion.value = value
	void saveOccasion()
}

/**
 *
 */
async function saveOccasion(): Promise<void> {
	if (!detail.value) {
		return
	}
	const previous = detail.value.capsule.occasion ?? 'classic'
	busyOccasion.value = true
	error.value = null
	try {
		const capsule = await store.update(id, { occasion: editOccasion.value })
		detail.value = { ...detail.value, capsule: { ...detail.value.capsule, ...capsule } }
	} catch (e) {
		editOccasion.value = previous
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busyOccasion.value = false
	}
}

/**
 *
 */
async function saveLetter(): Promise<void> {
	busyLetter.value = true
	try {
		await api.saveCapsuleLetter(id, letterText.value)
		await load()
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busyLetter.value = false
	}
}

/**
 *
 * @param event
 */
async function upload(event: Event): Promise<void> {
	const input = event.target as HTMLInputElement
	for (const file of Array.from(input.files ?? [])) {
		try {
			await api.uploadToCapsule(id, file)
		} catch (e) {
			error.value = e instanceof Error ? e.message : String(e)
		}
	}
	input.value = ''
	await load()
}

/**
 *
 * @param itemId
 */
async function removeItem(itemId: number): Promise<void> {
	try {
		await api.deleteCapsuleItem(id, itemId)
		await load()
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	}
}

/**
 *
 */
async function seal(): Promise<void> {
	if (!await askConfirm({ title: t('Seal the capsule?'), message: t('Seal now? The capsule cannot be edited afterwards.'), confirmLabel: t('Seal it'), cancelLabel: t('Not yet'), danger: false })) {
		return
	}
	busySeal.value = true
	try {
		await store.seal(id)
		await load()
		sealCeremony.value = true
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busySeal.value = false
	}
}

/**
 *
 */
async function open(): Promise<void> {
	busyOpen.value = true
	try {
		const opened = await api.openCapsule(id)
		detail.value = { ...(detail.value ?? opened), ...opened, recipients: detail.value?.recipients ?? opened.recipients, editable: false }
		unsealCeremony.value = true
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busyOpen.value = false
	}
}

/**
 *
 */
async function adopt(): Promise<void> {
	busyAdopt.value = true
	try {
		const result = await api.adoptCapsule(id)
		window.alert(n('%n file was copied to %s', '%n files were copied to %s', result.files, { s: result.path }))
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busyAdopt.value = false
	}
}

/**
 *
 */
async function createLink(): Promise<void> {
	busyLink.value = true
	try {
		const link = await api.createCapsuleLink(id, {
			email: linkEmail.value || undefined,
			password: linkPassword.value || undefined,
		})
		await navigator.clipboard?.writeText(publicUrl(link.token)).catch(() => undefined)
		linkEmail.value = ''
		linkPassword.value = ''
		await load()
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busyLink.value = false
	}
}

/**
 *
 * @param recipientId
 */
async function revoke(recipientId: number): Promise<void> {
	try {
		await api.revokeCapsuleLink(id, recipientId)
		await load()
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	}
}

/**
 *
 */
async function breakSeal(): Promise<void> {
	if (!await askConfirm({ title: t('Break the seal?'), message: t('Break the seal of this capsule? This cannot be undone.'), confirmLabel: t('Break the seal'), cancelLabel: t('Cancel'), danger: true })) {
		return
	}
	if (!await askConfirm({ title: t('Are you really sure?'), message: t('Are you really sure? Everyone will see the broken seal.'), confirmLabel: t('Yes, break it'), cancelLabel: t('Cancel'), danger: true })) {
		return
	}
	try {
		await store.breakSeal(id)
		await load()
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	}
}

/**
 * Starts a reply capsule from the unseal ceremony.
 */
function reply(): void {
	unsealCeremony.value = false
	void router.push({ path: '/capsules', query: { reply: String(id) } })
}

/**
 *
 * @param token
 */
async function copy(token: string | null): Promise<void> {
	if (!token) {
		return
	}
	await navigator.clipboard?.writeText(publicUrl(token)).catch(() => undefined)
}

onMounted(load)
</script>
