<?php
/**
 * The Games Collector integration: local lookup source, game_ref
 * visibility in REST, and the version check.
 *
 * Fixtures FX-W1, FX-W2, FX-C1 to FX-C6 and FX-A10 come from the Games
 * Collector contract (§9). Every provider ID is synthetic (9000001 up).
 * Games Collector isn't installed: a stand-in `gc_game` post type with
 * the same public flags takes its place, and no Games Collector code is
 * loaded or copied. A `pre_http_request` guard fails any outbound request.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Game_Ref;
use PKIW\Integrations\Games_Collector;
use PKIW\REST_API;
use PKIW\Taxonomy;

/**
 * Covers \PKIW\Integrations\Games_Collector and the `/lookup/game` hooks
 * it uses.
 *
 * @group integration
 */
final class GamesCollectorIntegrationTest extends WP_UnitTestCase {

	private const ROUTE = '/' . REST_API::REST_NAMESPACE . '/lookup/game';

	/**
	 * URLs an outbound request tried to reach.
	 *
	 * @var string[]
	 */
	private array $requests = [];

	/**
	 * Fixture catalog record IDs, FX-C1 to FX-C6.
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
		delete_option( 'pkiw_api_credentials' );
		$this->register_stand_in();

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

		$GLOBALS['wp_rest_server'] = null;
	}

	public function tear_down(): void {
		$this->assertSame( [], $this->requests, 'No test may send a provider request.' );
		wp_set_current_user( 0 );
		if ( post_type_exists( Games_Collector::POST_TYPE ) ) {
			unregister_post_type( Games_Collector::POST_TYPE );
		}
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * Register a stand-in for Games Collector's catalog post type: not
	 * public, not publicly queryable, in REST. Registers only the type.
	 */
	private function register_stand_in(): void {
		register_post_type(
			Games_Collector::POST_TYPE,
			[
				'label'              => 'Games',
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_in_rest'       => true,
				'rest_base'          => 'games',
				'supports'           => [ 'title', 'thumbnail' ],
			]
		);
	}

	/**
	 * Load the integration as Games Collector's presence would.
	 */
	private function activate(): void {
		add_filter( 'pkiw_games_collector_active', '__return_true' );
		$this->assertTrue( Games_Collector::maybe_register() );
		$GLOBALS['wp_rest_server'] = null;
	}

	/**
	 * A catalog record with the six `_gc_` keys Games Collector's importer
	 * writes, as stored test data.
	 *
	 * @param string               $title  Title.
	 * @param string               $status Post status.
	 * @param array<string, mixed> $meta   `_gc_` meta.
	 * @param string               $pass   Post password.
	 */
	private function record( string $title, string $status, array $meta, string $pass = '' ): int {
		$id = self::factory()->post->create(
			[
				'post_type'     => Games_Collector::POST_TYPE,
				'post_title'    => $title,
				'post_status'   => $status,
				'post_password' => $pass,
			]
		);
		foreach ( $meta as $key => $value ) {
			add_post_meta( $id, $key, $value );
		}

		return $id;
	}

	/**
	 * The `_gc_` values Games Collector's importer would write.
	 */
	private function gc_meta( string $bgg_id, int $min, int $max, int $age, string $time ): array {
		return [
			'_gc_min_players' => $min,
			'_gc_max_players' => $max,
			'_gc_age'         => $age,
			'_gc_link'        => sprintf( 'https://www.boardgamegeek.com/boardgame/%d/', $bgg_id ),
			'_gc_bgg_id'      => $bgg_id,
			'_gc_time'        => $time,
		];
	}

	/**
	 * FX-C1 to FX-C6.
	 */
	private function fixtures(): void {
		$this->c['C1'] = $this->record( 'Harbor Lights', 'publish', $this->gc_meta( '9000001', 2, 4, 10, '45-60' ) );
		$this->c['C2'] = $this->record( 'Harbor Lights', 'publish', $this->gc_meta( '9000001', 2, 4, 10, '45-60' ) );
		$this->c['C3'] = $this->record( 'Harbor Lights', 'publish', $this->gc_meta( '9000002', 1, 5, 12, '90' ) );
		$this->c['C4'] = $this->record( 'Harbor Lights: Storm Season', 'draft', $this->gc_meta( '9000003', 2, 4, 10, '45-60' ) );
		$this->c['C5'] = $this->record( 'Lantern Wardens Core Rulebook', 'private', $this->gc_meta( '9000005', 1, 6, 14, '180' ) );
		$this->c['C6'] = $this->record(
			'Glasshouse Garden',
			'publish',
			[
				'_gc_bgg_id' => '9000010',
				'_gc_link'   => 'https://www.boardgamegeek.com/boardgame/9000010/',
			],
			'fixture-pass'
		);
	}

	/**
	 * A published play with a game_ref.
	 *
	 * @param array<string, mixed> $ref     game_ref.
	 * @param string               $status  Post status.
	 */
	private function play( array $ref, string $status = 'publish' ): int {
		$id = self::factory()->post->create(
			[
				'post_status'  => $status,
				'post_content' => 'Played tonight.',
			]
		);
		wp_set_object_terms( $id, 'play', Taxonomy::TAXONOMY );
		update_post_meta( $id, Game_Ref::META_KEY, $ref );

		return $id;
	}

	/**
	 * A game_ref for FX-W1, FX-W2 or FX-W5 linked to a catalog record.
	 */
	private function ref( string $id, string $title, string $year, ?int $record ): array {
		return [
			'ids'      => [ $id ],
			'catalog'  => null === $record ? null : [
				'plugin'  => 'games-collector',
				'post_id' => $record,
			],
			'snapshot' => [
				'title' => $title,
				'year'  => $year,
			],
			'match'    => 'selected',
		];
	}

	/**
	 * Dispatch a lookup.
	 *
	 * @param array<string, string> $params Query parameters.
	 */
	private function lookup( array $params ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', self::ROUTE );
		$request->set_query_params( $params );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Result IDs from a lookup response.
	 *
	 * @return int[]
	 */
	private function ids( WP_REST_Response $response ): array {
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );

		return array_map( static fn( array $row ): int => (int) $row['id'], $response->get_data() );
	}

	private function as_role( string $role ): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );
	}

	// Version check (D1).

	public function test_the_version_check_accepts_2_0_0_only(): void {
		add_filter( 'pkiw_games_collector_active', '__return_true' );

		foreach ( [ '2.0.0' => true, '2.0.1' => false, '2.1.0' => false, '1.9.9' => false, '2.0' => false, '2.0.0-beta' => false, '' => false ] as $version => $expected ) {
			$filter = static fn(): string => (string) $version;
			add_filter( 'pkiw_games_collector_version', $filter );
			$this->assertSame( $expected, Games_Collector::is_supported_version(), 'Version ' . $version );
			remove_filter( 'pkiw_games_collector_version', $filter );
		}
	}

	public function test_the_version_check_is_false_without_games_collector(): void {
		add_filter( 'pkiw_games_collector_version', static fn(): string => '2.0.0' );

		$this->assertFalse( Games_Collector::active() );
		$this->assertFalse( Games_Collector::is_supported_version() );
	}

	public function test_without_games_collector_no_version_is_reported(): void {
		$this->assertFalse( defined( 'GC_VERSION' ) );
		$this->assertSame( '', Games_Collector::version() );
	}

	// Inactive: nothing loads and /lookup/game answers as before.

	public function test_the_integration_does_not_load_without_games_collector(): void {
		$this->assertFalse( Games_Collector::active() );
		$this->assertFalse( Games_Collector::maybe_register() );
		$this->assertFalse( has_filter( 'pkiw_lookup_game_sources' ) );
		$this->assertFalse( has_filter( 'pkiw_lookup_game_pre' ) );
		$this->assertSame( [ 'bgg', 'rawg' ], REST_API::game_sources() );
	}

	public function test_lookup_answers_as_before_without_games_collector(): void {
		$this->fixtures();
		$this->as_role( 'editor' );

		$options = rest_get_server()->dispatch( new WP_REST_Request( 'OPTIONS', self::ROUTE ) );
		$this->assertSame( [ 'bgg', 'rawg' ], $options->get_data()['endpoints'][0]['args']['source']['enum'] );

		$cases = [
			'no query'           => [ [], 400, 'missing_params' ],
			'local source'       => [
				[
					'source' => 'local',
					'q'      => 'Harbor Lights',
				],
				400,
				'rest_invalid_param',
			],
			'local ID'           => [
				[
					'source' => 'local',
					'id'     => (string) $this->c['C1'],
				],
				400,
				'rest_invalid_param',
			],
			'default BGG search' => [ [ 'q' => 'Harbor Lights' ], 400, 'api_not_configured' ],
			'BGG ID'             => [
				[
					'source' => 'bgg',
					'id'     => '9000001',
				],
				400,
				'api_not_configured',
			],
			'RAWG search'        => [
				[
					'source' => 'rawg',
					'q'      => 'Night Ferry',
				],
				400,
				'api_not_configured',
			],
		];

		foreach ( $cases as $label => [ $params, $status, $code ] ) {
			$response = $this->lookup( $params );
			$this->assertSame( $status, $response->get_status(), $label );
			$this->assertSame( $code, $response->get_data()['code'] ?? null, $label );
			$this->assertStringNotContainsString( 'Harbor Lights', (string) wp_json_encode( $response->get_data() ), $label );
		}
	}

	// Active: the local source.

	public function test_games_collector_adds_the_local_source(): void {
		$this->activate();
		$this->as_role( 'editor' );

		$options = rest_get_server()->dispatch( new WP_REST_Request( 'OPTIONS', self::ROUTE ) );
		$this->assertSame( [ 'bgg', 'rawg', 'local' ], $options->get_data()['endpoints'][0]['args']['source']['enum'] );
	}

	public function test_same_title_records_are_listed_separately_with_year_and_provider(): void {
		$this->fixtures();
		$this->play( $this->ref( 'bgg:boardgame:9000001', 'Harbor Lights', '1998', $this->c['C1'] ) );
		$this->play( $this->ref( 'bgg:boardgame:9000002', 'Harbor Lights', '2021', $this->c['C3'] ) );
		$this->activate();
		$this->as_role( 'editor' );

		$response = $this->lookup(
			[
				'source' => 'local',
				'q'      => 'Harbor Lights',
			]
		);

		$this->assertSame( [ $this->c['C1'], $this->c['C2'], $this->c['C3'] ], $this->ids( $response ) );
		$rows = $response->get_data();
		$this->assertSame( [ 'Harbor Lights', 'Harbor Lights', 'Harbor Lights' ], array_column( $rows, 'title' ) );
		$this->assertSame( [ '1998', '', '2021' ], array_column( $rows, 'year' ) );
		$this->assertSame( [ 'bgg', 'bgg', 'bgg' ], array_column( $rows, 'provider' ) );
		$this->assertSame( [ '9000001', '9000001', '9000002' ], array_column( $rows, 'provider_id' ) );
		$this->assertSame( [ 'local', 'local', 'local' ], array_column( $rows, 'source' ) );
		$this->assertSame(
			[
				'plugin'  => 'games-collector',
				'post_id' => $this->c['C3'],
			],
			$rows[2]['catalog']
		);
	}

	public function test_a_year_from_a_private_activity_is_not_used(): void {
		$this->fixtures();
		$this->play( $this->ref( 'bgg:boardgame:9000002', 'Harbor Lights', '2021', $this->c['C3'] ), 'private' );
		$this->activate();
		$this->as_role( 'administrator' );

		$rows = $this->lookup(
			[
				'source' => 'local',
				'q'      => 'Harbor Lights',
			]
		)->get_data();

		$this->assertSame( [ '', '', '' ], array_column( $rows, 'year' ) );
	}

	public function test_a_published_record_is_found_by_id(): void {
		$this->fixtures();
		$this->activate();
		$this->as_role( 'editor' );

		$response = $this->lookup(
			[
				'source' => 'local',
				'id'     => (string) $this->c['C3'],
			]
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $this->c['C3'], $response->get_data()['id'] );
		$this->assertSame( '9000002', $response->get_data()['provider_id'] );
	}

	public function test_draft_private_protected_and_trashed_records_never_return(): void {
		$this->fixtures();
		$this->activate();
		// An administrator may read every one of them elsewhere; the lookup still leaves them out.
		$this->as_role( 'administrator' );

		foreach ( [ 'Storm Season', 'Lantern Wardens', 'Glasshouse Garden' ] as $title ) {
			$this->assertSame(
				[],
				$this->ids(
					$this->lookup(
						[
							'source' => 'local',
							'q'      => $title,
						]
					)
				),
				$title
			);
		}

		wp_trash_post( $this->c['C1'] );
		$this->assertSame(
			[ $this->c['C2'], $this->c['C3'] ],
			$this->ids(
				$this->lookup(
					[
						'source' => 'local',
						'q'      => 'Harbor Lights',
					]
				)
			)
		);

		$other = self::factory()->post->create( [ 'post_title' => 'Harbor Lights' ] );
		foreach ( [ 'C1', 'C4', 'C5', 'C6' ] as $key ) {
			$response = $this->lookup(
				[
					'source' => 'local',
					'id'     => (string) $this->c[ $key ],
				]
			);
			$this->assertSame( 404, $response->get_status(), $key );
			$this->assertSame( 'game_not_found', $response->get_data()['code'], $key );
		}
		foreach ( [ $other, 99999999 ] as $id ) {
			$response = $this->lookup(
				[
					'source' => 'local',
					'id'     => (string) $id,
				]
			);
			$this->assertSame( 404, $response->get_status(), (string) $id );
		}
	}

	public function test_a_record_the_user_may_not_read_is_left_out(): void {
		$this->fixtures();
		$this->activate();
		$this->as_role( 'editor' );
		$hidden = $this->c['C2'];
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap, $user_id, $args ) use ( $hidden ) {
				return ( 'read_post' === $cap && (int) ( $args[0] ?? 0 ) === $hidden ) ? [ 'do_not_allow' ] : $caps;
			},
			10,
			4
		);

		$this->assertSame(
			[ $this->c['C1'], $this->c['C3'] ],
			$this->ids(
				$this->lookup(
					[
						'source' => 'local',
						'q'      => 'Harbor Lights',
					]
				)
			)
		);
		$this->assertSame(
			404,
			$this->lookup(
				[
					'source' => 'local',
					'id'     => (string) $hidden,
				]
			)->get_status()
		);
	}

	public function test_a_user_without_edit_posts_is_refused(): void {
		$this->fixtures();
		$this->activate();
		$params = [
			'source' => 'local',
			'q'      => 'Harbor Lights',
		];

		$this->assertSame( 401, $this->lookup( $params )->get_status() );

		$this->as_role( 'subscriber' );
		$response = $this->lookup( $params );
		$this->assertSame( 403, $response->get_status() );
		$this->assertStringNotContainsString( 'Harbor Lights', (string) wp_json_encode( $response->get_data() ) );

		$this->as_role( 'contributor' );
		$this->assertSame( 200, $this->lookup( $params )->get_status() );
	}

	public function test_other_sources_still_answer_through_their_own_path(): void {
		$this->fixtures();
		$this->activate();
		$this->as_role( 'editor' );

		$response = $this->lookup( [ 'q' => 'Harbor Lights' ] );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'api_not_configured', $response->get_data()['code'] );
	}

	// FX-A10: game_ref.catalog in public REST.

	/**
	 * GET a post through REST as the current user.
	 *
	 * @param int    $id      Post ID.
	 * @param string $context REST context.
	 * @return array<string, mixed>
	 */
	private function rest_ref( int $id, string $context = 'view' ): array {
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $id );
		$request->set_param( 'context', $context );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$data = $response->get_data();
		$this->assertArrayHasKey( Game_Ref::META_KEY, $data['meta'] );

		return $data['meta'][ Game_Ref::META_KEY ];
	}

	public function test_fx_a10_anonymous_rest_hides_a_private_linked_record(): void {
		$this->fixtures();
		$play = $this->play( $this->ref( 'rpggeek:rpgitem:9000005', 'Lantern Wardens Core Rulebook', '', $this->c['C5'] ) );

		$ref = $this->rest_ref( $play );

		$this->assertNull( $ref['catalog'] );
		$this->assertSame( 'Lantern Wardens Core Rulebook', $ref['snapshot']['title'] );
		$this->assertSame( 'rpggeek', $ref['ids'][0]['provider'] );
		$this->assertSame( $this->c['C5'], get_post_meta( $play, Game_Ref::META_KEY, true )['catalog']['post_id'], 'The stored reference stays.' );
	}

	public function test_anonymous_rest_hides_draft_protected_and_trashed_linked_records(): void {
		$this->fixtures();
		wp_trash_post( $this->c['C1'] );

		foreach ( [ 'C4', 'C6', 'C1' ] as $key ) {
			$play = $this->play( $this->ref( 'bgg:boardgame:9000001', 'Harbor Lights', '1998', $this->c[ $key ] ) );
			$this->assertNull( $this->rest_ref( $play )['catalog'], $key );
		}
	}

	/** Anonymous REST hides even a published record's link: is_public_record() never reaches the REST filter. */
	public function test_anonymous_rest_hides_a_published_linked_record(): void {
		$this->fixtures();
		$play = $this->play( $this->ref( 'bgg:boardgame:9000001', 'Harbor Lights', '1998', $this->c['C1'] ) );

		$this->assertSame( 0, get_current_user_id() );
		$this->assertTrue( Games_Collector::is_public_record( get_post( $this->c['C1'] ) ) );
		$this->assertNull( $this->rest_ref( $play )['catalog'] );
	}

	public function test_a_reader_who_can_read_a_published_record_keeps_the_reference(): void {
		$this->fixtures();
		$play = $this->play( $this->ref( 'bgg:boardgame:9000001', 'Harbor Lights', '1998', $this->c['C1'] ) );
		$this->as_role( 'subscriber' );

		$this->assertSame(
			[
				'plugin'  => 'games-collector',
				'post_id' => $this->c['C1'],
			],
			$this->rest_ref( $play )['catalog']
		);
	}

	public function test_a_logged_in_reader_still_cannot_see_a_private_linked_record(): void {
		$this->fixtures();
		$play = $this->play( $this->ref( 'rpggeek:rpgitem:9000005', 'Lantern Wardens Core Rulebook', '', $this->c['C5'] ) );
		$this->as_role( 'subscriber' );

		$this->assertNull( $this->rest_ref( $play )['catalog'] );
	}

	public function test_the_reference_is_hidden_when_games_collector_is_off(): void {
		$this->fixtures();
		$play = $this->play( $this->ref( 'bgg:boardgame:9000001', 'Harbor Lights', '1998', $this->c['C1'] ) );
		unregister_post_type( Games_Collector::POST_TYPE );
		$this->as_role( 'subscriber' );

		$this->assertNull( $this->rest_ref( $play )['catalog'] );
	}

	public function test_the_editor_context_keeps_the_reference_so_a_save_keeps_it(): void {
		$this->fixtures();
		$this->as_role( 'editor' );
		$play = $this->play( $this->ref( 'rpggeek:rpgitem:9000005', 'Lantern Wardens Core Rulebook', '', $this->c['C5'] ) );

		$this->assertSame( $this->c['C5'], $this->rest_ref( $play, 'edit' )['catalog']['post_id'] );
	}

	public function test_edit_context_on_a_post_the_user_cannot_edit_still_hides_the_reference(): void {
		$this->fixtures();
		$play = $this->play( $this->ref( 'rpggeek:rpgitem:9000005', 'Lantern Wardens Core Rulebook', '', $this->c['C5'] ) );
		$this->as_role( 'contributor' );
		$this->assertFalse( current_user_can( 'edit_post', $play ) );

		// Core's posts controller refuses this itself; a custom controller might not.
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $play );
		$request->set_param( 'context', 'edit' );
		$response = new WP_REST_Response(
			[
				'id'   => $play,
				'meta' => [ Game_Ref::META_KEY => get_post_meta( $play, Game_Ref::META_KEY, true ) ],
			]
		);

		$filtered = Games_Collector::filter_rest_response( $response, get_post( $play ), $request );

		$this->assertNull( $filtered->get_data()['meta'][ Game_Ref::META_KEY ]['catalog'] );
	}
}
