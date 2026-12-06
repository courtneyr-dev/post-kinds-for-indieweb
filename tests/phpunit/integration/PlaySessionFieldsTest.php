<?php
/**
 * Play session fields the Outpost play workflow uses (PKIW-SESSION).
 *
 * Fixtures FX-A1 to FX-A4 come from the Games Collector contract (§9).
 * Every ID is synthetic and no test sends a request.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Abilities\Core_Abilities;
use PKIW\Game_Ref;
use PKIW\Integrations\Atmosphere_Document_Map;
use PKIW\Taxonomy;

/**
 * A play carries the date it was played, its duration in minutes, a
 * campaign or session label, and its players with their scores. The first
 * three are public like the other play fields. Player names and scores
 * reach only people who can edit the post: never a visitor's or a
 * subscriber's REST response, the get-post-meta ability, the page, its
 * microformats, a feed, or a federation payload this plugin builds.
 *
 * Every absence check first proves the post rendered or appeared, so a
 * missing post or an empty page fails instead of passing.
 *
 * @group integration
 */
final class PlaySessionFieldsTest extends WP_UnitTestCase {

	private const DATE     = '_pkiw_play_date';
	private const DURATION = '_pkiw_play_minutes';
	private const SESSION  = '_pkiw_play_session';
	private const PLAYERS  = '_pkiw_play_players';

	private const PLAYER_A = 'Fixture Player A';
	private const PLAYER_B = 'Fixture Player B';

	/**
	 * FX-A4's players and scores, as stored.
	 */
	private const FX_A4_PLAYERS = [
		[
			'name'  => self::PLAYER_A,
			'score' => '12',
		],
		[
			'name'  => self::PLAYER_B,
			'score' => '9',
		],
	];

	/**
	 * A synthetic catalog record ID for FX-C1. No gc_game post is written.
	 */
	private const FX_C1 = 9000101;

	public function set_up(): void {
		parent::set_up();
		( new Taxonomy() )->create_default_terms();
		// The test framework wipes registered meta between tests.
		( new \PKIW\Meta_Fields() )->register_meta_fields();
		Game_Ref::register();
		\PKIW\register_play_kind();
		add_filter( 'pre_http_request', '__return_empty_array' );
		add_filter( 'pkiw_set_featured_from_artwork', '__return_false' );
		// A new server reuses the controller on the `post` type object, and that
		// controller keeps the schema it built first; drop both.
		$GLOBALS['wp_rest_server']                       = null;
		get_post_type_object( 'post' )->rest_controller = null;
		wp_set_current_user( 0 );
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		$GLOBALS['wp_rest_server']                       = null;
		get_post_type_object( 'post' )->rest_controller = null;
		parent::tear_down();
	}

	/**
	 * The game_ref of one contract work.
	 *
	 * @param string $work FX-W1, FX-W2 or FX-W7.
	 * @return array<string, mixed>
	 */
	private function work( string $work ): array {
		$works = [
			'FX-W1' => [
				'ids'      => [ 'bgg:boardgame:9000001' ],
				'snapshot' => [
					'title' => 'Harbor Lights',
					'year'  => '1998',
				],
				'match'    => 'id',
			],
			'FX-W2' => [
				'ids'      => [ 'bgg:boardgame:9000002' ],
				'snapshot' => [
					'title' => 'Harbor Lights',
					'year'  => '2021',
				],
				'match'    => 'id',
			],
			'FX-W7' => [
				'ids'            => [],
				'classification' => 'journaling-rpg',
				'snapshot'       => [ 'title' => 'Salt and Ink' ],
				'match'          => 'selected',
			],
		];

		return $works[ $work ];
	}

	/**
	 * A published play post with a play card, a game_ref and session meta.
	 *
	 * @param array<string, mixed> $ref  game_ref.
	 * @param array<string, mixed> $meta Meta key => value.
	 */
	private function play( array $ref, array $meta = [] ): int {
		$title = (string) $ref['snapshot']['title'];
		$id    = self::factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_title'   => 'Played ' . $title,
				'post_content' => '<!-- wp:post-kinds-indieweb/play-card ' . wp_json_encode( [ 'title' => $title ], JSON_UNESCAPED_SLASHES ) . ' /-->',
			]
		);
		wp_set_object_terms( $id, 'play', Taxonomy::TAXONOMY );
		update_post_meta( $id, Game_Ref::META_KEY, $ref );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}

		return $id;
	}

	/**
	 * FX-A4: a play of Salt and Ink with two private players.
	 */
	private function fx_a4(): int {
		return $this->play(
			$this->work( 'FX-W7' ),
			[
				self::DATE     => '2026-12-04',
				self::DURATION => 75,
				self::SESSION  => 'Session 3',
				self::PLAYERS  => self::FX_A4_PLAYERS,
			]
		);
	}

	/**
	 * The post's single page content, as the_content prints it.
	 *
	 * @param int $id Post ID.
	 */
	private function page_content( int $id ): string {
		$this->go_to( get_permalink( $id ) );
		$this->assertTrue( is_singular(), 'The single page did not load.' );
		$this->assertTrue( have_posts(), 'The single page has no post.' );
		the_post();
		$this->assertSame( $id, get_the_ID(), 'The single page loaded another post.' );

		return (string) apply_filters( 'the_content', get_the_content() );
	}

	/**
	 * The post's feed item content (`content:encoded`), as the RSS2 template prints it.
	 *
	 * @param int $id Post ID.
	 */
	private function feed_content( int $id ): string {
		$this->go_to( '/?feed=rss2' );
		$this->assertTrue( is_feed(), 'Feed context did not take.' );

		while ( have_posts() ) {
			the_post();
			if ( get_the_ID() === $id ) {
				return get_the_content_feed( 'rss2' );
			}
		}

		$this->fail( sprintf( 'Post %d never appeared in the feed loop.', $id ) );
	}

	/**
	 * A whole feed document, as core's feed template prints it.
	 *
	 * @param string $type `rss2` or `atom`.
	 */
	private function feed_document( string $type ): string {
		$this->go_to( '/?feed=' . $type );
		$this->assertTrue( is_feed(), 'Feed context did not take.' );

		ob_start();
		try {
			// The template sends headers after PHPUnit's output, as core's feed tests do.
			@require ABSPATH . WPINC . '/feed-' . $type . '.php'; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		} finally {
			$out = (string) ob_get_clean();
		}

		return $out;
	}

	/**
	 * A REST request's response, from a fresh server.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Query parameters.
	 * @param array<string, mixed> $body   JSON body.
	 */
	private function rest( string $method, string $route, array $params = [], array $body = [] ): WP_REST_Response {
		$GLOBALS['wp_rest_server'] = null;
		$request                   = new WP_REST_Request( $method, $route );
		$request->set_query_params( $params );
		if ( [] !== $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}

		return rest_do_request( $request );
	}

	/**
	 * Assert a text carries neither player name and no score key.
	 *
	 * @param string $text    Text or JSON.
	 * @param string $surface What the text is, for the message.
	 */
	private function assert_no_players( string $text, string $surface ): void {
		$this->assertStringNotContainsString( self::PLAYER_A, $text, $surface . ' shows a player name.' );
		$this->assertStringNotContainsString( self::PLAYER_B, $text, $surface . ' shows a player name.' );
		$this->assertStringNotContainsString( '"score"', $text, $surface . ' carries a score.' );
		$this->assertStringNotContainsString( self::PLAYERS, $text, $surface . ' names the players key.' );
	}

	// Registration.

	public function test_the_session_fields_are_registered_single_with_their_types(): void {
		$registered = get_registered_meta_keys( 'post', 'post' );
		$expected   = [
			self::DATE     => 'string',
			self::DURATION => 'integer',
			self::SESSION  => 'string',
			self::PLAYERS  => 'array',
		];

		foreach ( $expected as $key => $type ) {
			$this->assertArrayHasKey( $key, $registered, $key );
			$this->assertSame( $type, $registered[ $key ]['type'], $key );
			$this->assertTrue( $registered[ $key ]['single'], $key );
			$this->assertNotNull( $registered[ $key ]['sanitize_callback'], $key . ' has no sanitize callback.' );
		}
	}

	public function test_the_players_rest_schema_takes_a_name_and_a_score(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$schema = $this->rest( 'OPTIONS', '/wp/v2/posts' )->get_data()['schema']['properties']['meta']['properties'][ self::PLAYERS ] ?? [];

		$this->assertSame( 'array', $schema['type'] ?? null );
		$this->assertSame( [ 'name', 'score' ], array_keys( $schema['items']['properties'] ?? [] ) );
		$this->assertFalse( $schema['items']['additionalProperties'] ?? true );
	}

	// Editor round trip.

	public function test_an_editor_round_trips_each_session_field_through_rest(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$id   = $this->play( $this->work( 'FX-W7' ) );
		$sent = [
			self::DATE     => '2026-12-05',
			self::DURATION => 95,
			self::SESSION  => 'Lantern Wardens campaign, session 4',
			self::PLAYERS  => self::FX_A4_PLAYERS,
		];

		$saved = $this->rest( 'POST', '/wp/v2/posts/' . $id, [], [ 'meta' => $sent ] );
		$this->assertSame( 200, $saved->get_status(), (string) wp_json_encode( $saved->get_data() ) );

		$read = $this->rest( 'GET', '/wp/v2/posts/' . $id, [ 'context' => 'edit' ] );
		$this->assertSame( 200, $read->get_status() );
		$meta = $read->get_data()['meta'];
		foreach ( $sent as $key => $value ) {
			$this->assertSame( $value, $meta[ $key ] ?? null, $key . ' did not round-trip through REST.' );
			// Meta reads a stored scalar back as text; REST above casts it to the schema type.
			$this->assertSame( is_int( $value ) ? (string) $value : $value, get_post_meta( $id, $key, true ), $key . ' was not stored as sent.' );
		}

		$view = $this->rest( 'GET', '/wp/v2/posts/' . $id );
		$this->assertSame( self::FX_A4_PLAYERS, $view->get_data()['meta'][ self::PLAYERS ] ?? null, 'An editor sees players in the view context too.' );
	}

	public function test_a_numeric_score_from_rest_is_stored_as_text(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$id = $this->play( $this->work( 'FX-W7' ) );

		$saved = $this->rest(
			'POST',
			'/wp/v2/posts/' . $id,
			[],
			[
				'meta' => [
					self::PLAYERS => [
						[
							'name'  => self::PLAYER_A,
							'score' => 12,
						],
					],
				],
			]
		);

		$this->assertSame( 200, $saved->get_status(), (string) wp_json_encode( $saved->get_data() ) );
		$this->assertSame(
			[
				[
					'name'  => self::PLAYER_A,
					'score' => '12',
				],
			],
			get_post_meta( $id, self::PLAYERS, true )
		);
	}

	public function test_a_contributor_cannot_write_players_on_another_authors_play(): void {
		$id = $this->fx_a4();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'contributor' ] ) );

		$response = $this->rest( 'POST', '/wp/v2/posts/' . $id, [], [ 'meta' => [ self::PLAYERS => [] ] ] );

		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertSame( self::FX_A4_PLAYERS, get_post_meta( $id, self::PLAYERS, true ) );
	}

	// Sanitizing.

	/**
	 * Raw session values and what each stores as.
	 *
	 * @return array<string, array{0: string, 1: mixed, 2: mixed}>
	 */
	public function sanitize_cases(): array {
		return [
			'date kept'                 => [ self::DATE, '2026-12-05', '2026-12-05' ],
			'impossible date dropped'   => [ self::DATE, '2026-02-30', '' ],
			'free text date dropped'    => [ self::DATE, 'last tuesday', '' ],
			'date with a time dropped'  => [ self::DATE, '2026-12-05T20:00:00', '' ],
			'duration kept'             => [ self::DURATION, '95 minutes', '95' ],
			'non-numeric duration is 0' => [ self::DURATION, 'long', '0' ],
			'session loses its tags'    => [ self::SESSION, '<b>Session 4</b>', 'Session 4' ],
			'players cleaned'           => [
				self::PLAYERS,
				[
					[
						'name'  => '<script>alert(1)</script>Fixture Player A',
						'score' => 12,
					],
					'not a player',
					[
						'name'  => '',
						'score' => '',
					],
					[
						'name'  => ' Fixture Player B ',
						'score' => '9',
						'extra' => 'dropped',
					],
				],
				self::FX_A4_PLAYERS,
			],
			'players not a list'        => [ self::PLAYERS, 'Fixture Player A', [] ],
		];
	}

	/**
	 * @dataProvider sanitize_cases
	 *
	 * @param string $key      Meta key.
	 * @param mixed  $raw      Raw value.
	 * @param mixed  $expected Stored value.
	 */
	public function test_each_session_field_sanitizes_on_save( string $key, mixed $raw, mixed $expected ): void {
		$id = $this->play( $this->work( 'FX-W7' ) );

		update_post_meta( $id, $key, $raw );

		$this->assertSame( $expected, get_post_meta( $id, $key, true ) );
	}

	// FX-A1 to FX-A3: repeated plays and an unowned game.

	public function test_repeated_plays_of_one_game_and_a_play_of_an_unowned_game_save_and_render(): void {
		$session = [
			self::DATE     => '2026-12-01',
			self::DURATION => 50,
			self::SESSION  => 'Game night',
		];
		$fx_a1   = $this->play( $this->work( 'FX-W1' ) + [ 'catalog' => [ 'plugin' => 'games-collector', 'post_id' => self::FX_C1 ] ], $session );
		$fx_a2   = $this->play( $this->work( 'FX-W1' ), [ self::DATE => '2026-12-02' ] + $session );
		$fx_a3   = $this->play( $this->work( 'FX-W2' ), [ self::DATE => '2026-12-03' ] + $session );

		$this->assertCount( 3, array_unique( [ $fx_a1, $fx_a2, $fx_a3 ] ), 'Each play is its own post.' );

		$refs = array_map( static fn( int $id ): array => (array) get_post_meta( $id, Game_Ref::META_KEY, true ), [ $fx_a1, $fx_a2, $fx_a3 ] );
		$this->assertSame( self::FX_C1, $refs[0]['catalog']['post_id'] ?? null, 'FX-A1 keeps its catalog record.' );
		$this->assertNull( $refs[1]['catalog'], 'FX-A2 claims no ownership.' );
		$this->assertNull( $refs[2]['catalog'], 'FX-A3 claims no ownership.' );
		$this->assertTrue( Game_Ref::same_work( $refs[0], $refs[1] ), 'FX-A1 and FX-A2 are plays of one work.' );
		$this->assertFalse( Game_Ref::same_work( $refs[0], $refs[2] ), 'FX-A3 is another work with the same title.' );

		$this->assertSame( '2026-12-01', get_post_meta( $fx_a1, self::DATE, true ) );
		$this->assertSame( '2026-12-02', get_post_meta( $fx_a2, self::DATE, true ) );
		$this->assertSame( '2026-12-03', get_post_meta( $fx_a3, self::DATE, true ) );

		foreach ( [ $fx_a1, $fx_a2, $fx_a3 ] as $id ) {
			$this->assertSame( '50', get_post_meta( $id, self::DURATION, true ), "Play {$id} duration." );
			$this->assertSame( 'Game night', get_post_meta( $id, self::SESSION, true ), "Play {$id} session." );

			$page = $this->page_content( $id );
			$this->assertStringContainsString( 'k-play', $page, "Play {$id} rendered no play card." );
			$this->assertStringContainsString( 'Harbor Lights', $page, "Play {$id} rendered no game title." );
			$this->assertStringContainsString( 'Harbor Lights', $this->feed_content( $id ), "Play {$id} has no feed item." );
		}
	}

	// FX-A4: player names and scores stay private.

	public function test_players_stay_out_of_the_page_and_its_microformats(): void {
		$id   = $this->fx_a4();
		$page = $this->page_content( $id );

		$this->assertStringContainsString( 'k-play', $page, 'The play card rendered.' );
		$this->assertStringContainsString( 'Salt and Ink', $page, 'The game title rendered.' );
		$this->assert_no_players( $page, 'The single page' );

		$mf2 = \Mf2\parse( $page, (string) get_permalink( $id ) );
		$this->assertNotEmpty( $mf2['items'], 'The page carries microformats.' );
		$this->assert_no_players( (string) wp_json_encode( $mf2 ), 'The parsed microformats' );
	}

	public function test_players_stay_out_of_an_editors_page_render(): void {
		$id = $this->fx_a4();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$page = $this->page_content( $id );

		$this->assertStringContainsString( 'Salt and Ink', $page, 'The game title rendered.' );
		$this->assert_no_players( $page, 'The page an editor views' );
	}

	public function test_players_stay_out_of_the_feed_item(): void {
		$content = $this->feed_content( $this->fx_a4() );

		$this->assertStringContainsString( 'Salt and Ink', $content, 'The card is in the feed item.' );
		$this->assert_no_players( $content, 'The feed item' );
	}

	/**
	 * Both feed templates core ships.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function feed_types(): array {
		return [
			'rss2' => [ 'rss2' ],
			'atom' => [ 'atom' ],
		];
	}

	/**
	 * @dataProvider feed_types
	 *
	 * @param string $type Feed type.
	 */
	public function test_players_stay_out_of_a_whole_feed_document( string $type ): void {
		$this->fx_a4();
		$doc = $this->feed_document( $type );

		$this->assertStringContainsString( 'Salt and Ink', $doc, 'The play is in the feed.' );
		$this->assert_no_players( $doc, 'The ' . $type . ' feed' );
	}

	public function test_anonymous_rest_omits_players_and_keeps_the_public_session_fields(): void {
		$id       = $this->fx_a4();
		$response = $this->rest( 'GET', '/wp/v2/posts/' . $id );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( '2026-12-04', $data['meta'][ self::DATE ] ?? null, 'The date played is public.' );
		$this->assertSame( 75, $data['meta'][ self::DURATION ] ?? null, 'The duration is public.' );
		$this->assertSame( 'Session 3', $data['meta'][ self::SESSION ] ?? null, 'The session label is public.' );
		$this->assertArrayNotHasKey( self::PLAYERS, $data['meta'] );
		$this->assert_no_players( (string) wp_json_encode( $data ), 'Anonymous REST' );
		$this->assertSame( self::FX_A4_PLAYERS, get_post_meta( $id, self::PLAYERS, true ), 'Stored players are untouched.' );
	}

	public function test_anonymous_rest_lists_and_field_filters_omit_players(): void {
		$id = $this->fx_a4();

		$list = $this->rest( 'GET', '/wp/v2/posts', [ '_fields' => 'id,meta' ] );
		$this->assertSame( 200, $list->get_status() );
		$this->assertContains( $id, array_column( $list->get_data(), 'id' ), 'The play is in the list.' );
		$this->assert_no_players( (string) wp_json_encode( $list->get_data() ), 'The anonymous posts list' );

		$single = $this->rest( 'GET', '/wp/v2/posts/' . $id, [ '_fields' => 'meta.' . self::PLAYERS . ',meta.' . self::DATE ] );
		$this->assertSame( 200, $single->get_status() );
		$this->assertSame( '2026-12-04', $single->get_data()['meta'][ self::DATE ] ?? null, 'The field filter took.' );
		$this->assert_no_players( (string) wp_json_encode( $single->get_data() ), 'An anonymous _fields request' );
	}

	public function test_a_subscriber_and_an_unrelated_author_get_no_players_from_rest(): void {
		$id = $this->fx_a4();

		foreach ( [ 'subscriber', 'author' ] as $role ) {
			wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );
			$data = $this->rest( 'GET', '/wp/v2/posts/' . $id )->get_data();
			$this->assertSame( '2026-12-04', $data['meta'][ self::DATE ] ?? null, "The {$role} gets the post's meta." );
			$this->assert_no_players( (string) wp_json_encode( $data ), "A {$role}'s REST response" );
		}
	}

	public function test_the_get_post_meta_ability_gives_a_subscriber_no_players(): void {
		$id = $this->fx_a4();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		$all = Core_Abilities::instance()->execute_get_post_meta( [ 'post_id' => $id ] );
		$this->assertIsArray( $all );
		$this->assertSame( '2026-12-04', $all['meta']['play_date'] ?? null, 'The ability returns the public fields.' );
		$this->assert_no_players( (string) wp_json_encode( $all ), 'The get-post-meta ability' );

		$named = Core_Abilities::instance()->execute_get_post_meta(
			[
				'post_id'   => $id,
				'meta_keys' => [ 'play_players', 'play_date' ],
			]
		);
		$this->assertIsArray( $named );
		$this->assertSame( '2026-12-04', $named['meta']['play_date'] ?? null );
		$this->assert_no_players( (string) wp_json_encode( $named ), 'The get-post-meta ability with named keys' );
	}

	public function test_players_stay_out_of_the_atmosphere_document_and_the_activitypub_summary_source(): void {
		$id = $this->fx_a4();
		( new Atmosphere_Document_Map() )->register();

		$record = apply_filters( 'atmosphere_transform_document', [ 'description' => 'Played Salt and Ink.' ], get_post( $id ) );
		$this->assertIsArray( $record );
		$this->assertSame( 'Played Salt and Ink.', $record['description'] ?? null, 'The document kept its description.' );
		$this->assert_no_players( (string) wp_json_encode( $record ), 'The ATmosphere document' );

		$post    = get_post( $id );
		$summary = html_entity_decode( wp_strip_all_tags( strip_shortcodes( sanitize_post_field( 'post_content', $post->post_content, $post->ID ) ) ), ENT_QUOTES, 'UTF-8' );
		$this->assert_no_players( $summary . ' ' . $post->post_content, 'The ActivityPub summary source' );
	}

	public function test_a_password_protected_play_hides_players_from_a_visitor(): void {
		$id = $this->fx_a4();
		wp_update_post(
			[
				'ID'            => $id,
				'post_password' => 'fixture-pass',
			]
		);

		$data = $this->rest( 'GET', '/wp/v2/posts/' . $id )->get_data();

		$this->assertSame( $id, $data['id'] ?? null, 'REST returned the post.' );
		$this->assert_no_players( (string) wp_json_encode( $data ), 'REST for a protected play' );
	}
}
