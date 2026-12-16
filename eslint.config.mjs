// ESLint for our own JavaScript (factory QUALITY §2, static layer), run by bin/check with the ESLint that
// @wordpress/scripts bundles. WordPress's rules without Prettier reformatting: the code's layout is ours.
// assets/vendor/ holds the third-party model-viewer library, which is not ours to lint.
import wordpress from '@wordpress/eslint-plugin';

export default [
	{
		ignores: [ 'assets/vendor/**', 'node_modules/**', 'vendor/**' ],
	},
	...wordpress.configs[ 'recommended' ],
	{
		// Layout is ours, not Prettier's: the preset's formatting rules would reflow every file.
		// The viewer's scripts are ES5 on purpose (no build step, older mobile browsers): var and
		// the longhand object literals stay; empty catch blocks name nothing.
		rules: {
			'prettier/prettier': 'off',
			'no-var': 'off',
			'object-shorthand': 'off',
			'no-unused-vars': [ 'error', { caughtErrors: 'none' } ],
		},
	},
	{
		files: [ 'assets/js/**/*.js', 'blocks/**/*.js' ],
		languageOptions: {
			sourceType: 'script',
			globals: {
				// Browser globals the viewer and admin scripts use; the WordPress admin's own are listed too.
				CustomEvent: 'readonly',
				URL: 'readonly',
				customElements: 'readonly',
				document: 'readonly',
				getComputedStyle: 'readonly',
				jQuery: 'readonly',
				Option: 'readonly',
				location: 'readonly',
				screen: 'readonly',
				window: 'readonly',
				wp: 'readonly',
			},
		},
	},
];
