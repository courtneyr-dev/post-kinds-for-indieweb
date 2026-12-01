/**
 * E2E: the remaining wave 9 admin review findings on Post Kinds' screens.
 *
 * - PKIW-06: the Check-ins filters have names, and its headings don't skip.
 * - PKIW-08: Quick Post's kind and media buttons expose their selected state.
 * - PKIW-11: Import copy is in sentence case, with no CSS capitals.
 * - PKIW-12: a clamped webhook watch percentage says what was saved.
 * - PKIW-13: the Webhooks headings don't skip from H1 to H3.
 *
 * Runs against wp-env by default. Point WP_BASE_URL, WP_ADMIN_USER and
 * WP_ADMIN_PASS at another site to run it there.
 */

const { test, expect } = require( '@playwright/test' );

const BASE = process.env.WP_BASE_URL || 'http://localhost:8888';
const USER = process.env.WP_ADMIN_USER || 'admin';
const PASS = process.env.WP_ADMIN_PASS || 'password';
const ADMIN = `${ BASE }/wp-admin/admin.php?page=`;

async function login( page ) {
	await page.goto( `${ BASE }/wp-login.php`, { waitUntil: 'load' } );
	// wp-login.php focuses and selects the username field on a timer.
	await page.waitForTimeout( 300 );
	await page.fill( '#user_login', USER );
	await page.fill( '#user_pass', PASS );
	await page.click( '#wp-submit' );
	await page.waitForURL( '**/wp-admin/**' );
}

async function open( page, slug ) {
	const response = await page.goto( ADMIN + slug );
	expect( response.status(), `${ slug } loads` ).toBe( 200 );
	await expect( page.locator( '#wpbody-content h1' ).first() ).toBeVisible();
}

/**
 * Heading levels in document order inside the screen's .wrap, including
 * screen-reader-only headings and skipping ones that aren't rendered.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<Array<{level:number,text:string}>>} Headings.
 */
function headingOutline( page ) {
	return page
		.locator( '#wpbody-content .wrap' )
		.first()
		.evaluate( ( wrap ) =>
			Array.from( wrap.querySelectorAll( 'h1, h2, h3, h4, h5, h6' ) )
				.filter(
					( h ) =>
						h.getClientRects().length > 0 ||
						h.classList.contains( 'screen-reader-text' )
				)
				.map( ( h ) => ( {
					level: Number( h.tagName[ 1 ] ),
					text: h.textContent.trim().replace( /\s+/g, ' ' ),
				} ) )
		);
}

function expectNoSkippedLevels( outline ) {
	expect( outline.length, 'headings rendered' ).toBeGreaterThan( 1 );
	expect( outline[ 0 ].level, 'outline starts at H1' ).toBe( 1 );
	for ( let i = 1; i < outline.length; i++ ) {
		expect(
			outline[ i ].level,
			`"${ outline[ i ].text }" follows H${ outline[ i - 1 ].level } "${ outline[ i - 1 ].text }"`
		).toBeLessThanOrEqual( outline[ i - 1 ].level + 1 );
	}
}

test.describe( 'Admin screens, remaining wave 9 findings', () => {
	test.beforeEach( async ( { page } ) => {
		await login( page );
	} );

	test( 'Check-ins: filters are named and headings do not skip (PKIW-06)', async ( {
		page,
	} ) => {
		await open( page, 'post-kinds-indieweb-checkins' );
		await expect( page.getByLabel( 'Filter by year' ) ).toHaveAttribute(
			'id',
			'checkin-year-filter'
		);
		await expect(
			page.getByLabel( 'Filter by venue type' )
		).toHaveAttribute( 'id', 'checkin-type-filter' );
		await expect( page.getByLabel( 'Search venues' ) ).toHaveAttribute(
			'id',
			'checkin-search'
		);
		await expect(
			page.locator( '.checkin-grid-view .checkin-loading' )
		).toHaveCount( 0, { timeout: 15000 } );
		expectNoSkippedLevels( await headingOutline( page ) );
	} );

	test( 'Webhooks: headings do not skip (PKIW-13)', async ( { page } ) => {
		await open( page, 'post-kinds-indieweb-webhooks' );
		const outline = await headingOutline( page );
		expect( outline.map( ( h ) => h.text ) ).toContain( 'Plex' );
		expectNoSkippedLevels( outline );
	} );

	test( 'Webhooks: a clamped watch percentage says what was saved (PKIW-12)', async ( {
		page,
	} ) => {
		await open( page, 'post-kinds-indieweb-webhooks' );
		const field = page.locator(
			'input[name="pkiw_webhook_settings[plex][min_watch_percent]"]'
		);
		await expect( field ).toHaveCount( 1 );
		// Bypass the native max so the server sees 150, as a script or old browser would send it.
		await field.evaluate( ( el ) => {
			el.removeAttribute( 'max' );
			el.value = '150';
		} );
		await page
			.locator( '#wpbody-content form[action="options.php"] #submit' )
			.click();
		await page.waitForURL( /settings-updated=true/ );

		const notice = page.locator( '.notice-warning', {
			hasText: 'Plex minimum watch percentage was 150',
		} );
		await expect( notice ).toBeVisible();
		await expect( notice ).toContainText( 'saved as 100' );
		await expect(
			page.locator(
				'input[name="pkiw_webhook_settings[plex][min_watch_percent]"]'
			)
		).toHaveValue( '100' );
	} );

	test( 'Quick Post: kind and media buttons expose their selected state (PKIW-08)', async ( {
		page,
	} ) => {
		await open( page, 'post-kinds-indieweb-quick-post' );
		const tabs = page.locator( '.kind-tab' );
		expect( await tabs.count(), 'kind buttons rendered' ).toBeGreaterThan(
			1
		);

		const read = page.locator( '.kind-tab[data-kind="read"]' );
		await expect( read ).toHaveAttribute( 'aria-pressed', 'false' );
		await expect( page.locator( '.kind-tab[aria-pressed="true"]' ) ).toHaveCount(
			0
		);
		await read.click();
		await expect( read ).toHaveAttribute( 'aria-pressed', 'true' );
		await expect(
			page.locator( '.kind-tab[aria-pressed="true"]' )
		).toHaveCount( 1 );
		await expect(
			page.locator( '.kind-tab:not([aria-pressed])' )
		).toHaveCount( 0 );

		const watch = page.locator( '.kind-tab[data-kind="watch"]' );
		await watch.click();
		await expect( watch ).toHaveAttribute( 'aria-pressed', 'true' );
		await expect( read ).toHaveAttribute( 'aria-pressed', 'false' );

		const form = page.locator( '.quick-form[data-kind="watch"]' );
		const movie = form.locator( '.toggle-button[data-subtype="movie"]' );
		const tv = form.locator( '.toggle-button[data-subtype="tv"]' );
		await expect( movie ).toHaveAttribute( 'aria-pressed', 'true' );
		await expect( tv ).toHaveAttribute( 'aria-pressed', 'false' );
		await tv.click();
		await expect( tv ).toHaveAttribute( 'aria-pressed', 'true' );
		await expect( movie ).toHaveAttribute( 'aria-pressed', 'false' );
	} );

	test( 'Import: copy is in sentence case with no CSS capitals (PKIW-11)', async ( {
		page,
	} ) => {
		await open( page, 'post-kinds-indieweb-import' );
		await expect(
			page.getByRole( 'heading', {
				name: 'Start new import',
				exact: true,
			} )
		).toBeVisible();
		await expect(
			page.getByRole( 'heading', { name: 'Import history', exact: true } )
		).toBeVisible();

		const badges = page.locator( '.status-badge.not-connected' );
		expect(
			await badges.count(),
			'unavailable sources show a badge'
		).toBeGreaterThan( 0 );
		for ( const badge of await badges.all() ) {
			await expect( badge ).toHaveText( 'Not connected' );
			await expect( badge ).toHaveCSS( 'text-transform', 'none' );
		}
	} );
} );
