const { test, expect } = require( '@playwright/test' );
const path = require( 'node:path' );

const root = path.resolve( __dirname, '../..' );

test( 'stage edges contrast with the surface and all five stage tints', async ( {
	page,
} ) => {
	await page.setContent( `
		<div class="pkiw-recipe-matrix">
			<div class="pkiw-recipe-matrix__scroll">
				<table class="pkiw-recipe-matrix__table">
					<tbody>
						<tr><th class="pkiw-recipe-matrix__ingredient">Chocolate <span class="pkiw-recipe-matrix__converted">(80 g)</span></th></tr>
						<tr>${ [ 1, 2, 3, 4, 5 ]
							.map(
								( stage ) =>
									`<td class="pkiw-recipe-matrix__step pkiw-recipe-matrix__step--col-${ stage }">Mix</td>`
							)
							.join( '' ) }</tr>
					</tbody>
				</table>
			</div>
		</div>
	` );
	await page.addStyleTag( {
		path: path.join( root, 'styles/kind-tokens.css' ),
	} );
	await page.addStyleTag( {
		path: path.join( root, 'styles/recipe-matrix.css' ),
	} );

	for ( const colorScheme of [ 'light', 'dark' ] ) {
		await page.emulateMedia( { colorScheme } );
		const contrast = await page
			.locator( '.pkiw-recipe-matrix__step' )
			.evaluateAll( ( cells ) => {
				const canvas = document.createElement( 'canvas' );
				const context = canvas.getContext( '2d' );
				const scroll = document.querySelector(
					'.pkiw-recipe-matrix__scroll'
				);
				const surface =
					window.getComputedStyle( scroll ).backgroundColor;
				// Let Chromium resolve and composite CSS colors before checking WCAG contrast.
				const luminance = ( foreground ) => {
					context.fillStyle = surface;
					context.fillRect( 0, 0, 1, 1 );
					context.fillStyle = foreground;
					context.fillRect( 0, 0, 1, 1 );
					const [ r, g, b ] = Array.from(
						context.getImageData( 0, 0, 1, 1 ).data
					).map( ( byte ) => {
						const c = byte / 255;
						return c <= 0.04045
							? c / 12.92
							: ( ( c + 0.055 ) / 1.055 ) ** 2.4;
					} );
					return 0.2126 * r + 0.7152 * g + 0.0722 * b + 0.05;
				};
				const ratio = ( a, b ) => Math.max( a, b ) / Math.min( a, b );
				return cells.map( ( cell ) => {
					const css = window.getComputedStyle( cell );
					const edge = luminance( css.borderTopColor );
					return {
						widths: [
							css.borderTopWidth,
							css.borderRightWidth,
							css.borderBottomWidth,
							css.borderLeftWidth,
						],
						surface: ratio( edge, luminance( surface ) ),
						tint: ratio( edge, luminance( css.backgroundColor ) ),
					};
				} );
			} );
		process.stdout.write(
			`${ colorScheme } edge contrast (surface / tints): ${ contrast[ 0 ].surface.toFixed( 2 ) } / ${ contrast.map( ( cell ) => cell.tint.toFixed( 2 ) ).join( ', ' ) }\n`
		);
		for ( const cell of contrast ) {
			expect.soft( cell.widths ).toEqual( Array( 4 ).fill( '1px' ) );
			expect.soft( cell.surface ).toBeGreaterThanOrEqual( 3 );
			expect.soft( cell.tint ).toBeGreaterThanOrEqual( 3 );
		}
	}

	await page.emulateMedia( { forcedColors: 'active' } );
	await page.addStyleTag( { content: '.canvas-text { color: CanvasText }' } );
	await page.evaluate( () => {
		const probe = document.createElement( 'span' );
		probe.className = 'canvas-text';
		document.body.append( probe );
	} );
	const canvasText = await page
		.locator( '.canvas-text' )
		.evaluate( ( probe ) => window.getComputedStyle( probe ).color );
	const step = page.locator( '.pkiw-recipe-matrix__step' ).first();
	await expect.soft( step ).toHaveCSS( 'border-left-width', '1px' );
	await expect.soft( step ).toHaveCSS( 'border-left-color', canvasText );
	await expect
		.soft( page.locator( '.pkiw-recipe-matrix__ingredient' ) )
		.toHaveCSS( 'text-align', 'start' );
	await expect
		.soft( page.locator( '.pkiw-recipe-matrix__converted' ) )
		.toHaveCSS( 'white-space', 'nowrap' );
} );

test( 'the recipe view radios follow the keyboard and announce the selected view', async ( {
	page,
} ) => {
	await page.setContent( `
		<div class="pkiw-recipe-matrix" data-active-view="matrix">
			<div class="pkiw-recipe-matrix__toolbar" role="radiogroup" hidden>
				<button class="pkiw-recipe-matrix__toggle" role="radio" aria-checked="true" tabindex="0" data-view="matrix" aria-controls="matrix" data-status="Matrix view shown.">Matrix</button>
				<button class="pkiw-recipe-matrix__toggle" role="radio" aria-checked="false" tabindex="-1" data-view="classic" aria-controls="classic" data-status="Classic list shown.">Classic list</button>
				<span aria-live="polite" data-pkiw-matrix-status></span>
			</div>
			<div id="matrix">Matrix content</div>
			<div id="classic">Classic content</div>
		</div>
	` );
	await page.addScriptTag( {
		path: path.join( root, 'assets/js/recipe-matrix.js' ),
	} );
	const matrix = page.getByRole( 'radio', { name: 'Matrix' } );
	const classic = page.getByRole( 'radio', { name: 'Classic list' } );
	await expect
		.soft( page.locator( '#classic' ) )
		.toBeHidden( { timeout: 500 } );
	await page.keyboard.press( 'Tab' );
	await expect( matrix ).toBeFocused();
	await page.keyboard.press( 'ArrowRight' );
	await expect( classic ).toBeFocused( { timeout: 500 } );
	await expect( classic ).toHaveAttribute( 'aria-checked', 'true' );
	await expect( matrix ).toHaveAttribute( 'aria-checked', 'false' );
	await expect( matrix ).toHaveAttribute( 'tabindex', '-1' );
	await expect( classic ).toHaveAttribute( 'tabindex', '0' );
	await expect( page.locator( '#matrix' ) ).toBeHidden();
	await expect( page.locator( '#classic' ) ).toBeVisible();
	await expect( page.locator( '[aria-live]' ) ).toHaveText(
		'Classic list shown.'
	);
	await page.keyboard.press( 'Space' );
	await expect( classic ).toHaveAttribute( 'aria-checked', 'true' );
	await page.keyboard.press( 'ArrowDown' );
	await expect( matrix ).toBeFocused();
	await expect( matrix ).toHaveAttribute( 'aria-checked', 'true' );
	await expect( page.locator( '#matrix' ) ).toBeVisible();
} );

test( 'clicking an SVG link does not throw in the recipe jump listener', async ( {
	page,
} ) => {
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	await page.setContent( `
		<svg><a href="#x"><text x="0" y="30">Go</text></a></svg>
		<div id="x">Destination</div>
	` );
	await page.addScriptTag( {
		path: path.join( root, 'assets/js/recipe-matrix.js' ),
	} );
	await page.getByText( 'Go', { exact: true } ).click();
	expect( errors ).toEqual( [] );
} );
