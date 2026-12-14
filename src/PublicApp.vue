<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="chronos-public">
		<PublicCapsuleView :token="token" />
	</div>
</template>

<script setup lang="ts">
import PublicCapsuleView from '@/views/PublicCapsuleView.vue'

/**
 *
 */
function tokenFromPath(): string {
	const match = window.location.pathname.match(/\/s\/([^/?#]+)/)
	return match ? decodeURIComponent(match[1]) : ''
}

const token = tokenFromPath()
</script>
