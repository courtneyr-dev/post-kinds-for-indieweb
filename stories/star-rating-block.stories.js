import { createBlock } from '@wordpress/blocks';
import { expect, userEvent, waitFor, within } from 'storybook/test';
import './blocks.js';
import { draftPost, EditorContext, EditorFrame } from './editor-context.js';

export default {
	title: 'Blocks/Star Rating',
	parameters: {
		layout: 'fullscreen',
		docs: {
			description: {
				component:
					'Source: `src/blocks/star-rating/edit.js`, registered by `src/blocks/star-rating/index.js` from `block.json`. ' +
					'The canvas shows the rating as a radio group, or a range control in the Numeric style. ' +
					'The inspector holds Rating Settings and Item Being Rated panels.',
			},
		},
	},
	render: ( attributes, { id } ) => (
		<EditorContext key={ id } post={ draftPost() }>
			<EditorFrame
				initialBlocks={ [
					createBlock(
						'post-kinds-indieweb/star-rating',
						attributes
					),
				] }
			/>
		</EditorContext>
	),
};

async function checkSelection( icons, value, focused = false ) {
	const target = icons[ Math.max( 0, Math.ceil( value ) - 1 ) ];
	await waitFor( () => {
		expect( icons.filter( ( icon ) => icon.tabIndex === 0 ) ).toEqual( [
			target,
		] );
		expect(
			icons.filter(
				( icon ) => icon.getAttribute( 'aria-checked' ) === 'true'
			)
		).toEqual( value ? [ target ] : [] );
		if ( focused ) {
			expect( target ).toHaveFocus();
		}
	} );
}

export const Unrated = {
	play: async ( { canvasElement } ) => {
		const icons = within( canvasElement ).getAllByRole( 'radio' );
		await checkSelection( icons, 0 );
		icons[ 0 ].focus();
		await userEvent.keyboard( ' ' );
		await checkSelection( icons, 1, true );
		await userEvent.keyboard( '{ArrowLeft}' );
		await checkSelection( icons, 5, true );
		await userEvent.keyboard( '{ArrowDown}' );
		await checkSelection( icons, 1, true );
		await userEvent.click( icons[ 0 ] );
		await checkSelection( icons, 0 );
	},
};

export const FourOfFive = {
	args: { rating: 4 },
	play: async ( { canvasElement } ) => {
		const group = within( canvasElement ).getByRole( 'radiogroup' );
		const stars = within( group ).getAllByRole( 'radio' );
		await checkSelection( stars, 4 );
		await userEvent.click( stars[ 2 ] );
		await checkSelection( stars, 3 );
		await waitFor( () =>
			expect( stars[ 3 ] ).toHaveAttribute( 'aria-checked', 'false' )
		);
		expect( stars[ 2 ] ).toHaveAttribute( 'aria-checked', 'true' );
	},
};

export const HalfStarsOutOfTen = {
	args: { rating: 7.5, maxRating: 10, allowHalf: true },
	play: async ( { canvasElement } ) => {
		const group = within( canvasElement ).getByRole( 'radiogroup' );
		const stars = within( group ).getAllByRole( 'radio' );
		await expect( stars ).toHaveLength( 10 );
		await checkSelection( stars, 7.5 );
		await expect( stars[ 7 ] ).toHaveAccessibleName( '7.5 stars' );
		stars[ 7 ].focus();
		await userEvent.keyboard( '{ArrowRight}' );
		await checkSelection( stars, 8, true );
		await expect( stars[ 7 ] ).toHaveAccessibleName( '8 stars' );
		await userEvent.keyboard( '{ArrowUp}{ArrowUp}' );
		await checkSelection( stars, 7, true );
		let atFocus;
		stars[ 7 ].addEventListener(
			'focus',
			( { target } ) => {
				atFocus = [
					target.getAttribute( 'aria-label' ),
					target.getAttribute( 'aria-checked' ),
				];
			},
			{ once: true }
		);
		await userEvent.keyboard( '{ArrowRight}' );
		await checkSelection( stars, 7.5, true );
		await expect( atFocus ).toEqual( [ '7.5 stars', 'true' ] );
		await userEvent.click( stars[ 7 ] );
		await checkSelection( stars, 7.5, true );
		await expect( stars[ 7 ] ).toHaveAccessibleName( '7.5 stars' );
		for ( const star of stars ) {
			const { width, height } = star.getBoundingClientRect();
			await expect( width ).toBeGreaterThanOrEqual( 24 );
			await expect( height ).toBeGreaterThanOrEqual( 24 );
		}
	},
};

async function checkLegacyMaximum( { canvasElement } ) {
	const stars = within( canvasElement ).getAllByRole( 'radio' );
	await checkSelection( stars, stars.length );
	const last = stars[ stars.length - 1 ];
	await expect( last ).toHaveAccessibleName( stars.length + ' stars' );
	last.focus();
	await userEvent.keyboard( '{ArrowRight}' );
	await checkSelection( stars, 1, true );
}

export const LegacyReducedMaximum = {
	args: { rating: 5, maxRating: 3, allowHalf: false },
	play: checkLegacyMaximum,
};

export const LegacyDisabledHalves = {
	args: { rating: 4.5, maxRating: 5, allowHalf: false },
	play: checkLegacyMaximum,
};

export const Hearts = {
	args: { rating: 3, style: 'hearts' },
	play: async ( { canvasElement } ) => {
		const icons = within( canvasElement ).getAllByRole( 'radio' );
		await checkSelection( icons, 3 );
		await expect( icons[ 0 ] ).toHaveAccessibleName( '1 heart' );
		await expect( icons[ 2 ] ).toHaveAccessibleName( '3 hearts' );
	},
};

export const Numeric = {
	args: { rating: 8, maxRating: 10, style: 'numeric' },
	play: async ( { canvasElement } ) => {
		const canvas = within( canvasElement );
		const slider = await canvas.findByRole( 'slider', {
			name: 'Rating',
			exact: true,
		} );
		const input = canvas.getByRole( 'spinbutton', {
			name: 'Rating',
			exact: true,
		} );
		await expect( slider ).toHaveValue( '8' );
		await expect( input ).toHaveValue( 8 );
	},
};

export const RatedItemLarge = {
	args: {
		rating: 5,
		size: 'large',
		label: 'My rating',
		itemName: 'Hounds of Love',
		itemUrl: 'https://example.com/hounds-of-love',
	},
};
