/**
 * Star Rating Block - Edit Component
 *
 * @package
 */

import { useLayoutEffect, useRef } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	TextControl,
	SelectControl,
	ToggleControl,
	RangeControl,
} from '@wordpress/components';
// starIcon available from ../shared/icons if needed

/**
 * Edit component for the Star Rating block.
 *
 * @param {Object}   props               Block props.
 * @param {Object}   props.attributes    Block attributes.
 * @param {Function} props.setAttributes Function to update attributes.
 * @return {JSX.Element} Block edit component.
 */
export default function Edit( { attributes, setAttributes } ) {
	const {
		rating: storedRating = 0,
		maxRating: storedMaximum = 5,
		showLabel,
		label,
		showValue,
		size,
		style,
		allowHalf,
		itemUrl,
		itemName,
	} = attributes;

	// Older blocks can retain a rating outside the current scale. Never edit on mount.
	const step = allowHalf ? 0.5 : 1;
	const maxRating = Math.min(
		10,
		Math.max( 1, Math.round( storedMaximum ) )
	);
	const rating = Math.min(
		maxRating,
		Math.max( 0, Math.round( storedRating / step ) * step )
	);
	const selectedRadio = useRef( null );
	const pendingFocus = useRef( null );

	// Focus only after React commits the new accessible name and checked state.
	useLayoutEffect( () => {
		const request = pendingFocus.current;
		if ( request ) {
			const describe = () => {
				const active = request.origin.ownerDocument.activeElement;
				return [
					rating,
					request.next,
					request.origin.isConnected,
					active === request.origin,
					active?.tagName,
					active?.getAttribute( 'aria-label' ),
					selectedRadio.current?.getAttribute( 'aria-label' ),
				].join( '|' );
			};
			window.console.info( 'rating trace effect', describe() );
			queueMicrotask( () =>
				window.console.info( 'rating trace microtask', describe() )
			);
			window.requestAnimationFrame( () =>
				window.console.info( 'rating trace frame', describe() )
			);
		}
		pendingFocus.current = null;
		if (
			request &&
			request.next === rating &&
			request.origin.ownerDocument.activeElement === request.origin
		) {
			selectedRadio.current?.focus();
		}
	}, [ rating ] );

	const blockProps = useBlockProps( {
		className: `star-rating-block size-${ size } style-${ style }`,
	} );

	// Size options
	const sizeOptions = [
		{
			label: __( 'Small', 'post-kinds-for-indieweb-in-block-themes' ),
			value: 'small',
		},
		{
			label: __( 'Medium', 'post-kinds-for-indieweb-in-block-themes' ),
			value: 'medium',
		},
		{
			label: __( 'Large', 'post-kinds-for-indieweb-in-block-themes' ),
			value: 'large',
		},
	];

	// Style options
	const styleOptions = [
		{
			label: __( 'Stars', 'post-kinds-for-indieweb-in-block-themes' ),
			value: 'stars',
		},
		{
			label: __( 'Hearts', 'post-kinds-for-indieweb-in-block-themes' ),
			value: 'hearts',
		},
		{
			label: __( 'Circles', 'post-kinds-for-indieweb-in-block-themes' ),
			value: 'circles',
		},
		{
			label: __( 'Numeric', 'post-kinds-for-indieweb-in-block-themes' ),
			value: 'numeric',
		},
	];

	/**
	 * Get the icon for current style
	 *
	 * @param {boolean} filled Whether to return filled icon.
	 * @return {string|null} Icon character or null.
	 */
	const getIcon = ( filled ) => {
		const icons = {
			stars: { filled: '★', empty: '☆' },
			hearts: { filled: '❤️', empty: '🤍' },
			circles: { filled: '●', empty: '○' },
			numeric: { filled: null, empty: null },
		};
		return filled ? icons[ style ]?.filled : icons[ style ]?.empty;
	};

	/**
	 * Handle rating click
	 *
	 * @param {number} newRating New rating value.
	 */
	const handleRatingClick = ( newRating ) => {
		// A selected half step shares its button with the next whole rating.
		if ( newRating === rating && Number.isInteger( newRating ) ) {
			setAttributes( { rating: 0 } );
		} else {
			setAttributes( { rating: newRating } );
		}
	};

	const selectedIcon = Math.ceil( rating );

	const iconLabel = ( value ) => {
		if ( style === 'hearts' ) {
			return sprintf(
				/* translators: %s: Rating in hearts, including half steps. */
				_n(
					'%s heart',
					'%s hearts',
					value,
					'post-kinds-for-indieweb-in-block-themes'
				),
				value
			);
		}
		if ( style === 'circles' ) {
			return sprintf(
				/* translators: %s: Rating in circles, including half steps. */
				_n(
					'%s circle',
					'%s circles',
					value,
					'post-kinds-for-indieweb-in-block-themes'
				),
				value
			);
		}
		return sprintf(
			/* translators: %s: Rating in stars, including half steps. */
			_n(
				'%s star',
				'%s stars',
				value,
				'post-kinds-for-indieweb-in-block-themes'
			),
			value
		);
	};

	const handleKeyDown = ( e, value ) => {
		let next = value;
		switch ( e.key ) {
			case 'ArrowRight':
			case 'ArrowDown':
				next = value >= maxRating ? step : value + step;
				break;
			case 'ArrowLeft':
			case 'ArrowUp':
				next = value <= step ? maxRating : value - step;
				break;
			case 'Enter':
			case ' ':
				break;
			default:
				return;
		}
		e.preventDefault();
		e.stopPropagation();
		window.console.info(
			'rating trace key',
			next,
			e.currentTarget.ownerDocument.activeElement === e.currentTarget
		);
		if ( next !== rating ) {
			pendingFocus.current = { origin: e.currentTarget, next };
		}
		setAttributes( { rating: next } );
	};

	/**
	 * Render numeric style
	 */
	const renderNumeric = () => (
		<div className="rating-numeric">
			<RangeControl
				label={
					label?.trim() ||
					__( 'Rating', 'post-kinds-for-indieweb-in-block-themes' )
				}
				hideLabelFromVision
				value={ rating }
				onChange={ ( value ) => setAttributes( { rating: value } ) }
				min={ 0 }
				max={ maxRating }
				step={ step }
				withInputField
			/>
			<span className="rating-display">
				{ rating } / { maxRating }
			</span>
		</div>
	);

	/**
	 * Render star/icon style
	 */
	const renderIcons = () => (
		<div
			className="rating-icons"
			role="radiogroup"
			aria-label={
				label?.trim() ||
				__( 'Rating', 'post-kinds-for-indieweb-in-block-themes' )
			}
		>
			{ Array.from( { length: maxRating }, ( _, i ) => {
				const value = i + 1;
				const isFilled = value <= rating;
				const selected = value === selectedIcon;
				const choice = selected ? rating : value;
				const isHalfFilled = allowHalf && value - 0.5 === rating;

				return (
					<button
						key={ i }
						ref={ selected ? selectedRadio : null }
						type="button"
						className={ `rating-icon ${
							isFilled ? 'filled' : ''
						} ${ isHalfFilled ? 'half-filled' : '' }` }
						onClick={ () => handleRatingClick( choice ) }
						onKeyDown={ ( e ) => handleKeyDown( e, choice ) }
						role="radio"
						aria-checked={ selected }
						aria-label={ iconLabel( choice ) }
						tabIndex={ value === ( selectedIcon || 1 ) ? 0 : -1 }
					>
						{ isHalfFilled ? (
							<span className="half-star">
								<span className="half-filled-part">
									{ getIcon( true ) }
								</span>
								<span className="half-empty-part">
									{ getIcon( false ) }
								</span>
							</span>
						) : (
							<span>{ getIcon( isFilled ) }</span>
						) }
					</button>
				);
			} ) }
		</div>
	);

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __(
						'Rating Settings',
						'post-kinds-for-indieweb-in-block-themes'
					) }
				>
					<RangeControl
						label={ __(
							'Current Rating',
							'post-kinds-for-indieweb-in-block-themes'
						) }
						value={ rating }
						onChange={ ( value ) =>
							setAttributes( { rating: value } )
						}
						min={ 0 }
						max={ maxRating }
						step={ step }
					/>
					<RangeControl
						label={ __(
							'Maximum Rating',
							'post-kinds-for-indieweb-in-block-themes'
						) }
						value={ maxRating }
						onChange={ ( value ) =>
							setAttributes( {
								maxRating: value,
								rating: Math.min( rating, value ),
							} )
						}
						min={ 3 }
						max={ 10 }
					/>
					<ToggleControl
						label={ __(
							'Allow Half Stars',
							'post-kinds-for-indieweb-in-block-themes'
						) }
						checked={ allowHalf }
						onChange={ ( value ) =>
							setAttributes( {
								allowHalf: value,
								rating: value ? rating : Math.round( rating ),
							} )
						}
					/>
				</PanelBody>

				<PanelBody
					title={ __(
						'Display Options',
						'post-kinds-for-indieweb-in-block-themes'
					) }
				>
					<SelectControl
						label={ __(
							'Style',
							'post-kinds-for-indieweb-in-block-themes'
						) }
						value={ style }
						options={ styleOptions }
						onChange={ ( value ) =>
							setAttributes( { style: value } )
						}
					/>
					<SelectControl
						label={ __(
							'Size',
							'post-kinds-for-indieweb-in-block-themes'
						) }
						value={ size }
						options={ sizeOptions }
						onChange={ ( value ) =>
							setAttributes( { size: value } )
						}
					/>
					<ToggleControl
						label={ __(
							'Show Label',
							'post-kinds-for-indieweb-in-block-themes'
						) }
						checked={ showLabel }
						onChange={ ( value ) =>
							setAttributes( { showLabel: value } )
						}
					/>
					{ showLabel && (
						<TextControl
							label={ __(
								'Label Text',
								'post-kinds-for-indieweb-in-block-themes'
							) }
							value={ label }
							onChange={ ( value ) =>
								setAttributes( { label: value } )
							}
						/>
					) }
					<ToggleControl
						label={ __(
							'Show Value',
							'post-kinds-for-indieweb-in-block-themes'
						) }
						checked={ showValue }
						onChange={ ( value ) =>
							setAttributes( { showValue: value } )
						}
					/>
				</PanelBody>

				<PanelBody
					title={ __(
						'Rated Item',
						'post-kinds-for-indieweb-in-block-themes'
					) }
					initialOpen={ false }
				>
					<TextControl
						label={ __(
							'Item Name',
							'post-kinds-for-indieweb-in-block-themes'
						) }
						value={ itemName || '' }
						onChange={ ( value ) =>
							setAttributes( { itemName: value } )
						}
						help={ __(
							'What are you rating?',
							'post-kinds-for-indieweb-in-block-themes'
						) }
					/>
					<TextControl
						label={ __(
							'Item URL',
							'post-kinds-for-indieweb-in-block-themes'
						) }
						value={ itemUrl || '' }
						onChange={ ( value ) =>
							setAttributes( { itemUrl: value } )
						}
						type="url"
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				<div className="star-rating-inner">
					{ showLabel && label && (
						<span className="rating-label">{ label }</span>
					) }

					{ style === 'numeric' ? renderNumeric() : renderIcons() }

					{ showValue && style !== 'numeric' && (
						<span className="rating-value">
							{ rating } / { maxRating }
						</span>
					) }
				</div>
			</div>
		</>
	);
}
