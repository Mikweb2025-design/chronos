<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<Transition name="chronos-dialog">
		<div
			v-if="confirmState.open"
			class="chronos-dialog"
			role="presentation"
			@click.self="answerConfirm(false)"
			@keydown.esc="answerConfirm(false)">
			<div
				class="chronos-dialog__panel"
				role="alertdialog"
				aria-modal="true"
				aria-labelledby="chronos-dialog-title"
				aria-describedby="chronos-dialog-message">
				<h2 id="chronos-dialog-title">
					{{ confirmState.title }}
				</h2>
				<p id="chronos-dialog-message">
					{{ confirmState.message }}
				</p>
				<div class="chronos-dialog__actions">
					<button type="button" class="chronos-button chronos-button--ghost" @click="answerConfirm(false)">
						{{ confirmState.cancelLabel }}
					</button>
					<button
						ref="confirmButton"
						type="button"
						class="chronos-button"
						:class="confirmState.danger ? 'chronos-button--danger' : 'chronos-button--primary'"
						@click="answerConfirm(true)">
						{{ confirmState.confirmLabel }}
					</button>
				</div>
			</div>
		</div>
	</Transition>
</template>

<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import { answerConfirm, confirmState } from '@/composables/useConfirm'

const confirmButton = ref<HTMLButtonElement | null>(null)
let returnFocus: HTMLElement | null = null

watch(() => confirmState.open, async (open) => {
	if (open) {
		returnFocus = document.activeElement as HTMLElement | null
		await nextTick()
		confirmButton.value?.focus()
	} else {
		returnFocus?.focus?.()
	}
})
</script>
