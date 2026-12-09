<?php
/**
 * Catalog rule 7: a live-query collection lists a catalog record that no
 * public activity links only when the record is published with no
 * password, and then prints its title and its BGG link and nothing else.
 *
 * Every provider ID is synthetic (9000001 up). Games Collector isn't
 * installed: a stand-in `gc_game` post type and `gc_attribute` taxonomy
 * take its place, the `pkiw_games_collector_active` filter reports it
 * active, and no Games Collector code is loaded or copied. A
 * `pre_http_request` guard fails any outbound request.
 *
 * Absence checks read every form the output takes: raw and
 * entity-decoded HTML, and JSON encoded with unescaped slashes and
 * Unicode, so an escaped copy of a hidden title can't slip past.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Catalog_Collection;
use PKIW\Collection_Items;
use PKIW\Game_Ref;
use PKIW\Integrations\Games_Collector;
use PKIW\Taxonomy;

/**
 * Covers unlinked catalog records in \PKIW\Catalog_Collection's live query.
 *
 * @group integration
 */
final class CatalogQueryUnlinkedTest extends WP_UnitTestCase {

	private const SNAPSHOT_COVER = 'https://images.example.org/covers/harbor-lights-9000001.jpg';

	/**
	 * URLs an outbound request tried to reach.
	 *
	 * @var string[]
	 */
	private array $requests = [];

	public function set_up(): void {
		parent::set_up();
		( new Taxonomy() )->create_default_terms();
		( new \PKIW\Meta_Fields() )->register_meta_fields();
		Game_Ref::register();
		\PKIW\register_play_kind();
		register_post_type(
			Games_Collector::POST_TYPE,
			[
				'label'              => 'Games',
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_in_rest'       => true,
				'supports'           => [ 'title', 'thumbnail' ],
			]
		);
		register_taxonomy( Catalog_Collection::ATTRIBUTE_TAXONOMY, Games_Collector::POST_TYPE, [ 'public' => false ] );
		add_filter( 'pkiw_games_collector_active', '__return_true' );

		$this->requests = [];
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = (string) $url;

				return new WP_Error( 'pkiw_test_offline', 'Tests send no requests.' );
			},
			10,
			3
		);

		wp_set_current_user( 0 );
		Collection_Items::reset_cache();
	}

	public function tear_down(): void {
		$this->assertSame( [], $this->requests, 'No test may send a provider request.' );
		remove_filter( 'pkiw_games_collector_active', '__return_true' );
		wp_set_current_user( 0 );
		unregister_taxonomy( Catalog_Collection::ATTRIBUTE_TAXONOMY );
		if ( post_type_exists( Games_Collector::POST_TYPE ) ) {
			unregister_post_type( Games_Collector::POST_TYPE );
		}
		Collection_Items::reset_cache();
		parent::tear_down();
	}

	/**
	 * A stand-in catalog record with the six `_gc_` keys Games Collector's
	 * importer writes, an attribute and a featured image.
	 *
	 * @param string $title    Title.
	 * @param string $status   Post status.
	 * @param string $bgg_id   `_gc_bgg_id`, or '' for none.
	 * @param string $password Post password.
	 * @param string $date     Post date.
	 */
	private function record( string $title, string $status, string $bgg_id, string $password = '', string $date = '2026-11-01 10:00:00' ): int {
		$id = self::factory()->post->create(
			[
				'post_type'     => Games_Collector::POST_TYPE,
				'post_title'    => $title,
				'post_status'   => $status,
				'post_password' => $password,
				'post_date'     => $date,
			]
		);
		$meta = [
			'_gc_min_players' => 2,
			'_gc_max_players' => 4,
			'_gc_age'         => 13,
			'_gc_time'        => '45-75',
		];
		if ( '' !== $bgg_id ) {
			$meta['_gc_link']   = 'https://www.boardgamegeek.com/boardgame/' . $bgg_id . '/';
			$meta['_gc_bgg_id'] = $bgg_id;
		}
		foreach ( $meta as $key => $value ) {
			add_post_meta( $id, $key, $value );
		}
		wp_set_object_terms( $id, [ 'cooperative' ], Catalog_Collection::ATTRIBUTE_TAXONOMY );
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', 0 );
		set_post_thumbnail( $id, $image );

		return $id;
	}

	/**
	 * An activity post linking a catalog record, with a snapshot.
	 *
	 * @param string $kind     Kind slug.
	 * @param int    $record   Catalog record ID.
	 * @param string $title    Snapshot title.
	 * @param string $status   Post status.
	 * @param string $password Post password.
	 */
	private function activity( string $kind, int $record, string $title, string $status = 'publish', string $password = '' ): int {
		$id = self::factory()->post->create(
			[
				'post_status'   => $status,
				'post_password' => $password,
				'post_date'     => '2026-12-01 10:00:00',
			]
		);
		wp_set_object_terms( $id, $kind, Taxonomy::TAXONOMY );
		update_post_meta(
			$id,
			Game_Ref::META_KEY,
			[
				'ids'      => [
					[
						'provider' => 'bgg',
						'type'     => 'boardgame',
						'id'       => '9000001',
					],
				],
				'catalog'  => [
					'plugin'  => Game_Ref::CATALOG_PLUGIN,
					'post_id' => $record,
				],
				'snapshot' => [
					'title'       => $title,
					'url'         => 'https://boardgamegeek.com/boardgame/9000001',
					'year'        => '1998',
					'cover_url'   => self::SNAPSHOT_COVER,
					'cover_alt'   => $title . ' box cover',
					'captured_at' => '2026-12-01',
				],
				'match'    => 'selected',
			]
		);

		return $id;
	}

	/**
	 * Visitor, subscriber and administrator user IDs.
	 *
	 * @return int[]
	 */
	private function viewers(): array {
		return [
			0,
			self::factory()->user->create( [ 'role' => 'subscriber' ] ),
			self::factory()->user->create( [ 'role' => 'administrator' ] ),
		];
	}

	/**
	 * Every form a piece of text can take in HTML or JSON output.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private function forms( string $text ): array {
		return array_values(
			array_unique(
				[
					$text,
					esc_html( $text ),
					htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ),
					trim( (string) wp_json_encode( $text ), '"' ),
					trim( (string) json_encode( $text ), '"' ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- The escaped JSON form on purpose.
				]
			)
		);
	}

	/**
	 * Assert a haystack holds none of the forms of any needle.
	 *
	 * @param string[] $needles  Text that must not appear.
	 * @param string   $haystack Output.
	 * @param string   $label    Failure label.
	 */
	private function assert_absent( array $needles, string $haystack, string $label ): void {
		foreach ( [ $haystack, html_entity_decode( $haystack, ENT_QUOTES, 'UTF-8' ) ] as $form ) {
			foreach ( $needles as $needle ) {
				foreach ( $this->forms( $needle ) as $encoded ) {
					$this->assertStringNotContainsString( $encoded, $form, $label . ': ' . $needle );
				}
			}
		}
	}

	/**
	 * Assert a hidden record prints nothing, for every viewer, through
	 * the live query with every filter, the "unplayed" filter included,
	 * and through a curated collection rendered as blocks and over REST.
	 *
	 * Then a positive control: the same record, made published with no
	 * password, prints in the live query and the curated collection, so
	 * the absence checks above can fail.
	 *
	 * @param int    $record   Hidden record ID.
	 * @param string $title    Its title.
	 * @param string $bgg_id   Its `_gc_bgg_id`.
	 * @param string $status   The status it must hold.
	 * @param string $password The password it must hold.
	 */
	private function assert_prints_nothing( int $record, string $title, string $bgg_id, string $status, string $password = '' ): void {
		$this->assertSame( $status, get_post_status( $record ), 'fixture status' );
		$this->assertSame( $password, get_post_field( 'post_password', $record ), 'fixture password' );
		$needles = [ $title, 'boardgame/' . $bgg_id, $bgg_id ];

		$author = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $author );
		$collection = self::factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_author'  => $author,
				// wp_insert_post() unslashes content; slash it so the `\u0026` that
				// serialize_block_attributes() writes for `&` survives storage, and
				// save as an administrator so anonymous kses doesn't turn `&` into `&amp;`.
				'post_content' => wp_slash(
					'<!-- wp:group {"className":"pkiw-collection"} --><div class="wp-block-group pkiw-collection">'
					. '<!-- wp:post-kinds-indieweb/collection-item ' . serialize_block_attributes(
						[
							'gameRef' => [
								'ids'      => [ 'bgg:boardgame:' . $bgg_id ],
								'catalog'  => [
									'plugin'  => Game_Ref::CATALOG_PLUGIN,
									'post_id' => $record,
								],
								'snapshot' => [ 'title' => $title ],
								'match'    => 'selected',
							],
						]
					) . ' /--></div><!-- /wp:group -->'
				),
			]
		);
		wp_set_current_user( 0 );
		wp_set_object_terms( $collection, 'collection', Taxonomy::TAXONOMY );
		$stored = parse_blocks( (string) get_post_field( 'post_content', $collection ) );
		$this->assertSame( $title, $stored[0]['innerBlocks'][0]['attrs']['gameRef']['snapshot']['title'] ?? null, 'fixture: the curated snapshot stores the title intact' );

		$filters = [ [], [ 'unplayed' => true ], [ 'attribute' => 'cooperative' ], [ 'players' => 3 ], [ 'minutes' => 75 ] ];
		foreach ( $this->viewers() as $user ) {
			wp_set_current_user( $user );
			Collection_Items::reset_cache();
			foreach ( $filters as $filter ) {
				$label = wp_json_encode( $filter ) . ' as user ' . $user;
				$this->assertNotContains( $record, Catalog_Collection::record_ids( $filter ), $label );
				$this->assertSame( [], Catalog_Collection::items( $filter ), $label );
				$this->assertSame( '', Catalog_Collection::render( $filter ), $label );
			}

			$this->assertSame( [], Collection_Items::items( $collection ), 'curated item as user ' . $user );
			$this->assert_absent( $needles, do_blocks( (string) get_post_field( 'post_content', $collection ) ), 'block as user ' . $user );

			$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $collection ) );
			$this->assertSame( 200, $response->get_status(), 'REST as user ' . $user );
			$data = $response->get_data();
			$this->assert_absent( $needles, (string) $data['content']['rendered'], 'REST content as user ' . $user );
			$this->assert_absent( $needles, (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 'REST JSON as user ' . $user );
		}

		if ( 'trash' === get_post_status( $record ) ) {
			wp_untrash_post( $record );
		}
		wp_update_post(
			[
				'ID'            => $record,
				'post_status'   => 'publish',
				'post_password' => '',
				'post_date'     => '2026-11-01 10:00:00',
				'post_date_gmt' => '2026-11-01 10:00:00',
				'edit_date'     => true,
			]
		);
		$this->assertSame( 'publish', get_post_status( $record ), 'control status' );
		$this->assertSame( '', get_post_field( 'post_password', $record ), 'control password' );
		wp_set_current_user( 0 );
		Collection_Items::reset_cache();

		$live = html_entity_decode( Catalog_Collection::render( [ 'unplayed' => true ] ), ENT_QUOTES, 'UTF-8' );
		$this->assertStringContainsString( $title, $live, 'control: the live query prints the record once it is public' );
		$this->assertStringContainsString( 'https://boardgamegeek.com/boardgame/' . $bgg_id, $live, 'control: live link' );
		$this->assertSame( 1, count( Collection_Items::items( $collection ) ), 'control: the curated item resolves' );
		$this->assertStringContainsString( $title, html_entity_decode( do_blocks( (string) get_post_field( 'post_content', $collection ) ), ENT_QUOTES, 'UTF-8' ), 'control: curated block' );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $collection ) );
		$this->assertStringContainsString( $title, html_entity_decode( (string) $response->get_data()['content']['rendered'], ENT_QUOTES, 'UTF-8' ), 'control: curated REST' );
	}

	/**
	 * A published, password-free record no public activity links prints
	 * exactly its title and its BGG link, the same for every viewer: no
	 * artwork, no year, no player count, age or time, no `_gc_link`, no
	 * permalink, and no snapshot from a private play that links it.
	 */
	public function test_a_published_unlinked_record_prints_only_its_title_and_bgg_link(): void {
		$record = $this->record( 'Tidewater Signals', 'publish', '9000020' );
		$this->activity( 'play', $record, 'Private Snapshot Leak', 'private' );
		$this->activity( 'play', $record, 'Protected Snapshot Leak', 'publish', 'fixture-pass' );
		$this->activity( 'play', $record, 'Draft Snapshot Leak', 'draft' );

		$expected_item = [
			'post_id'       => 0,
			'title'         => 'Tidewater Signals',
			'title_is_name' => true,
			'url'           => 'https://boardgamegeek.com/boardgame/9000020',
			'date_iso'      => '',
			'date_display'  => '',
			'source'        => '',
			'media_id'      => 0,
			'added_at'      => '',
			'heading_level' => 2,
			'year'          => '',
			'cover_url'     => '',
			'cover_alt'     => '',
			'position'      => 1,
		];
		$expected_html = '<div class="pkiw-collection pkiw-collection--query">'
			. '<div class="wp-block-post-kinds-indieweb-collection-item pkiw-collection-item h-cite pkiw-collection-item--linked">'
			. '<div class="pkiw-collection-item__label">'
			. '<h2 class="pkiw-collection-item__title p-name"><a class="pkiw-collection-item__link u-url" href="https://boardgamegeek.com/boardgame/9000020">Tidewater Signals</a></h2>'
			. '</div></div></div>';

		foreach ( $this->viewers() as $user ) {
			wp_set_current_user( $user );
			foreach ( [ [], [ 'unplayed' => true ], [ 'attribute' => 'cooperative', 'players' => 3, 'minutes' => 75 ] ] as $filter ) {
				$label = wp_json_encode( $filter ) . ' as user ' . $user;
				$this->assertSame( [ $record ], Catalog_Collection::record_ids( $filter ), $label );
				$this->assertSame( [ $expected_item ], Catalog_Collection::items( $filter ), $label );
				$html = Catalog_Collection::render( $filter );
				$this->assertSame( $expected_html, $html, $label );
				$this->assert_absent(
					[ 'Snapshot Leak', '1998', '13', '45-75', 'www.boardgamegeek.com', (string) get_permalink( $record ), 'p=' . $record, Games_Collector::POST_TYPE, '/wp-content/uploads/', 'canola', '<img' ],
					$html . (string) wp_json_encode( Catalog_Collection::items( $filter ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
					$label
				);
			}
		}
	}

	/** A published record with no BGG ID, or one that isn't a number, prints its title and no link. */
	public function test_a_record_without_a_usable_bgg_id_prints_its_title_and_no_link(): void {
		$none = $this->record( 'Ashfall Almanac', 'publish', '' );
		$bad  = $this->record( 'Brine Ledger', 'publish', 'javascript:alert(1)' );

		$items = Catalog_Collection::items( [] );
		$this->assertSame( [ 'Ashfall Almanac', 'Brine Ledger' ], array_column( $items, 'title' ) );
		$this->assertSame( [ '', '' ], array_column( $items, 'url' ) );
		$this->assertSame( [ $none, $bad ], Catalog_Collection::record_ids( [] ) );

		$html = Catalog_Collection::render( [] );
		$this->assertSame( 2, substr_count( $html, 'pkiw-collection-item h-cite' ) );
		$this->assertStringNotContainsString( '<a ', $html );
		$this->assertStringNotContainsString( 'javascript', $html );
		$this->assertStringNotContainsString( 'alert', $html );
	}

	/** A published record with an empty title and no BGG ID names nothing, so it prints nothing. */
	public function test_a_record_that_names_nothing_prints_nothing(): void {
		$record = $this->record( 'Untitled placeholder', 'publish', '' );
		wp_update_post(
			[
				'ID'         => $record,
				'post_title' => '',
			]
		);
		$this->assertSame( '', get_post_field( 'post_title', $record ) );
		$this->assertSame( [ $record ], Catalog_Collection::record_ids( [] ) );

		$this->assertSame( [], Catalog_Collection::items( [] ) );
		$this->assertSame( '', Catalog_Collection::render( [] ) );
	}

	/**
	 * A public activity's snapshot still wins over the record's live title
	 * and its own BGG ID (catalog rule 5).
	 */
	public function test_an_existing_snapshot_wins_over_the_live_title(): void {
		$record = $this->record( 'Live Record Title', 'publish', '9000031' );
		$this->activity( 'review', $record, 'Snapshot Harbor Lights' );

		$items = Catalog_Collection::items( [] );
		$this->assertSame( [ 'Snapshot Harbor Lights' ], array_column( $items, 'title' ) );
		$this->assertSame( [ 'https://boardgamegeek.com/boardgame/9000001' ], array_column( $items, 'url' ) );
		$this->assertSame( [ '1998' ], array_column( $items, 'year' ) );
		$this->assertSame( [ self::SNAPSHOT_COVER ], array_column( $items, 'cover_url' ) );

		$html = Catalog_Collection::render( [] );
		$this->assertSame( 1, substr_count( $html, 'pkiw-collection-item h-cite' ) );
		$this->assert_absent( [ 'Live Record Title', 'boardgame/9000031' ], $html, 'snapshot wins' );
	}

	/** With Games Collector inactive, an unlinked record prints nothing; a snapshot still does. */
	public function test_with_games_collector_inactive_an_unlinked_record_prints_nothing(): void {
		$unlinked = $this->record( 'Quiet Quarry', 'publish', '9000040' );
		$linked   = $this->record( 'Loud Lighthouse', 'publish', '9000041' );
		$this->activity( 'review', $linked, 'Snapshot Lighthouse' );
		remove_filter( 'pkiw_games_collector_active', '__return_true' );

		$this->assertFalse( Games_Collector::active() );
		$this->assertSame( [ 'Snapshot Lighthouse' ], array_column( Catalog_Collection::items( [] ), 'title' ) );
		$this->assert_absent( [ 'Quiet Quarry', 'boardgame/9000040', 'Loud Lighthouse' ], Catalog_Collection::render( [] ), 'inactive' );
		$this->assertNull( Games_Collector::public_citation( get_post( $unlinked ) ) );

		unregister_post_type( Games_Collector::POST_TYPE );
		$this->assertSame( [], Catalog_Collection::items( [] ) );
		$this->assertSame( '', Catalog_Collection::render( [] ) );
	}

	/** A draft record prints nothing, not even its title. */
	public function test_a_draft_record_prints_nothing(): void {
		$this->assert_prints_nothing( $this->record( 'Hidden Draft “Quill & Quarry”', 'draft', '9000051' ), 'Hidden Draft “Quill & Quarry”', '9000051', 'draft' );
	}

	/** A pending record prints nothing, not even its title. */
	public function test_a_pending_record_prints_nothing(): void {
		$this->assert_prints_nothing( $this->record( 'Hidden Pending “Quill & Quarry”', 'pending', '9000052' ), 'Hidden Pending “Quill & Quarry”', '9000052', 'pending' );
	}

	/** A scheduled record prints nothing, not even its title. */
	public function test_a_future_record_prints_nothing(): void {
		$record = $this->record( 'Hidden Future “Quill & Quarry”', 'future', '9000053', '', '2099-01-01 10:00:00' );
		$this->assert_prints_nothing( $record, 'Hidden Future “Quill & Quarry”', '9000053', 'future' );
	}

	/** A private record prints nothing, not even its title. */
	public function test_a_private_record_prints_nothing(): void {
		$this->assert_prints_nothing( $this->record( 'Hidden Private “Quill & Quarry”', 'private', '9000054' ), 'Hidden Private “Quill & Quarry”', '9000054', 'private' );
	}

	/** A trashed record prints nothing, not even its title. */
	public function test_a_trashed_record_prints_nothing(): void {
		$record = $this->record( 'Hidden Trashed “Quill & Quarry”', 'publish', '9000055' );
		wp_trash_post( $record );
		$this->assert_prints_nothing( $record, 'Hidden Trashed “Quill & Quarry”', '9000055', 'trash' );
	}

	/** A password-protected record prints nothing, not even its title. */
	public function test_a_password_protected_record_prints_nothing(): void {
		$this->assert_prints_nothing( $this->record( 'Hidden Protected “Quill & Quarry”', 'publish', '9000056', 'fixture-pass' ), 'Hidden Protected “Quill & Quarry”', '9000056', 'publish', 'fixture-pass' );
	}

	/**
	 * public_citation() itself returns nothing for a hidden record, for
	 * every viewer, whatever its caller filtered first; a published,
	 * password-free record in the same test returns its title and link.
	 */
	public function test_public_citation_returns_nothing_for_a_hidden_record(): void {
		$trashed = $this->record( 'Citation Trashed', 'publish', '9000065' );
		wp_trash_post( $trashed );
		$hidden = [
			'draft'     => $this->record( 'Citation Draft', 'draft', '9000061' ),
			'pending'   => $this->record( 'Citation Pending', 'pending', '9000062' ),
			'future'    => $this->record( 'Citation Future', 'future', '9000063', '', '2099-01-01 10:00:00' ),
			'private'   => $this->record( 'Citation Private', 'private', '9000064' ),
			'trash'     => $trashed,
			'protected' => $this->record( 'Citation Protected', 'publish', '9000066', 'fixture-pass' ),
		];
		$public = $this->record( 'Citation Open', 'publish', '9000067' );

		foreach ( [ 'draft', 'pending', 'future', 'private', 'trash' ] as $status ) {
			$this->assertSame( $status, get_post_status( $hidden[ $status ] ), 'fixture ' . $status );
		}
		$this->assertSame( 'publish', get_post_status( $hidden['protected'] ) );
		$this->assertSame( 'fixture-pass', get_post_field( 'post_password', $hidden['protected'] ) );

		foreach ( $this->viewers() as $user ) {
			wp_set_current_user( $user );
			foreach ( $hidden as $label => $record ) {
				$this->assertNull( Games_Collector::public_citation( get_post( $record ) ), $label . ' as user ' . $user );
			}
			$this->assertSame(
				[
					'title' => 'Citation Open',
					'url'   => 'https://boardgamegeek.com/boardgame/9000067',
				],
				Games_Collector::public_citation( get_post( $public ) ),
				'public as user ' . $user
			);
		}
		$this->assertNull( Games_Collector::public_citation( null ) );
		$this->assertNull( Games_Collector::public_citation( self::factory()->post->create_and_get() ), 'A post that is not a catalog record.' );
	}

	/**
	 * Guard: each hidden-status test's helper turns red when the record
	 * would print, so it can't pass by checking nothing.
	 */
	public function test_the_absence_helper_fails_on_a_printed_title(): void {
		$failed = false;
		try {
			$this->assert_absent( [ 'Quill & Quarry “x”' ], '<h2>Quill &amp; Quarry &#8220;x&#8221;</h2>', 'planted' );
		} catch ( \PHPUnit\Framework\AssertionFailedError $e ) {
			$failed = true;
		}
		$this->assertTrue( $failed, 'An entity-encoded title must fail the absence check.' );

		$failed = false;
		try {
			$this->assert_absent( [ 'Quill “x”' ], (string) json_encode( [ 't' => 'Quill “x”' ] ), 'planted' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- The escaped JSON form on purpose.
		} catch ( \PHPUnit\Framework\AssertionFailedError $e ) {
			$failed = true;
		}
		$this->assertTrue( $failed, 'A JSON-escaped title must fail the absence check.' );
	}
}
