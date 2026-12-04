import { store } from '../../../src/editor/stores/post-kinds';

jest.mock( '@wordpress/data', () => ( {
	createReduxStore: ( name, config ) => config,
	createRegistrySelector: ( selector ) => selector,
} ) );
jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( '@wordpress/editor', () => ( { store: 'core/editor' } ) );
jest.mock( '@wordpress/block-editor', () => ( {
	store: 'core/block-editor',
} ) );

function editor( ids ) {
	const editPost = jest.fn();
	const updateBlockAttributes = jest.fn();
	const getBlocksByName = jest.fn( () => ids );
	const dispatch = jest.fn();
	const registry = {
		select: jest.fn( () => ( { getBlocksByName } ) ),
		dispatch: ( name ) =>
			name === 'core/editor' ? { editPost } : { updateBlockAttributes },
	};
	return {
		registry,
		dispatch,
		editPost,
		updateBlockAttributes,
		getBlocksByName,
	};
}

test.each( [
	[ 'watch_media_type', 'mediaType', 'tv' ],
	[ 'watch_rating', 'rating', 4 ],
	[ 'watch_rating', 'rating', 0 ],
	[ 'watch_is_rewatch', 'isRewatch', false ],
] )(
	'writes %s to post meta and the first Watch card',
	async ( key, attr, value ) => {
		const ctx = editor( [ 'nested-card', 'other-card' ] );
		await store.actions.updateKindMeta( key, value )( ctx );

		expect( ctx.getBlocksByName ).toHaveBeenCalledWith(
			'post-kinds-indieweb/watch-card'
		);
		expect( ctx.updateBlockAttributes ).toHaveBeenCalledTimes( 1 );
		expect( ctx.updateBlockAttributes ).toHaveBeenCalledWith(
			'nested-card',
			{
				[ attr ]: value,
			}
		);
		expect( ctx.editPost ).toHaveBeenCalledWith( {
			meta: { [ '_pkiw_' + key ]: value },
		} );
	}
);

test( 'a cardless post saves Watch sidebar edits as meta', async () => {
	const ctx = editor( [] );
	await store.actions.updateKindMeta( 'watch_rating', 4 )( ctx );

	expect( ctx.updateBlockAttributes ).not.toHaveBeenCalled();
	expect( ctx.editPost ).toHaveBeenCalledWith( {
		meta: { _pkiw_watch_rating: 4 },
	} );
} );
