<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<p class="chronos-empty">
		<slot>
			<span>{{ t('Nothing here yet.') }}</span>
		</slot>
	</p>
</template>

<script setup lang="ts">
import { t } from '@/i18n'
</script>
