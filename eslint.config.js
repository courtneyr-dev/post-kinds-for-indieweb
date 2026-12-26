/**
 * ESLint configuration (flat config).
 *
 * wp-scripts 32+ lints with ESLint flat config and no longer reads
 * .eslintrc.js. Extends the wp-scripts default config, then layers in
 * project globals and JSDoc types that describe the runtime environment.
 */
const wpScriptsConfig = require( '@wordpress/scripts/config/eslint.config.cjs' );

const TEXT_DOMAIN = 'post-kinds-for-indieweb-in-block-themes';

// Words a visitor reads that never went through a translation function:
// <p>Save changes</p>, <p>{ 'Save changes' }</p> and label="Save changes".
const UNTRANSLATED_TEXT = [
	'JSXText[value=/\\p{L}{2,}/u]',
	':matches(JSXElement, JSXFragment) > JSXExpressionContainer > Literal[value=/\\p{L}{2,}/u]',
	'JSXAttribute[name.name=/^(label|help|title|placeholder|description|instructions|alt|aria-label)$/] > Literal[value=/^(?!https?:).*\\p{L}{2,}/u]',
];

module.exports = [
	...wpScriptsConfig,

	// Third-party builds, shipped as published.
	{
		ignores: [ 'assets/vendor/**' ],
	},

	// Jest globals for the shared test setup. The default config only maps
	// the test-unit preset onto *.test.js and __tests__ files, which misses
	// tests/js/setup.js.
	{
		files: [ 'tests/js/**/*.js' ],
		languageOptions: {
			globals: {
				jest: 'readonly',
				describe: 'readonly',
				it: 'readonly',
				test: 'readonly',
				expect: 'readonly',
				beforeEach: 'readonly',
				afterEach: 'readonly',
				beforeAll: 'readonly',
				afterAll: 'readonly',
			},
		},
	},

	{
		rules: {
			'jsdoc/no-undefined-types': [
				'error',
				{
					// Browser-global and TypeScript-namespace types that
					// eslint-plugin-jsdoc doesn't auto-detect. JSX is an
					// implicit TypeScript namespace used in @returns
					// annotations like `@returns {JSX.Element}`.
					definedTypes: [
						'JSX',
						'jQuery',
						'KeyboardEvent',
						'MouseEvent',
						'CustomEvent',
						'Event',
						'HTMLElement',
						'Element',
					],
				},
			],
		},
	},

	// Non-bundled scripts enqueued on admin and front-end pages. These run
	// in the browser alongside globals provided by wp_localize_script()
	// (pkiwAdmin, reactionsCheckinDashboard), enqueued libraries (jQuery,
	// Leaflet's L), and admin.js's own dependency, lookup-render.js
	// (PKIWLookupRender).
	{
		files: [ 'admin/js/**/*.js', 'assets/js/**/*.js' ],
		languageOptions: {
			globals: {
				alert: 'readonly',
				confirm: 'readonly',
				location: 'readonly',
				jQuery: 'readonly',
				L: 'readonly',
				pkiwAdmin: 'readonly',
				reactionsCheckinDashboard: 'readonly',
				PKIWLookupRender: 'readonly',
			},
		},
	},

	// Every translation call names this plugin's text domain, and words in
	// JSX go through one. Symbols and emoji alone are fine.
	{
		files: [ 'src/**/*.js', 'admin/js/**/*.js', 'assets/js/**/*.js' ],
		rules: {
			'@wordpress/i18n-text-domain': [
				'error',
				{ allowedTextDomain: TEXT_DOMAIN },
			],
			'no-restricted-syntax': [
				'error',
				...UNTRANSLATED_TEXT.map( ( selector ) => ( {
					selector,
					message:
						'Wrap visible text in a translation function, such as __().',
				} ) ),
			],
		},
	},

	// save() output is stored in each post, so a translated string there
	// would make a saved block invalid when the site language changes.
	{
		files: [
			'src/blocks/*/save*.js',
			'src/blocks/*/deprecated*.js',
			// Holds its save() inline.
			'src/blocks/play-card/index.js',
		],
		rules: {
			'no-restricted-syntax': 'off',
		},
	},
];
