/**
 * Accessibility E2E tests using axe-core
 */

const { test, expect } = require( '@playwright/test' );
const AxeBuilder = require( '@axe-core/playwright' ).default;
const { openBlockInserter } = require( './utils' );

test.describe( 'Accessibility', () => {
	test.beforeEach( async ( { page } ) => {
		// Login to WordPress admin
		await page.goto( '/wp-login.php' );
		await page.fill( '#user_login', 'admin' );
		await page.fill( '#user_pass', 'password' );
		await page.click( '#wp-submit' );
		await page.waitForURL( '**/wp-admin/**' );
	} );

	test( 'settings page should have no critical accessibility violations', async ( {
		page,
	} ) => {
		// Plugin's actual settings slug is `post-kinds-for-indieweb`
		// (the menu label is "Reactions"). The previous `post-kinds-settings`
		// slug was a typo — would silently 404 and the a11y scan would run
		// against a generic admin error page.
		await page.goto(
			'/wp-admin/admin.php?page=post-kinds-for-indieweb-in-block-themes'
		);

		const accessibilityScanResults = await new AxeBuilder( { page } )
			.withTags( [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa' ] )
			// Scan the plugin's page, not core's admin chrome: the admin bar,
			// the admin menu (its Collapse Menu button) and core's update nag.
			.exclude( '#wpadminbar' )
			.exclude( '#adminmenumain' )
			.exclude( '.update-nag' )
			.analyze();

		// Filter to only critical and serious issues
		const criticalViolations = accessibilityScanResults.violations.filter(
			( v ) => v.impact === 'critical' || v.impact === 'serious'
		);

		expect( criticalViolations ).toEqual( [] );
	} );

	test( 'block editor with blocks should be accessible', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/post-new.php' );

		// WP 6.5+ runs the editor inside `iframe[name="editor-canvas"]`.
		// The inserter sidebar is on the OUTER frame; the editable root
		// and inserted blocks live INSIDE the iframe. We wait on
		// `.is-root-container` (the root block-list container) because the
		// old `.block-editor-writing-flow` wrapper class was removed in the
		// Gutenberg shipped with WP 6.9.
		const editor = page.frameLocator( 'iframe[name="editor-canvas"]' );
		await editor
			.locator( '.is-root-container' )
			.waitFor( { timeout: 30000 } );

		// Inserter UI lives outside the iframe.
		await openBlockInserter( page );
		await page.getByPlaceholder( 'Search' ).fill( 'Listen Card' );
		await page.getByRole( 'option', { name: /Listen Card/ } ).click();

		// Inserted block lives inside the iframe.
		await editor
			.locator( '[data-type="post-kinds-indieweb/listen-card"]' )
			.waitFor( { timeout: 10000 } );

		// axe-core 4.7+ traverses iframes when given the frame selector
		// in `include()` — the scanner descends into the canvas document
		// and reports violations from inside.
		const accessibilityScanResults = await new AxeBuilder( { page } )
			.withTags( [ 'wcag2a', 'wcag2aa' ] )
			.include( 'iframe[name="editor-canvas"]' )
			.analyze();

		const criticalViolations = accessibilityScanResults.violations.filter(
			( v ) => v.impact === 'critical' || v.impact === 'serious'
		);

		expect( criticalViolations ).toEqual( [] );
	} );
} );

test.describe( 'Keyboard Navigation', () => {
	test.beforeEach( async ( { page } ) => {
		await page.goto( '/wp-login.php' );
		await page.fill( '#user_login', 'admin' );
		await page.fill( '#user_pass', 'password' );
		await page.click( '#wp-submit' );
		await page.waitForURL( '**/wp-admin/**' );
	} );

	test( 'star rating is keyboard accessible', async ( { page } ) => {
		await page.goto( '/wp-admin/post-new.php' );

		const editor = page.frameLocator( 'iframe[name="editor-canvas"]' );
		await editor
			.locator( '.is-root-container' )
			.waitFor( { timeout: 30000 } );

		await openBlockInserter( page );
		await page.getByPlaceholder( 'Search' ).fill( 'Star Rating' );
		await page.getByRole( 'option', { name: /Star Rating/ } ).click();

		await editor
			.locator( '[data-type="post-kinds-indieweb/star-rating"]' )
			.waitFor( { timeout: 10000 } );

		// Tab through the editor to confirm focus reaches a focusable
		// element. Two tabs is enough to leave the title field and land
		// on either the inserter affordance or the block toolbar.
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Tab' );

		// Active element across the iframe boundary: the outer page
		// proxies focus into the iframe via `document.activeElement`,
		// so reading from outer-frame `document` returns the iframe
		// itself when focus is inside. Confirming it returns SOMETHING
		// is enough for "keyboard navigation works."
		const focusedTag = await page.evaluate( () => {
			// eslint-disable-next-line @wordpress/no-global-active-element
			return document.activeElement?.tagName ?? null;
		} );

		expect( focusedTag ).toBeTruthy();

		const block = editor.locator(
			'[data-type="post-kinds-indieweb/star-rating"]'
		);
		const group = block.getByRole( 'radiogroup', { name: 'Rating' } );
		const checked = group.getByRole( 'radio', { checked: true } );
		const tabStop = group.locator( '[role="radio"][tabindex="0"]' );
		await expect( group.getByRole( 'radio' ) ).toHaveCount( 5 );
		await expect( checked ).toHaveCount( 0 );
		await expect( tabStop ).toHaveAccessibleName( '1 star' );
		await tabStop.focus();
		for ( const [ key, name ] of [
			[ 'Space', '1 star' ],
			[ 'ArrowLeft', '5 stars' ],
			[ 'ArrowRight', '1 star' ],
			[ 'ArrowDown', '2 stars' ],
			[ 'ArrowUp', '1 star' ],
		] ) {
			await page.keyboard.press( key );
			await expect( checked ).toHaveCount( 1 );
			await expect( checked ).toHaveAccessibleName( name );
			await expect( checked ).toBeFocused();
			await expect( tabStop ).toBeFocused();
		}

		const clientId = await block.getAttribute( 'data-block' );
		await page.evaluate( ( id ) => {
			window.wp.data
				.dispatch( 'core/block-editor' )
				.updateBlockAttributes( id, { allowHalf: true } );
		}, clientId );
		const second = group.getByRole( 'radio' ).nth( 1 );
		const focusEvents = await second.evaluateHandle( ( radio ) => {
			const events = [];
			radio.addEventListener(
				'focus',
				() => {
					events.push( [
						radio.getAttribute( 'aria-label' ),
						radio.getAttribute( 'aria-checked' ),
					] );
				},
				{ once: true }
			);
			return events;
		} );
		await expect( checked ).toBeFocused();
		await page.keyboard.press( 'ArrowRight' );
		await expect( checked ).toHaveAccessibleName( '1.5 stars' );
		await expect( second ).toBeFocused();
		expect( await focusEvents.jsonValue() ).toEqual( [
			[ '1.5 stars', 'true' ],
		] );
		await focusEvents.dispose();
		await second.click();
		await expect( checked ).toHaveAccessibleName( '1.5 stars' );
	} );
} );
