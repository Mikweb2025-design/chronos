<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="chronos-section">
		<div class="chronos-section__head">
			<h1>{{ t('Time capsules') }}</h1>
			<button type="button" class="chronos-button chronos-button--primary spacer" @click="showForm = !showForm">
				{{ showForm ? t('Close') : t('New capsule') }}
			</button>
		</div>
		<p class="chronos-hint">
			{{ t('A capsule is encrypted on the server. Even you cannot read it before the unlock day.') }}
		</p>

		<Transition name="chronos-fade">
			<form v-if="showForm" class="chronos-panel" @submit.prevent="create">
				<div class="chronos-form">
					<div class="chronos-field chronos-field--wide">
						<label for="capsule-title">{{ t('Title') }}</label>
						<input
							id="capsule-title"
							v-model="form.title"
							class="chronos-input"
							type="text"
							:placeholder="t('For my daughter, on her 18th birthday')"
							required>
					</div>

					<div class="chronos-field">
						<label for="capsule-cover">{{ t('Seal style') }}</label>
						<select id="capsule-cover" v-model="form.coverStyle" class="chronos-select">
							<option value="wax">
								{{ t('Wax seal') }}
							</option>
							<option value="letter">
								{{ t('Paper letter') }}
							</option>
							<option value="linen">
								{{ t('Linen box') }}
							</option>
							<option value="brass">
								{{ t('Brass plate') }}
							</option>
						</select>
					</div>

					<div class="chronos-field chronos-field--wide">
						<OccasionPicker
							v-model="form.occasion"
							:legend="t('Occasion')"
							:hint="t('Choose a theme: colours, ornaments and ceremony animation follow the occasion.')" />
					</div>

					<div class="chronos-field">
						<label for="capsule-kind">{{ t('Unlock on') }}</label>
						<select id="capsule-kind" v-model="form.mode" class="chronos-select">
							<option value="fixed">
								{{ t('A fixed date') }}
							</option>
							<option value="birthday">
								{{ t('A birthday') }}
							</option>
						</select>
					</div>

					<template v-if="form.mode === 'fixed'">
						<div class="chronos-field">
							<label for="capsule-date">{{ t('Date and time') }}</label>
							<input
								id="capsule-date"
								v-model="form.at"
								class="chronos-input"
								type="datetime-local"
								required>
						</div>
					</template>

					<template v-else>
						<div class="chronos-field">
							<label for="capsule-year">{{ t('Year') }}</label>
							<input
								id="capsule-year"
								v-model.number="form.year"
								class="chronos-input"
								type="number"
								min="1970"
								max="2200"
								required>
						</div>
						<div class="chronos-field">
							<label for="capsule-month">{{ t('Month') }}</label>
							<input
								id="capsule-month"
								v-model.number="form.month"
								class="chronos-input"
								type="number"
								min="1"
								max="12"
								required>
						</div>
						<div class="chronos-field">
							<label for="capsule-day">{{ t('Day') }}</label>
							<input
								id="capsule-day"
								v-model.number="form.day"
								class="chronos-input"
								type="number"
								min="1"
								max="31"
								required>
						</div>
					</template>

					<div class="chronos-field">
						<label for="capsule-tz">{{ t('Time zone') }}</label>
						<input
							id="capsule-tz"
							v-model="form.tz"
							class="chronos-input"
							type="text"
							required>
					</div>

					<div class="chronos-field chronos-field--wide">
						<label for="capsule-email">{{ t('Email the link to someone (optional)') }}</label>
						<input
							id="capsule-email"
							v-model="form.email"
							class="chronos-input"
							type="email"
							:placeholder="t('name@example.com')">
					</div>
				</div>
				<p v-if="error" class="chronos-alert" role="alert">
					{{ error }}
				</p>
				<div class="chronos-link-row">
					<button type="submit" class="chronos-button chronos-button--primary" :disabled="saving">
						{{ saving ? t('Creating…') : t('Create draft') }}
					</button>
					<a class="chronos-button chronos-button--ghost" @click.prevent="previewLink">
						{{ t('Preview the link') }}
					</a>
				</div>
				<p class="chronos-hint">
					{{ t('The capsule starts as a draft. Add photos, files and a letter, then seal it.') }}
				</p>
			</form>
		</Transition>

		<h2>{{ t('Your capsules') }}</h2>
		<div v-if="store.loading" class="chronos-status" role="status">
			{{ t('Loading…') }}
		</div>
		<div v-else-if="store.error" class="chronos-alert" role="alert">
			{{ t('Could not load your capsules: %s', { s: store.error }) }}
			<button type="button" class="chronos-button chronos-button--ghost" @click="store.load()">
				{{ t('Try again') }}
			</button>
		</div>
		<div v-else-if="store.own.length" class="chronos-capsule-grid">
			<CapsuleCard v-for="capsule in store.own" :key="capsule.id" :capsule="capsule" />
		</div>
		<EmptyState
			v-else
			kind="capsule"
			:hint="t('Write a letter, add photos, pick a day. Chronos keeps it locked until then.')"
			:actionLabel="t('Create your first capsule')"
			@action="showForm = true">
			<span>{{ t('No capsules yet. A capsule is a letter to the future.') }}</span>
		</EmptyState>

		<h2>{{ t('Shared with you') }}</h2>
		<div v-if="store.incoming.length" class="chronos-capsule-grid">
			<CapsuleCard v-for="capsule in store.incoming" :key="capsule.id" :capsule="capsule" />
		</div>
		<EmptyState v-else kind="photos">
			<span>{{ t('Nothing has been sent to you yet.') }}</span>
		</EmptyState>
	</section>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import CapsuleCard from '@/components/CapsuleCard.vue'
import EmptyState from '@/components/EmptyState.vue'
import OccasionPicker from '@/components/OccasionPicker.vue'
import { t } from '@/i18n'
import { useCapsulesStore } from '@/stores/capsules'

const store = useCapsulesStore()
const router = useRouter()
const route = useRoute()
const showForm = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)

const nextYear = new Date().getFullYear() + 10
const form = reactive({
	title: '',
	coverStyle: 'wax',
	occasion: 'classic',
	mode: 'fixed' as 'fixed' | 'birthday',
	at: '',
	year: nextYear,
	month: 6,
	day: 1,
	tz: Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC',
	email: '',
})

const previewRule = computed(() => {
	if (form.mode === 'birthday') {
		return { type: 'birthday', month: form.month, day: form.day, year: form.year, tz: form.tz }
	}
	return { type: 'fixed', at: form.at, tz: form.tz }
})

/**
 *
 */
function previewLink(): void {
	// It is a draft: the unlock link only exists after sealing, so explain.
	error.value = null
	window.alert(t('The capsule is still a draft. Seal it first, then copy the link from the capsule page.'))
}

/**
 *
 */
async function create(): Promise<void> {
	error.value = null
	saving.value = true
	try {
		if (form.mode === 'fixed' && !form.at) {
			throw new Error(t('Pick an unlock date.'))
		}
		const payload: Record<string, unknown> = {
			title: form.title,
			coverStyle: form.coverStyle,
			occasion: form.occasion,
			unlockRule: previewRule.value,
			tz: form.tz,
		}
		if (form.email) {
			payload.recipients = [{ type: 'email', email: form.email, label: form.email }]
		}
		const capsule = await store.create(payload)
		showForm.value = false
		form.title = ''
		form.occasion = 'classic'
		await router.push('/capsules/' + capsule.id)
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		saving.value = false
	}
}

onMounted(() => {
	// "Traditions" links here with the next date already filled in
	const { title, at } = route.query
	if (typeof at === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(at)) {
		form.mode = 'fixed'
		form.at = at
		form.title = typeof title === 'string' ? title.slice(0, 120) : ''
		showForm.value = true
	}
	void store.load()
})
</script>
