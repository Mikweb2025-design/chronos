<!--
SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<svg
		class="chronos-broken-seal"
		viewBox="0 0 96 96"
		fill="none"
		aria-hidden="true"
		focusable="false">
		<defs>
			<radialGradient
				id="chronos-bs-wax"
				cx="35%"
				cy="30%"
				r="80%">
				<stop offset="0" stop-color="#e9867b" />
				<stop offset="1" stop-color="#8e2f2a" />
			</radialGradient>
		</defs>
		<!-- left half, tilted away -->
		<g class="chronos-broken-seal__half chronos-broken-seal__half--left">
			<path d="M46 12C27 12 12 27 12 46s15 34 34 34l5-9-7-11 8-10-6-12 7-10z" fill="url(#chronos-bs-wax)" />
			<path d="M46 12C27 12 12 27 12 46s15 34 34 34" stroke="rgba(255,255,255,.25)" stroke-width="1.5" />
		</g>
		<!-- right half -->
		<g class="chronos-broken-seal__half chronos-broken-seal__half--right">
			<path d="M52 12c19 2 32 17 32 34S71 78 52 80l-5-9 7-11-8-10 6-12-7-10z" fill="url(#chronos-bs-wax)" />
			<path d="M52 12c19 2 32 17 32 34S71 78 52 80" stroke="rgba(0,0,0,.25)" stroke-width="1.5" />
		</g>
		<path class="chronos-broken-seal__shard" d="M45 86l3-4 4 3-3 4z" fill="#8e2f2a" />
		<path class="chronos-broken-seal__shard" d="M62 84l2-3 3 2-2 3z" fill="#b24a42" />
	</svg>
</template>
