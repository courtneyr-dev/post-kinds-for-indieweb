<?php
/**
 * The only `gc_game` writer: gates, idempotency and duplicate matching.
 *
 * Fixtures FX-W1 to FX-W5, FX-C3, FX-C4, FX-K1 and FX-K2 come from the
 * Games Collector contract (§9). Every provider ID is synthetic (9000001
 * up). Games Collector isn't installed: a stand-in `gc_game` post type and
 * `gc_attribute` taxonomy take its place, and no Games Collector code is
 * loaded or copied. A `pre_http_request` guard fails any outbound request.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Feature_Flags;
use PKIW\Integrations\Games_Collector;
use PKIW\Integrations\Games_Collector_Writer;
use PKIW\Write_Once;

/**
 * Covers \PKIW\Integrations\Games_Collector_Writer (CONTRACT §3, D1 to D4).
 *
 * @group integration
 */
final class GamesCollectorWriterTest extends WP_UnitTestCase {

	private const UUID_K1 = '00000000-0000-4000-8000-000000000001';
	private const UUID_2  = '00000000-0000-4000-8000-000000000002';

	/**
	 * The six keys Games Collector 2.0.0's importer writes (CONTRACT §3).
	 */
	private const SIX = [ '_gc_age', '_gc_bgg_id', '_gc_link', '_gc_max_players', '_gc_min_players', '_gc_time' ];

	/**
	 * URLs an outbound request tried to reach.
	 *
	 * @var string[]
	 */
	private array $requests = [];

	public function set_up(): void {
		parent::set_up();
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
		register_taxonomy( 'gc_attribute', Games_Collector::POST_TYPE );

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

		$this->open_gates();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
	}

	public function tear_down(): void {
		$this->assertSame( [], $this->requests, 'No test may send a provider request.' );
		wp_set_current_user( 0 );
		unregister_taxonomy( 'gc_attribute' );
		if ( post_type_exists( Games_Collector::POST_TYPE ) ) {
			unregister_post_type( Games_Collector::POST_TYPE );
		}
		parent::tear_down();
	}

	/**
	 * Setting on, Games Collector 2.0.0 active.
	 */
	private function open_gates(): void {
		add_filter( 'pkiw_feature_flag_' . Games_Collector_Writer::FLAG, '__return_true' );
		add_filter( 'pkiw_games_collector_active', '__return_true' );
		add_filter( 'pkiw_games_collector_version', fn() => '2.0.0' );
	}

	/**
	 * FX-W1: Harbor Lights, 2–4 players, age 10, 45–60 minutes.
	 *
	 * @param string $source Source activity ID or client UUID.
	 * @return array<string, mixed>
	 */
	private function w1( string $source = self::UUID_2 ): array {
		return [
			'source'   => $source,
			'game_ref' => [
				'ids'      => [ [ 'provider' => 'bgg', 'type' => 'boardgame', 'id' => '9000001' ] ],
				'snapshot' => [ 'title' => 'Harbor Lights', 'year' => '1998' ],
				'match'    => 'selected',
			],
			'facts'    => [ 'min_players' => 2, 'max_players' => 4, 'age' => 10, 'min_time' => 45, 'max_time' => 60 ],
		];
	}

	/**
	 * FX-W2: Harbor Lights (2021), 1–5 players, age 12, 90 minutes.
	 *
	 * @param string $source   Source.
	 * @param bool   $new_copy Whether the user confirmed a new copy.
	 * @return array<string, mixed>
	 */
	private function w2( string $source = self::UUID_2, bool $new_copy = false ): array {
		return [
			'source'   => $source,
			'game_ref' => [
				'ids'      => [ [ 'provider' => 'bgg', 'type' => 'boardgame', 'id' => '9000002' ] ],
				'snapshot' => [ 'title' => 'Harbor Lights', 'year' => '2021' ],
			],
			'facts'    => [ 'min_players' => 1, 'max_players' => 5, 'age' => 12, 'min_time' => 90, 'max_time' => 90 ],
			'new_copy' => $new_copy,
		];
	}

	/**
	 * FX-W3: Harbor Lights: Storm Season, a BGG expansion of FX-W1.
	 *
	 * @return array<string, mixed>
	 */
	private function w3(): array {
		return [
			'source'   => self::UUID_2,
			'game_ref' => [
				'ids'      => [ [ 'provider' => 'bgg', 'type' => 'boardgameexpansion', 'id' => '9000003' ] ],
				'snapshot' => [ 'title' => 'Harbor Lights: Storm Season', 'year' => '2000' ],
				'expands'  => [ 'provider' => 'bgg', 'type' => 'boardgame', 'id' => '9000001' ],
			],
			'facts'    => [ 'min_players' => 2, 'max_players' => 4, 'age' => 10, 'min_time' => 60, 'max_time' => 60 ],
		];
	}

	/**
	 * FX-W4: Harbor Lights: Lone Keeper, a standalone expansion.
	 *
	 * @param string $source Source.
	 * @return array<string, mixed>
	 */
	private function w4( string $source = self::UUID_K1 ): array {
		return [
			'source'   => $source,
			'game_ref' => [
				'ids'        => [ [ 'provider' => 'bgg', 'type' => 'boardgameexpansion', 'id' => '9000004' ] ],
				'snapshot'   => [ 'title' => 'Harbor Lights: Lone Keeper' ],
				'expands'    => [ 'provider' => 'bgg', 'type' => 'boardgame', 'id' => '9000001' ],
				'standalone' => true,
			],
			'facts'    => [ 'min_players' => 1, 'max_players' => 1, 'age' => 10, 'min_time' => 30, 'max_time' => 45 ],
		];
	}

	/**
	 * A catalog record as stored test data, the way Games Collector's
	 * importer leaves one.
	 *
	 * @param string $title  Title.
	 * @param string $status Post status.
	 * @param string $bgg_id `_gc_bgg_id`.
	 */
	private function record( string $title, string $status, string $bgg_id ): int {
		$id = self::factory()->post->create(
			[
				'post_type'   => Games_Collector::POST_TYPE,
				'post_title'  => $title,
				'post_status' => $status,
			]
		);
		add_post_meta( $id, '_gc_min_players', 2 );
		add_post_meta( $id, '_gc_max_players', 4 );
		add_post_meta( $id, '_gc_age', 10 );
		add_post_meta( $id, '_gc_link', sprintf( 'https://www.boardgamegeek.com/boardgame/%d/', $bgg_id ) );
		add_post_meta( $id, '_gc_bgg_id', $bgg_id );
		add_post_meta( $id, '_gc_time', '60' );

		return $id;
	}

	/**
	 * Every `gc_game` post in any status.
	 *
	 * @return int[]
	 */
	private function catalog(): array {
		return array_map(
			'intval',
			get_posts(
				[
					'post_type'      => Games_Collector::POST_TYPE,
					'post_status'    => array_keys( get_post_stati() ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
				]
			)
		);
	}

	/**
	 * Option rows the writer's locks leave.
	 */
	private function lock_rows(): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", 'pkiw\_once\_%' ) );
	}

	/**
	 * Assert a closed gate: an error with a reason, and nothing written.
	 *
	 * @param mixed  $result Writer result.
	 * @param string $code   Expected error code.
	 */
	private function assert_refused( $result, string $code ): void {
		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertNotSame( '', $result->get_error_message(), 'A closed gate returns a reason the caller can show.' );
		$this->assertSame( [], $this->catalog(), 'A closed gate writes no catalog record.' );
		$this->assertSame( 0, $this->lock_rows(), 'A closed gate writes no option row.' );
	}

	public function test_the_setting_is_off_by_default(): void {
		remove_all_filters( 'pkiw_feature_flag_' . Games_Collector_Writer::FLAG );
		delete_option( 'pkiw_feature_flags' );

		$this->assertFalse( Feature_Flags::is_enabled( Games_Collector_Writer::FLAG ) );
		$this->assert_refused( Games_Collector_Writer::create_draft( $this->w1() ), 'pkiw_catalog_writes_off' );
	}

	public function test_the_setting_turns_on_through_the_feature_flags_option(): void {
		remove_all_filters( 'pkiw_feature_flag_' . Games_Collector_Writer::FLAG );
		update_option( 'pkiw_feature_flags', [ Games_Collector_Writer::FLAG => true ] );

		$this->assertSame( 'created', Games_Collector_Writer::create_draft( $this->w1() )['status'] );
	}

	public function test_a_closed_setting_writes_nothing(): void {
		add_filter( 'pkiw_feature_flag_' . Games_Collector_Writer::FLAG, '__return_false', 20 );

		$this->assert_refused( Games_Collector_Writer::create_draft( $this->w1() ), 'pkiw_catalog_writes_off' );
	}

	public function test_an_inactive_games_collector_writes_nothing(): void {
		add_filter( 'pkiw_games_collector_active', '__return_false', 20 );

		$this->assert_refused( Games_Collector_Writer::create_draft( $this->w1() ), 'pkiw_catalog_unsupported' );
	}

	/**
	 * D1: exact match on 2.0.0 only.
	 *
	 * @return array<string, array{string}>
	 */
	public function unsupported_versions(): array {
		return [
			'patch'  => [ '2.0.1' ],
			'minor'  => [ '2.1.0' ],
			'older'  => [ '1.9.9' ],
			'short'  => [ '2.0' ],
			'suffix' => [ '2.0.0-beta' ],
			'none'   => [ '' ],
		];
	}

	/**
	 * @dataProvider unsupported_versions
	 *
	 * @param string $version Reported version.
	 */
	public function test_an_unsupported_version_writes_nothing( string $version ): void {
		add_filter( 'pkiw_games_collector_version', fn() => $version, 20 );

		$this->assert_refused( Games_Collector_Writer::create_draft( $this->w1() ), 'pkiw_catalog_unsupported' );
	}

	public function test_a_missing_post_type_writes_nothing_even_with_the_version_check_passing(): void {
		// GC_VERSION is defined before Games Collector checks its post-type
		// library loaded, so the version gate can pass with no gc_game.
		unregister_post_type( Games_Collector::POST_TYPE );
		$this->assertTrue( Games_Collector::is_supported_version() );

		$result = Games_Collector_Writer::create_draft( $this->w1() );

		$this->assertWPError( $result );
		$this->assertSame( 'pkiw_catalog_type_missing', $result->get_error_code() );
		$this->assertNotSame( '', $result->get_error_message() );
		$this->assertSame( 0, $this->lock_rows() );
		global $wpdb;
		$this->assertSame( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", Games_Collector::POST_TYPE ) ) );
	}

	public function test_a_subscriber_is_refused_on_capability(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		$result = Games_Collector_Writer::create_draft( $this->w1() );

		$this->assert_refused( $result, 'pkiw_catalog_forbidden' );
		$this->assertSame( 403, $result->get_error_data()['status'] );
	}

	public function test_a_visitor_is_refused_on_capability(): void {
		wp_set_current_user( 0 );

		$this->assert_refused( Games_Collector_Writer::create_draft( $this->w1() ), 'pkiw_catalog_forbidden' );
	}

	public function test_the_capability_resolves_from_the_post_type_at_runtime(): void {
		// D2: gc_game sets no capability_type, so create_posts is
		// edit_posts and a contributor passes, as on Games Collector's screen.
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'contributor' ] ) );

		$this->assertSame( 'created', Games_Collector_Writer::create_draft( $this->w1() )['status'] );
	}

	public function test_the_gate_reports_open_when_every_gate_passes(): void {
		$this->assertNull( Games_Collector_Writer::gate() );
	}

	public function test_fx_w1_writes_one_draft_and_only_the_six_keys(): void {
		$inserts = 0;
		add_action(
			'save_post_' . Games_Collector::POST_TYPE,
			function () use ( &$inserts ) {
				++$inserts;
			}
		);

		$result = Games_Collector_Writer::create_draft( $this->w1() );

		$this->assertSame( 'created', $result['status'] );
		$this->assertSame( [ $result['post_id'] ], $this->catalog() );
		$this->assertSame( 1, $inserts, 'One wp_insert_post call.' );

		$post = get_post( $result['post_id'] );
		$this->assertSame( Games_Collector::POST_TYPE, $post->post_type );
		$this->assertSame( 'draft', $post->post_status );
		$this->assertSame( 'Harbor Lights', $post->post_title );
		$this->assertSame( get_current_user_id(), (int) $post->post_author );

		$meta = get_post_meta( $result['post_id'] );
		ksort( $meta );
		$this->assertSame( self::SIX, array_keys( $meta ), 'Only the six importer keys, no other meta.' );
		$this->assertSame(
			[
				'_gc_age'         => [ '10' ],
				'_gc_bgg_id'      => [ '9000001' ],
				'_gc_link'        => [ 'https://www.boardgamegeek.com/boardgame/9000001/' ],
				'_gc_max_players' => [ '4' ],
				'_gc_min_players' => [ '2' ],
				'_gc_time'        => [ '45-60' ],
			],
			$meta
		);

		$this->assertSame( [], wp_get_object_terms( $result['post_id'], 'gc_attribute' ), 'No gc_attribute terms.' );
		$this->assertSame( 0, (int) get_post_thumbnail_id( $result['post_id'] ), 'No featured image.' );
		$this->assertSame( [], get_children( [ 'post_parent' => $result['post_id'] ] ), 'No attachments.' );
	}

	public function test_fx_w2_one_play_time_is_written_once(): void {
		$result = Games_Collector_Writer::create_draft( $this->w2() );

		$this->assertSame( '90', get_post_meta( $result['post_id'], '_gc_time', true ) );
	}

	public function test_fx_w3_an_expansion_keeps_games_collectors_boardgame_link(): void {
		$result = Games_Collector_Writer::create_draft( $this->w3() );

		$this->assertSame( 'created', $result['status'] );
		$this->assertSame( 'Harbor Lights: Storm Season', get_post( $result['post_id'] )->post_title );
		$this->assertSame( '9000003', get_post_meta( $result['post_id'], '_gc_bgg_id', true ) );
		$this->assertSame( 'https://www.boardgamegeek.com/boardgame/9000003/', get_post_meta( $result['post_id'], '_gc_link', true ) );
	}

	public function test_fx_w4_a_standalone_expansion_gets_its_own_record(): void {
		$this->record( 'Harbor Lights', 'publish', '9000001' );

		$result = Games_Collector_Writer::create_draft( $this->w4() );

		$this->assertSame( 'created', $result['status'], 'The base game\'s record is a different work.' );
		$this->assertSame( '9000004', get_post_meta( $result['post_id'], '_gc_bgg_id', true ) );
		$this->assertSame( '30-45', get_post_meta( $result['post_id'], '_gc_time', true ) );
	}

	public function test_fx_k1_a_retry_returns_the_first_draft(): void {
		$first = Games_Collector_Writer::create_draft( $this->w4() );
		$retry = Games_Collector_Writer::create_draft( $this->w4() );

		$this->assertSame( 'created', $first['status'] );
		$this->assertSame( 'existing', $retry['status'] );
		$this->assertSame( $first['post_id'], $retry['post_id'] );
		$this->assertSame( [ $first['post_id'] ], $this->catalog(), 'The retry writes nothing.' );
	}

	public function test_a_retry_keyed_by_a_source_activity_id_returns_the_first_draft(): void {
		$activity = (string) self::factory()->post->create();

		$first = Games_Collector_Writer::create_draft( $this->w4( $activity ) );
		$retry = Games_Collector_Writer::create_draft( $this->w4( $activity ) );

		$this->assertSame( $first['post_id'], $retry['post_id'] );
		$this->assertCount( 1, $this->catalog() );
	}

	public function test_a_retry_returns_the_first_draft_after_the_user_edits_it(): void {
		$first = Games_Collector_Writer::create_draft( $this->w4() );
		wp_update_post(
			[
				'ID'          => $first['post_id'],
				'post_title'  => 'Lone Keeper (shelf 2)',
				'post_status' => 'publish',
			]
		);

		$this->assertSame( $first['post_id'], Games_Collector_Writer::create_draft( $this->w4() )['post_id'] );
		$this->assertCount( 1, $this->catalog() );
	}

	public function test_a_retry_after_the_first_draft_is_deleted_creates_one_again(): void {
		$first = Games_Collector_Writer::create_draft( $this->w4() );
		wp_delete_post( $first['post_id'], true );

		$again = Games_Collector_Writer::create_draft( $this->w4() );

		$this->assertSame( 'created', $again['status'] );
		$this->assertNotSame( $first['post_id'], $again['post_id'] );
		$this->assertSame( [ $again['post_id'] ], $this->catalog() );
	}

	public function test_fx_k2_an_existing_record_is_returned_and_nothing_is_written(): void {
		$c3 = $this->record( 'Harbor Lights', 'publish', '9000002' );

		$result = Games_Collector_Writer::create_draft( $this->w2() );

		$this->assertSame( 'match', $result['status'] );
		$this->assertSame( $c3, $result['post_id'] );
		$this->assertSame( [ $c3 ], $this->catalog() );
		$this->assertSame( 0, $this->lock_rows(), 'A match writes no option row.' );
	}

	public function test_fx_k2_a_confirmed_new_copy_is_written_once_and_a_double_confirm_returns_it(): void {
		$c3 = $this->record( 'Harbor Lights', 'publish', '9000002' );
		$this->assertSame( 'match', Games_Collector_Writer::create_draft( $this->w2() )['status'] );

		$confirm = Games_Collector_Writer::create_draft( $this->w2( self::UUID_2, true ) );
		$double  = Games_Collector_Writer::create_draft( $this->w2( self::UUID_2, true ) );

		$this->assertSame( 'created', $confirm['status'] );
		$this->assertNotSame( $c3, $confirm['post_id'] );
		$this->assertSame( 'existing', $double['status'] );
		$this->assertSame( $confirm['post_id'], $double['post_id'] );
		$this->assertSame( [ $c3, $confirm['post_id'] ], $this->catalog(), 'Two copies: two posts, same work (D4).' );
		$this->assertSame( '9000002', get_post_meta( $confirm['post_id'], '_gc_bgg_id', true ) );
	}

	public function test_fx_c4_a_draft_record_with_the_same_bgg_id_is_returned(): void {
		$c4 = $this->record( 'Harbor Lights: Storm Season', 'draft', '9000003' );

		$result = Games_Collector_Writer::create_draft( $this->w3() );

		$this->assertSame( 'match', $result['status'] );
		$this->assertSame( $c4, $result['post_id'] );
		$this->assertSame( [ $c4 ], $this->catalog() );
	}

	/**
	 * D4: any status.
	 *
	 * @return array<string, array{string}>
	 */
	public function record_statuses(): array {
		return [
			'pending' => [ 'pending' ],
			'private' => [ 'private' ],
			'future'  => [ 'future' ],
			'trash'   => [ 'trash' ],
		];
	}

	/**
	 * @dataProvider record_statuses
	 *
	 * @param string $status Record status.
	 */
	public function test_a_record_in_any_status_is_returned( string $status ): void {
		global $wpdb;
		$id = $this->record( 'Harbor Lights', 'publish', '9000001' );
		$wpdb->update( $wpdb->posts, [ 'post_status' => $status ], [ 'ID' => $id ] );
		clean_post_cache( $id );
		$this->assertSame( $status, get_post_status( $id ) );

		$result = Games_Collector_Writer::create_draft( $this->w1() );

		$this->assertSame( 'match', $result['status'] );
		$this->assertSame( $id, $result['post_id'] );
		$this->assertSame( [ $id ], $this->catalog() );
	}

	public function test_fx_c3_the_same_title_with_another_bgg_id_is_a_separate_record(): void {
		$c3 = $this->record( 'Harbor Lights', 'publish', '9000002' );

		$result = Games_Collector_Writer::create_draft( $this->w1() );

		$this->assertSame( 'created', $result['status'], 'No title-only duplicate check.' );
		$this->assertSame( [ $c3, $result['post_id'] ], $this->catalog() );
		$this->assertSame( 'Harbor Lights', get_post( $result['post_id'] )->post_title );
	}

	public function test_another_activity_for_the_same_work_is_matched_not_written(): void {
		$first  = Games_Collector_Writer::create_draft( $this->w1( self::UUID_K1 ) );
		$second = Games_Collector_Writer::create_draft( $this->w1( self::UUID_2 ) );

		$this->assertSame( 'match', $second['status'] );
		$this->assertSame( $first['post_id'], $second['post_id'] );
		$this->assertCount( 1, $this->catalog() );
	}

	public function test_fx_w5_an_rpggeek_item_is_never_cited_as_a_board_game(): void {
		$result = Games_Collector_Writer::create_draft(
			[
				'source'   => self::UUID_2,
				'game_ref' => [
					'ids'            => [ [ 'provider' => 'rpggeek', 'type' => 'rpgitem', 'id' => '9000005' ] ],
					'classification' => 'rpg',
					'snapshot'       => [ 'title' => 'Lantern Wardens Core Rulebook' ],
				],
				'facts'    => [ 'min_players' => 2, 'max_players' => 6, 'age' => 14 ],
			]
		);

		$this->assertSame( 'created', $result['status'] );
		$this->assertSame( '', get_post_meta( $result['post_id'], '_gc_bgg_id', true ) );
		$this->assertSame( '', get_post_meta( $result['post_id'], '_gc_link', true ) );
		$this->assertSame( [ '_gc_age', '_gc_max_players', '_gc_min_players' ], $this->sorted_keys( $result['post_id'] ) );
	}

	public function test_a_game_without_ids_is_keyed_by_its_normalized_title(): void {
		$request = [
			'source'   => self::UUID_2,
			'game_ref' => [
				'ids'            => [],
				'classification' => 'dice',
				'match'          => 'selected',
				'snapshot'       => [ 'title' => 'Kitchen Table Dice' ],
			],
		];

		$first = Games_Collector_Writer::create_draft( $request );
		$request['game_ref']['snapshot']['title'] = '  kitchen   TABLE dice ';
		$retry = Games_Collector_Writer::create_draft( $request );

		$this->assertSame( 'created', $first['status'] );
		$this->assertSame( 'existing', $retry['status'] );
		$this->assertSame( $first['post_id'], $retry['post_id'] );
		$this->assertSame( [], get_post_meta( $first['post_id'] ), 'No facts, no BGG ID: no meta.' );
	}

	public function test_an_explicit_title_wins_over_the_snapshot(): void {
		$request          = $this->w1();
		$request['title'] = 'Harbor Lights (1998)';

		$result = Games_Collector_Writer::create_draft( $request );

		$this->assertSame( 'Harbor Lights (1998)', get_post( $result['post_id'] )->post_title );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public function bad_sources(): array {
		return [
			'missing'  => [ null ],
			'empty'    => [ '' ],
			'zero'     => [ 0 ],
			'negative' => [ -4 ],
			'word'     => [ 'retry' ],
			'uuid-ish' => [ '00000000-0000-4000-8000-00000000000z' ],
		];
	}

	/**
	 * @dataProvider bad_sources
	 *
	 * @param mixed $source Source.
	 */
	public function test_a_request_without_a_valid_source_writes_nothing( $source ): void {
		$request           = $this->w1();
		$request['source'] = $source;

		$this->assert_refused( Games_Collector_Writer::create_draft( $request ), 'pkiw_catalog_invalid_source' );
	}

	public function test_a_request_without_a_title_writes_nothing(): void {
		$request = $this->w1();
		unset( $request['game_ref']['snapshot'] );

		$this->assert_refused( Games_Collector_Writer::create_draft( $request ), 'pkiw_catalog_no_title' );
	}

	public function test_a_held_key_returns_busy_and_writes_nothing(): void {
		$token = Write_Once::claim( Games_Collector_Writer::key( self::UUID_K1, 'bgg:boardgameexpansion:9000004' ), '__return_true' );
		$this->assertIsString( $token );

		$result = Games_Collector_Writer::create_draft( $this->w4() );

		$this->assertWPError( $result );
		$this->assertSame( 'pkiw_catalog_busy', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertSame( [], $this->catalog() );
	}

	public function test_a_held_work_lock_returns_busy_for_another_source(): void {
		$token = Write_Once::claim( Games_Collector_Writer::work_lock( 'bgg:9000001' ), '__return_true' );
		$this->assertIsString( $token );

		$result = Games_Collector_Writer::create_draft( $this->w1() );

		$this->assertWPError( $result );
		$this->assertSame( 'pkiw_catalog_busy', $result->get_error_code() );
		$this->assertSame( [], $this->catalog() );
		$this->assertSame( 1, $this->lock_rows(), 'The refused call releases its own key.' );
	}

	/**
	 * Review P3-3 on #652: duplicate matching reads the first BGG ID, so the
	 * work lock must too. Two requests for one game whose refs list their
	 * IDs in different orders run at once: the second starts while the first
	 * is inside wp_insert_post, before `_gc_bgg_id` is stored, so only the
	 * shared lock stops a second record.
	 */
	public function test_refs_listing_ids_in_another_order_share_the_bgg_work_lock(): void {
		$bgg  = [ 'provider' => 'bgg', 'type' => 'boardgame', 'id' => '9000001' ];
		$igdb = [ 'provider' => 'igdb', 'type' => 'game', 'id' => '9000011' ];

		$first                    = $this->w1( self::UUID_K1 );
		$first['game_ref']['ids'] = [ $igdb, $bgg ];
		$second                   = $this->w1( self::UUID_2 );
		$second['game_ref']['ids'] = [ $bgg, $igdb ];

		$inner = null;
		add_action(
			'wp_insert_post',
			function ( $post_id, $post ) use ( &$inner, $second ) {
				if ( null === $inner && Games_Collector::POST_TYPE === $post->post_type ) {
					$inner = Games_Collector_Writer::create_draft( $second );
				}
			},
			10,
			2
		);

		$outer = Games_Collector_Writer::create_draft( $first );

		$this->assertSame( 'created', $outer['status'] ?? null );
		$this->assertWPError( $inner, 'The second request must wait for the first, which holds the BGG ID\'s work lock.' );
		$this->assertSame( 'pkiw_catalog_busy', $inner->get_error_code() );
		$this->assertSame( [ $outer['post_id'] ], $this->catalog(), 'One game, one record.' );

		$retry = Games_Collector_Writer::create_draft( $second );
		$this->assertSame( 'match', $retry['status'] ?? null, 'Once the first write settles, the second request matches it (D4).' );
		$this->assertSame( $outer['post_id'], $retry['post_id'] );
	}

	public function test_a_stale_key_is_taken_over(): void {
		global $wpdb;
		$key = Games_Collector_Writer::key( self::UUID_K1, 'bgg:boardgameexpansion:9000004' );
		$this->assertIsString( Write_Once::claim( $key, '__return_true' ) );
		$wpdb->update( $wpdb->options, [ 'option_value' => 'pending:' . ( time() - 600 ) . ':x' ], [ 'option_name' => Write_Once::option_name( $key ) ] );

		$this->assertSame( 'created', Games_Collector_Writer::create_draft( $this->w4() )['status'] );
	}

	/** SEC-03: direct writer calls enforce edit_post on numeric source post IDs. */
	public function test_a_contributor_cannot_key_a_catalog_draft_on_someone_elses_post(): void {
		$editor_post = self::factory()->post->create(
			[
				'post_author' => get_current_user_id(),
				'post_status' => 'publish',
			]
		);

		$contributor = self::factory()->user->create( [ 'role' => 'contributor' ] );
		wp_set_current_user( $contributor );
		$this->assertFalse( current_user_can( 'edit_post', $editor_post ) );

		foreach ( [ $editor_post, (string) $editor_post, 99999999 ] as $source ) {
			$request           = $this->w1();
			$request['source'] = $source;
			$result            = Games_Collector_Writer::create_draft( $request );

			$this->assert_refused( $result, 'pkiw_catalog_source_forbidden' );
			$this->assertSame( 403, $result->get_error_data()['status'] );
		}

		$own_draft = self::factory()->post->create(
			[
				'post_author' => $contributor,
				'post_status' => 'draft',
			]
		);
		$own_req           = $this->w1();
		$own_req['source'] = $own_draft;
		$this->assertSame( 'created', Games_Collector_Writer::create_draft( $own_req )['status'] );
	}

	/**
	 * Meta keys on a post, sorted.
	 *
	 * @param int $id Post ID.
	 * @return string[]
	 */
	private function sorted_keys( int $id ): array {
		$keys = array_keys( get_post_meta( $id ) );
		sort( $keys );

		return $keys;
	}
}
