import { recommended } from '@nextcloud/eslint-config'

export default [
	...recommended,
	{
		rules: {
			'jsdoc/require-jsdoc': 'off',
			'jsdoc/require-param-description': 'off',
			'jsdoc/require-returns-description': 'off',
		},
	},
	{
		ignores: ['js/**', 'css/**', 'vendor/**', 'node_modules/**', 'exapp/**', 'fonts/**'],
	},
]
