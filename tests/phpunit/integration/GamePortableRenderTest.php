<?php
/**
 * Game activities render live catalog data or their snapshot (PKIW-PORTABLE).
 *
 * Fixtures FX-W1, FX-W3, FX-W5, FX-C1, FX-C5, FX-A1, FX-A5, FX-A6, FX-A7,
 * FX-A9 and FX-A10 come from the Games Collector contract (§9). Every
 * provider ID is synthetic (9000001 up). Games Collector isn't installed:
 * a stand-in `gc_game` post type with its public flags takes its place,
 * and the `pkiw_games_collector_active` filter says whether it's active.
 * No Games Collector code is loaded or copied. A `pre_http_request` guard
 * fails any outbound request.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Acquisition_Archive;
use PKIW\Collection_Items;
use PKIW\Game_Display;
use PKIW\Game_Ref;
use PKIW\Integrations\Games_Collector;
use PKIW\Meta_Fields;
use PKIW\Review_Archive;
use PKIW\Taxonomy;
use PKIW\Wish_Archive;

/**
 * Covers \PKIW\Game_Display, the snapshot fallbacks in the play, review,
 * wish, acquisition and collection-item facts, and catalog rules 5 and 6.
 *
 * @group integration
 */
final class GamePortableRenderTest extends WP_UnitTestCase {

	/** FX-W1's public snapshot title. */
	private const SNAPSHOT_TITLE = 'Harbor Lights';

	/** FX-C1's live record title, renamed after the plays linked it. */
	private const LIVE_TITLE = 'Harbor Lights (Second Printing)';

	/** FX-W3's public snapshot title. */
	private const EXPANSION_TITLE = 'Harbor Lights: Storm Season';

	/** FX-C5's record title: a field only the private record holds. */
	private const PRIVATE_TITLE = 'Lantern Wardens (annotated private copy)';

	/**
	 * URLs an outbound request tried to reach.
	 *
	 * @var string[]
	 */
	private array $requests = [];

	/**
	 * Fixture catalog record IDs by fixture name.
	 *
	 * @var array<string, int>
	 */
	private array $c = [];

	public function set_up(): void {
		parent::set_up();
		( new Taxonomy() )->create_default_terms();
		( new Meta_Fields() )->register_meta_fields();
		Game_Ref::register();
		\PKIW\register_play_kind();
		if ( null === \PKIW\Kind_Facts::reader( 'review' ) ) {
			( new Review_Archive() )->register();
		}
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

		$this->c['FX-C1'] = $this->record( self::LIVE_TITLE, 'publish', '9000001' );
		$this->c['FX-C5'] = $this->record( self::PRIVATE_TITLE, 'private', '9000005' );

		wp_set_current_user( 0 );
		Collection_Items::reset_cache();
		$GLOBALS['wp_rest_server'] = null;
	}

	public function tear_down(): void {
		$this->assertSame( [], $this->requests, 'No test may send a provider request.' );
		wp_set_current_user( 0 );
		if ( post_type_exists( Games_Collector::POST_TYPE ) ) {
			unregister_post_type( Games_Collector::POST_TYPE );
		}
		Collection_Items::reset_cache();
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/** A stand-in catalog record with the `_gc_` meta Games Collector's importer writes, stored as test data. */
	private function record( string $title, string $status, string $bgg_id ): int {
		$id = self::factory()->post->create(
			[
				'post_type'   => Games_Collector::POST_TYPE,
				'post_title'  => $title,
				'post_status' => $status,
			]
		);
		add_post_meta( $id, '_gc_bgg_id', $bgg_id );
		add_post_meta( $id, '_gc_link', 'https://www.boardgamegeek.com/boardgame/' . $bgg_id . '/' );

		return $id;
	}

	/** Games Collector switched on: its post type is registered and the integration reports it active. */
	private function games_collector_on(): void {
		add_filter( 'pkiw_games_collector_active', '__return_true' );
	}

	/** Games Collector deactivated: its post type is gone, the stored rows stay. */
	private function games_collector_off(): void {
		remove_filter( 'pkiw_games_collector_active', '__return_true' );
		unregister_post_type( Games_Collector::POST_TYPE );
		$this->assertFalse( Games_Collector::active() );
		$this->assertSame( Games_Collector::POST_TYPE, get_post_type( $this->c['FX-C1'] ), 'The catalog rows stay in the database.' );
	}

	/** FX-W1 linked to FX-C1, as FX-A1 and FX-A7 hold it. */
	private function fx_w1_ref( int $record ): array {
		return [
			'ids'      => [ 'bgg:boardgame:9000001' ],
			'catalog'  => [
				'plugin'  => Game_Ref::CATALOG_PLUGIN,
				'post_id' => $record,
			],
			'snapshot' => [
				'title'       => self::SNAPSHOT_TITLE,
				'url'         => 'https://boardgamegeek.com/boardgame/9000001',
				'year'        => '1998',
				'cover_url'   => 'https://images.example.org/covers/harbor-lights-9000001.jpg',
				'cover_alt'   => 'Harbor Lights box cover',
				'captured_at' => '2026-12-06',
			],
			'match'    => 'selected',
		];
	}

	/** FX-W3 with no catalog record, as FX-A5 and FX-A6 hold it. */
	private function fx_w3_ref(): array {
		return [
			'ids'      => [ 'bgg:boardgameexpansion:9000003' ],
			'snapshot' => [
				'title'       => self::EXPANSION_TITLE,
				'url'         => 'https://boardgamegeek.com/boardgameexpansion/9000003',
				'year'        => '2000',
				'captured_at' => '2026-12-06',
			],
			'expands'  => 'bgg:boardgame:9000001',
			'match'    => 'id',
		];
	}

	/** A published activity of one kind with a game_ref and no title of its own. */
	private function activity( string $kind, array $ref, string $content = '<!-- wp:paragraph --><p>Game night.</p><!-- /wp:paragraph -->' ): int {
		$id = self::factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_title'   => '',
				'post_content' => $content,
			]
		);
		$this->assertNotWPError( wp_set_object_terms( $id, $kind, Taxonomy::TAXONOMY ) );
		update_post_meta( $id, Game_Ref::META_KEY, $ref );

		return $id;
	}

	/** A serialized collection item block. */
	private function item( array $attributes ): string {
		return '<!-- wp:post-kinds-indieweb/collection-item ' . serialize_block_attributes( $attributes ) . ' /-->';
	}

	/** FX-A1 (play), FX-A7 (review) and FX-A9's FX-C1 item (collection), all linked to FX-C1. */
	private function linked_activities(): array {
		return [
			'play'       => $this->activity( 'play', $this->fx_w1_ref( $this->c['FX-C1'] ) ),
			'review'     => $this->activity( 'review', $this->fx_w1_ref( $this->c['FX-C1'] ) ),
			'collection' => self::factory()->post->create(
				[
					'post_status'  => 'publish',
					'post_title'   => 'Game shelf',
					'post_content' => $this->item( [ 'gameRef' => $this->fx_w1_ref( $this->c['FX-C1'] ) ] ),
				]
			),
		];
	}

	/**
	 * The game title each linked activity shows the current viewer.
	 *
	 * @param array<string, int> $ids Activity IDs from linked_activities().
	 * @return array<string, string>
	 */
	private function titles( array $ids ): array {
		Collection_Items::reset_cache();
		$items = Collection_Items::items( $ids['collection'] );

		return [
			'play'       => \PKIW\play_facts( $ids['play'] )['title'],
			'review'     => (string) ( Review_Archive::review_facts( $ids['review'] )['item_name'] ?? '' ),
			'collection' => (string) ( $items[0]['title'] ?? '' ),
		];
	}

	/**
	 * Every surface a public activity prints: the rendered content, the
	 * post's REST view and, through titles(), its facts.
	 *
	 * @param int[] $ids Activity IDs.
	 * @return string Rendered content and REST bodies, joined.
	 */
	private function render_all( array $ids ): string {
		$out = '';
		foreach ( $ids as $id ) {
			$GLOBALS['post'] = get_post( $id );
			setup_postdata( $GLOBALS['post'] );
			$out .= apply_filters( 'the_content', (string) get_post_field( 'post_content', $id ) );
			wp_reset_postdata();

			$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $id ) );
			$this->assertSame( 200, $response->get_status(), 'REST view of post ' . $id );
			$out .= (string) wp_json_encode( $response->get_data() );
		}

		return $out;
	}

	// Acceptance 1: Games Collector deactivated.

	/** Every activity with a game_ref renders its snapshot, with no PHP notice or warning, while Games Collector is off. */
	public function test_with_games_collector_off_every_game_activity_renders_its_snapshot(): void {
		$linked = $this->linked_activities();
		$wish   = $this->activity( 'wish', $this->fx_w3_ref() );
		$bought = $this->activity( 'acquisition', $this->fx_w3_ref() );

		$this->games_collector_off();

		foreach ( [ 0, self::factory()->user->create( [ 'role' => 'administrator' ] ) ] as $user ) {
			wp_set_current_user( $user );
			$this->assertSame(
				[
					'play'       => self::SNAPSHOT_TITLE,
					'review'     => self::SNAPSHOT_TITLE,
					'collection' => self::SNAPSHOT_TITLE,
				],
				$this->titles( $linked ),
				'user ' . $user
			);
			$this->assertSame( self::EXPANSION_TITLE, Wish_Archive::facts( $wish )['title'], 'FX-A5, user ' . $user );
			$this->assertSame( self::EXPANSION_TITLE, Acquisition_Archive::facts( $bought )['title'], 'FX-A6, user ' . $user );
			foreach ( array_merge( array_values( $linked ), [ $wish, $bought ] ) as $id ) {
				$this->assertSame( Game_Display::SNAPSHOT, Game_Display::source( get_post_meta( $id, Game_Ref::META_KEY, true ) ) );
			}
		}

		wp_set_current_user( 0 );
		$html = $this->render_all( array_merge( array_values( $linked ), [ $wish, $bought ] ) );
		$this->assertStringContainsString( '>' . self::SNAPSHOT_TITLE . '</a>', $html, 'The collection item prints its snapshot.' );
		$this->assertStringNotContainsString( self::LIVE_TITLE, $html );
		$this->assertStringNotContainsString( '"post_id":' . $this->c['FX-C1'], $html, 'REST hides the catalog reference.' );
	}

	// Acceptance 2: the record changes visibility.

	/** A public record the viewer may read renders live; a visitor, who may not read it, gets the snapshot. */
	public function test_a_public_record_renders_live_only_for_a_viewer_who_may_read_it(): void {
		$this->games_collector_on();
		$ids = $this->linked_activities();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->assertSame( Game_Display::LIVE, Game_Display::source( get_post_meta( $ids['play'], Game_Ref::META_KEY, true ) ) );
		$this->assertSame( array_fill_keys( [ 'play', 'review', 'collection' ], self::LIVE_TITLE ), $this->titles( $ids ) );

		wp_set_current_user( 0 );
		$this->assertSame( Game_Display::SNAPSHOT, Game_Display::source( get_post_meta( $ids['play'], Game_Ref::META_KEY, true ) ) );
		$this->assertSame( array_fill_keys( [ 'play', 'review', 'collection' ], self::SNAPSHOT_TITLE ), $this->titles( $ids ) );
	}

	/**
	 * Hidden states of FX-C1.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function hidden_states(): array {
		return [
			'private'   => [ 'private' ],
			'protected' => [ 'protected' ],
			'trashed'   => [ 'trashed' ],
			'deleted'   => [ 'deleted' ],
		];
	}

	/**
	 * Making FX-C1 private, protected, trashed or deleted switches its play
	 * and review to the snapshot, for every viewer, administrator included.
	 * A curated collection item stops listing it: the item claims the copy
	 * is in the collection, and a hidden or removed record no longer is.
	 *
	 * @dataProvider hidden_states
	 *
	 * @param string $state FX-C1's new state.
	 */
	public function test_a_hidden_record_switches_its_activities_to_the_snapshot( string $state ): void {
		$this->games_collector_on();
		$ids   = $this->linked_activities();
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );

		wp_set_current_user( $admin );
		$this->assertSame( self::LIVE_TITLE, $this->titles( $ids )['play'], 'Live before the change.' );

		match ( $state ) {
			'private'   => wp_update_post(
				[
					'ID'          => $this->c['FX-C1'],
					'post_status' => 'private',
				]
			),
			'protected' => wp_update_post(
				[
					'ID'            => $this->c['FX-C1'],
					'post_password' => 'fixture-pass',
				]
			),
			'trashed'   => wp_trash_post( $this->c['FX-C1'] ),
			'deleted'   => wp_delete_post( $this->c['FX-C1'], true ),
		};

		foreach ( [ 0, self::factory()->user->create( [ 'role' => 'subscriber' ] ), $admin ] as $user ) {
			wp_set_current_user( $user );
			$this->assertSame( Game_Display::SNAPSHOT, Game_Display::source( get_post_meta( $ids['play'], Game_Ref::META_KEY, true ) ), $state . ', user ' . $user );
			$this->assertSame(
				[
					'play'       => self::SNAPSHOT_TITLE,
					'review'     => self::SNAPSHOT_TITLE,
					'collection' => '',
				],
				$this->titles( $ids ),
				$state . ', user ' . $user
			);
		}

		wp_set_current_user( $admin );
		$html = $this->render_all( [ $ids['play'], $ids['review'], $ids['collection'] ] );
		$this->assertStringNotContainsString( self::LIVE_TITLE, $html );
		$this->assertStringNotContainsString( 'pkiw-collection-item h-cite', $html, 'The collection lists no hidden or removed copy.' );
	}

	/** FX-A10: a play linked while its record was private shows only its external snapshot, even to an administrator. */
	public function test_fx_a10_a_record_private_at_link_time_never_reaches_the_render(): void {
		$this->games_collector_on();
		$ref  = [
			'ids'            => [ 'rpggeek:rpgitem:9000005' ],
			'catalog'        => [
				'plugin'  => Game_Ref::CATALOG_PLUGIN,
				'post_id' => $this->c['FX-C5'],
			],
			'classification' => 'rpg',
			'snapshot'       => [
				'title' => 'Lantern Wardens Core Rulebook',
				'url'   => 'https://rpggeek.com/rpgitem/9000005',
			],
			'match'          => 'selected',
		];
		$play = $this->activity( 'play', $ref );

		$stored = get_post_meta( $play, Game_Ref::META_KEY, true );
		$this->assertNotContains( self::PRIVATE_TITLE, $stored['snapshot'] );
		$this->assertNotContains( 'https://www.boardgamegeek.com/boardgame/9000005/', $stored['snapshot'] );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertTrue( current_user_can( 'read_post', $this->c['FX-C5'] ), 'The administrator may read the private record.' );
		$this->assertSame( Game_Display::SNAPSHOT, Game_Display::source( $stored ) );
		$this->assertSame( 'Lantern Wardens Core Rulebook', \PKIW\play_facts( $play )['title'] );

		$html = $this->render_all( [ $play ] );
		$this->assertStringNotContainsString( self::PRIVATE_TITLE, $html );
		$this->assertStringNotContainsString( 'boardgamegeek.com/boardgame/9000005', $html, 'No private-record field (its _gc_link) prints.' );
	}

	// Rule 6: no catalog permalink in a snapshot.

	/** A same-site URL in a snapshot, a catalog permalink included, is dropped when saved; external URLs stay. */
	public function test_a_same_site_url_never_stays_in_a_snapshot(): void {
		$upload    = wp_get_upload_dir();
		$same_site = [
			(string) get_permalink( $this->c['FX-C1'] ),
			home_url( '/?p=' . $this->c['FX-C1'] ),
			home_url( '/?gc_game=harbor-lights' ),
			str_replace( '://', '://www.', home_url( '/?p=' . $this->c['FX-C1'] ) ),
			$upload['baseurl'] . '/2026/12/harbor-lights.jpg',
		];
		$this->assertStringStartsWith( 'http://example.org/', $same_site[0] );

		foreach ( $same_site as $url ) {
			$ref                          = $this->fx_w1_ref( $this->c['FX-C1'] );
			$ref['snapshot']['url']       = $url;
			$ref['snapshot']['cover_url'] = $url;
			$this->assertSame( '', Game_Ref::sanitize( $ref )['snapshot']['url'], $url );
			$this->assertSame( '', Game_Ref::sanitize( $ref )['snapshot']['cover_url'], $url );
		}

		$ref = $this->fx_w1_ref( $this->c['FX-C1'] );
		$this->assertSame( 'https://boardgamegeek.com/boardgame/9000001', Game_Ref::sanitize( $ref )['snapshot']['url'] );
		$this->assertSame( 'https://images.example.org/covers/harbor-lights-9000001.jpg', Game_Ref::sanitize( $ref )['snapshot']['cover_url'], 'Another host on the same domain is external.' );
	}

	/** A review whose stored snapshot holds a catalog permalink prints no URL for the game (#650 R1 P3-4). */
	public function test_a_review_never_prints_a_catalog_permalink_from_its_snapshot(): void {
		$permalink = (string) get_permalink( $this->c['FX-C1'] );
		$review    = $this->activity( 'review', [] );
		// Stored raw, as data saved before the rule existed.
		remove_all_filters( 'sanitize_post_meta_' . Game_Ref::META_KEY . '_for_post' );
		update_metadata(
			'post',
			$review,
			Game_Ref::META_KEY,
			[
				'ids'      => [],
				'catalog'  => [
					'plugin'  => Game_Ref::CATALOG_PLUGIN,
					'post_id' => $this->c['FX-C1'],
				],
				'snapshot' => [
					'title' => self::SNAPSHOT_TITLE,
					'url'   => $permalink,
				],
				'match'    => 'selected',
			]
		);
		$this->assertSame( $permalink, get_post_meta( $review, Game_Ref::META_KEY, true )['snapshot']['url'] );

		$facts = Review_Archive::review_facts( $review );
		$this->assertSame( self::SNAPSHOT_TITLE, $facts['item_name'] );
		$this->assertSame( '', $facts['item_url'] );
		$this->assertStringNotContainsString( $permalink, $this->render_all( [ $review ] ) );
	}
}
