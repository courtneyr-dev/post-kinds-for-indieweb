/**
 * Tests for the filterable kind-icon resolver.
 */
import { addFilter, removeFilter } from '@wordpress/hooks';
import {
	getKindIcon,
	kindIcons,
} from '../../../src/editor/kind-selector/icons';

describe( 'kindIcons', () => {
	// The Post Kind panel shows the icon in its title, where an SVG with no
	// size of its own grows to fill the sidebar.
	it.each( Object.entries( kindIcons ) )(
		'gives the %s icon a size',
		( slug, Icon ) => {
			const { width, height } = Icon().props;
			expect( { width, height } ).toEqual( {
				width: '24',
				height: '24',
			} );
		}
	);
} );

describe( 'getKindIcon', () => {
	afterEach( () => {
		removeFilter( 'postKindsIndieweb.kindIcons', 'test/custom' );
	} );

	it( 'returns the built-in icon for a registered kind', () => {
		expect( getKindIcon( 'watch' ) ).toBe( kindIcons.watch );
	} );

	it( 'falls back to the note icon for unknown slugs', () => {
		expect( getKindIcon( 'zine-club' ) ).toBe( kindIcons.note );
	} );

	it( 'lets a filter register icons for custom kind terms', () => {
		const ZineClubIcon = () => null;
		addFilter(
			'postKindsIndieweb.kindIcons',
			'test/custom',
			( icons ) => ( {
				...icons,
				'zine-club': ZineClubIcon,
			} )
		);
		expect( getKindIcon( 'zine-club' ) ).toBe( ZineClubIcon );
		// Built-ins are untouched by an additive filter.
		expect( getKindIcon( 'watch' ) ).toBe( kindIcons.watch );
	} );

	it( 'lets a filter override a built-in icon', () => {
		const Custom = () => null;
		addFilter(
			'postKindsIndieweb.kindIcons',
			'test/custom',
			( icons ) => ( {
				...icons,
				watch: Custom,
			} )
		);
		expect( getKindIcon( 'watch' ) ).toBe( Custom );
	} );

	it( 'does not let a filter mutate the canonical map', () => {
		addFilter( 'postKindsIndieweb.kindIcons', 'test/custom', ( icons ) => {
			icons.note = null;
			return icons;
		} );
		getKindIcon( 'anything' );
		expect( kindIcons.note ).not.toBeNull();
	} );
} );
