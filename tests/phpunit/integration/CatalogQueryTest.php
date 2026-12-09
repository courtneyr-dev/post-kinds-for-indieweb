<?php
/**
 * The live-query collection: catalog records filtered by attribute,
 * players, time and owned-but-unplayed.
 *
 * Fixtures FX-C1 to FX-C6, FX-A1, FX-A2 and FX-A7 come from the Games
 * Collector contract (§9). Every provider ID is synthetic (9000001 up).
 * Games Collector isn't installed: a stand-in `gc_game` post type and
 * `gc_attribute` taxonomy take its place, and no Games Collector code is
 * loaded or copied. A `pre_http_request` guard fails any outbound request.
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
 * Covers \PKIW\Catalog_Collection's live query.
 *
 * @group integration
 */
final class CatalogQueryTest extends WP_UnitTestCase {

	private const FX_C1_COVER = 'https://images.example.org/covers/harbor-lights-9000001.jpg';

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

		// FX-C1 to FX-C3 are public; FX-C4 to FX-C6 never list.
		$this->c['FX-C1'] = $this->record( 'Harbor Lights', 'publish', $this->gc_meta( '9000001', 2, 4, 10, '45-60' ), [ 'cooperative' ] );
		$this->c['FX-C2'] = $this->record( 'Harbor Lights', 'publish', $this->gc_meta( '9000001', 2, 4, 10, '45-60' ), [ 'cooperative', 'family' ] );
		$this->c['FX-C3'] = $this->record( 'Harbor Lights', 'publish', $this->gc_meta( '9000002', 1, 5, 12, '90' ), [ 'family' ] );
		$this->c['FX-C4'] = $this->record( 'Harbor Lights: Storm Season', 'draft', $this->gc_meta( '9000003', 2, 4, 10, '45-60' ), [ 'cooperative', 'family' ] );
		$this->c['FX-C5'] = $this->record( 'Lantern Wardens Core Rulebook', 'private', $this->gc_meta( '9000005', 1, 5, 12, '60' ), [ 'cooperative', 'family' ] );
		$this->c['FX-C6'] = $this->record( 'Glasshouse Garden', 'publish', $this->gc_meta( '9000010', 2, 4, 8, '30' ), [ 'cooperative', 'family' ], 'fixture-pass' );

		wp_set_current_user( 0 );
		Collection_Items::reset_cache();
	}

	public function tear_down(): void {
		$this->assertSame( [], $this->requests, 'No test may send a provider request.' );
		wp_set_current_user( 0 );
		unregister_taxonomy( Catalog_Collection::ATTRIBUTE_TAXONOMY );
		if ( post_type_exists( Games_Collector::POST_TYPE ) ) {
			unregister_post_type( Games_Collector::POST_TYPE );
		}
		Collection_Items::reset_cache();
		parent::tear_down();
	}

	/**
	 * The `_gc_` values Games Collector's importer would write.
	 *
	 * @return array<string, mixed>
	 */
	private function gc_meta( string $bgg_id, int $min, int $max, int $age, string $time ): array {
		return [
			'_gc_min_players' => $min,
			'_gc_max_players' => $max,
			'_gc_age'         => $age,
			'_gc_link'        => 'https://www.boardgamegeek.com/boardgame/' . $bgg_id . '/',
			'_gc_bgg_id'      => $bgg_id,
			'_gc_time'        => $time,
		];
	}

	/**
	 * A stand-in catalog record, stored as test data.
	 *
	 * @param string               $title      Title.
	 * @param string               $status     Post status.
	 * @param array<string, mixed> $meta       `_gc_` meta.
	 * @param string[]             $attributes `gc_attribute` term slugs.
	 * @param string               $password   Post password.
	 */
	private function record( string $title, string $status, array $meta, array $attributes, string $password = '' ): int {
		$id = self::factory()->post->create(
			[
				'post_type'     => Games_Collector::POST_TYPE,
				'post_title'    => $title,
				'post_status'   => $status,
				'post_password' => $password,
			]
		);
		foreach ( $meta as $key => $value ) {
			add_post_meta( $id, $key, $value );
		}
		wp_set_object_terms( $id, $attributes, Catalog_Collection::ATTRIBUTE_TAXONOMY );

		return $id;
	}

	/**
	 * An activity post of a kind, linking a catalog record through game_ref.
	 *
	 * @param string   $kind     Kind slug.
	 * @param int|null $record   Catalog record ID, or null for no catalog link.
	 * @param string   $title    Snapshot title.
	 * @param string   $year     Snapshot year.
	 * @param string   $status   Post status.
	 * @param string   $password Post password.
	 * @param string   $date     Post date.
	 */
	private function activity( string $kind, ?int $record, string $title, string $year, string $status = 'publish', string $password = '', string $date = '2026-12-01 10:00:00' ): int {
		$id = self::factory()->post->create(
			[
				'post_status'   => $status,
				'post_password' => $password,
				'post_date'     => $date,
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
				'catalog'  => null === $record ? null : [
					'plugin'  => Game_Ref::CATALOG_PLUGIN,
					'post_id' => $record,
				],
				'snapshot' => [
					'title'       => $title,
					'url'         => 'https://boardgamegeek.com/boardgame/9000001',
					'year'        => $year,
					'cover_url'   => self::FX_C1_COVER,
					'cover_alt'   => $title . ' box cover',
					'captured_at' => '2026-12-01',
				],
				'match'    => null === $record ? 'id' : 'selected',
			]
		);

		return $id;
	}

	/**
	 * Record IDs for fixture names, in the order given.
	 *
	 * @param string ...$names Fixture names.
	 * @return int[]
	 */
	private function ids( string ...$names ): array {
		return array_map( fn( string $name ): int => $this->c[ $name ], $names );
	}

	/** With no filter, the live query lists every public record, by title then ID. */
	public function test_an_empty_filter_lists_every_public_record(): void {
		$this->assertSame( $this->ids( 'FX-C1', 'FX-C2', 'FX-C3' ), Catalog_Collection::record_ids( [] ) );
	}

	/** A logged-out visitor gets the same live list and markup as a subscriber or an administrator. */
	public function test_every_viewer_gets_the_same_live_query(): void {
		foreach ( [ 'FX-C1', 'FX-C2', 'FX-C3' ] as $name ) {
			$this->activity( 'review', $this->c[ $name ], 'Harbor Lights', '1998', 'publish' );
		}
		$results = [];
		foreach ( [ 0, self::factory()->user->create( [ 'role' => 'subscriber' ] ), self::factory()->user->create( [ 'role' => 'administrator' ] ) ] as $user ) {
			wp_set_current_user( $user );
			$results[] = [ Catalog_Collection::record_ids( [ 'players' => 2 ] ), Catalog_Collection::render( [ 'players' => 2 ] ) ];
		}

		$this->assertSame( $this->ids( 'FX-C1', 'FX-C2', 'FX-C3' ), $results[0][0], 'A visitor sees every public record.' );
		$this->assertSame( 3, substr_count( $results[0][1], 'pkiw-collection-item h-cite' ) );
		$this->assertSame( [ $results[0], $results[0], $results[0] ], $results );
	}

	/** Draft, private, password-protected and trashed records never list, for a visitor, a subscriber or an administrator. */
	public function test_non_public_records_never_list(): void {
		$trashed = $this->record( 'Trashed record', 'publish', $this->gc_meta( '9000001', 1, 8, 8, '20' ), [ 'cooperative' ] );
		wp_trash_post( $trashed );
		$filters = [ [], [ 'attribute' => 'cooperative' ], [ 'players' => 2 ], [ 'minutes' => 60 ], [ 'unplayed' => true ] ];

		foreach ( [ 0, self::factory()->user->create( [ 'role' => 'subscriber' ] ), self::factory()->user->create( [ 'role' => 'administrator' ] ) ] as $user ) {
			wp_set_current_user( $user );
			foreach ( $filters as $filter ) {
				$ids = Catalog_Collection::record_ids( $filter );
				foreach ( [ $this->c['FX-C4'], $this->c['FX-C5'], $this->c['FX-C6'], $trashed ] as $hidden ) {
					$this->assertNotContains( $hidden, $ids, wp_json_encode( $filter ) . ' as user ' . $user );
				}
			}
		}
	}

	/** The attribute filter matches records holding every named attribute. */
	public function test_the_attribute_filter(): void {
		$this->assertSame( $this->ids( 'FX-C1', 'FX-C2' ), Catalog_Collection::record_ids( [ 'attribute' => 'cooperative' ] ) );
		$this->assertSame( $this->ids( 'FX-C2', 'FX-C3' ), Catalog_Collection::record_ids( [ 'attribute' => [ 'family' ] ] ) );
		$this->assertSame( $this->ids( 'FX-C2' ), Catalog_Collection::record_ids( [ 'attribute' => [ 'cooperative', 'family' ] ] ) );
		$this->assertSame( [], Catalog_Collection::record_ids( [ 'attribute' => 'solo' ] ) );
	}

	/** The players filter matches records whose player range holds the count. */
	public function test_the_players_filter(): void {
		$this->assertSame( $this->ids( 'FX-C3' ), Catalog_Collection::record_ids( [ 'players' => 1 ] ) );
		$this->assertSame( $this->ids( 'FX-C1', 'FX-C2', 'FX-C3' ), Catalog_Collection::record_ids( [ 'players' => 2 ] ) );
		$this->assertSame( $this->ids( 'FX-C1', 'FX-C2', 'FX-C3' ), Catalog_Collection::record_ids( [ 'players' => 4 ] ) );
		$this->assertSame( $this->ids( 'FX-C3' ), Catalog_Collection::record_ids( [ 'players' => 5 ] ) );
		$this->assertSame( [], Catalog_Collection::record_ids( [ 'players' => 6 ] ) );
	}

	/** The time filter matches records whose longest play time fits the minutes. */
	public function test_the_time_filter(): void {
		$this->assertSame( [], Catalog_Collection::record_ids( [ 'minutes' => 59 ] ) );
		$this->assertSame( $this->ids( 'FX-C1', 'FX-C2' ), Catalog_Collection::record_ids( [ 'minutes' => 60 ] ) );
		$this->assertSame( $this->ids( 'FX-C1', 'FX-C2' ), Catalog_Collection::record_ids( [ 'minutes' => 89 ] ) );
		$this->assertSame( $this->ids( 'FX-C1', 'FX-C2', 'FX-C3' ), Catalog_Collection::record_ids( [ 'minutes' => 90 ] ) );
	}

	/** A record with no player or time data never matches a players or time filter. */
	public function test_missing_player_or_time_data_never_matches(): void {
		$bare = $this->record( 'Bare record', 'publish', [], [ 'cooperative' ] );
		$odd  = $this->record( 'Odd record', 'publish', [ '_gc_min_players' => 4, '_gc_max_players' => 2, '_gc_time' => 'about an hour' ], [ 'cooperative' ] );

		$this->assertContains( $bare, Catalog_Collection::record_ids( [] ) );
		foreach ( [ [ 'players' => 3 ], [ 'minutes' => 600 ] ] as $filter ) {
			$ids = Catalog_Collection::record_ids( $filter );
			$this->assertNotContains( $bare, $ids );
			$this->assertNotContains( $odd, $ids );
		}
	}

	/**
	 * Owned but unplayed: a published, password-free play that links the
	 * record counts as played. A play without a catalog link, a private or
	 * protected play, a draft play and a review don't.
	 */
	public function test_the_owned_but_unplayed_filter(): void {
		$this->activity( 'play', $this->c['FX-C1'], 'Harbor Lights', '1998' );                                // FX-A1.
		$this->activity( 'play', null, 'Harbor Lights', '1998' );                                              // FX-A2.
		$this->activity( 'review', $this->c['FX-C3'], 'Harbor Lights', '2021' );                               // Review, not a play.
		$this->activity( 'play', $this->c['FX-C2'], 'Private play', '1998', 'private' );
		$this->activity( 'play', $this->c['FX-C2'], 'Protected play', '1998', 'publish', 'fixture-pass' );
		$this->activity( 'play', $this->c['FX-C3'], 'Draft play', '2021', 'draft' );

		$this->assertSame( $this->ids( 'FX-C2', 'FX-C3' ), Catalog_Collection::record_ids( [ 'unplayed' => true ] ) );
		$this->assertSame( $this->ids( 'FX-C1', 'FX-C2', 'FX-C3' ), Catalog_Collection::record_ids( [ 'unplayed' => false ] ) );
	}

	/** Filters combine: every named condition must hold. */
	public function test_filters_combine(): void {
		$this->activity( 'play', $this->c['FX-C1'], 'Harbor Lights', '1998' );

		$this->assertSame( $this->ids( 'FX-C2' ), Catalog_Collection::record_ids( [ 'attribute' => 'cooperative', 'players' => 3, 'minutes' => 60, 'unplayed' => true ] ) );
		$this->assertSame( $this->ids( 'FX-C3' ), Catalog_Collection::record_ids( [ 'attribute' => 'family', 'players' => 5, 'unplayed' => true ] ) );
		$this->assertSame( [], Catalog_Collection::record_ids( [ 'attribute' => 'cooperative', 'minutes' => 90, 'players' => 5 ] ) );
	}

	/** A filter key or value that doesn't parse returns nothing instead of a wider list. */
	public function test_an_invalid_filter_returns_nothing(): void {
		$invalid = [
			'not an array'      => 'players=2',
			'unknown key'       => [ 'player' => 2 ],
			'empty attribute'   => [ 'attribute' => '' ],
			'empty attributes'  => [ 'attribute' => [] ],
			'bad attribute'     => [ 'attribute' => [ 'cooperative', 7 ] ],
			'zero players'      => [ 'players' => 0 ],
			'text players'      => [ 'players' => 'two' ],
			'negative minutes'  => [ 'minutes' => -30 ],
			'fractional minutes' => [ 'minutes' => 45.5 ],
			'text unplayed'     => [ 'unplayed' => 'maybe' ],
		];

		foreach ( $invalid as $label => $filter ) {
			$this->assertNull( Catalog_Collection::filter( $filter ), $label );
			$this->assertSame( [], Catalog_Collection::record_ids( $filter ), $label );
			$this->assertSame( '', Catalog_Collection::render( $filter ), $label );
		}
		$this->assertSame( $this->ids( 'FX-C3' ), Catalog_Collection::record_ids( [ 'players' => '5' ] ), 'A numeric string is a count.' );
	}

	/** With Games Collector off, or its attribute taxonomy missing, the query lists nothing. */
	public function test_without_games_collector_the_query_lists_nothing(): void {
		unregister_taxonomy( Catalog_Collection::ATTRIBUTE_TAXONOMY );
		$this->assertSame( [], Catalog_Collection::record_ids( [ 'attribute' => 'cooperative' ] ) );

		unregister_post_type( Games_Collector::POST_TYPE );
		$this->assertSame( [], Catalog_Collection::record_ids( [] ) );
		$this->assertSame( '', Catalog_Collection::render( [] ) );
	}

	/**
	 * Each listed record shows the snapshot of the newest public activity
	 * that links it. With Games Collector inactive, as in this class, a
	 * record no public activity links shows nothing: never its live title,
	 * a catalog URL or an image. CatalogQueryUnlinkedTest covers rule 7.
	 */
	public function test_live_items_show_public_snapshots_and_no_catalog_url(): void {
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', 0 );
		set_post_thumbnail( $this->c['FX-C1'], $image );
		set_post_thumbnail( $this->c['FX-C3'], $image );
		wp_update_post(
			[
				'ID'         => $this->c['FX-C3'],
				'post_title' => 'Live Title Leak',
			]
		);
		$this->activity( 'play', $this->c['FX-C1'], 'Harbor Lights', '1998', 'publish', '', '2026-11-01 10:00:00' );
		$this->activity( 'review', $this->c['FX-C1'], 'Harbor Lights (newest)', '1998', 'publish', '', '2026-11-20 10:00:00' );
		$this->activity( 'play', $this->c['FX-C3'], 'Private Title Leak', '2021', 'private', '', '2026-11-25 10:00:00' );

		$this->assertSame( $this->ids( 'FX-C1', 'FX-C2', 'FX-C3' ), Catalog_Collection::record_ids( [ 'players' => 2 ] ), 'The filter still matches every public record.' );
		$items = Catalog_Collection::items( [ 'players' => 2 ] );
		$this->assertCount( 1, $items );
		$this->assertSame( [ 'Harbor Lights (newest)' ], array_column( $items, 'title' ) );
		$this->assertSame( [ 'https://boardgamegeek.com/boardgame/9000001' ], array_column( $items, 'url' ) );
		$this->assertSame( [ self::FX_C1_COVER ], array_column( $items, 'cover_url' ) );
		$this->assertSame( [ '1998' ], array_column( $items, 'year' ) );
		$this->assertSame( [ 0 ], array_column( $items, 'post_id' ) );
		$this->assertSame( [ 0 ], array_column( $items, 'media_id' ) );

		$html = Catalog_Collection::render( [ 'players' => 2 ] );
		$this->assertStringStartsWith( '<div class="pkiw-collection pkiw-collection--query">', $html );
		$this->assertSame( 1, substr_count( $html, 'pkiw-collection-item h-cite' ) );
		$this->assertStringNotContainsString( 'Live Title Leak', $html );
		$this->assertSame( 1, substr_count( $html, '<img' ) );
		$this->assertStringContainsString( 'src="' . self::FX_C1_COVER . '"', $html );
		$this->assertStringNotContainsString( 'Private Title Leak', $html );
		$this->assertStringNotContainsString( '2021', $html );
		$this->assertStringNotContainsString( Games_Collector::POST_TYPE, $html );
		$this->assertStringNotContainsString( '/wp-content/uploads/', $html );
		$this->assertStringNotContainsString( 'canola', $html );
		foreach ( $this->c as $record ) {
			$this->assertStringNotContainsString( (string) get_permalink( $record ), $html );
			$this->assertStringNotContainsString( 'p=' . $record, $html );
		}
	}

	/** The live query and a curated collection stay apart: neither feeds the other. */
	public function test_the_live_query_stays_apart_from_curated_items(): void {
		$curated    = '<!-- wp:post-kinds-indieweb/collection-item ' . serialize_block_attributes(
			[
				'gameRef' => [
					'ids'      => [ 'bgg:boardgame:9000001' ],
					'catalog'  => [
						'plugin'  => Game_Ref::CATALOG_PLUGIN,
						'post_id' => $this->c['FX-C1'],
					],
					'snapshot' => [
						'title' => 'Curated Harbor Lights',
						'url'   => 'https://boardgamegeek.com/boardgame/9000001',
					],
					'match'    => 'selected',
				],
			]
		) . ' /--><!-- wp:post-kinds-indieweb/collection-item {"title":"Curated external item"} /-->';
		$collection = self::factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:group {"className":"pkiw-collection"} --><div class="wp-block-group pkiw-collection">' . $curated . '</div><!-- /wp:group -->',
			]
		);
		wp_set_object_terms( $collection, 'collection', Taxonomy::TAXONOMY );

		$this->assertSame( [ 'Curated Harbor Lights', 'Curated external item' ], array_column( Collection_Items::items( $collection ), 'title' ) );
		$this->assertSame( $this->ids( 'FX-C3' ), Catalog_Collection::record_ids( [ 'players' => 5 ] ) );
		$this->activity( 'review', $this->c['FX-C3'], 'Harbor Lights', '1998', 'publish' );

		$live = Catalog_Collection::render( [ 'players' => 5 ] );
		$this->assertStringNotContainsString( 'Curated', $live );
		$this->assertSame( 1, substr_count( $live, 'pkiw-collection-item h-cite' ) );

		$cabinet = do_blocks( (string) get_post_field( 'post_content', $collection ) );
		$this->assertSame( 2, substr_count( $cabinet, 'pkiw-collection-item h-cite' ) );
		$this->assertStringNotContainsString( 'pkiw-collection--query', $cabinet );
		$this->assertSame( 2, Collection_Items::visible_count( $collection ) );
	}

	/** The 100-item cap counts items with a snapshot, so records with none can't crowd out later ones. */
	public function test_the_cap_counts_only_records_with_a_snapshot(): void {
		for ( $n = 0; $n < Catalog_Collection::MAX_RESULTS + 5; $n++ ) {
			self::factory()->post->create(
				[
					'post_type'   => Games_Collector::POST_TYPE,
					'post_title'  => sprintf( 'Aardvark %03d', $n ),
					'post_status' => 'publish',
				]
			);
		}
		$this->activity( 'review', $this->c['FX-C3'], 'Harbor Lights', '1998', 'publish' );

		$ids = Catalog_Collection::record_ids( [] );
		$this->assertCount( Catalog_Collection::MAX_RESULTS, $ids, 'record_ids() still stops at the cap, by title.' );
		$this->assertNotContains( $this->c['FX-C3'], $ids );

		$items = Catalog_Collection::items( [] );
		$this->assertSame( [ 'Harbor Lights' ], array_column( $items, 'title' ), 'The 106th match has a snapshot, so it renders.' );
		$this->assertSame( 1, substr_count( Catalog_Collection::render( [] ), 'pkiw-collection-item h-cite' ) );
	}

	/** A newer activity whose snapshot names nothing doesn't hide an older, complete snapshot. */
	public function test_an_empty_newer_snapshot_does_not_hide_an_older_one(): void {
		$this->activity( 'review', $this->c['FX-C1'], 'Harbor Lights', '1998', 'publish', '', '2026-11-01 10:00:00' );
		$newer = [
			'2026-11-10 10:00:00' => [
				'title' => '',
				'url'   => home_url( '/?p=' . $this->c['FX-C1'] ),
			],
			'2026-11-20 10:00:00' => [
				'title' => '',
				'url'   => '',
			],
		];
		foreach ( $newer as $date => $snapshot ) {
			$id              = $this->activity( 'review', $this->c['FX-C1'], 'Overwritten', '2001', 'publish', '', $date );
			$ref             = get_post_meta( $id, Game_Ref::META_KEY, true );
			$ref['snapshot'] = $snapshot;
			update_post_meta( $id, Game_Ref::META_KEY, $ref );
		}

		$items = Catalog_Collection::items( [ 'attribute' => 'cooperative', 'players' => 2 ] );
		$this->assertSame( [ 'Harbor Lights' ], array_column( $items, 'title' ) );
		$this->assertSame( [ '1998' ], array_column( $items, 'year' ) );
		$this->assertSame( [ 'https://boardgamegeek.com/boardgame/9000001' ], array_column( $items, 'url' ) );
	}

	/** Each call runs at most one activity scan and one catalog scan, both with a page size. */
	public function test_each_call_runs_bounded_scans_once(): void {
		$this->activity( 'review', $this->c['FX-C1'], 'Harbor Lights', '1998', 'publish' );
		$scans = [];
		$watch = static function ( \WP_Query $query ) use ( &$scans ): void {
			if ( in_array( Games_Collector::POST_TYPE, (array) $query->get( 'post_type' ), true ) ) {
				$scans[] = [ 'catalog', (int) $query->get( 'posts_per_page' ) ];
			} elseif ( Game_Ref::META_KEY === $query->get( 'meta_key' ) ) {
				$scans[] = [ 'activity', (int) $query->get( 'posts_per_page' ) ];
			}
		};
		add_action( 'pre_get_posts', $watch );

		Catalog_Collection::render( [ 'unplayed' => true ] );
		$unplayed = $scans;
		$scans    = [];
		Catalog_Collection::record_ids( [ 'players' => 2 ] );
		$ids_only = $scans;
		remove_action( 'pre_get_posts', $watch );

		$this->assertEqualsCanonicalizing(
			[
				[ 'catalog', Catalog_Collection::CATALOG_SCAN_LIMIT ],
				[ 'activity', Catalog_Collection::ACTIVITY_SCAN_LIMIT ],
			],
			$unplayed
		);
		$this->assertSame( [ [ 'catalog', Catalog_Collection::CATALOG_SCAN_LIMIT ] ], $ids_only, 'record_ids() without unplayed scans no activity.' );
		$this->assertGreaterThan( 0, Catalog_Collection::CATALOG_SCAN_LIMIT );
		$this->assertGreaterThan( 0, Catalog_Collection::ACTIVITY_SCAN_LIMIT );
	}
}
