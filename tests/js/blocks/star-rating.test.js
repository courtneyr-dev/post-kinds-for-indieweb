/**
 * Star Rating block tests
 */

import { render, screen, fireEvent } from '@testing-library/react';

import { useState } from '@wordpress/element';

import Edit from '../../../src/blocks/star-rating/edit';

jest.mock( '@wordpress/components', () => ( {
	PanelBody: () => null,
} ) );

function RatingEditor( { initial, onChange } ) {
	const [ attributes, update ] = useState( { style: 'stars', ...initial } );
	return (
		<Edit
			attributes={ attributes }
			setAttributes={ ( patch ) => {
				onChange( patch );
				update( { ...attributes, ...patch } );
			} }
		/>
	);
}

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
			<RatingEditor
				initial={ { rating, maxRating: 5, allowHalf: true } }
				onChange={ setAttributes }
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
	it.each( [
		[ 5, 3 ],
		[ 4.5, 5 ],
	] )(
		'keeps one Tab stop and wraps a legacy %s/%s without writing on load',
		( rating, maxRating ) => {
			const onChange = jest.fn();
			render(
				<RatingEditor
					initial={ { rating, maxRating, allowHalf: false } }
					onChange={ onChange }
				/>
			);
			const radios = screen.getAllByRole( 'radio' );
			const last = radios[ maxRating - 1 ];
			expect( onChange ).not.toHaveBeenCalled();
			expect(
				radios.filter( ( radio ) => radio.tabIndex === 0 )
			).toEqual( [ last ] );
			expect( last ).toHaveAccessibleName( maxRating + ' stars' );
			expect( last ).toHaveAttribute( 'aria-checked', 'true' );
			last.focus();
			fireEvent.keyDown( last, { key: 'ArrowRight' } );
			expect( onChange ).toHaveBeenCalledWith( { rating: 1 } );
			expect( radios[ 0 ] ).toHaveFocus();
		}
	);

	it( 'handles rating keys before the editor wrapper takes focus but lets Tab through', () => {
		const onChange = jest.fn();
		render(
			<RatingEditor
				initial={ { rating: 1, maxRating: 5 } }
				onChange={ onChange }
			/>
		);
		const first = screen.getByRole( 'radio', { checked: true } );
		const group = screen.getByRole( 'radiogroup' );
		const wrapper = group.parentElement;
		wrapper.tabIndex = -1;
		const intercepted = [];
		wrapper.addEventListener( 'keydown', ( event ) => {
			intercepted.push( event.key );
			wrapper.focus();
		} );
		first.focus();
		fireEvent.keyDown( first, { key: 'ArrowLeft' } );
		const last = screen.getByRole( 'radio', { name: '5 stars' } );
		expect( last ).toHaveFocus();
		expect( last ).toHaveAttribute( 'aria-checked', 'true' );
		fireEvent.keyDown( last, { key: 'Tab' } );
		expect( intercepted ).toEqual( [ 'Tab' ] );
	} );

	it( 'leaves focus outside the group when the attribute update arrives late', () => {
		const onChange = jest.fn();
		const editor = ( rating ) => (
			<>
				<Edit
					attributes={ { rating, maxRating: 5, style: 'stars' } }
					setAttributes={ onChange }
				/>
				<button type="button">Next control</button>
			</>
		);
		const { rerender } = render( editor( 1 ) );
		const first = screen.getByRole( 'radio', { checked: true } );
		first.focus();
		fireEvent.keyDown( first, { key: 'ArrowLeft' } );
		expect( onChange ).toHaveBeenCalledWith( { rating: 5 } );
		const outside = screen.getByRole( 'button', { name: 'Next control' } );
		outside.focus();
		rerender( editor( 5 ) );
		expect(
			screen.getByRole( 'radio', { checked: true } )
		).toHaveAccessibleName( '5 stars' );
		expect( outside ).toHaveFocus();
	} );

	it( 'commits the half step before focus and keeps its value on activation', () => {
		const onChange = jest.fn();
		render(
			<RatingEditor
				initial={ { rating: 7, maxRating: 10, allowHalf: true } }
				onChange={ onChange }
			/>
		);
		const radios = screen.getAllByRole( 'radio' );
		const atFocus = jest.fn();
		radios[ 7 ].addEventListener( 'focus', ( { target } ) => {
			atFocus(
				target.getAttribute( 'aria-label' ),
				target.getAttribute( 'aria-checked' )
			);
		} );
		radios[ 6 ].focus();
		fireEvent.keyDown( radios[ 6 ], { key: 'ArrowRight' } );
		expect( atFocus ).toHaveBeenCalledWith( '7.5 stars', 'true' );
		fireEvent.click( radios[ 7 ] );
		expect( onChange ).toHaveBeenLastCalledWith( { rating: 7.5 } );
		expect( radios[ 7 ] ).toHaveAccessibleName( '7.5 stars' );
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
