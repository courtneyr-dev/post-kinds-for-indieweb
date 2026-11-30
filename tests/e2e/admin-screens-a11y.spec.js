/**
 * E2E: keyboard, screen reader and contrast checks on the plugin's admin
 * screens (Check-ins, API Connections, Webhooks, Import, Quick Post).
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

/**
 * Load an admin screen and fail unless it rendered.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {string}                          slug Admin page slug.
 */
async function open( page, slug ) {
	const response = await page.goto( ADMIN + slug );
	expect( response.status(), `${ slug } loads` ).toBe( 200 );
	await expect( page.locator( '#wpbody-content h1' ).first() ).toBeVisible();
}

/**
 * Contrast of an element's text over the color actually painted behind it.
 * Composites every translucent background and every ancestor's opacity, and
 * throws on a background image or gradient rather than guessing.
 *
 * @param {import('@playwright/test').Locator} locator Element.
 * @return {Promise<number>} Contrast ratio.
 */
function paintedContrast( locator ) {
	return locator.evaluate( ( el ) => {
		const parse = ( value ) => {
			const probe = document.createElement( 'canvas' ).getContext( '2d' );
			probe.fillStyle = '#000';
			probe.fillStyle = value;
			probe.fillRect( 0, 0, 1, 1 );
			const [ r, g, b, a ] = probe.getImageData( 0, 0, 1, 1 ).data;
			return [ r, g, b, a / 255 ];
		};
		const over = ( top, below ) =>
			below
				.map( ( c, i ) => top[ i ] * top[ 3 ] + c * ( 1 - top[ 3 ] ) )
				.slice( 0, 3 )
				.concat( 1 );
		const mix = ( a, b, t ) =>
			a.map( ( c, i ) => c * ( 1 - t ) + b[ i ] * t );

		const chain = [];
		for ( let node = el; node; node = node.parentElement ) {
			chain.unshift( node );
		}
		const paint = ( i, below, withText ) => {
			if ( i === chain.length ) {
				return withText
					? over(
							parse( window.getComputedStyle( el ).color ),
							below
						)
					: below;
			}
			const style = window.getComputedStyle( chain[ i ] );
			if ( style.backgroundImage !== 'none' ) {
				throw new Error(
					'Background image on ' + chain[ i ].className
				);
			}
			const inside = over( parse( style.backgroundColor ), below );
			return mix(
				below,
				paint( i + 1, inside, withText ),
				parseFloat( style.opacity )
			);
		};
		const canvas = [ 255, 255, 255, 1 ];
		const lum = ( [ r, g, b ] ) =>
			[ r, g, b ]
				.map( ( v ) => v / 255 )
				.map( ( v ) =>
					v <= 0.04045 ? v / 12.92 : ( ( v + 0.055 ) / 1.055 ) ** 2.4
				)
				.reduce(
					( sum, v, i ) => sum + v * [ 0.2126, 0.7152, 0.0722 ][ i ],
					0
				);
		const a = lum( paint( 0, canvas, true ) );
		const b = lum( paint( 0, canvas, false ) );
		return ( Math.max( a, b ) + 0.05 ) / ( Math.min( a, b ) + 0.05 );
	} );
}

/**
 * Press Tab until the element is focused.
 *
 * @param {import('@playwright/test').Page}    page    Page.
 * @param {import('@playwright/test').Locator} locator Target.
 */
async function tabTo( page, locator ) {
	for ( let i = 0; i < 300; i++ ) {
		await page.keyboard.press( 'Tab' );
		if (
			await locator.evaluate(
				( el ) => el === el.ownerDocument.activeElement
			)
		) {
			return;
		}
	}
	throw new Error( 'Never reached the element by Tab' );
}

test.describe( 'Admin screens', () => {
	test.beforeEach( async ( { page } ) => {
		await login( page );
	} );

	test( 'changed admin assets load under a content-hash cache key', async ( {
		page,
	} ) => {
		await open( page, 'post-kinds-indieweb-import' );
		for ( const file of [ 'admin/js/admin.js', 'admin/css/admin.css' ] ) {
			const url = await page
				.locator( `[src*="${ file }"], [href*="${ file }"]` )
				.first()
				.evaluate( ( el ) => el.src || el.href );
			expect( new URL( url ).searchParams.get( 'ver' ), file ).toMatch(
				/^\d+\.\d+\.\d+-[0-9a-f]{8}$/
			);
		}
	} );

	test( 'Check-ins dashboard loads its script and leaves the loading state', async ( {
		page,
	} ) => {
		await open( page, 'post-kinds-indieweb-checkins' );

		await expect(
			page.locator( 'script[src*="checkin-dashboard"]' )
		).toHaveCount( 1 );
		await expect(
			page.locator( 'script[src*="leaflet"]' ).first()
		).toBeAttached();
		await expect(
			page.locator( '.checkin-grid-view .checkin-loading' )
		).toHaveCount( 0, { timeout: 15000 } );
	} );

	for ( const [ slug, selector ] of [
		[ 'post-kinds-indieweb-apis', '.api-enable-toggle' ],
		[ 'post-kinds-indieweb-webhooks', '.webhook-enable-toggle' ],
	] ) {
		test( `${ slug }: enable switches are named, show focus and survive forced colors`, async ( {
			page,
		} ) => {
			await open( page, slug );
			const switches = page.locator( selector );
			const count = await switches.count();
			expect( count ).toBeGreaterThan( 0 );

			for ( let i = 0; i < count; i++ ) {
				const name = await switches
					.nth( i )
					.evaluate( ( el ) =>
						el.labels[ 0 ]?.innerText.replace( /\s+/g, ' ' ).trim()
					);
				expect( name, `switch ${ i }` ).toMatch( /^Enable \S/ );
			}
			await expect( switches.first() ).toHaveAccessibleName(
				/^Enable \S/
			);

			const first = switches.first();
			const slider = first.locator(
				'xpath=following-sibling::*[contains(@class,"toggle-slider")]'
			);
			await page.locator( '#wpbody-content h1' ).first().click();
			await tabTo( page, first );
			await slider.evaluate( ( el ) =>
				Promise.all( el.getAnimations().map( ( a ) => a.finished ) )
			);
			const outline = await slider.evaluate( ( el ) => {
				const s = window.getComputedStyle( el );
				return {
					style: s.outlineStyle,
					width: parseFloat( s.outlineWidth ),
				};
			} );
			expect( outline.style ).not.toBe( 'none' );
			expect( outline.width ).toBeGreaterThanOrEqual( 2 );

			// Every switch, checked and unchecked, keeps a visible outline
			// and knob when the OS forces its own colors.
			await page.emulateMedia( { forcedColors: 'active' } );
			const forced = await page
				.locator( `${ selector } + .toggle-slider` )
				.evaluateAll( ( sliders ) =>
					sliders.map( ( el ) => {
						const style = ( node, pseudo ) =>
							el.ownerDocument.defaultView.getComputedStyle(
								node,
								pseudo
							);
						let back = el.parentElement;
						while (
							back &&
							/rgba\(.*,\s*0\)$|transparent/.test(
								style( back ).backgroundColor
							)
						) {
							back = back.parentElement;
						}
						return {
							checked: el.previousElementSibling.checked,
							border: parseFloat( style( el ).borderTopWidth ),
							borderStyle: style( el ).borderTopStyle,
							borderColor: style( el ).borderTopColor,
							backdrop: back
								? style( back ).backgroundColor
								: 'rgb(255, 255, 255)',
							track: style( el ).backgroundColor,
							knob: style( el, '::before' ).backgroundColor,
						};
					} )
				);
			expect( forced ).toHaveLength( count );
			for ( const [ i, sw ] of forced.entries() ) {
				const label = `switch ${ i } (checked: ${ sw.checked })`;
				expect( sw.borderStyle, label ).toBe( 'solid' );
				expect( sw.border, label ).toBeGreaterThanOrEqual( 1 );
				expect( sw.borderColor, label ).not.toMatch(
					/^rgba\(.*,\s*0\)$/
				);
				expect( sw.borderColor, label ).not.toBe( sw.backdrop );
				expect( sw.knob, label ).not.toBe( sw.track );
			}
		} );
	}

	test( 'Import: unavailable source cards keep text contrast and say why', async ( {
		page,
	} ) => {
		await open( page, 'post-kinds-indieweb-import' );
		const cards = page.locator( '.import-source-card.unavailable' );
		const count = await cards.count();
		expect( count ).toBeGreaterThan( 0 );

		for ( let i = 0; i < count; i++ ) {
			const card = cards.nth( i );
			await expect( card.locator( '.status-badge' ) ).toHaveText(
				/not connected/i
			);
			for ( const part of [
				'h3',
				'.source-description',
				'.status-badge',
			] ) {
				const ratio = await paintedContrast( card.locator( part ) );
				expect( ratio, `card ${ i } ${ part }` ).toBeGreaterThanOrEqual(
					4.5
				);
			}
		}
	} );

	test( 'Quick Post: a failed request is announced, names the server error and takes focus', async ( {
		page,
	} ) => {
		await open( page, 'post-kinds-indieweb-quick-post' );
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if (
				( route.request().postData() || '' ).includes(
					'action=pkiw_quick_post'
				)
			) {
				await route.fulfill( {
					status: 500,
					contentType: 'application/json',
					body: JSON.stringify( {
						success: false,
						data: { message: 'The kind store is offline.' },
					} ),
				} );
				return;
			}
			await route.continue();
		} );

		await page.locator( '.kind-tab[data-kind="read"]' ).click();
		const form = page.locator( '.quick-form[data-kind="read"]' );
		await form.locator( '#read-title' ).fill( 'Wave nine' );
		await form.locator( '#read-author' ).fill( 'Test Author' );
		await form.locator( '#read-author' ).press( 'Enter' );

		const feedback = form.locator( '.form-feedback' );
		await expect( feedback ).toHaveAttribute( 'role', 'alert' );
		await expect( feedback ).toContainText( 'The kind store is offline.' );
		await expect( feedback ).toBeFocused();
		expect( await paintedContrast( feedback ) ).toBeGreaterThanOrEqual(
			4.5
		);
		await expect( form.locator( '#read-title' ) ).toHaveValue(
			'Wave nine'
		);
	} );
} );

test.describe( 'Import preview dialog', () => {
	// Every import source needs a credential before its Preview button
	// renders. Give Last.fm a placeholder key, and put it back afterwards.
	const KEY = 'pkiw_api_credentials[lastfm]';
	let saved = null;

	async function saveLastfm( page, enabled, apiKey ) {
		await open( page, 'post-kinds-indieweb-apis' );
		await page
			.locator( `input[name="${ KEY }[enabled]"]` )
			.setChecked( enabled, { force: true } );
		await page
			.locator( `input[name="${ KEY }[api_key]"]` )
			.evaluate( ( el, value ) => {
				el.value = value;
			}, apiKey );
		await Promise.all( [
			page.waitForNavigation(),
			page.locator( '#submit, input[type="submit"]' ).first().click(),
		] );
	}

	test.beforeEach( async ( { page } ) => {
		await login( page );
		await open( page, 'post-kinds-indieweb-apis' );
		saved = {
			enabled: await page
				.locator( `input[name="${ KEY }[enabled]"]` )
				.isChecked(),
			apiKey: await page
				.locator( `input[name="${ KEY }[api_key]"]` )
				.inputValue(),
		};
		await saveLastfm( page, true, saved.apiKey || 'e2e-placeholder-key' );
	} );

	test.afterEach( async ( { page } ) => {
		if ( saved ) {
			await saveLastfm( page, saved.enabled, saved.apiKey );
		}
	} );

	for ( const [ label, response, expected ] of [
		[
			'a delayed result',
			{
				success: true,
				data: {
					source_name: 'Last.fm',
					total_count: 42,
					post_kind: 'listen',
					sample: [],
				},
			},
			/42/,
		],
		[
			'a delayed error',
			{ success: false, data: { message: 'Last.fm is rate limiting.' } },
			/Last\.fm is rate limiting\./,
		],
	] ) {
		test( `announces ${ label } without moving focus`, async ( {
			page,
		} ) => {
			await open( page, 'post-kinds-indieweb-import' );
			await page.route( '**/admin-ajax.php', async ( route ) => {
				if (
					( route.request().postData() || '' ).includes(
						'action=pkiw_get_import_preview'
					)
				) {
					await new Promise( ( r ) => setTimeout( r, 800 ) );
					await route.fulfill( {
						contentType: 'application/json',
						body: JSON.stringify( response ),
					} );
					return;
				}
				await route.continue();
			} );

			await page.locator( '.import-preview-button' ).first().focus();
			await page.keyboard.press( 'Enter' );
			const dialog = page.getByRole( 'dialog', {
				name: 'Import Preview',
			} );
			const close = dialog.getByRole( 'button', { name: 'Close' } );
			await expect( close ).toBeFocused();

			const status = dialog.getByRole( 'status' );
			await expect( status ).toHaveCount( 1 );
			await expect( status ).toHaveText( expected, { timeout: 5000 } );
			await expect( close ).toBeFocused();
		} );
	}

	test( 'is a named modal dialog that traps focus, closes on Escape and returns focus', async ( {
		page,
	} ) => {
		await open( page, 'post-kinds-indieweb-import' );
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if (
				( route.request().postData() || '' ).includes(
					'action=pkiw_get_import_preview'
				)
			) {
				await route.fulfill( {
					contentType: 'application/json',
					body: JSON.stringify( {
						success: false,
						data: { message: 'Preview unavailable.' },
					} ),
				} );
				return;
			}
			await route.continue();
		} );

		const trigger = page.locator( '.import-preview-button' ).first();
		await expect( trigger ).toBeVisible();
		await page.locator( '#wpbody-content h1' ).first().click();
		await tabTo( page, trigger );
		await page.keyboard.press( 'Enter' );

		const dialog = page.getByRole( 'dialog', { name: 'Import Preview' } );
		await expect( dialog ).toBeVisible();
		await expect( dialog ).toContainText( 'Preview unavailable.' );
		await expect(
			dialog.getByRole( 'button', { name: 'Close' } )
		).toBeVisible();
		expect(
			await dialog.evaluate( ( el ) =>
				el.contains( el.ownerDocument.activeElement )
			)
		).toBe( true );

		for ( let i = 0; i < 8; i++ ) {
			await page.keyboard.press( 'Tab' );
			const outside = await dialog.evaluate(
				( el ) =>
					el.ownerDocument.activeElement &&
					el.ownerDocument.activeElement !== document.body &&
					! el.contains( el.ownerDocument.activeElement )
			);
			expect( outside, `Tab ${ i + 1 } left the dialog` ).toBe( false );
		}

		await page.keyboard.press( 'Escape' );
		await expect( dialog ).toBeHidden();
		await expect( trigger ).toBeFocused();
	} );
} );

test.describe( 'Import preview dialog with two sources', () => {
	// Last.fm and Hardcover each need a credential before Preview renders.
	const FIELDS = {
		lastfm: [ 'api_key', 'e2e-placeholder-key' ],
		hardcover: [ 'api_token', 'e2e-placeholder-token' ],
	};
	let saved = null;

	async function saveSources( page, values ) {
		await open( page, 'post-kinds-indieweb-apis' );
		for ( const [ id, [ field ] ] of Object.entries( FIELDS ) ) {
			const key = `pkiw_api_credentials[${ id }]`;
			await page
				.locator( `input[name="${ key }[enabled]"]` )
				.setChecked( values[ id ].enabled, { force: true } );
			await page
				.locator( `input[name="${ key }[${ field }]"]` )
				.evaluate( ( el, value ) => {
					el.value = value;
				}, values[ id ].secret );
		}
		await Promise.all( [
			page.waitForNavigation(),
			page.locator( '#submit, input[type="submit"]' ).first().click(),
		] );
	}

	test.beforeEach( async ( { page } ) => {
		await login( page );
		await open( page, 'post-kinds-indieweb-apis' );
		saved = {};
		const wanted = {};
		for ( const [ id, [ field, placeholder ] ] of Object.entries(
			FIELDS
		) ) {
			const key = `pkiw_api_credentials[${ id }]`;
			saved[ id ] = {
				enabled: await page
					.locator( `input[name="${ key }[enabled]"]` )
					.isChecked(),
				secret: await page
					.locator( `input[name="${ key }[${ field }]"]` )
					.inputValue(),
			};
			wanted[ id ] = {
				enabled: true,
				secret: saved[ id ].secret || placeholder,
			};
		}
		await saveSources( page, wanted );
	} );

	test.afterEach( async ( { page } ) => {
		if ( saved ) {
			await saveSources( page, saved );
		}
	} );

	test( 'a late response from an earlier opening changes nothing', async ( {
		page,
	} ) => {
		await open( page, 'post-kinds-indieweb-import' );
		const started = [];
		let releaseHardcover;
		const hardcoverHeld = new Promise( ( r ) => ( releaseHardcover = r ) );
		await page.route( '**/admin-ajax.php', async ( route ) => {
			const body = route.request().postData() || '';
			const params = new URLSearchParams( body );
			if ( params.get( 'action' ) === 'pkiw_get_import_preview' ) {
				const source = params.get( 'source' );
				if ( source === 'hardcover' ) {
					await hardcoverHeld;
				}
				// The page may have cancelled this request already.
				await route
					.fulfill( {
						contentType: 'application/json',
						body: JSON.stringify( {
							success: true,
							data:
								source === 'hardcover'
									? {
											source_name: 'Hardcover',
											total_count: 91,
											post_kind: 'read',
											sample: [],
										}
									: {
											source_name: 'Last.fm',
											total_count: 22,
											post_kind: 'listen',
											sample: [],
										},
						} ),
					} )
					.catch( () => {} );
				return;
			}
			if ( params.get( 'action' ) === 'pkiw_start_import' ) {
				started.push( params.get( 'source' ) );
				await route.fulfill( {
					contentType: 'application/json',
					body: JSON.stringify( {
						success: false,
						data: { message: 'Not in tests.' },
					} ),
				} );
				return;
			}
			await route.continue();
		} );

		const dialog = page.getByRole( 'dialog', { name: 'Import Preview' } );
		const status = dialog.getByRole( 'status' );

		// Open Hardcover, leave while its response is pending, open Last.fm.
		await page
			.locator( '.import-preview-button[data-source="hardcover"]' )
			.click();
		await expect( dialog ).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect( dialog ).toBeHidden();
		await page
			.locator( '.import-preview-button[data-source="lastfm"]' )
			.click();
		await expect( dialog ).toContainText( 'Last.fm' );
		await expect( status ).toHaveText( /Last\.fm, about 22 items/ );

		// Now the Hardcover response arrives.
		releaseHardcover();
		await page.waitForTimeout( 1000 );
		await expect( dialog ).not.toContainText( 'Hardcover' );
		await expect( dialog ).toContainText( 'Last.fm' );
		await expect( status ).toHaveText( /Last\.fm, about 22 items/ );

		await dialog.getByRole( 'button', { name: 'Start Import' } ).click();
		await expect.poll( () => started ).toEqual( [ 'lastfm' ] );
	} );
} );

test.describe( 'Import preview dialog, rapid close and reopen', () => {
	const KEY = 'pkiw_api_credentials[lastfm]';
	let saved = null;

	async function saveLastfm( page, enabled, apiKey ) {
		await open( page, 'post-kinds-indieweb-apis' );
		await page
			.locator( `input[name="${ KEY }[enabled]"]` )
			.setChecked( enabled, { force: true } );
		await page
			.locator( `input[name="${ KEY }[api_key]"]` )
			.evaluate( ( el, value ) => {
				el.value = value;
			}, apiKey );
		await Promise.all( [
			page.waitForNavigation(),
			page.locator( '#submit, input[type="submit"]' ).first().click(),
		] );
	}

	test.beforeEach( async ( { page } ) => {
		await login( page );
		await open( page, 'post-kinds-indieweb-apis' );
		saved = {
			enabled: await page
				.locator( `input[name="${ KEY }[enabled]"]` )
				.isChecked(),
			apiKey: await page
				.locator( `input[name="${ KEY }[api_key]"]` )
				.inputValue(),
		};
		await saveLastfm( page, true, saved.apiKey || 'e2e-placeholder-key' );
	} );

	test.afterEach( async ( { page } ) => {
		if ( saved ) {
			await saveLastfm( page, saved.enabled, saved.apiKey );
		}
	} );

	test( 'Escape then Enter 20 times: every new opening finishes with its own status', async ( {
		page,
	} ) => {
		test.setTimeout( 180000 );
		await open( page, 'post-kinds-indieweb-import' );

		// Hold every preview response until the test releases it.
		const held = [];
		await page.route( '**/admin-ajax.php', async ( route ) => {
			const params = new URLSearchParams(
				route.request().postData() || ''
			);
			if ( params.get( 'action' ) !== 'pkiw_get_import_preview' ) {
				await route.continue();
				return;
			}
			await new Promise( ( release ) => held.push( release ) );
			await route
				.fulfill( {
					contentType: 'application/json',
					body: JSON.stringify( {
						success: true,
						data: {
							source_name: 'Last.fm',
							total_count: 22,
							post_kind: 'listen',
							sample: [],
						},
					} ),
				} )
				.catch( () => {} );
		} );

		const trigger = page
			.locator( '.import-preview-button[data-source="lastfm"]' )
			.first();
		const dialog = page.getByRole( 'dialog', { name: 'Import Preview' } );
		const status = dialog.getByRole( 'status' );
		const failures = [];

		for ( let trial = 1; trial <= 20; trial++ ) {
			await trigger.focus();
			await page.keyboard.press( 'Enter' );
			await expect( dialog ).toBeVisible();
			await expect.poll( () => held.length ).toBeGreaterThan( 0 );

			// Close and reopen in the same moment, with the first request
			// still pending.
			await page.keyboard.press( 'Escape' );
			await page.keyboard.press( 'Enter' );
			await page.waitForTimeout( 100 );
			held.splice( 0 ).forEach( ( release ) => release() );

			try {
				await expect( dialog ).toBeVisible( { timeout: 3000 } );
				await expect( status ).toHaveText(
					/Last\.fm, about 22 items/,
					{ timeout: 3000 }
				);
			} catch {
				failures.push( trial );
			}

			// Leave the dialog closed and quiet before the next trial.
			held.splice( 0 ).forEach( ( release ) => release() );
			if ( await dialog.isVisible() ) {
				await page.keyboard.press( 'Escape' );
			}
			await expect( dialog ).toBeHidden();
			await page.waitForTimeout( 150 );
		}

		expect( failures, `trials that never finished: ${ failures }` ).toEqual(
			[]
		);
	} );
} );
