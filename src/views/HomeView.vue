<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="chronos-hero">
		<p class="chronos-hero__eyebrow">
			{{ t('Your memories, kept') }}
		</p>
		<h1>{{ t('Give time something to look forward to.') }}</h1>
		<p>
			{{ t('Seal a capsule that nobody can open before its day, turn a year of photos into a film, and watch a face grow up one frame at a time.') }}
		</p>
		<div class="chronos-hero__actions">
			<RouterLink to="/capsules" class="chronos-button chronos-button--primary">
				{{ t('Create a time capsule') }}
			</RouterLink>
			<RouterLink to="/films" class="chronos-button chronos-button--ghost">
				{{ t('Make a film') }}
			</RouterLink>
		</div>
	</section>

	<p v-if="app.loading" class="chronos-status" role="status">
		{{ t('Loading…') }}
	</p>

	<section class="chronos-grid" aria-label="Chronos status">
		<article class="chronos-card">
			<span class="chronos-chip" :class="caps.ffmpeg || caps.exapp ? 'chronos-chip--opened' : ''">
				{{ rendererLabel }}
			</span>
			<h2>{{ t('Studio is ready') }}</h2>
			<p>{{ rendererHint }}</p>
			<RouterLink to="/films" class="chronos-button chronos-button--ghost">
				{{ t('Open the studio') }}
			</RouterLink>
		</article>

		<article class="chronos-card">
			<span class="chronos-chip">{{ n('%n photo indexed', '%n photos indexed', app.mediaCount) }}</span>
			<h2>{{ t('Your library at a glance') }}</h2>
			<p v-if="app.years.length">
				{{ t('From %s to %s', { s: [yearRange.from, yearRange.to] }) }}
			</p>
			<p v-else>
				{{ t('Run the first index so Chronos can find your photos and videos.') }}
			</p>
			<button
				type="button"
				class="chronos-button"
				:disabled="indexing"
				@click="rebuild">
				{{ indexing ? t('Indexing…') : t('Rebuild the index') }}
			</button>
		</article>

		<article class="chronos-card">
			<h2>{{ t('Connected apps') }}</h2>
			<ul class="chronos-list">
				<li class="chronos-chip">
					Memories: {{ caps.memories ? t('connected') : t('not found') }}
				</li>
				<li class="chronos-chip">
					Recognize: {{ caps.recognize ? t('connected') : t('not found') }}
				</li>
				<li class="chronos-chip">
					Sodium: {{ caps.sodium ? t('available') : t('missing') }}
				</li>
			</ul>
			<p class="chronos-hint">
				{{ t('Optional integrations only add filters and names. Chronos works without them.') }}
			</p>
		</article>
	</section>

	<section v-if="recent.length" class="chronos-section">
		<div class="chronos-section__head">
			<h2>{{ t('Recent capsules') }}</h2>
			<RouterLink to="/capsules" class="chronos-nav__link spacer">
				{{ t('All capsules') }}
			</RouterLink>
		</div>
		<div class="chronos-capsule-grid">
			<CapsuleCard v-for="capsule in recent" :key="capsule.id" :capsule="capsule" />
		</div>
	</section>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import CapsuleCard from '@/components/CapsuleCard.vue'
import { n, t } from '@/i18n'
import { useAppStore } from '@/stores/app'
import { useCapsulesStore } from '@/stores/capsules'

const app = useAppStore()
const capsules = useCapsulesStore()
const indexing = ref(false)

const caps = computed(() => app.caps ?? {
	ffmpeg: false,
	exapp: false,
	recognize: false,
	memories: false,
	sodium: false,
	version: '',
	index: {},
	mediaCount: 0,
	app: { id: 'chronos', version: '' },
})

const rendererLabel = computed(() => {
	if (caps.value.ffmpeg) {
		return t('Local renderer')
	}
	if (caps.value.exapp) {
		return t('Engine app')
	}
	return t('Preview only')
})

const rendererHint = computed(() => {
	if (caps.value.ffmpeg || caps.value.exapp) {
		return t('Films and timelapses can be rendered on this server.')
	}
	return t('No renderer is configured, so films and timelapses stay as browser previews. Capsules work fully.')
})

const yearRange = computed(() => {
	const years = app.years.map((y) => y.year).sort((a, b) => a - b)
	return { from: years[0] ?? '', to: years[years.length - 1] ?? '' }
})

const recent = computed(() => capsules.all.slice(0, 4))

/**
 *
 */
async function rebuild(): Promise<void> {
	indexing.value = true
	try {
		await app.rebuildIndex()
		await app.load()
	} finally {
		indexing.value = false
	}
}

onMounted(async () => {
	await Promise.all([app.load(), app.loadPickers(), capsules.load()])
})
</script>
