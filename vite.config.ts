import { createAppConfig } from '@nextcloud/vite-config'
import { defineConfig } from 'vite'

export default createAppConfig({
	main: 'src/main.ts',
	public: 'src/public.ts',
}, {
	createEmptyCSSEntryPoints: true,
	assetsPrefix: '',
	thirdPartyLicense: './THIRD_PARTY.deps.md',
	config: defineConfig({
		resolve: {
			alias: {
				'@': '/src',
			},
		},
		build: {
			chunkSizeWarningLimit: 900,
		},
	}),
})
