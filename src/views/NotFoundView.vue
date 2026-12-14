<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="chronos-section">
		<h1>{{ t('This page does not exist') }}</h1>
		<p class="chronos-hint">
			{{ t('The link may be wrong. The capsules, films and timelapses are one click away.') }}
		</p>
		<div class="chronos-link-row">
			<RouterLink to="/" class="chronos-button chronos-button--primary">{{ t('Back to Chronos') }}</RouterLink>
			<RouterLink to="/capsules" class="chronos-button">{{ t('Time capsules') }}</RouterLink>
		</div>
	</section>
</template>

<script setup lang="ts">
import { RouterLink } from 'vue-router'
import { t } from '@/i18n'
</script>
