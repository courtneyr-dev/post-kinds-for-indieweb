/**
 * Visual regression tests for block appearance.
 *
 * Matrix-driven: for every block in field-matrix.json, insert it
 * programmatically with fully-populated sample attributes (same insert
 * pattern as tests/e2e/block-field-matrix.spec.js) and screenshot the block
 * in the editor canvas. Baselines are committed under
 * tests/e2e/__screenshots__/ (chromium only — see project note below).
 *
 * Run `npm run test:visual` to (re)generate baselines after an intentional
 * appearance change.
 */

const { test, expect } = require( '@playwright/test' );
const matrix = require( '../phpunit/fixtures/field-matrix.json' );

const BASE = process.env.WP_BASE_URL || 'http://localhost:8888';

// sampleFor duplicated here intentionally (specs run without bundling); MUST
// match tests/js/sample-values.js rule order EXACTLY (type before name
// patterns — Task 1 review finding). Do not reorder.
function sampleFor( attr, def ) {
	const type = Array.isArray( def.type )
		? def.type[ 0 ]
		: def.type || 'string';
	if ( attr === 'layout' ) {
		return def.default ?? 'horizontal';
	}
	if ( type === 'boolean' ) {
		return true;
	}
	if ( type === 'number' || type === 'integer' ) {
		return 4;
	}
	if ( /(url|photo|cover|image)$/i.test( attr ) ) {
		return 'https://example.com/sample-' + attr.toLowerCase();
	}
	if ( /(At|Date)$/.test( attr ) || attr === 'publishDate' ) {
		return '2026-07-04';
	}
	return `Sample ${ attr } value`;
}

// media-lookup's selectedItem is typed "object" — the sampler has no object
// rule (locked rule order), so give it a real representative object instead
// of the flat string every other attribute gets. Same shape used by
// tests/js/field-matrix-static.test.js and block-field-matrix.spec.js.
const SELECTED_ITEM_SAMPLE = {
	title: 'Sample item title',
	author: 'Sample item author',
	cover: 'https://example.com/sample-item-cover',
	description: 'Sample item description',
	year: 1999,
	url: 'https://example.com/sample-item-url',
	id: 'sample-item-id',
};

// Server-rendered previews (ServerSideRender) send their attributes to the
// block-renderer REST route, which validates them against block.json and
// answers "Invalid parameter(s): attributes" for a value outside an enum.
// The sampler's flat string isn't a member, so the editor would snapshot the
// error notice. Give those attributes a real member instead. Client-rendered
// blocks keep the sampler's value, so their baselines don't move. The same
// check refuses a flat string for an object attribute: collection-item's
// gameRef gets an empty object, which names no catalog record, so the
// preview is the one the baseline recorded before gameRef existed.
const SSR_ENUM_SAMPLES = {
	'post-kinds-indieweb/exercise-card': { distanceUnit: 'km' },
	'post-kinds-indieweb/collection-item': { gameRef: {} },
};

// Server-rendered previews that print the post's own date. A new post's date
// is the run date, so the baseline would go stale overnight; save the draft
// with a fixed date before inserting the block.
const FIXED_DATE_BLOCKS = [ 'post-kinds-indieweb/exercise-card' ];

test.slow();

test.describe( 'Visual Regression', () => {
	test.beforeEach( async ( { page } ) => {
		// Login to WordPress admin
		await page.goto( '/wp-login.php' );
		await page.fill( '#user_login', 'admin' );
		await page.fill( '#user_pass', 'password' );
		await page.click( '#wp-submit' );
		await page.waitForURL( '**/wp-admin/**' );
	} );

	// Blocks whose editor preview renders live query results can't be
	// pixel-snapshotted: checkins-feed lists whatever posts exist in the
	// DB (count varies with which specs ran first) and shows each post's
	// creation date, which is always the run date on a fresh CI database.
	// Behavioral coverage lives in block-field-matrix.spec.js.
	const QUERY_DRIVEN_EXCLUSIONS = [ 'post-kinds-indieweb/checkins-feed' ];

	for ( const [ name, def ] of Object.entries( matrix ) ) {
		if ( QUERY_DRIVEN_EXCLUSIONS.includes( name ) ) {
			continue;
		}
		const slug = name.replace( 'post-kinds-indieweb/', '' );

		test( `${ slug } block appearance (populated)`, async ( { page } ) => {
			await page.goto( `${ BASE }/wp-admin/post-new.php` );
			// Dismiss welcome guide via preference (never click-race the modal).
			await page.evaluate( () =>
				window.wp.data
					.dispatch( 'core/preferences' )
					.set( 'core', 'welcomeGuide', false )
			);

			const editor = page.frameLocator( 'iframe[name="editor-canvas"]' );
			await editor
				.locator( '.is-root-container' )
				.waitFor( { timeout: 30000 } );

			const attrs = Object.fromEntries(
				Object.entries( def.attributes ).map( ( [ attr, attrDef ] ) => [
					attr,
					attr === 'selectedItem'
						? SELECTED_ITEM_SAMPLE
						: sampleFor( attr, attrDef ),
				] )
			);
			Object.assign( attrs, SSR_ENUM_SAMPLES[ name ] || {} );

			if ( FIXED_DATE_BLOCKS.includes( name ) ) {
				await page.evaluate( () => {
					// An empty post isn't saveable, so give it a title too.
					window.wp.data.dispatch( 'core/editor' ).editPost( {
						title: 'Visual fixture',
						date: '2026-07-04T12:00:00',
					} );
					return window.wp.data.dispatch( 'core/editor' ).savePost();
				} );
				await page.waitForFunction(
					() =>
						! window.wp.data.select( 'core/editor' ).isSavingPost()
				);
				// Fail here rather than baseline the run date.
				expect(
					await page.evaluate( () =>
						window.wp.data
							.select( 'core/editor' )
							.getCurrentPostAttribute( 'date' )
					)
				).toMatch( /^2026-07-04/ );
			}

			// A block with a `parent` rule (step, inside steps) can't go in at
			// the root: insertBlocks() keeps only what canInsertBlockType()
			// allows there. Insert it inside a fresh parent, as
			// block-field-matrix.spec.js does.
			await page.evaluate(
				( { blockName, blockAttrs, parents } ) => {
					const block = window.wp.blocks.createBlock(
						blockName,
						blockAttrs
					);
					const root =
						parents && parents.length > 0
							? window.wp.blocks.createBlock( parents[ 0 ], {}, [
									block,
								] )
							: block;
					window.wp.data
						.dispatch( 'core/block-editor' )
						.insertBlocks( root );
				},
				{
					blockName: name,
					blockAttrs: attrs,
					parents: def.parent || null,
				}
			);

			const block = editor.locator( `[data-type="${ name }"]` );
			await expect( block ).toBeVisible();

			// Several blocks (checkin-dashboard, checkins-feed, venue-detail,
			// checkin-card…) fetch live data on mount and show a spinner
			// until it resolves; the rendered height differs between the
			// loading and settled states, so snapshotting mid-fetch makes
			// the baseline non-deterministic. Wait for both this project's
			// custom loading class and core's <Spinner/> to clear. Harmless
			// no-op for blocks with neither (locator never matches).
			await block
				.locator( '.checkin-loading, .components-spinner' )
				.waitFor( { state: 'detached', timeout: 10000 } )
				.catch( () => {} );

			// A crashed block still renders — as Gutenberg's error boundary,
			// a ~53px grey box reading "This block has encountered an
			// error and cannot be previewed." Screenshotting that produces
			// a perfectly stable baseline, so the suite went green over
			// four genuinely broken blocks until the images were opened by
			// hand. Fail on the boundary before comparing pixels.
			await expect(
				block.locator( '.block-editor-warning' ),
				`${ name } crashed in the editor — Gutenberg rendered its error boundary instead of the block. Check the browser console for the underlying exception; do NOT regenerate this baseline.`
			).toHaveCount( 0 );

			await expect( block ).toHaveScreenshot( `${ slug }-populated.png`, {
				maxDiffPixelRatio: 0.02,
			} );
		} );
	}

	test( 'Settings page appearance', async ( { page } ) => {
		// Plugin's main admin slug is `post-kinds-for-indieweb` (the menu
		// label is "Reactions"). Settings page chrome is what we snapshot.
		await page.goto(
			'/wp-admin/admin.php?page=post-kinds-for-indieweb-in-block-themes'
		);
		await page.waitForLoadState( 'networkidle' );

		const content = page.locator( '#wpcontent' );
		await expect( content ).toHaveScreenshot( 'settings-page.png', {
			maxDiffPixelRatio: 0.02,
		} );
	} );
} );
