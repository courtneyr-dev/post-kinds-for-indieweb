// Automated accessibility gate: axe-core over key built pages.
// Fails on any serious or critical violation. This supplements — never
// replaces — the manual keyboard/zoom/screen-reader checks in the standard.
import { chromium } from 'playwright';
import { AxeBuilder } from '@axe-core/playwright';
import { startPreview } from './preview-server.mjs';

const PAGES = process.env.A11Y_PAGES
	? process.env.A11Y_PAGES.split( ',' )
	: [
			'',
			'installation/',
			'settings/',
			'common-tasks/',
			'faq/',
			'games-collector/',
			'games-collector-developers/',
			'this-page-does-not-exist/',
	  ];

const { base, stop } = await startPreview( 4327 );
const browser = await chromium.launch();
let failures = 0;

try {
	const context = await browser.newContext();
	const page = await context.newPage();
	for ( const path of PAGES ) {
		await page.goto( base + path, { waitUntil: 'networkidle' } );
		const results = await new AxeBuilder( { page } ).analyze();
		const bad = results.violations.filter( ( v ) =>
			[ 'serious', 'critical' ].includes( v.impact )
		);
		console.log(
			`${ path || '(home)' }: ${ bad.length } serious/critical violations`
		);
		for ( const v of bad ) {
			failures++;
			console.error(
				`  [${ v.impact }] ${ v.id }: ${ v.help } — ${ v.nodes.length } node(s)`
			);
			for ( const n of v.nodes.slice( 0, 3 ) ) {
				console.error( `    ${ n.target.join( ' ' ) }` );
			}
		}
	}

	if ( PAGES.includes( 'games-collector/' ) ) {
		for ( const colorScheme of [ 'light', 'dark' ] ) {
			const narrow = await browser.newContext( {
				viewport: { width: 320, height: 800 },
				colorScheme,
			} );
			const guide = await narrow.newPage();
			const url = base + 'games-collector/';
			const response = await guide.goto( url, { waitUntil: 'networkidle' } );
			if ( response.status() !== 200 || guide.url() !== url ) {
				throw new Error( 'Games Collector guide did not load' );
			}
			await guide.getByRole( 'heading', { name: 'Who owns which data' } ).waitFor();
			const { violations } = await new AxeBuilder( { page: guide } )
				.withRules( [ 'scrollable-region-focusable' ] )
				.analyze();
			console.log( `Games Collector 320px ${ colorScheme }: ${ violations.length } scroll violations` );
			for ( const violation of violations ) {
				failures++;
				console.error( violation.id, violation.nodes.map( ( node ) => node.target ) );
			}
			await narrow.close();
		}
	}
} finally {
	await browser.close();
	stop();
}
process.exit( failures ? 1 : 0 );
