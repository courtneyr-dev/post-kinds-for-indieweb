/**
 * Star Rating block tests
 */

import { render, screen, fireEvent } from '@testing-library/react';

import Edit from '../../../src/blocks/star-rating/edit';

jest.mock( '@wordpress/components', () => ( {
	PanelBody: () => null,
} ) );

describe( 'Star Rating editor', () => {
	it.each( [
		[ 'stars', 0, 0, '1 star' ],
		[ 'hearts', 3, 3, '3 hearts' ],
		[ 'circles', 1, 1, '1 circle' ],
		[ 'stars', 3.5, 3, '3.5 stars' ],
	] )(
		'%s at %s separates paint from selection',
		( style, rating, filled, name ) => {
			const { container } = render(
				<Edit
					attributes={ {
						style,
						rating,
						maxRating: 5,
						allowHalf: true,
						label: '  ',
					} }
					setAttributes={ jest.fn() }
				/>
			);
			expect( screen.getByRole( 'radiogroup' ) ).toHaveAccessibleName(
				'Rating'
			);
			const radios = screen.getAllByRole( 'radio' );
			expect( radios ).toHaveLength( 5 );
			expect(
				container.querySelectorAll( '.rating-icon.filled' )
			).toHaveLength( filled );
			const target = screen.getByRole( 'radio', { name } );
			expect(
				radios.filter( ( radio ) => radio.tabIndex === 0 )
			).toEqual( [ target ] );
			expect(
				screen.queryAllByRole( 'radio', { checked: true } )
			).toEqual( rating ? [ target ] : [] );
		}
	);

	it.each( [
		[ 'ArrowRight', 5, 0.5 ],
		[ 'ArrowLeft', 0.5, 5 ],
		[ 'ArrowUp', 3.5, 3 ],
		[ 'ArrowDown', 3, 3.5 ],
		[ ' ', 3.5, 3.5 ],
	] )( '%s moves from %s to %s', ( key, rating, next ) => {
		const setAttributes = jest.fn();
		render(
			<Edit
				attributes={ {
					style: 'stars',
					rating,
					maxRating: 5,
					allowHalf: true,
				} }
				setAttributes={ setAttributes }
			/>
		);
		const selected = screen.getByRole( 'radio', { checked: true } );
		selected.focus();
		fireEvent.keyDown( selected, { key } );
		expect( setAttributes ).toHaveBeenCalledWith( { rating: next } );
		expect(
			screen.getAllByRole( 'radio' )[ Math.ceil( next ) - 1 ]
		).toHaveFocus();
	} );
} );

// Mock the star rating component
const StarRating = ( { rating = 0, maxRating = 5, onChange } ) => {
	return (
		<div role="group" aria-label="Star Rating">
			{ [ ...Array( maxRating ) ].map( ( _, index ) => (
				<button
					key={ index }
					onClick={ () => onChange?.( index + 1 ) }
					aria-label={ `Rate ${ index + 1 } out of ${ maxRating }` }
					aria-pressed={ rating >= index + 1 }
				>
					{ rating >= index + 1 ? '★' : '☆' }
				</button>
			) ) }
		</div>
	);
};

describe( 'StarRating', () => {
	it( 'renders with default props', () => {
		render( <StarRating /> );

		const ratingGroup = screen.getByRole( 'group', {
			name: 'Star Rating',
		} );
		expect( ratingGroup ).toBeInTheDocument();

		const buttons = screen.getAllByRole( 'button' );
		expect( buttons ).toHaveLength( 5 );
	} );

	it( 'displays filled stars based on rating', () => {
		render( <StarRating rating={ 3 } /> );

		const buttons = screen.getAllByRole( 'button' );

		expect( buttons[ 0 ] ).toHaveTextContent( '★' );
		expect( buttons[ 1 ] ).toHaveTextContent( '★' );
		expect( buttons[ 2 ] ).toHaveTextContent( '★' );
		expect( buttons[ 3 ] ).toHaveTextContent( '☆' );
		expect( buttons[ 4 ] ).toHaveTextContent( '☆' );
	} );

	it( 'calls onChange when clicking a star', () => {
		const handleChange = jest.fn();
		render( <StarRating rating={ 0 } onChange={ handleChange } /> );

		const buttons = screen.getAllByRole( 'button' );
		fireEvent.click( buttons[ 2 ] );

		expect( handleChange ).toHaveBeenCalledWith( 3 );
	} );

	it( 'respects custom maxRating', () => {
		render( <StarRating maxRating={ 10 } /> );

		const buttons = screen.getAllByRole( 'button' );
		expect( buttons ).toHaveLength( 10 );
	} );

	it( 'has proper aria labels for accessibility', () => {
		render( <StarRating rating={ 3 } /> );

		const buttons = screen.getAllByRole( 'button' );

		expect( buttons[ 0 ] ).toHaveAttribute( 'aria-pressed', 'true' );
		expect( buttons[ 3 ] ).toHaveAttribute( 'aria-pressed', 'false' );
	} );
} );
