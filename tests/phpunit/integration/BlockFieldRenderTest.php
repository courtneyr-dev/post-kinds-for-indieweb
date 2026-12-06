<?php
/**
 * Matrix-driven render coverage for every dynamic block.
 *
 * @package PKIW
 */

declare(strict_types=1);

/**
 * For every dynamic block: render with every attribute populated and
 * assert each sample value reaches the front-end markup; render empty
 * and assert nothing leaks.
 *
 * Consumes tests/phpunit/fixtures/field-matrix.json (Task 1).
 *
 * @group integration
 */
final class BlockFieldRenderTest extends WP_UnitTestCase {

	/**
	 * URLs of live HTTP requests attempted during the test.
	 *
	 * @var string[]
	 */
	private array $http_requests = [];

	/**
	 * Block all live HTTP and record every attempt.
	 *
	 * Rendering a block must never depend on the network: an uncached
	 * oEmbed lookup blocks page render on a remote fetch.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->http_requests = [];
		add_filter(
			'pre_http_request',
			function ( $preempt, $parsed_args, $url ) {
				$this->http_requests[] = $url;
				return new WP_Error( 'http_blocked', 'Live HTTP is blocked in render tests: ' . $url );
			},
			10,
			3
		);
	}

	/**
	 * Attrs whose sample never appears verbatim in output, with the reason.
	 *
	 * Format: 'blockName' => [ 'attr' => 'reason' ]. The '*' key applies to
	 * every block. Later tasks must extend this map rather than skip blocks.
	 * An entry without a real reason is a review-blocking smell.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function assertion_exceptions(): array {
		return [
			'*'                                     => [
				'layout' => 'display-mode enum; the pk-card redesign renders a fixed structure, so cards no longer emit a layout-* wrapper class',
			],
			'post-kinds-indieweb/mood-card'         => [
				'intensity' => 'dropped from the minimal mood card (emoji + note only) in the pk-card redesign',
				'moodKey'   => 'mood vocabulary identity; it selects which label renders and is never echoed itself (the fixture sample names no known mood, so the authored mood text renders)',
			],
			'post-kinds-indieweb/reply-card'        => [
				'description' => 'fallback shown when quotation is blank; this fixture populates both fields',
			],
			'post-kinds-indieweb/read-card'         => [
				'readStatus' => 'free-string status mapped to a human label (Reading/Finished/…); an unknown value like the fixture sample maps to an empty label and is never echoed raw',
			],
			'post-kinds-indieweb/comic-card'        => [
				'readStatus' => 'status mapped to a human label (Currently reading/Finished/…); an unknown value like the fixture sample maps to an empty label and is never echoed raw',
				'finishedAt' => 'renders only when readStatus is finished or abandoned; the fixture status sample is neither, so no end date is shown (the same sample as startedAt would otherwise match by coincidence)',
				'metronId'   => 'only a digit ID prints, and only as the Metron credit link (#331); the fixture sample is not digits, so nothing renders',
				'isbn'       => 'stored as a fact for lookups and meta (#331); the card never prints it',
			],
			'post-kinds-indieweb/tag-card'          => [
				'targetType' => 'block.json enum (content/person); core drops the invalid sample pre-render and the value only picks the content or person layout, never echoed (spec-261 C2)',
				'imageAlt'   => 'printed only as the alt of a local media-library image via wp_get_attachment_image(); the fixture imageId names no attachment, so no image or alt renders (spec-261 C2, no remote images)',
			],
			'post-kinds-indieweb/wrapped'           => [
				'kind'         => 'renders nothing outside a listable Wrapped host',
				'year'         => 'renders nothing outside a listable Wrapped host',
				'metrics'      => 'renders nothing outside a listable Wrapped host',
				'topCount'     => 'renders nothing outside a listable Wrapped host',
				'heading'      => 'renders nothing outside a listable Wrapped host',
				'headingLevel' => 'renders nothing outside a listable Wrapped host',
			],
			'post-kinds-indieweb/wrapped-strip'     => [
				'kind' => 'renders nothing when no listable Wrapped post exists',
				'year' => 'renders nothing when no listable Wrapped post exists',
			],
			'post-kinds-indieweb/wish-card'         => [
				'wishType' => 'mapped to a plugin label; an unknown value like the fixture sample prints Other and the raw value is never echoed',
				'priority' => 'mapped to High, Medium or Low; an unknown value like the fixture sample prints Medium and the raw value is never echoed',
			],
			'post-kinds-indieweb/checkin-card'      => [
				'venueType'       => 'enum mapped to icon + translated label; unknown values fall back to the Place label, raw slug never echoed',
				'locationPrivacy' => 'block.json enum (public/approximate/private); core drops the invalid sample pre-render, and the render now reads the post\'s own _pkiw_geo_privacy meta (Meta_Fields::get_visible_location_fields()) rather than this attribute, so the gate value itself is never echoed either way',
				'address'         => 'privacy-aware by design: street address renders only when the post\'s geo_privacy resolves to public (or the viewer can edit_post); the test post has no geo_privacy meta, which resolves to approximate, same gate as postalCode',
				'postalCode'      => 'privacy-aware by design: renders only when geo_privacy is public, same gate as address',
				'osmId'           => 'privacy-aware by design: the OpenStreetMap id renders only when geo_privacy is public (the osm_id tier), same gate as address',
				'venueUrl'        => 'privacy-aware by design: the venue link renders only when geo_privacy is public (the url tier), same gate as address',
				'foursquareId'    => 'privacy-aware by design: the Foursquare id renders only when geo_privacy is public (the venue_id tier), same gate as address',
			],
			'post-kinds-indieweb/eat-card'          => [
				'restaurantUrl'   => 'privacy-aware by design: the restaurant link renders only when the post\'s geo_privacy resolves to public (or the viewer can edit_post); the url tier of Meta_Fields::get_visible_location_fields()',
				'locationAddress' => 'privacy-aware by design: renders only when geo_privacy is public, same gate as restaurantUrl (the street tier)',
			],
			'post-kinds-indieweb/acquisition-card'  => [
				'cost' => 'private by default (issue 239): prints only when showCostPublicly is on and Card_Meta_Sync has written _pkiw_acquisition_cost_public for the post, which needs a saved post holding the card; this matrix renders a bare comment against a post with no card. AcquisitionCostPrivacyTest covers both states',
			],
			'post-kinds-indieweb/collection-item'   => [
				'postId'       => 'the sample postId 4 does not resolve to a published, publicly viewable, password-free reference, so the internal item renders nothing',
				'title'        => 'an internal reference ignores the stored title and reads the referenced post title only after the reference passes its public gate',
				'date'         => 'an internal reference ignores the stored date and reads the referenced post date only after the reference passes its public gate',
				'source'       => 'source prints only on a resolved internal or non-empty external item, and the sample internal reference does not resolve',
				'url'          => 'an internal reference ignores the stored URL and reads the referenced permalink only after the reference passes its public gate',
				'mediaId'      => 'an internal reference ignores the stored mediaId and reads the referenced featured image only after the reference passes its public gate',
				'addedAt'      => 'addedAt is storage-only ordering data and is never printed',
				'headingLevel' => 'headingLevel selects the heading tag name and is never printed as text',
				'gameRef'      => 'typed object; the sampler gives a flat string, which names no catalog record, so the item resolves through postId and the sample never prints. CollectionCatalogItemTest covers a real game_ref',
			],
			'post-kinds-indieweb/drink-card'        => [
				'venueUrl'        => 'privacy-aware by design: the venue link renders only when the post\'s geo_privacy resolves to public (or the viewer can edit_post); the url tier of Meta_Fields::get_visible_location_fields()',
				'locationAddress' => 'privacy-aware by design: renders only when geo_privacy is public, same gate as venueUrl (the street tier)',
			],
			'post-kinds-indieweb/checkins-feed'     => [
				'count'   => 'posts_per_page query arg, never echoed',
				'venueId' => 'venue term query filter, never echoed',
				'columns' => 'echoed only as a columns-N wrapper class when layout=grid; fixture layout sample is list',
				'headingLevel' => 'heading tag name (h2-h4) on each item title; the fixture renders against an empty check-in query, so no title is echoed',
			],
			'post-kinds-indieweb/listen-card'       => [
				'musicbrainzId' => 'embedded in a canonical musicbrainz.org URL via esc_url(), which percent-encodes the space-containing sample',
				'mediaType'     => 'block.json enum (music/podcast); core drops the invalid sample pre-render, and the card does not echo the media type',
			],
			'post-kinds-indieweb/play-card'         => [
				'status' => 'block.json enum (playing/completed/...); core drops the invalid sample pre-render and falls back to the default',
			],
			'post-kinds-indieweb/rsvp-card'         => [
				'eventStart'         => 'rendered as a <time> only after strtotime() parses it; the non-date sample fails the parse gate by design',
				'eventEnd'           => 'rendered as a dt-end <data> only after strtotime() parses it, same gate as eventStart',
				'eventLocation'      => 'privacy-aware by design (#251): prints only when this card\'s locationVisibility and the post\'s _pkiw_rsvp_location_privacy (Meta_Fields::rsvp_location_visible()) are both public; the test card and post have neither, which is private',
				'locationVisibility' => 'block.json enum (private/public); core drops the invalid sample pre-render, and the render only compares the value with \'public\', so it is never echoed',
			],
			'post-kinds-indieweb/event-card'        => [
				'eventStart'      => 'rendered as a dt-start <time> only after strtotime() parses it; the non-date sample fails the parse gate by design (same gate as rsvp-card)',
				'eventEnd'        => 'rendered as a dt-end <data> only after strtotime() parses it, same gate as eventStart',
				'calendarSource'  => 'calendar plugin selector consumed by the render-time lookup; the sample matches no active source so nothing is fetched and the slug is never echoed',
				'calendarEventId' => 'calendar event lookup key for the render-time fetch, never echoed (the single-digit sample can match markup by coincidence, so the exception keeps the gate honest)',
			],
			'post-kinds-indieweb/venue-detail'      => [
				'venueId'      => 'venue term lookup; term 4 does not exist in the test DB so the block renders nothing (all its content comes from term meta, not attributes)',
				'checkinCount' => 'posts_per_page limit for the checkins query, never echoed',
			],
			'post-kinds-indieweb/exercise-card'     => [
				'distance'     => 'privacy-aware by design (issue 245): prints only when the card\'s showDetailsPublicly and the post\'s exercise details row are both on; the test post has no row, so the health rule keeps it private',
				'distanceUnit' => 'block.json enum (km/mi); core drops the invalid sample pre-render, and the unit only labels a distance, which is gated the same way',
				'duration'     => 'privacy-aware by design, same gate as distance; the fixture sample is not an ISO 8601 duration either',
				'splits'       => 'typed array, so the fixture\'s flat string fails the schema; the rows are privacy-aware by design, same gate as distance',
				'pbCategory'   => 'privacy-aware by design: the personal best line prints only behind the distance gate',
				'origin'       => 'who built the card (a key such as micropub); stored for the sync and never printed',
			],
			'post-kinds-indieweb/sleep-card'        => [
				'durationMinutes' => 'the render reads the post\'s own facts (Sleep_Archive::facts), not the attribute; the test post has no sleep rows',
				'bedtime'         => 'privacy-aware by design (issue 247): prints only when the card\'s showTimesPublicly and the post\'s toggle row are both on; the test post has no row',
				'wakeTime'        => 'privacy-aware by design (issue 247), same gate as bedtime',
				'origin'          => 'who built the card (a key such as micropub); stored for the sync and never printed',
			],
			'post-kinds-indieweb/watch-card'        => [
				'mediaType'    => 'display-mode string driving the movie/tv/episode layout; the pk-card redesign shows a single Watch kind label and no longer echoes it as a badge modifier class',
				'captionsUrl'  => 'WebVTT file passed to the card video-embed filter; with no accessible-player filter active in tests the oEmbed fallback runs and the caption file is not echoed',
				'showTitle'    => 'renders only when mediaType=episode; fixture mediaType sample is not an episode',
				'episodeTitle' => 'renders only when mediaType=episode as part of the SxE episode string, same gate as showTitle',
				'tmdbId'       => 'embedded in a canonical themoviedb.org URL via esc_url(), which percent-encodes the space-containing sample',
				'imdbId'       => 'embedded in a canonical imdb.com URL via esc_url(), which percent-encodes the space-containing sample',
			],
		];
	}

	/**
	 * Data provider of every dynamic block and its attribute definitions.
	 *
	 * @return array<string, array{0: string, 1: array<string, array<string, mixed>>}>
	 */
	public function dynamic_blocks(): array {
		$cases  = [];
		$matrix = json_decode(
			(string) file_get_contents( dirname( __DIR__ ) . '/fixtures/field-matrix.json' ),
			true
		);
		foreach ( $matrix as $name => $def ) {
			if ( 'dynamic' === $def['render'] ) {
				$cases[ $name ] = [ $name, $def['attributes'] ];
			}
		}
		return $cases;
	}

	/**
	 * Every populated attribute must surface in the rendered markup.
	 *
	 * @dataProvider dynamic_blocks
	 *
	 * @param string $block_name Block name, e.g. post-kinds-indieweb/read-card.
	 * @param array  $attributes Attribute definitions from the fixture.
	 */
	public function test_every_attribute_displays( string $block_name, array $attributes ): void {
		if ( 'post-kinds-indieweb/watch-card' === $block_name ) {
			// #320: under Sideload a remote poster with no local copy prints nothing; Hotlink prints it.
			update_option( 'pkiw_settings', [ 'image_handling' => 'hotlink' ] );
		}
		$this->assertTrue(
			WP_Block_Type_Registry::get_instance()->is_registered( $block_name ),
			"$block_name: block is not registered in the test environment"
		);

		$post_id = self::factory()->post->create();
		$this->go_to( get_permalink( $post_id ) );

		$attrs   = array_map( static fn( $a ) => $a['sample'], $attributes );
		$comment = sprintf(
			'<!-- wp:%s %s /-->',
			$block_name,
			wp_json_encode( $attrs )
		);

		$html       = do_blocks( $comment );
		$exceptions = array_merge(
			$this->assertion_exceptions()['*'],
			$this->assertion_exceptions()[ $block_name ] ?? []
		);

		$missing = [];
		foreach ( $attributes as $attr => $def ) {
			if ( isset( $exceptions[ $attr ] ) || 'boolean' === $def['type'] ) {
				continue;
			}
			if ( false === strpos( $html, (string) $def['sample'] ) ) {
				$missing[] = $attr;
			}
		}

		$this->assertSame(
			[],
			$missing,
			"$block_name: attribute sample(s) missing from rendered output"
		);

		$this->assertSame(
			[],
			$this->http_requests,
			"$block_name: rendering attempted live HTTP request(s)"
		);
	}

	/**
	 * The play card's board tabletop (issue 232 PL7) is a second render path
	 * through the same block: the matrix's play row names a RAWG and a
	 * Steam ID, so it renders the shared card. Without the two video IDs
	 * the row files as a board game, and every other sample must reach
	 * the tabletop markup.
	 */
	public function test_every_play_attribute_displays_on_a_board_tabletop(): void {
		$attributes = $this->dynamic_blocks()['post-kinds-indieweb/play-card'][1];
		unset( $attributes['rawgId'], $attributes['steamId'] );

		$post_id = self::factory()->post->create();
		$this->go_to( get_permalink( $post_id ) );

		$attrs = array_map( static fn( $a ) => $a['sample'], $attributes );
		$html  = do_blocks( sprintf( '<!-- wp:post-kinds-indieweb/play-card %s /-->', wp_json_encode( $attrs ) ) );

		$this->assertStringContainsString( 'pk-card--tabletop', $html );

		$exceptions = array_merge(
			$this->assertion_exceptions()['*'],
			$this->assertion_exceptions()['post-kinds-indieweb/play-card']
		);
		$missing    = [];
		foreach ( $attributes as $attr => $def ) {
			if ( isset( $exceptions[ $attr ] ) || 'boolean' === $def['type'] ) {
				continue;
			}
			if ( false === strpos( $html, (string) $def['sample'] ) ) {
				$missing[] = $attr;
			}
		}

		$this->assertSame( [], $missing, 'play-card tabletop: attribute sample(s) missing from rendered output' );
		$this->assertSame( [], $this->http_requests, 'play-card tabletop: rendering attempted live HTTP request(s)' );
	}

	/**
	 * Card titles must render as <h2>, not <h3>. A card sits directly under the
	 * page <h1> (single post) or the archive <h1> (stream), so an <h3> skips a
	 * heading level — WCAG 1.3.1 (Info and Relationships). Regression guard for
	 * the 2026-07 heading-order fix. Blocks that render no pk-title heading
	 * (e.g. mood-card) simply assert no stray <h3> title is present.
	 *
	 * @dataProvider dynamic_blocks
	 *
	 * @param string $block_name Block name.
	 * @param array  $attributes Attribute definitions from the fixture.
	 */
	public function test_card_title_uses_h2_not_h3( string $block_name, array $attributes ): void {
		$post_id = self::factory()->post->create();
		$this->go_to( get_permalink( $post_id ) );

		$attrs   = array_map( static fn( $a ) => $a['sample'], $attributes );
		$comment = sprintf( '<!-- wp:%s %s /-->', $block_name, wp_json_encode( $attrs ) );
		$html    = do_blocks( $comment );

		$this->assertStringNotContainsString(
			'<h3 class="pk-title',
			$html,
			"$block_name: card title must not be <h3> — it skips a level under the page <h1> (WCAG 1.3.1)"
		);

		if ( false !== strpos( $html, 'class="pk-title' ) ) {
			$this->assertStringContainsString(
				'<h2 class="pk-title',
				$html,
				"$block_name: card title should render as <h2>"
			);
		}
	}

	/**
	 * Rendering with no attributes must not leak placeholders or PHP noise.
	 *
	 * @dataProvider dynamic_blocks
	 *
	 * @param string $block_name Block name, e.g. post-kinds-indieweb/read-card.
	 */
	public function test_empty_attributes_leak_nothing( string $block_name ): void {
		$html = do_blocks( "<!-- wp:$block_name /-->" );
		$this->assertStringNotContainsString( 'Sample', $html );
		$this->assertStringNotContainsString( 'undefined', $html );
		$this->assertStringNotContainsString( 'Array', $html );
		$this->assertSame(
			[],
			$this->http_requests,
			"$block_name: rendering attempted live HTTP request(s)"
		);
	}
}
