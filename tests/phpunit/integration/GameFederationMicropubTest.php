<?php
/**
 * Micropub round trips of the game fields, through the Micropub plugin's endpoint.
 *
 * @package PKIW
 */

declare(strict_types=1);

require_once __DIR__ . '/GameFederationFixtures.php';

use PKIW\Game_Ref;
use PKIW\Taxonomy;

/**
 * Sends create, update and `q=source` requests to the real Micropub plugin.
 * Skips in the main suite unless PKIW_TESTS_MICROPUB_FILE points at the
 * plugin's micropub.php; CI runs it alone with --fail-on-skipped, as it
 * runs MicropubUpdateKindTest.
 *
 * Outpost sends a play's game_ref, session fields and players as REST meta,
 * never as Micropub properties (Outpost #389). Micropub's `q=source` reads
 * only `mf2_*` rows and post_content, so it can't echo those fields, and a
 * Micropub update leaves them as REST wrote them. A subscriber's `q=source`
 * of an acquisition hides the price the client sent.
 *
 * @group integration
 */
final class GameFederationMicropubTest extends WP_UnitTestCase {

	use Game_Federation_Fixtures;

	private int $admin = 0;

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( '\Micropub\Rest\Endpoint_Controller' ) ) {
			$this->markTestSkipped( 'Set PKIW_TESTS_MICROPUB_FILE to run requests through the Micropub plugin.' );
		}
		( new Taxonomy() )->create_default_terms();
		( new \PKIW\Meta_Fields() )->register_meta_fields();
		Game_Ref::register();
		\PKIW\register_play_kind();
		add_filter( 'pre_http_request', [ $this, 'refuse_request' ], 10, 3 );
		add_filter( 'pkiw_set_featured_from_artwork', '__return_false' );
		add_filter(
			'indieauth_response',
			static fn() => [
				'client_id'   => 'https://client.example/',
				'client_name' => 'Test client',
			]
		);
		add_filter( 'indieauth_scopes', static fn() => [ 'create', 'update', 'delete', 'undelete', 'media' ] );
		$this->admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $this->admin );
		$GLOBALS['wp_rest_server']                       = null;
		get_post_type_object( 'post' )->rest_controller = null;
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		$GLOBALS['wp_rest_server']                       = null;
		get_post_type_object( 'post' )->rest_controller = null;
		parent::tear_down();
	}

	/**
	 * Fail any outbound request: the fixtures are synthetic.
	 *
	 * @param mixed  $pre  Short-circuit value.
	 * @param array  $args Request arguments.
	 * @param string $url  Request URL.
	 * @return never
	 */
	public function refuse_request( $pre, $args, $url ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Filter signature.
		$this->fail( 'A test sent a request to ' . $url );
	}

	/**
	 * Send a JSON Micropub request.
	 *
	 * @param array<string, mixed> $body Request body.
	 */
	private function send( array $body ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/micropub/1.0/endpoint' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );

		return rest_do_request( $request );
	}

	/**
	 * Create an entry and return its post ID.
	 *
	 * @param array<string, mixed> $properties Micropub properties.
	 */
	private function create( array $properties ): int {
		$response = $this->send(
			[
				'type'       => [ 'h-entry' ],
				'properties' => $properties,
			]
		);
		$this->assertSame( 201, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$id = url_to_postid( (string) $response->get_headers()['Location'] );
		$this->assertGreaterThan( 0, $id, 'The entry was created.' );

		return $id;
	}

	/**
	 * A `q=source` response as JSON, for the current user.
	 *
	 * @param int $id Post ID, or 0 for the list form.
	 * @return array{0: int, 1: string} Status and JSON body.
	 */
	private function source( int $id = 0 ): array {
		$request = new WP_REST_Request( 'GET', '/micropub/1.0/endpoint' );
		$params  = [ 'q' => 'source' ];
		if ( $id > 0 ) {
			$params['url'] = (string) get_permalink( $id );
		}
		$request->set_query_params( $params );
		$response = rest_do_request( $request );

		return [ $response->get_status(), (string) wp_json_encode( $response->get_data(), JSON_UNESCAPED_SLASHES ) ];
	}

	/**
	 * Write meta through core's REST posts route, as Outpost does.
	 *
	 * @param int                  $id   Post ID.
	 * @param array<string, mixed> $meta Meta.
	 */
	private function rest_meta( int $id, array $meta ): void {
		$GLOBALS['wp_rest_server']                       = null;
		get_post_type_object( 'post' )->rest_controller = null;
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( [ 'meta' => $meta ] ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
	}

	/**
	 * The game fields a play holds, read from storage.
	 *
	 * @param int $id Post ID.
	 * @return array<string, mixed>
	 */
	private function game_fields( int $id ): array {
		return [
			'ref'            => Game_Ref::sanitize( get_post_meta( $id, Game_Ref::META_KEY, true ) ),
			'classification' => get_post_meta( $id, '_pkiw_game_classification', true ),
			'date'           => get_post_meta( $id, '_pkiw_play_date', true ),
			'minutes'        => get_post_meta( $id, '_pkiw_play_minutes', true ),
			'session'        => get_post_meta( $id, '_pkiw_play_session', true ),
			'players'        => get_post_meta( $id, '_pkiw_play_players', true ),
		];
	}

	/**
	 * FX-A1 and FX-A4 as a Micropub client creates them.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public function plays(): array {
		return [
			'FX-A1, linked to FX-C1' => [
				[
					'play-of' => [ 'https://boardgamegeek.com/boardgame/9000001' ],
					'name'    => [ 'Harbor Lights' ],
				],
				'FX-W1',
				'',
			],
			'FX-A4, no IDs'          => [
				[
					'play-of' => [ 'Salt and Ink' ],
					'name'    => [ 'Salt and Ink' ],
				],
				'FX-W7',
				'journaling-rpg',
			],
		];
	}

	/**
	 * @dataProvider plays
	 *
	 * @param array<string, mixed> $properties     Create properties.
	 * @param string               $work           The work REST links.
	 * @param string               $classification The classification row it should derive.
	 */
	public function test_a_play_round_trips_through_q_source_and_an_update_keeps_its_game_fields( array $properties, string $work, string $classification ): void {
		$id = $this->create( $properties );
		$this->assertSame( [ 'play' ], wp_get_post_terms( $id, Taxonomy::TAXONOMY, [ 'fields' => 'slugs' ] ), 'The entry is a play.' );

		$this->rest_meta(
			$id,
			[
				Game_Ref::META_KEY   => $this->work_ref( $work ),
				'_pkiw_play_date'    => '2026-12-04',
				'_pkiw_play_minutes' => 75,
				'_pkiw_play_session' => 'Session 3',
				'_pkiw_play_players' => [
					[
						'name'  => 'Fixture Player A',
						'score' => '12',
					],
					[
						'name'  => 'Fixture Player B',
						'score' => '9',
					],
				],
			]
		);
		$before = $this->game_fields( $id );
		$this->assertSame( $this->work_ref( $work )['snapshot']['title'], $before['ref']['snapshot']['title'] ?? null, 'REST saved the game_ref.' );
		$this->assertSame( $classification, $before['classification'], 'The classification row follows the game_ref.' );
		$this->assertSame( 'Session 3', $before['session'] );
		$this->assertCount( 2, $before['players'], 'REST saved the players.' );

		[ $status, $source ] = $this->source( $id );
		$this->assertSame( 200, $status, $source );
		$this->assertStringContainsString( '"play-of":["' . $properties['play-of'][0] . '"]', $source, 'q=source returns the play-of the client sent.' );
		$this->assert_no_private_values( $source, 'The author\'s q=source' );

		$update = $this->send(
			[
				'action'  => 'update',
				'url'     => (string) get_permalink( $id ),
				'replace' => [ 'content' => [ 'Second session.' ] ],
			]
		);
		$this->assertContains( $update->get_status(), [ 200, 201, 204 ], (string) wp_json_encode( $update->get_data() ) );
		$this->assertStringContainsString( 'Second session.', (string) get_post_field( 'post_content', $id ), 'The update applied.' );

		$this->assertSame( $before, $this->game_fields( $id ), 'A Micropub update keeps the game_ref, classification and session fields.' );

		[ $status, $source ] = $this->source( $id );
		$this->assertSame( 200, $status, $source );
		$this->assert_no_private_values( $source, 'The author\'s q=source after an update' );
	}

	public function test_q_source_echoes_no_player_for_a_subscriber_in_either_form(): void {
		$id = $this->create(
			[
				'play-of' => [ 'Salt and Ink' ],
				'name'    => [ 'Salt and Ink' ],
			]
		);
		update_post_meta( $id, Game_Ref::META_KEY, $this->work_ref( 'FX-W7' ) );
		update_post_meta(
			$id,
			'_pkiw_play_players',
			[
				[
					'name'  => 'Fixture Player A',
					'score' => '12',
				],
			]
		);

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		[ $status, $single ] = $this->source( $id );
		$this->assertSame( 200, $status, $single );
		$this->assertStringContainsString( 'Salt and Ink', $single, 'The subscriber read the play.' );
		$this->assert_no_private_values( $single, 'A subscriber\'s q=source' );

		[ $status, $list ] = $this->source();
		$this->assertSame( 200, $status, $list );
		$this->assertStringContainsString( 'Salt and Ink', $list, 'The list holds the play.' );
		$this->assert_no_private_values( $list, 'A subscriber\'s q=source list' );
	}

	public function test_q_source_hides_the_price_an_acquisition_was_created_with(): void {
		$id = $this->create(
			[
				'acquisition-of' => [ 'Harbor Lights: Storm Season' ],
				'mp-cost'        => [ '30.00' ],
			]
		);
		$this->assertSame( [ 'acquisition' ], wp_get_post_terms( $id, Taxonomy::TAXONOMY, [ 'fields' => 'slugs' ] ), 'The entry is an acquisition.' );
		$this->assertStringContainsString( '30.00', (string) get_post_field( 'post_content', $id ), 'The card holds the price.' );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		[ $status, $single ] = $this->source( $id );
		$this->assertSame( 200, $status, $single );
		$this->assertStringContainsString( 'Harbor Lights: Storm Season', $single, 'The subscriber read the acquisition.' );
		$this->assert_no_private_values( $single, 'A subscriber\'s q=source' );

		[ $status, $list ] = $this->source();
		$this->assertSame( 200, $status, $list );
		$this->assertStringContainsString( 'Harbor Lights: Storm Season', $list, 'The list holds the acquisition.' );
		$this->assert_no_private_values( $list, 'A subscriber\'s q=source list' );
	}

	public function test_q_source_hides_a_price_an_update_replaced(): void {
		$id = $this->create(
			[
				'acquisition-of' => [ 'Harbor Lights: Storm Season' ],
			]
		);
		$update = $this->send(
			[
				'action'  => 'update',
				'url'     => (string) get_permalink( $id ),
				'replace' => [ 'mp-cost' => [ '30.00' ] ],
			]
		);
		$this->assertContains( $update->get_status(), [ 200, 201, 204 ], (string) wp_json_encode( $update->get_data() ) );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		[ $status, $single ] = $this->source( $id );
		$this->assertSame( 200, $status, $single );
		$this->assertStringContainsString( 'Harbor Lights: Storm Season', $single, 'The subscriber read the acquisition.' );
		$this->assert_no_private_values( $single, 'A subscriber\'s q=source after an mp-cost update' );
	}
}
