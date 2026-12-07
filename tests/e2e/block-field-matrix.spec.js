/**
 * Editor round-trip coverage for every card block in the field matrix.
 *
 * For each block: insert programmatically with fully-populated attributes,
 * save, reload, and assert every attribute survived the round trip. Dynamic
 * (render.php) blocks additionally assert the front-end display renders the
 * populated values, since a round-trip pass alone doesn't prove render.php
 * actually reads the saved attributes.
 *
 * Fixture is the same field-matrix.json used by tests/js/field-matrix-static
 * and the PHPUnit dynamic-render matrix — single source of truth for block
 * attribute shape (see tests/phpunit/fixtures/field-matrix.json).
 */

const { test, expect } = require( '@playwright/test' );
const matrix = require( '../phpunit/fixtures/field-matrix.json' );

const BASE = process.env.WP_BASE_URL || 'http://localhost:8888';

// Each test does two full editor loads plus a save round trip against a
// single shared wp-env instance — slower than the default 30s budget,
// especially with several workers hitting the same site concurrently.
test.slow();

// sampleFor duplicated here intentionally (specs run without bundling, and
// this file is CommonJS while tests/js/sample-values.js is ESM); MUST match
// tests/js/sample-values.js rule order EXACTLY (type before name patterns —
// Task 1 review finding). Do not reorder.
function sampleFor( attr, def ) {
	const type = Array.isArray( def.type )
		? def.type[ 0 ]
		: def.type || 'string';
	if ( attr === 'layout' ) {
		return def.default ?? 'horizontal';
	}
	if ( attr === 'readStatus' ) {
		return 'finished';
	}
	if ( type === 'boolean' ) {
		return true;
	}
	if ( type === 'number' || type === 'integer' ) {
		return 4;
	}
	if ( /(url|photo|cover|image)$/i.test( attr ) ) {
		return 'https://example.com/sample-' + attr.toLowerCase();
	}
	if ( /(At|Date)$/.test( attr ) || attr === 'publishDate' ) {
		return '2026-07-04';
	}
	return `Sample ${ attr } value`;
}

// Attributes that legitimately cannot round-trip via the sampler's flat
// values. Keyed by block name; value maps attribute -> written reason. This
// is the only sanctioned escape hatch for the SAVE/RELOAD assertion — do not
// weaken assertions elsewhere. Both entries are schema `enum` attributes
// (see each block's block.json): the sampler's "Sample X value" string isn't
// a member of the enum, so WP's attribute-validation coerces it back to the
// schema default on save — the same class of exception already documented
// in tests/phpunit/integration/BlockFieldRenderTest.php.
const ROUND_TRIP_EXCEPTIONS = {
	'post-kinds-indieweb/wrapped': {
		metrics:
			'Typed "array"; the sampler supplies a string, which block validation drops. The edit component handles that value without crashing.',
	},
	'post-kinds-indieweb/collection-item': {
		gameRef:
			'Typed "object"; sampleFor() returns a flat string, which block attribute validation coerces back to the schema default on save. Same class as media-lookup selectedItem. CollectionCatalogItemTest covers a real game_ref object.',
	},
	'post-kinds-indieweb/media-lookup': {
		selectedItem:
			'Typed "object"; the locked sampler rule order has no object rule, so sampleFor() returns a flat string for an attribute the block schema types as object. WP block attribute validation coerces an invalid object-typed value back to its schema default ({}) on save, which is correct schema behavior, not a round-trip bug. Covered instead below with a real object sample.',
	},
	'post-kinds-indieweb/checkin-card': {
		locationPrivacy:
			'block.json enum (public/approximate/private); "Sample locationPrivacy value" is not a member, so core coerces it back to the schema default (approximate) on save. Matches the BlockFieldRenderTest.php exception for the same attribute.',
	},
	'post-kinds-indieweb/listen-card': {
		mediaType:
			'block.json enum (music/podcast); "Sample mediaType value" is not a member, so core drops it on save (no default). Matches the BlockFieldRenderTest.php exception for the same attribute.',
	},
	'post-kinds-indieweb/play-card': {
		status: 'block.json enum (playing/completed/abandoned/backlog/wishlist); "Sample status value" is not a member, so core coerces it back to the schema default (playing) on save. Matches the BlockFieldRenderTest.php exception for the same attribute.',
	},
	'post-kinds-indieweb/rsvp-card': {
		locationVisibility:
			'block.json enum (private/public); "Sample locationVisibility value" is not a member, so core coerces it back to the schema default (private) on save. Matches the BlockFieldRenderTest.php exception for the same attribute.',
	},
	'post-kinds-indieweb/tag-card': {
		targetType:
			'block.json enum (content/person); "Sample targetType value" is not a member, so core coerces it back to the schema default (content) on save. Matches the BlockFieldRenderTest.php exception for the same attribute.',
		labels: 'Typed "array" (ordered label strings); the sampler has no array rule, so sampleFor() returns a flat string that block attribute validation drops on reload. Covered by tests/js/blocks/tag-card.test.js with real labels.',
	},
	'post-kinds-indieweb/exercise-card': {
		distanceUnit:
			'block.json enum (km/mi); "Sample distanceUnit value" is not a member, so core coerces it back to the schema default (km) on save. Matches the BlockFieldRenderTest.php exception for the same attribute.',
		splits: 'Typed "array" (a list of { i, t } splits); the sampler has no array rule, so sampleFor() returns a flat string that block attribute validation drops on reload. Covered by tests/js/blocks/exercise-card-edit.test.js with real split rows.',
	},
};

// Attributes whose sample never appears verbatim in the front-end render,
// even though they round-trip through save/reload correctly. These are
// display-gating behaviors in render.php (conditional rendering, esc_url
// percent-encoding, query-only args), not attribute-loss bugs — copied
// from tests/phpunit/integration/BlockFieldRenderTest.php::assertion_exceptions()
// so both suites agree on the same documented gaps.
const RENDER_EXCEPTIONS = {
	'*': {
		layout: 'enum controls wrapper class, asserted separately',
	},
	'post-kinds-indieweb/wrapped': {
		kind: 'renders nothing outside a listable Wrapped host',
		year: 'renders nothing outside a listable Wrapped host',
		metrics: 'renders nothing outside a listable Wrapped host',
		topCount: 'renders nothing outside a listable Wrapped host',
		heading: 'renders nothing outside a listable Wrapped host',
		headingLevel: 'renders nothing outside a listable Wrapped host',
	},
	'post-kinds-indieweb/wrapped-strip': {
		kind: 'renders nothing when no listable Wrapped post exists',
		year: 'renders nothing when no listable Wrapped post exists',
	},
	'post-kinds-indieweb/reply-card': {
		description:
			'fallback shown when quotation is blank; this fixture populates both fields',
	},
	'post-kinds-indieweb/read-card': {
		readStatus:
			'status is mapped to a human label (Reading/Finished/…) and is never echoed raw',
	},
	'post-kinds-indieweb/tag-card': {
		imageAlt:
			'printed only as the alt of a local media-library image through wp_get_attachment_image(); the sample imageId names no attachment, so no image or alt renders (spec-261 C2). Matches the BlockFieldRenderTest.php exception for the same attribute.',
	},
	'post-kinds-indieweb/collection-item': {
		postId: 'the sample postId 4 does not resolve to a published, publicly viewable, password-free reference, so the internal item renders nothing',
		title: 'an internal reference ignores the stored title and reads the referenced post title only after the reference passes its public gate',
		date: 'an internal reference ignores the stored date and reads the referenced post date only after the reference passes its public gate',
		source: 'source prints only on a resolved internal or non-empty external item, and the sample internal reference does not resolve',
		url: 'an internal reference ignores the stored URL and reads the referenced permalink only after the reference passes its public gate',
		mediaId:
			'an internal reference ignores the stored mediaId and reads the referenced featured image only after the reference passes its public gate',
		addedAt: 'addedAt is storage-only ordering data and is never printed',
		headingLevel:
			'headingLevel selects the heading tag name and is never printed as text',
		gameRef:
			'typed object; the sampler gives a flat string, which names no catalog record, so the item resolves through postId and the sample never prints. Matches the BlockFieldRenderTest.php exception for the same attribute.',
	},
	'post-kinds-indieweb/comic-card': {
		readStatus:
			'status is mapped to a human label (Currently reading/Finished/…) and is never echoed raw',
		metronId:
			'only a digit ID prints, and only as the Metron credit link (#331); the text sample is not digits, so nothing renders',
		isbn: 'stored as a fact for lookups and meta (#331); the card never prints it',
	},
	'post-kinds-indieweb/mood-card': {
		moodKey:
			'stable vocabulary identity used to pick the displayed label in the chosen spelling; by design it is never echoed, so authored text and label stay the only rendered values',
		intensity:
			'dropped from the minimal mood card (emoji + note only) in the pk-card redesign',
	},
	'post-kinds-indieweb/wish-card': {
		wishType:
			'mapped to a label; an unknown value prints Other and the raw value is never echoed',
		priority:
			'mapped to a label; an unknown value prints Medium and the raw value is never echoed',
	},
	'post-kinds-indieweb/checkin-card': {
		venueType:
			'enum mapped to icon + translated label; unknown values fall back to the Place label, raw slug never echoed',
		locationPrivacy:
			'block.json enum (public/approximate/private); core drops the invalid sample pre-render and the gate value itself is never echoed',
		address:
			'privacy-aware by design: street address renders only when locationPrivacy=public, and enum validation forces the sample back to approximate',
		postalCode:
			'privacy-aware by design: renders only when locationPrivacy=public, same gate as address',
		osmId: 'privacy-aware by design: the osm_id tier is hidden at the approximate default, and since issue 496 the front end shows a logged-in editor what a visitor sees',
		venueUrl:
			'privacy-aware by design: the url tier is hidden at the approximate default, and since issue 496 the front end shows a logged-in editor what a visitor sees',
		foursquareId:
			'privacy-aware by design: the venue_id tier is hidden at the approximate default, and since issue 496 the front end shows a logged-in editor what a visitor sees',
	},
	'post-kinds-indieweb/checkins-feed': {
		count: 'posts_per_page query arg, never echoed',
		venueId: 'venue term query filter, never echoed',
		columns:
			'echoed only as a columns-N wrapper class when layout=grid; fixture layout sample is list',
	},
	'post-kinds-indieweb/listen-card': {
		musicbrainzId:
			'embedded in a canonical musicbrainz.org URL via esc_url(), which percent-encodes the space-containing sample',
		mediaType:
			'block.json enum (music/podcast); core drops the invalid sample pre-render, and the card does not echo the media type. Matches the BlockFieldRenderTest.php exception for the same attribute.',
	},
	'post-kinds-indieweb/play-card': {
		status: 'block.json enum (playing/completed/...); core drops the invalid sample pre-render and falls back to the default',
	},
	'post-kinds-indieweb/rsvp-card': {
		eventStart:
			'rendered as a <time> only after strtotime() parses it; the non-date sample fails the parse gate by design',
		eventEnd:
			'rendered as a dt-end <data> only after strtotime() parses it, same gate as eventStart',
		eventLocation:
			"privacy-aware by design (#251): prints only when the card's locationVisibility and the post's _pkiw_rsvp_location_privacy are both public, for logged-in editors too; the sample leaves both private. Matches the BlockFieldRenderTest.php exception for the same attribute.",
	},
	'post-kinds-indieweb/event-card': {
		eventStart:
			'rendered as a dt-start <time> only after strtotime() parses it; the non-date sample fails the parse gate by design (same gate as rsvp-card)',
		eventEnd:
			'rendered as a dt-end <data> only after strtotime() parses it, same gate as eventStart',
		calendarSource:
			'calendar plugin selector consumed by the render-time lookup; the sample matches no active source so nothing is fetched and the slug is never echoed',
		calendarEventId:
			'calendar event lookup key for the render-time fetch, never echoed (the single-digit sample can match markup by coincidence, so the exception keeps the gate honest)',
	},
	'post-kinds-indieweb/venue-detail': {
		venueId:
			'venue term lookup; term 4 does not exist in the test DB so the block renders nothing (all its content comes from term meta, not attributes)',
		checkinCount:
			'posts_per_page limit for the checkins query, never echoed',
	},
	'post-kinds-indieweb/exercise-card': {
		distance:
			'privacy-aware by design (issue 245): prints only when the card and the post both opt in; the health rule decides, not the sample',
		distanceUnit:
			'block.json enum (km/mi); core drops the invalid sample, and the unit only labels a distance that is gated',
		duration:
			'privacy-aware by design, same gate as distance; the sample is not an ISO 8601 duration either',
		splits: 'typed array, privacy-aware by design, same gate as distance',
		pbCategory:
			'privacy-aware by design: the personal best line prints only behind the distance gate',
		origin: 'who built the card (a key such as micropub); never printed',
	},
	'post-kinds-indieweb/sleep-card': {
		durationMinutes:
			'the render reads the post facts (Sleep_Archive::facts), not the attribute; Card_Meta_Sync writes the row on save and the facts label it as hours and minutes',
		bedtime:
			'privacy-aware by design (issue 247): prints only when the card and the post both opt in',
		wakeTime:
			'privacy-aware by design (issue 247): prints only when the card and the post both opt in',
		origin: 'who built the card (a key such as micropub); never printed',
	},
	'post-kinds-indieweb/drink-card': {
		venueUrl:
			'privacy-aware by design: the url tier is hidden at the approximate default post privacy, and since issue 496 the front end shows a logged-in editor what a visitor sees',
		locationAddress:
			'privacy-aware by design: the street tier is hidden at the approximate default post privacy, and since issue 496 the front end shows a logged-in editor what a visitor sees',
	},
	'post-kinds-indieweb/eat-card': {
		restaurantUrl:
			'privacy-aware by design: the url tier is hidden at the approximate default post privacy, and since issue 496 the front end shows a logged-in editor what a visitor sees',
		locationAddress:
			'privacy-aware by design: the street tier is hidden at the approximate default post privacy, and since issue 496 the front end shows a logged-in editor what a visitor sees',
	},
	'post-kinds-indieweb/watch-card': {
		mediaType:
			'display-mode string driving the movie/tv/episode layout; the pk-card redesign shows a single Watch kind label and no longer echoes it as a badge modifier class',
		captionsUrl:
			'WebVTT file passed to the card video-embed filter; with no accessible-player filter active in tests the oEmbed fallback runs and the caption file is not echoed',
		showTitle:
			'renders only when mediaType=episode; fixture mediaType sample is not an episode',
		episodeTitle:
			'renders only when mediaType=episode as part of the SxE episode string, same gate as showTitle',
		tmdbId: 'embedded in a canonical themoviedb.org URL via esc_url(), which percent-encodes the space-containing sample',
		imdbId: 'embedded in a canonical imdb.com URL via esc_url(), which percent-encodes the space-containing sample',
		posterImage:
			'since #320 a remote poster with no local copy prints nothing under the default Image Handling (Sideload); the sample URL is never sideloaded in tests',
		posterImageAlt:
			'printed only with the poster image, which the default Sideload setting hides for a remote sample (#320)',
	},
};

test.beforeEach( async ( { page } ) => {
	// Login to WordPress admin (same pattern as the other e2e specs — no
	// shared storageState/global-setup exists in this suite yet).
	await page.goto( `${ BASE }/wp-login.php` );
	await page.fill( '#user_login', 'admin' );
	await page.fill( '#user_pass', 'password' );
	await page.click( '#wp-submit' );
	await page.waitForURL( '**/wp-admin/**' );
} );

for ( const [ name, def ] of Object.entries( matrix ) ) {
	const roundTripExceptions = ROUND_TRIP_EXCEPTIONS[ name ] || {};
	const attrsToCheck = Object.keys( def.attributes ).filter(
		( attr ) => ! ( attr in roundTripExceptions )
	);
	const renderExceptions = {
		...RENDER_EXCEPTIONS[ '*' ],
		...( RENDER_EXCEPTIONS[ name ] || {} ),
	};

	test( `${ name }: attributes round-trip through save/reload`, async ( {
		page,
	} ) => {
		await page.goto( `${ BASE }/wp-admin/post-new.php` );
		// Dismiss welcome guide via preference (never click-race the modal).
		await page.evaluate( () =>
			window.wp.data
				.dispatch( 'core/preferences' )
				.set( 'core', 'welcomeGuide', false )
		);
		await page
			.locator( 'iframe[name="editor-canvas"]' )
			.contentFrame()
			.locator( '.is-root-container' )
			.waitFor( { timeout: 30000 } );

		const attrs = Object.fromEntries(
			attrsToCheck.map( ( attr ) => [
				attr,
				sampleFor( attr, def.attributes[ attr ] ),
			] )
		);

		// A block with a `parent` rule (step, inside steps) can't go in at the
		// root: insertBlocks() keeps only what canInsertBlockType() allows
		// there. The matrix entry names its parents, so insert the block
		// inside a freshly created one.
		await page.evaluate(
			( { blockName, blockAttrs, parents } ) => {
				const block = window.wp.blocks.createBlock(
					blockName,
					blockAttrs
				);
				const root =
					parents && parents.length > 0
						? window.wp.blocks.createBlock( parents[ 0 ], {}, [
								block,
							] )
						: block;
				window.wp.data
					.dispatch( 'core/block-editor' )
					.insertBlocks( root );
			},
			{
				blockName: name,
				blockAttrs: attrs,
				parents: def.parent || null,
			}
		);

		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/editor' ).savePost()
		);
		await page.waitForFunction(
			() => ! window.wp.data.select( 'core/editor' ).isSavingPost()
		);

		const postId = await page.evaluate( () =>
			window.wp.data.select( 'core/editor' ).getCurrentPostId()
		);
		await page.goto(
			`${ BASE }/wp-admin/post.php?post=${ postId }&action=edit`
		);
		await page
			.locator( 'iframe[name="editor-canvas"]' )
			.contentFrame()
			.locator( '.is-root-container' )
			.waitFor( { timeout: 30000 } );

		// Recursive, so a parented block is found inside its parent.
		const saved = await page.evaluate( ( blockName ) => {
			const find = ( list ) => {
				for ( const block of list ) {
					if ( block.name === blockName ) {
						return block;
					}
					const inner = find( block.innerBlocks || [] );
					if ( inner ) {
						return inner;
					}
				}
				return null;
			};
			const match = find(
				window.wp.data.select( 'core/block-editor' ).getBlocks()
			);
			return match ? match.attributes : null;
		}, name );

		expect( saved, `${ name } block missing after reload` ).not.toBeNull();

		// A block whose edit component throws renders Gutenberg's error
		// boundary — attributes still round-trip through the parser, so
		// every assertion below passes while the block is unusable. The
		// sampler deliberately feeds awkward values (unparseable strings
		// in date-named fields, enum-adjacent text), which makes this
		// matrix the crash canary for every block at once. See #152 for
		// the four crashes the visual suite baselined instead of catching.
		await expect(
			page
				.locator( 'iframe[name="editor-canvas"]' )
				.contentFrame()
				.locator( `[data-type="${ name }"] .block-editor-warning` ),
			`${ name } crashed in the editor after reload — Gutenberg rendered its error boundary`
		).toHaveCount( 0 );
		for ( const attr of attrsToCheck ) {
			expect(
				saved[ attr ],
				`${ name }.${ attr } lost in round-trip`
			).toEqual( attrs[ attr ] );
		}

		if ( def.render === 'dynamic' ) {
			const front = await page.request.get( `${ BASE }/?p=${ postId }` );
			expect(
				front.ok(),
				`${ name } front-end must be reachable`
			).toBeTruthy();
			const html = await front.text();
			for ( const attr of attrsToCheck ) {
				if ( attr in renderExceptions ) {
					continue;
				}
				const attrDef = def.attributes[ attr ];
				if ( attrDef.type === 'boolean' ) {
					continue;
				}
				expect(
					html,
					`${ name }.${ attr } not present in front-end render`
				).toContain( String( attrs[ attr ] ) );
			}
		}
	} );
}

// selectedItem is excepted from the matrix loop above (object attribute, flat
// string sample would be coerced away by schema validation); cover its real
// round-trip path here with a genuine object value.
test( 'post-kinds-indieweb/media-lookup: selectedItem object round-trips', async ( {
	page,
} ) => {
	await page.goto( `${ BASE }/wp-admin/post-new.php` );
	await page.evaluate( () =>
		window.wp.data
			.dispatch( 'core/preferences' )
			.set( 'core', 'welcomeGuide', false )
	);
	await page
		.locator( 'iframe[name="editor-canvas"]' )
		.contentFrame()
		.locator( '.is-root-container' )
		.waitFor( { timeout: 30000 } );

	const selectedItem = {
		title: 'Sample item title',
		author: 'Sample item author',
		cover: 'https://example.com/sample-item-cover',
		description: 'Sample item description',
		year: 1999,
		url: 'https://example.com/sample-item-url',
		id: 'sample-item-id',
	};
	const attrs = {
		mediaType: 'book',
		searchQuery: 'Sample searchQuery value',
		selectedItem,
		displayStyle: 'card',
		showImage: true,
		showDescription: true,
		linkToSource: true,
	};

	await page.evaluate( ( blockAttrs ) => {
		const block = window.wp.blocks.createBlock(
			'post-kinds-indieweb/media-lookup',
			blockAttrs
		);
		window.wp.data.dispatch( 'core/block-editor' ).insertBlocks( block );
	}, attrs );

	await page.evaluate( () =>
		window.wp.data.dispatch( 'core/editor' ).savePost()
	);
	await page.waitForFunction(
		() => ! window.wp.data.select( 'core/editor' ).isSavingPost()
	);

	const postId = await page.evaluate( () =>
		window.wp.data.select( 'core/editor' ).getCurrentPostId()
	);
	await page.goto(
		`${ BASE }/wp-admin/post.php?post=${ postId }&action=edit`
	);
	await page
		.locator( 'iframe[name="editor-canvas"]' )
		.contentFrame()
		.locator( '.is-root-container' )
		.waitFor( { timeout: 30000 } );

	const saved = await page.evaluate( () => {
		const blocks = window.wp.data.select( 'core/block-editor' ).getBlocks();
		const match = blocks.find(
			( b ) => b.name === 'post-kinds-indieweb/media-lookup'
		);
		return match ? match.attributes : null;
	} );

	expect( saved, 'media-lookup block missing after reload' ).not.toBeNull();
	expect( saved.selectedItem, 'selectedItem lost in round-trip' ).toEqual(
		selectedItem
	);
} );
