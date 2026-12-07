<?php
/**
 * Game abilities: four reads over the Games Collector catalog and a
 * create-draft ability that wraps the catalog writer.
 *
 * Fixtures FX-W1 to FX-W5, FX-W11, FX-C1, FX-C3, FX-C5, FX-C6, FX-K1 and
 * FX-K2 come from the Games Collector contract (§9). Every provider ID is
 * synthetic (9000001 up). Games Collector isn't installed: a stand-in
 * `gc_game` post type takes its place, its version is filtered to 2.0.0,
 * and no Games Collector code is loaded or copied. A `pre_http_request`
 * guard fails any outbound request.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Abilities\Game_Abilities;
use PKIW\Abilities_Manager;
use PKIW\Integrations\Games_Collector;
use PKIW\Integrations\Games_Collector_Writer;

/**
 * Covers \PKIW\Abilities\Game_Abilities.
 *
 * @group integration
 * @group abilities
 */
final class GameAbilitiesTest extends WP_UnitTestCase {

	private const UUID_K1 = '00000000-0000-4000-8000-000000000001';
	private const UUID_2  = '00000000-0000-4000-8000-000000000002';

	private const SEARCH  = 'post-kinds/search-games';
	private const RESOLVE = 'post-kinds/resolve-game';
	private const LINK    = 'post-kinds/link-game';
	private const PREVIEW = 'post-kinds/preview-game';
	private const CREATE  = 'post-kinds/create-game-draft';

	private const READS = [ self::SEARCH, self::RESOLVE, self::LINK, self::PREVIEW ];

	private const ROLES = [ 'anonymous', 'subscriber', 'author', 'administrator' ];

	/**
	 * Expected permission per ability, in ROLES order, with the opt-in on.
	 * The reads need edit_posts, as `/lookup/game` does. Create-draft needs
	 * the gc_game type's create_posts, which is edit_posts for the stand-in
	 * type (D2).
	 */
	private const MATRIX = [
		//                       anon sub auth admin
		self::SEARCH  => [ 0, 0, 1, 1 ],
		self::RESOLVE => [ 0, 0, 1, 1 ],
		self::LINK    => [ 0, 0, 1, 1 ],
		self::PREVIEW => [ 0, 0, 1, 1 ],
		self::CREATE  => [ 0, 0, 1, 1 ],
	];

	/**
	 * URLs an outbound request tried to reach.
	 *
	 * @var string[]
	 */
	private array $requests = [];

	/** @var array<string, int> */
	private array $users = [];

	/** @var array<string, int> Fixture ID => post ID. */
	private array $records = [];

	public function set_up(): void {
		parent::set_up();
		$this->assertTrue( function_exists( 'wp_get_ability' ), 'The Abilities API must load; these tests never skip.' );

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

		add_filter( 'pkiw_games_collector_active', '__return_true' );
		add_filter( 'pkiw_games_collector_version', fn() => '2.0.0' );
		add_filter( 'pkiw_feature_flag_' . Games_Collector_Writer::FLAG, '__return_true' );
		$this->reset_abilities_registry();

		$this->users = [ 'anonymous' => 0 ];
		foreach ( array_slice( self::ROLES, 1 ) as $role ) {
			$this->users[ $role ] = self::factory()->user->create( [ 'role' => $role ] );
		}

		$this->records = [
			'FX-C1' => $this->record( 'Harbor Lights', 'publish', '9000001' ),
			'FX-C3' => $this->record( 'Harbor Lights', 'publish', '9000002' ),
			'FX-C5' => $this->record( 'Lantern Wardens Core Rulebook', 'private', '9000005' ),
			'FX-C6' => $this->record( 'Glasshouse Garden', 'publish', '9000010', 'fixture-pass' ),
		];
		$cover = self::factory()->attachment->create_object(
			[
				'file'           => 'fx-c6-cover.jpg',
				'post_parent'    => $this->records['FX-C6'],
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Glasshouse Garden cover',
			]
		);
		update_post_meta( $this->records['FX-C6'], '_thumbnail_id', $cover );

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$this->assertSame( [], $this->requests, 'No test may send a provider request.' );
		$wp_rest_server = null;
		wp_set_current_user( 0 );
		if ( post_type_exists( Games_Collector::POST_TYPE ) ) {
			unregister_post_type( Games_Collector::POST_TYPE );
		}
		parent::tear_down();
		// Hooks are restored now, so the next registry build sees Games Collector inactive again.
		$this->reset_abilities_registry();
	}

	/**
	 * Discard the abilities registry so the next call rebuilds it from the
	 * current filters.
	 */
	private function reset_abilities_registry(): void {
		$property = new ReflectionProperty( WP_Abilities_Registry::class, 'instance' );
		$property->setValue( null, null );
	}

	/**
	 * A catalog record as Games Collector's importer leaves one.
	 *
	 * @param string $title    Title.
	 * @param string $status   Post status.
	 * @param string $bgg_id   `_gc_bgg_id`.
	 * @param string $password Post password.
	 */
	private function record( string $title, string $status, string $bgg_id, string $password = '' ): int {
		$id = self::factory()->post->create(
			[
				'post_type'     => Games_Collector::POST_TYPE,
				'post_title'    => $title,
				'post_status'   => $status,
				'post_password' => $password,
			]
		);
		add_post_meta( $id, '_gc_min_players', 2 );
		add_post_meta( $id, '_gc_max_players', 4 );
		add_post_meta( $id, '_gc_age', 10 );
		add_post_meta( $id, '_gc_link', sprintf( 'https://www.boardgamegeek.com/boardgame/%d/', $bgg_id ) );
		add_post_meta( $id, '_gc_bgg_id', $bgg_id );
		add_post_meta( $id, '_gc_time', '45-60' );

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
	 * Valid input for each ability, aimed at the public record FX-C1.
	 *
	 * @param string $name Ability name.
	 * @return array<string, mixed>
	 */
	private function input( string $name ): array {
		return match ( $name ) {
			self::SEARCH  => [ 'query' => 'Harbor' ],
			self::RESOLVE => [ 'ref' => 'bgg:boardgame:9000001' ],
			self::LINK, self::PREVIEW => [ 'catalog_post_id' => $this->records['FX-C1'] ],
			self::CREATE  => $this->w4( self::UUID_K1 ),
		};
	}

	/**
	 * FX-W4: Harbor Lights: Lone Keeper, a standalone expansion with no record.
	 *
	 * @param string $source Source.
	 * @return array<string, mixed>
	 */
	private function w4( string $source ): array {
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
	 * FX-W2: Harbor Lights (2021), held by FX-C3.
	 *
	 * @param bool $new_copy Whether the user confirmed a new copy.
	 * @return array<string, mixed>
	 */
	private function w2( bool $new_copy = false ): array {
		return [
			'source'   => self::UUID_2,
			'game_ref' => [
				'ids'      => [ [ 'provider' => 'bgg', 'type' => 'boardgame', 'id' => '9000002' ] ],
				'snapshot' => [ 'title' => 'Harbor Lights', 'year' => '2021' ],
			],
			'facts'    => [ 'min_players' => 1, 'max_players' => 5, 'age' => 12, 'min_time' => 90, 'max_time' => 90 ],
			'new_copy' => $new_copy,
		];
	}

	/**
	 * Run an ability as a role on the PHP channel.
	 *
	 * @param string               $name  Ability name.
	 * @param array<string, mixed> $input Input.
	 * @param string               $role  Role.
	 * @return mixed
	 */
	private function call_ability( string $name, array $input, string $role ) {
		wp_set_current_user( $this->users[ $role ] );
		$ability = wp_get_ability( $name );
		$this->assertNotNull( $ability, "{$name} is not registered." );

		return $ability->execute( $input );
	}

	/**
	 * Run an ability over the REST run endpoint.
	 *
	 * @param string               $name  Ability name.
	 * @param array<string, mixed> $input Input.
	 * @param string               $role  Role.
	 */
	private function rest( string $name, array $input, string $role ): WP_REST_Response {
		wp_set_current_user( $this->users[ $role ] );
		$readonly = in_array( $name, self::READS, true );
		$request  = new WP_REST_Request( $readonly ? 'GET' : 'POST', '/wp-abilities/v1/abilities/' . $name . '/run' );
		if ( $readonly ) {
			$request->set_query_params( [ 'input' => $input ] );
		} else {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( [ 'input' => $input ] ) );
		}

		return rest_ensure_response( rest_get_server()->dispatch( $request ) );
	}

	// ---------------------------------------------------------------------
	// Registration and MCP exposure.
	// ---------------------------------------------------------------------

	public function test_game_abilities_register_and_are_declared_while_games_collector_is_active(): void {
		foreach ( array_keys( self::MATRIX ) as $name ) {
			$this->assertNotNull( wp_get_ability( $name ), "{$name} is not registered." );
			$this->assertContains( $name, Abilities_Manager::get_ability_names() );
		}
		$this->assertSame( array_keys( self::MATRIX ), Game_Abilities::NAMES );
		$this->assertCount( 43, Abilities_Manager::get_ability_names(), 'The 38 base abilities plus five game abilities.' );
	}

	public function test_no_game_ability_registers_without_games_collector(): void {
		remove_all_filters( 'pkiw_games_collector_active' );
		$this->reset_abilities_registry();

		foreach ( array_keys( self::MATRIX ) as $name ) {
			// wp_has_ability(), not wp_get_ability(): the latter flags a missing name with _doing_it_wrong.
			$this->assertFalse( wp_has_ability( $name ), "{$name} registered without Games Collector." );
			$this->assertNotContains( $name, Abilities_Manager::get_ability_names() );
		}
		$this->assertCount( 38, Abilities_Manager::get_ability_names() );
	}

	public function test_reads_are_annotated_readonly_and_public_on_mcp(): void {
		foreach ( self::READS as $name ) {
			$meta = wp_get_ability( $name )->get_meta();
			$this->assertTrue( $meta['annotations']['readonly'] ?? null, "{$name} must be annotated readonly." );
			$this->assertTrue( $meta['show_in_rest'] ?? null );
			$this->assertTrue( $meta['mcp']['public'] ?? null, "{$name} is a read and stays on the MCP default server." );
			$this->assertContains( $name, Abilities_Manager::MCP_PUBLIC_ABILITIES );
		}
	}

	/**
	 * Acceptance 2: create-draft isn't exposed to MCP by default, with the
	 * mcp_integration flag on (the default, which hooks
	 * Abilities_Manager::filter_ability_args) or off (no filter, so only the
	 * registration meta counts). The car predicate below restates
	 * cr_mcp_closed_meta() in car-courtneyr-dev
	 * wp-content/mu-plugins/cr-mcp-exposure.php at main 3b368f48: an ability
	 * is a public write when it isn't annotated readonly, isn't on a plugin's
	 * MCP_PUBLIC_ABILITIES list, and carries mcp.public or public true.
	 */
	public function test_create_draft_is_never_public_on_mcp(): void {
		$this->assertSame( 10, has_filter( 'wp_register_ability_args', [ Abilities_Manager::class, 'filter_ability_args' ] ), 'Control: mcp_integration is on by default.' );

		foreach ( [ 'mcp_integration on', 'mcp_integration off' ] as $state ) {
			if ( 'mcp_integration off' === $state ) {
				remove_filter( 'wp_register_ability_args', [ Abilities_Manager::class, 'filter_ability_args' ] );
				$this->reset_abilities_registry();
			}

			$meta = wp_get_ability( self::CREATE )->get_meta();
			$this->assertFalse( $meta['mcp']['public'] ?? null, "{$state}: create-game-draft must carry an explicit mcp.public false." );
			$this->assertNotTrue( $meta['public'] ?? null, $state );
			$this->assertFalse( $meta['annotations']['readonly'] ?? null, $state );
			$this->assertNotContains( self::CREATE, Abilities_Manager::MCP_PUBLIC_ABILITIES );

			$car_public_write = true !== ( $meta['annotations']['readonly'] ?? null )
				&& ! in_array( self::CREATE, Abilities_Manager::MCP_PUBLIC_ABILITIES, true )
				&& ( true === ( $meta['mcp']['public'] ?? null ) || true === ( $meta['public'] ?? null ) );
			$this->assertFalse( $car_public_write, "{$state}: car's exposure check would count create-game-draft as a public MCP write." );
		}
	}

	/**
	 * The MCP default server lists four more public reads and one more
	 * non-public ability while Games Collector is active. car's
	 * mcp-expected-counts.txt pins post-kinds at 26 public and 12 not.
	 */
	public function test_mcp_counts_with_games_collector_active(): void {
		$public = [];
		foreach ( Abilities_Manager::get_ability_names() as $name ) {
			if ( true === ( wp_get_ability( $name )->get_meta()['mcp']['public'] ?? null ) ) {
				$public[] = $name;
			}
		}

		$this->assertCount( 30, $public );
		$this->assertCount( 13, array_diff( Abilities_Manager::get_ability_names(), $public ) );
	}

	// ---------------------------------------------------------------------
	// Acceptance 1: permission matrix.
	// ---------------------------------------------------------------------

	public function test_permission_matrix_on_the_php_channel(): void {
		$failures = [];
		foreach ( self::MATRIX as $name => $expected ) {
			$ability = wp_get_ability( $name );
			foreach ( self::ROLES as $i => $role ) {
				wp_set_current_user( $this->users[ $role ] );
				$actual = true === $ability->check_permissions( $this->input( $name ) ) ? 1 : 0;
				if ( $actual !== $expected[ $i ] ) {
					$failures[] = sprintf( '%s as %s: expected %s', $name, $role, $expected[ $i ] ? 'allow' : 'deny' );
				}
			}
		}
		$this->assertSame( [], $failures );
	}

	public function test_permission_matrix_on_the_rest_channel(): void {
		$failures = [];
		foreach ( self::MATRIX as $name => $expected ) {
			foreach ( self::ROLES as $i => $role ) {
				$code = $this->rest( $name, $this->input( $name ), $role )->get_status();
				$want = $expected[ $i ] ? 200 : ( 'anonymous' === $role ? 401 : 403 );
				if ( $code !== $want ) {
					$failures[] = sprintf( '%s as %s: expected %d, got %d', $name, $role, $want, $code );
				}
			}
		}
		$this->assertSame( [], $failures );
	}

	public function test_a_contributor_may_create_a_draft_like_games_collectors_own_screen(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'contributor' ] ) );

		$this->assertTrue( wp_get_ability( self::CREATE )->check_permissions( $this->input( self::CREATE ) ), 'D2: create_posts resolves to edit_posts for gc_game.' );
	}

	public function test_create_draft_is_denied_to_everyone_while_the_opt_in_is_off(): void {
		remove_all_filters( 'pkiw_feature_flag_' . Games_Collector_Writer::FLAG );
		delete_option( 'pkiw_feature_flags' );
		$before = $this->catalog();

		foreach ( self::ROLES as $role ) {
			wp_set_current_user( $this->users[ $role ] );
			$this->assertFalse( wp_get_ability( self::CREATE )->check_permissions( $this->input( self::CREATE ) ), "Opt-in off, {$role} passed." );

			$result = $this->call_ability( self::CREATE, $this->input( self::CREATE ), $role );
			$this->assertWPError( $result );
			$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );

			$this->assertSame( 'anonymous' === $role ? 401 : 403, $this->rest( self::CREATE, $this->input( self::CREATE ), $role )->get_status() );
		}

		$this->assertSame( $before, $this->catalog(), 'A closed opt-in writes no catalog record.' );
	}

	public function test_create_draft_is_denied_on_an_unsupported_games_collector(): void {
		remove_all_filters( 'pkiw_games_collector_version' );
		add_filter( 'pkiw_games_collector_version', fn() => '2.0.1' );
		$before = $this->catalog();

		$result = $this->call_ability( self::CREATE, $this->input( self::CREATE ), 'administrator' );

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
		$this->assertSame( $before, $this->catalog() );
	}

	// ---------------------------------------------------------------------
	// FX-C5 and FX-C6: non-public records never reach read output.
	// ---------------------------------------------------------------------

	public function test_fx_c5_and_fx_c6_never_appear_in_read_output_for_any_role(): void {
		$c5 = $this->records['FX-C5'];
		$c6 = $this->records['FX-C6'];

		wp_set_current_user( $this->users['administrator'] );
		$this->assertTrue( current_user_can( 'read_post', $c5 ), 'Control: the administrator holds read_post on the private record.' );
		$this->assertTrue( current_user_can( 'read_post', $c6 ), 'Control: the administrator holds read_post on the protected record.' );

		$inputs = [
			[ self::SEARCH, [ 'query' => 'Lantern' ] ],
			[ self::SEARCH, [ 'query' => 'Glasshouse' ] ],
			[ self::SEARCH, [ 'query' => 'Core Rulebook' ] ],
			[ self::RESOLVE, [ 'ref' => 'bgg:boardgame:9000005' ] ],
			[ self::RESOLVE, [ 'ref' => 'https://boardgamegeek.com/boardgame/9000010/glasshouse-garden' ] ],
			[ self::RESOLVE, [ 'ref' => 'rpggeek:rpgitem:9000005' ] ],
			[ self::LINK, [ 'catalog_post_id' => $c5 ] ],
			[ self::LINK, [ 'catalog_post_id' => $c6 ] ],
			[ self::PREVIEW, [ 'catalog_post_id' => $c5 ] ],
			[ self::PREVIEW, [ 'catalog_post_id' => $c6 ] ],
		];

		$leaks = [];
		foreach ( self::ROLES as $role ) {
			foreach ( $inputs as [ $name, $input ] ) {
				$outputs = [
					'php'  => $this->call_ability( $name, $input, $role ),
					'rest' => $this->rest( $name, $input, $role )->get_data(),
				];
				foreach ( $outputs as $channel => $output ) {
					$text = (string) wp_json_encode( is_wp_error( $output ) ? [ $output->get_error_code(), $output->get_error_messages(), $output->get_error_data() ] : $output );
					foreach ( [ 'Lantern Wardens', 'Core Rulebook', 'Glasshouse Garden', 'fixture-pass', 'fx-c6-cover' ] as $needle ) {
						if ( str_contains( $text, $needle ) ) {
							$leaks[] = sprintf( '%s %s as %s returned %s', $name, $channel, $role, $needle );
						}
					}
					if ( 1 === preg_match( '/"(post_id|id|catalog_post_id)":"?(' . $c5 . '|' . $c6 . ')\\b/', $text ) ) {
						$leaks[] = sprintf( '%s %s as %s returned a non-public record ID', $name, $channel, $role );
					}
					if ( self::RESOLVE === $name && ! is_wp_error( $output ) && 200 === ( $output['data']['status'] ?? 200 ) && [] !== ( $output['catalog'] ?? [] ) ) {
						$leaks[] = sprintf( '%s %s as %s listed a catalog record', $name, $channel, $role );
					}
				}
				if ( in_array( $name, [ self::LINK, self::PREVIEW ], true ) && in_array( $role, [ 'author', 'administrator' ], true ) ) {
					$result = $this->call_ability( $name, $input, $role );
					$this->assertWPError( $result, "{$name} answered for a non-public record as {$role}." );
					$this->assertSame( 'game_not_found', $result->get_error_code(), 'Missing and unreadable records get one answer.' );
				}
			}
		}
		$this->assertSame( [], $leaks );
	}

	public function test_reads_answer_for_the_public_record(): void {
		$c1 = $this->records['FX-C1'];
		$c3 = $this->records['FX-C3'];

		$search = $this->call_ability( self::SEARCH, [ 'query' => 'Harbor' ], 'author' );
		$this->assertSame( [ $c1, $c3 ], array_column( $search['results'], 'id' ), 'Same-title records stay two results (rule 1).' );

		$resolve = $this->call_ability( self::RESOLVE, [ 'ref' => 'https://boardgamegeek.com/boardgame/9000001/harbor-lights' ], 'author' );
		$this->assertSame( [ 'provider' => 'bgg', 'type' => 'boardgame', 'id' => '9000001' ], $resolve['id'] );
		$this->assertSame( 'https://boardgamegeek.com/boardgame/9000001', $resolve['citation_url'] );
		$this->assertSame( [ $c1 ], array_column( $resolve['catalog'], 'post_id' ) );

		$preview = $this->call_ability( self::PREVIEW, [ 'catalog_post_id' => $c1 ], 'author' );
		$this->assertSame( $c1, $preview['post_id'] );
		$this->assertSame( 'Harbor Lights', $preview['title'] );
		$this->assertSame( '9000001', $preview['provider_id'] );
		$this->assertSame( '45-60', $preview['time'] );
		$this->assertStringNotContainsString( 'gc_game', (string) wp_json_encode( $preview ), 'No catalog permalink (rule 6).' );

		$link = $this->call_ability(
			self::LINK,
			[
				'catalog_post_id' => $c1,
				'game_ref'        => [ 'ids' => [ [ 'provider' => 'bgg', 'type' => 'boardgame', 'id' => '9000001' ] ] ],
			],
			'author'
		);
		$this->assertSame( [ 'plugin' => 'games-collector', 'post_id' => $c1 ], $link['game_ref']['catalog'] );
		$this->assertSame( 'selected', $link['game_ref']['match'] );
		$this->assertSame( 'Harbor Lights', $link['game_ref']['snapshot']['title'] );
	}

	public function test_link_refuses_a_record_of_another_work(): void {
		$result = $this->call_ability(
			self::LINK,
			[
				'catalog_post_id' => $this->records['FX-C3'],
				'game_ref'        => [ 'ids' => [ [ 'provider' => 'bgg', 'type' => 'boardgame', 'id' => '9000001' ] ] ],
			],
			'author'
		);

		$this->assertWPError( $result, 'FX-C3 holds FX-W2; linking FX-W1 to it would merge two works (rule 1).' );
		$this->assertSame( 'pkiw_game_link_mismatch', $result->get_error_code() );
	}

	public function test_resolve_refuses_input_that_names_no_game_id(): void {
		$result = $this->call_ability( self::RESOLVE, [ 'ref' => 'Harbor Lights' ], 'author' );

		$this->assertWPError( $result );
		$this->assertSame( 'pkiw_game_ref_invalid', $result->get_error_code() );
	}

	// ---------------------------------------------------------------------
	// FX-K1 and FX-K2 through the ability.
	// ---------------------------------------------------------------------

	public function test_fx_k1_a_retry_through_the_ability_returns_the_first_draft(): void {
		$before = $this->catalog();

		$first  = $this->call_ability( self::CREATE, $this->w4( self::UUID_K1 ), 'author' );
		$second = $this->call_ability( self::CREATE, $this->w4( self::UUID_K1 ), 'author' );

		$this->assertSame( 'created', $first['status'] );
		$this->assertSame( 'existing', $second['status'] );
		$this->assertSame( $first['post_id'], $second['post_id'] );
		$this->assertSame( [ 'link' ], $first['choices'] );
		$this->assertSame( 'draft', get_post_status( $first['post_id'] ) );
		$this->assertSame( array_merge( $before, [ $first['post_id'] ] ), $this->catalog(), 'Two calls, one draft.' );
	}

	public function test_fx_k2_a_match_returns_the_record_and_a_link_choice_and_writes_nothing(): void {
		$c3     = $this->records['FX-C3'];
		$before = $this->catalog();

		$result = $this->call_ability( self::CREATE, $this->w2(), 'author' );

		$this->assertSame( 'match', $result['status'] );
		$this->assertSame( $c3, $result['post_id'] );
		$this->assertSame( [ 'link', 'new_copy' ], $result['choices'], 'Link is offered first (D4).' );
		$this->assertSame( $before, $this->catalog() );
	}

	public function test_fx_k2_only_an_explicit_new_copy_writes_a_second_record(): void {
		$c3     = $this->records['FX-C3'];
		$before = $this->catalog();

		$copy  = $this->call_ability( self::CREATE, $this->w2( true ), 'author' );
		$again = $this->call_ability( self::CREATE, $this->w2( true ), 'author' );

		$this->assertSame( 'created', $copy['status'] );
		$this->assertNotSame( $c3, $copy['post_id'] );
		$this->assertSame( 'existing', $again['status'], 'A double confirm returns the copy.' );
		$this->assertSame( $copy['post_id'], $again['post_id'] );
		$this->assertSame( array_merge( $before, [ $copy['post_id'] ] ), $this->catalog() );
	}

	public function test_new_copy_defaults_to_false(): void {
		$input = $this->w2();
		unset( $input['new_copy'] );

		$this->assertSame( 'match', $this->call_ability( self::CREATE, $input, 'author' )['status'] );
	}

	public function test_a_source_post_the_user_cannot_edit_is_refused(): void {
		$peer   = self::factory()->user->create( [ 'role' => 'author' ] );
		$theirs = self::factory()->post->create( [ 'post_author' => $peer ] );
		$mine   = self::factory()->post->create( [ 'post_author' => $this->users['author'] ] );
		$before = $this->catalog();

		$input           = $this->w4( self::UUID_K1 );
		$input['source'] = $theirs;
		$refused         = $this->call_ability( self::CREATE, $input, 'author' );

		$this->assertWPError( $refused );
		$this->assertSame( 'pkiw_catalog_source_forbidden', $refused->get_error_code() );
		$this->assertSame( $before, $this->catalog() );

		$input['source'] = (string) $mine;
		$this->assertSame( 'created', $this->call_ability( self::CREATE, $input, 'author' )['status'] );
	}
}
