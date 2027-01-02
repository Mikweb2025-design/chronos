<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<a class="chronos-sr-only" href="#chronos-main">{{ t('Skip to content') }}</a>
	<div class="chronos-app">
		<nav class="chronos-nav" aria-label="Chronos">
			<RouterLink to="/" class="chronos-nav__brand">
				<ChronosMark class="chronos-nav__mark" />
				<span>Chronos</span>
			</RouterLink>
			<div class="chronos-nav__links">
				<RouterLink to="/capsules" class="chronos-nav__link" activeClass="is-active">
					{{ t('Time capsules') }}
				</RouterLink>
				<RouterLink to="/films" class="chronos-nav__link" activeClass="is-active">
					{{ t('Films') }}
				</RouterLink>
				<RouterLink to="/timelapse" class="chronos-nav__link" activeClass="is-active">
					{{ t('Timelapse') }}
				</RouterLink>
				<RouterLink to="/calendar" class="chronos-nav__link" activeClass="is-active">
					{{ t('Calendar') }}
				</RouterLink>
				<RouterLink to="/weeks" class="chronos-nav__link" activeClass="is-active">
					{{ t('Life in weeks') }}
				</RouterLink>
				<RouterLink to="/tapestry" class="chronos-nav__link" activeClass="is-active">
					{{ t('Tapestry') }}
				</RouterLink>
				<RouterLink to="/one-day" class="chronos-nav__link" activeClass="is-active">
					{{ t('One day') }}
				</RouterLink>
				<RouterLink to="/journeys" class="chronos-nav__link" activeClass="is-active">
					{{ t('Journeys') }}
				</RouterLink>
				<RouterLink to="/traditions" class="chronos-nav__link" activeClass="is-active">
					{{ t('Traditions') }}
				</RouterLink>
				<RouterLink to="/then-and-now" class="chronos-nav__link" activeClass="is-active">
					{{ t('Then & now') }}
				</RouterLink>
			</div>
		</nav>

		<p v-if="app.error" class="chronos-alert" role="alert">
			{{ app.error }}
		</p>
		<p class="chronos-sr-only" aria-live="polite">
			{{ announcement }}
		</p>

		<main id="chronos-main" tabindex="-1">
			<RouterView v-slot="{ Component, route: currentRoute }">
				<Transition name="chronos-fade" mode="out-in">
					<component :is="Component" :key="currentRoute.name" />
				</Transition>
			</RouterView>
		</main>
		<ConfirmDialog />
	</div>
</template>

<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'
import ChronosMark from '@/components/ChronosMark.vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { t } from '@/i18n'
import { useAppStore } from '@/stores/app'

const app = useAppStore()
const route = useRoute()

const announcement = computed(() => {
	switch (route.name) {
		case 'home':
			return t('Overview')
		case 'capsules':
			return t('Time capsules')
		case 'capsule':
			return t('Capsule detail')
		case 'onthisday':
			return t('On this day')
		case 'films':
			return t('Films')
		case 'timelapse':
			return t('Timelapse')
		case 'calendar':
			return t('Memory calendar')
		case 'weeks':
			return t('Life in weeks')
		case 'tapestry':
			return t('Tapestry')
		case 'oneday':
			return t('One day')
		case 'journeys':
			return t('Journeys')
		case 'traditions':
			return t('Traditions')
		case 'thennow':
			return t('Then & now')
		default:
			return ''
	}
})

onMounted(async () => {
	await app.load()
})
</script>
