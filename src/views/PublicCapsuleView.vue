<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<article class="chronos-public__card" :class="occasionClass">
		<OccasionDecor v-if="info && occasion.id !== 'classic'" :occasion="info.occasion" variant="page" />
		<p class="chronos-hero__eyebrow">
			{{ t('A capsule for you') }}
		</p>

		<p v-if="!token" class="chronos-alert" role="alert">
			{{ t('This link is incomplete.') }}
		</p>
		<p v-else-if="loading" class="chronos-status" role="status">
			{{ t('Opening the capsule…') }}
		</p>
		<p v-else-if="error" class="chronos-alert" role="alert">
			{{ error }}
		</p>

		<template v-else-if="info">
			<h1>{{ info.title || t('A time capsule') }}</h1>
			<div v-if="occasion.id !== 'classic'" class="chronos-public__theme">
				<p class="chronos-public__occasion">
					<span aria-hidden="true">{{ occasion.glyph }}</span> {{ t(occasion.label) }}
				</p>
				<p class="chronos-public__tagline">
					{{ t(occasion.tagline) }}
				</p>
			</div>
			<p class="chronos-public__meta">
				{{ t('From %s', { s: info.owner }) }} ·
				{{ n('%n item', '%n items', info.itemCount) }}
			</p>

			<div v-if="!inner" class="chronos-link-row">
				<span v-if="!info.openable" class="chronos-chip chronos-chip--sealed">
					{{ t('Sealed') }}
				</span>
				<span v-else-if="info.opened" class="chronos-chip chronos-chip--opened">{{ t('Already opened') }}</span>
				<span v-else class="chronos-chip">{{ t('Ready to open') }}</span>
			</div>

			<p v-if="!info.openable && !inner" class="chronos-hint">
				{{ t('This capsule opens on %s.', { s: unlockText }) }}
			</p>
			<CountdownClock v-if="!inner" :remaining="remaining" :unlockAt="info.unlockAt" />

			<form v-if="!inner && info.openable" class="chronos-field" @submit.prevent="unlock">
				<label v-if="info.requiresPassword" for="public-password">{{ t('Password') }}</label>
				<input
					v-if="info.requiresPassword"
					id="public-password"
					v-model="password"
					class="chronos-input"
					type="password"
					autocomplete="current-password"
					required>
				<button type="submit" class="chronos-button chronos-button--primary" :disabled="opening">
					{{ opening ? t('Opening…') : t('Open the capsule') }}
				</button>
				<p v-if="unlockError" class="chronos-alert" role="alert">
					{{ unlockError }}
				</p>
			</form>

			<p v-if="!inner && !info.openable" class="chronos-hint">
				{{ t('Come back on that day. The link stays the same.') }}
			</p>
		</template>

		<UnsealCeremony
			v-if="ceremony && inner && info"
			:title="info.title"
			:sealedAt="inner.capsule?.sealedAt ?? null"
			:letter="inner.letter?.text ?? ''"
			:items="inner.items"
			:occasion="info.occasion"
			hideAdopt
			hideReply
			@close="ceremony = false" />

		<template v-if="inner">
			<div v-if="inner.letter?.text" class="chronos-letter">
				{{ inner.letter.text }}
			</div>

			<div v-if="inner.items.length" class="chronos-media-grid">
				<figure v-for="item in inner.items" :key="item.id" class="chronos-media">
					<img
						v-if="item.kind === 'file' || item.kind === 'film'"
						:src="item.url"
						:alt="item.name"
						loading="lazy">
					<video
						v-else-if="item.kind === 'video'"
						:src="item.url"
						controls
						preload="metadata" />
					<audio
						v-else-if="item.kind === 'audio'"
						:src="item.url"
						controls
						preload="metadata" />
					<figcaption class="chronos-media__meta">
						<span>{{ item.name }}</span>
						<a :href="downloadUrl(item)" :download="item.name">{{ t('Download') }}</a>
					</figcaption>
				</figure>
			</div>

			<p v-if="!inner.letter?.text && inner.items.length === 0" class="chronos-hint">
				{{ t('This capsule is empty.') }}
			</p>

			<p class="chronos-hint">
				{{ t('This page is private: the link is the key, so keep it.') }}
			</p>
		</template>
	</article>
</template>

<script setup lang="ts">
import type { CapsuleDetail, PublicInfo } from '@/types'

import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import CountdownClock from '@/components/CountdownClock.vue'
import OccasionDecor from '@/components/OccasionDecor.vue'
import UnsealCeremony from '@/components/UnsealCeremony.vue'
import { api } from '@/api/client'
import { n, t } from '@/i18n'
import { occasionClass as occasionClassOf, occasionMeta } from '@/utils/occasion'

const props = defineProps<{ token: string }>()
const info = ref<PublicInfo | null>(null)
const occasion = computed(() => occasionMeta(info.value?.occasion))
const occasionClass = computed(() => occasionClassOf(info.value?.occasion))
const inner = ref<CapsuleDetail | null>(null)
const loading = ref(true)
const opening = ref(false)
const error = ref<string | null>(null)
const unlockError = ref<string | null>(null)
const password = ref('')
const ceremony = ref(false)
const now = ref(Math.floor(Date.now() / 1000))
const timer = window.setInterval(() => {
	now.value = Math.floor(Date.now() / 1000)
}, 1000)
onBeforeUnmount(() => window.clearInterval(timer))

const remaining = computed(() => {
	if (!info.value) {
		return { past: false, seconds: 0, years: 0, months: 0, days: 0 }
	}
	const seconds = Math.max(0, info.value.unlockAt - now.value)
	const days = Math.floor(seconds / 86400)
	return {
		past: info.value.openable || seconds === 0,
		seconds,
		years: Math.floor(days / 365),
		months: Math.floor((days % 365) / 30),
		days: (days % 365) % 30,
	}
})

const unlockText = computed(() => info.value
	? new Date(info.value.unlockAt * 1000).toLocaleString(undefined, { dateStyle: 'long', timeStyle: 'short' })
	: '')

/**
 *
 * @param item
 * @param item.url
 * @param item.downloadUrl
 */
function downloadUrl(item: { url?: string, downloadUrl?: string }): string {
	return item.url || item.downloadUrl || '#'
}

/**
 *
 */
async function unlock(): Promise<void> {
	opening.value = true
	unlockError.value = null
	try {
		inner.value = await api.publicUnlock(props.token, password.value || undefined)
		ceremony.value = true
	} catch (e) {
		unlockError.value = e instanceof Error ? e.message : t('The capsule could not be opened.')
	} finally {
		opening.value = false
	}
}

onMounted(async () => {
	if (!props.token) {
		loading.value = false
		return
	}
	try {
		info.value = await api.publicInfo(props.token)
	} catch {
		error.value = t('This link does not open a capsule. It may have been revoked.')
	} finally {
		loading.value = false
	}
})
</script>
