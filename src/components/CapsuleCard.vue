<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<RouterLink :to="'/capsules/' + capsule.id" class="chronos-capsule">
		<div
			class="chronos-capsule__cover"
			:class="['chronos-capsule__cover--' + capsule.state, occasionClass]">
			<OccasionDecor v-if="occasion.id !== 'classic'" :occasion="capsule.occasion" variant="card" />
			<CountdownRing v-if="capsule.state === 'sealed'" :progress="capsule.progress" :label="t('Sealed capsule')">
				<span class="chronos-wax" aria-hidden="true">{{ monogram }}</span>
			</CountdownRing>
			<CountdownRing v-else-if="capsule.state === 'draft'" :progress="0" :label="t('Draft')">
				<ChronosMark class="chronos-capsule__mark" />
			</CountdownRing>
			<template v-else>
				<CapsuleMosaic
					v-if="coverUrls.length"
					:urls="coverUrls"
					:broken="capsule.state === 'broken'"
					:label="capsule.title || t('Untitled capsule')" />
				<BrokenSeal v-else-if="capsule.state === 'broken'" class="chronos-capsule__broken" />
				<svg
					v-else
					class="chronos-capsule__open"
					viewBox="0 0 24 24"
					width="64"
					height="64"
					fill="none"
					stroke="currentColor"
					stroke-width="1.4"
					aria-hidden="true">
					<path d="M7 3h10l1.5 4H5.5L7 3Z" />
					<path d="M5.5 7h13v13h-13z" />
					<path d="m5.5 7 6.5 7 6.5-7" />
				</svg>
			</template>
		</div>
		<div class="chronos-capsule__body">
			<div class="chronos-capsule__chips">
				<span class="chronos-chip" :class="stateClass">{{ stateLabel }}</span>
				<span v-if="occasion.id !== 'classic'" class="chronos-chip chronos-chip--occasion">
					<span aria-hidden="true">{{ occasion.glyph }}</span> {{ t(occasion.label) }}
				</span>
			</div>
			<h3>{{ capsule.title || t('Untitled capsule') }}</h3>
			<p v-if="capsule.state === 'draft'" class="chronos-hint">
				{{ t('Draft, not sealed yet') }}
			</p>
			<CountdownClock v-else-if="capsule.state === 'sealed'" :remaining="capsule.remaining" :unlockAt="capsule.unlockAt" />
			<p v-else class="chronos-hint">
				{{ t('Unlocked on %s', { s: formatDate(capsule.unlockAt) }) }}
			</p>
			<div class="chronos-capsule__meta">
				<span>{{ roleLabel }}</span>
				<span v-if="capsule.itemCount !== undefined">{{ n('%n item', '%n items', capsule.itemCount) }}</span>
			</div>
		</div>
	</RouterLink>
</template>

<script setup lang="ts">
import type { CapsuleSummary } from '@/types'

import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import BrokenSeal from '@/components/BrokenSeal.vue'
import CapsuleMosaic from '@/components/CapsuleMosaic.vue'
import ChronosMark from '@/components/ChronosMark.vue'
import CountdownClock from '@/components/CountdownClock.vue'
import CountdownRing from '@/components/CountdownRing.vue'
import OccasionDecor from '@/components/OccasionDecor.vue'
import { api } from '@/api/client'
import { n, t } from '@/i18n'
import { occasionClass as occasionClassOf, occasionMeta } from '@/utils/occasion'

const props = defineProps<{ capsule: CapsuleSummary }>()

const coverUrls = ref<string[]>([])

// An opened (or broken) capsule shows its first photos as a 2x2 cover. They are
// read from the capsule itself, so nothing is cached outside the vault.
onMounted(async () => {
	if (props.capsule.state !== 'opened' && props.capsule.state !== 'broken') {
		return
	}
	try {
		const detail = await api.capsule(props.capsule.id)
		coverUrls.value = detail.items
			.filter((item) => item.kind === 'file' && item.mime.startsWith('image/') && (item.url || item.downloadUrl))
			.slice(0, 4)
			.map((item) => (item.url || item.downloadUrl) as string)
	} catch {
		// no cover: the icon stays
	}
})

const stateClass = computed(() => 'chronos-chip--' + props.capsule.state)
const stateLabel = computed(() => {
	switch (props.capsule.state) {
		case 'draft':
			return t('Draft')
		case 'sealed':
			return t('Sealed')
		case 'opened':
			return t('Open')
		case 'broken':
			return t('Broken seal')
		default:
			return props.capsule.state
	}
})
const monogram = computed(() => (props.capsule.title.trim()[0] ?? '✦').toUpperCase())
const occasion = computed(() => occasionMeta(props.capsule.occasion))
const occasionClass = computed(() => occasionClassOf(props.capsule.occasion))
const roleLabel = computed(() => (props.capsule.role === 'recipient' ? t('For you') : t('Your capsule')))

/**
 *
 * @param unix
 */
function formatDate(unix: number): string {
	return new Date(unix * 1000).toLocaleDateString()
}
</script>
