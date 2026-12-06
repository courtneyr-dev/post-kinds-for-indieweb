<?php
/**
 * Wishes and acquisitions carry game_ref; a wish converts to one acquisition.
 *
 * Fixtures FX-W1, FX-W3, FX-A5 and FX-A6 come from the Games Collector
 * contract (§9). Every provider ID is synthetic (9000001 up). Games
 * Collector isn't installed: a stand-in `gc_game` post type takes its
 * place. A `pre_http_request` guard fails any outbound request.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Game_Activity;
use PKIW\Game_Ref;
use PKIW\Integrations\Atmosphere_Document_Map;
use PKIW\Integrations\Atmosphere_Eligibility;
use PKIW\Integrations\Games_Collector;
use PKIW\Integrations\Games_Collector_Writer;
use PKIW\Taxonomy;

/**
 * Covers \PKIW\Game_Activity.
 *
 * @group integration
 */
final class GameActivityTest extends WP_UnitTestCase {

	private const PRICE     = '30.00';
	private const PRICE_KEY = '_pkiw_acquisition_price';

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
		Game_Activity::register();
		register_post_type(
			Games_Collector::POST_TYPE,
			[
				'label'        => 'Games',
				'public'       => false,
				'show_ui'      => true,
				'show_in_rest' => true,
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

		// Every catalog-writer gate open: conversion still writes no gc_game.
		add_filter( 'pkiw_feature_flag_' . Games_Collector_Writer::FLAG, '__return_true' );
		add_filter( 'pkiw_games_collector_active', '__return_true' );
		add_filter( 'pkiw_games_collector_version', fn() => '2.0.0' );

		$GLOBALS['wp_rest_server'] = null;
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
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
	 * FX-W3 as a game_ref, optionally linked to a catalog record.
	 *
	 * @param int $catalog Catalog record ID, or 0.
	 * @return array<string, mixed>
	 */
	private function w3_ref( int $catalog = 0 ): array {
		return [
			'ids'      => [ [ 'provider' => 'bgg', 'type' => 'boardgameexpansion', 'id' => '9000003' ] ],
			'catalog'  => $catalog ? [ 'plugin' => 'games-collector', 'post_id' => $catalog ] : null,
			'snapshot' => [ 'title' => 'Harbor Lights: Storm Season', 'year' => '2000' ],
			'match'    => 'selected',
			'expands'  => [ 'provider' => 'bgg', 'type' => 'boardgame', 'id' => '9000001' ],
		];
	}

	/**
	 * A catalog record for FX-W3.
	 */
	private function record(): int {
		$id = self::factory()->post->create(
			[
				'post_type'   => Games_Collector::POST_TYPE,
				'post_title'  => 'Harbor Lights: Storm Season',
				'post_status' => 'publish',
			]
		);
		add_post_meta( $id, '_gc_bgg_id', '9000003' );

		return $id;
	}

	/**
	 * FX-A5: a published wish for FX-W3 with a wish card.
	 *
	 * @param string $status Post status.
	 */
	private function wish( string $status = 'publish' ): int {
		$id = self::factory()->post->create(
			[
				'post_status'  => $status,
				'post_title'   => 'Wish: Storm Season',
				'post_content' => '<!-- wp:post-kinds-indieweb/wish-card {"title":"Harbor Lights: Storm Season","wishType":"item","image":"https://images.example.invalid/storm-season.png"} /-->',
			]
		);
		wp_set_object_terms( $id, 'wish', Taxonomy::TAXONOMY );
		update_post_meta( $id, Game_Ref::META_KEY, $this->w3_ref() );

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
				]
			)
		);
	}

	/**
	 * Posts with the acquisition kind, any status.
	 *
	 * @return int[]
	 */
	private function acquisitions(): array {
		return array_map(
			'intval',
			get_posts(
				[
					'post_status'    => array_keys( get_post_stati() ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'tax_query'      => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Test fixture lookup.
						[
							'taxonomy' => Taxonomy::TAXONOMY,
							'field'    => 'slug',
							'terms'    => 'acquisition',
						],
					],
				]
			)
		);
	}

	/**
	 * A REST request as the current user.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route.
	 * @param array<string, mixed> $body   JSON body.
	 */
	private function rest( string $method, string $route, array $body = [] ): WP_REST_Response {
		$GLOBALS['wp_rest_server'] = null;
		$request                   = new WP_REST_Request( $method, $route );
		if ( $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}

		return rest_do_request( $request );
	}

	public function test_fx_a5_a_wish_saves_game_ref_through_rest_without_a_catalog_record(): void {
		$catalog = $this->record();
		$kind    = get_term_by( 'slug', 'wish', Taxonomy::TAXONOMY );

		$response = $this->rest(
			'POST',
			'/wp/v2/posts',
			[
				'title'  => 'Wish: Storm Season',
				'status' => 'publish',
				'kind'   => [ $kind->term_id ],
				'meta'   => [ Game_Ref::META_KEY => $this->w3_ref( $catalog ) ],
			]
		);

		$this->assertSame( 201, $response->get_status() );
		$id     = (int) $response->get_data()['id'];
		$stored = get_post_meta( $id, Game_Ref::META_KEY, true );
		$this->assertSame( '9000003', $stored['ids'][0]['id'], 'The wish keeps the work.' );
		$this->assertSame( '9000001', $stored['expands']['id'] );
		$this->assertNull( $stored['catalog'], 'A wish never links a catalog record.' );
		$this->assertNull( $response->get_data()['meta'][ Game_Ref::META_KEY ]['catalog'] );
		$this->assertSame( [ $catalog ], $this->catalog(), 'Publishing writes no catalog record.' );
	}

	public function test_a_wish_drops_a_catalog_record_set_later(): void {
		$id = $this->wish();

		update_post_meta( $id, Game_Ref::META_KEY, $this->w3_ref( $this->record() ) );

		$this->assertNull( get_post_meta( $id, Game_Ref::META_KEY, true )['catalog'] );
	}

	public function test_a_post_that_becomes_a_wish_drops_its_catalog_record(): void {
		$id = self::factory()->post->create();
		wp_set_object_terms( $id, 'acquisition', Taxonomy::TAXONOMY );
		update_post_meta( $id, Game_Ref::META_KEY, $this->w3_ref( $this->record() ) );
		$this->assertIsArray( get_post_meta( $id, Game_Ref::META_KEY, true )['catalog'], 'An acquisition may link its record.' );

		wp_set_object_terms( $id, 'wish', Taxonomy::TAXONOMY );

		$this->assertNull( get_post_meta( $id, Game_Ref::META_KEY, true )['catalog'] );
	}

	public function test_an_acquisition_saves_game_ref_through_rest_with_its_catalog_record(): void {
		$catalog = $this->record();
		$kind    = get_term_by( 'slug', 'acquisition', Taxonomy::TAXONOMY );

		$response = $this->rest(
			'POST',
			'/wp/v2/posts',
			[
				'title'  => 'Got Storm Season',
				'status' => 'draft',
				'kind'   => [ $kind->term_id ],
				'meta'   => [ Game_Ref::META_KEY => $this->w3_ref( $catalog ) ],
			]
		);

		$this->assertSame( 201, $response->get_status() );
		$stored = get_post_meta( (int) $response->get_data()['id'], Game_Ref::META_KEY, true );
		$this->assertSame( '9000003', $stored['ids'][0]['id'] );
		$this->assertSame( $catalog, $stored['catalog']['post_id'] );
	}

	public function test_fx_a6_converting_a_wish_creates_one_acquisition_and_no_catalog_record(): void {
		$wish = $this->wish();

		$result = Game_Activity::convert_wish( $wish );

		$this->assertSame( 'created', $result['status'] );
		$id = $result['post_id'];
		$this->assertSame( [ $id ], $this->acquisitions() );
		$this->assertSame( [], $this->catalog(), 'Conversion writes no catalog record, with every writer gate open.' );

		$post = get_post( $id );
		$this->assertSame( 'draft', $post->post_status );
		$this->assertSame( get_post_type( $wish ), $post->post_type );
		$this->assertSame( get_current_user_id(), (int) $post->post_author );
		$this->assertStringContainsString( 'wp:post-kinds-indieweb/acquisition-card', $post->post_content );
		$this->assertStringContainsString( 'Harbor Lights: Storm Season', $post->post_content );

		$ref = get_post_meta( $id, Game_Ref::META_KEY, true );
		$this->assertSame( get_post_meta( $wish, Game_Ref::META_KEY, true )['ids'], $ref['ids'] );
		$this->assertSame( '9000001', $ref['expands']['id'] );
		$this->assertNull( $ref['catalog'] );

		$this->assertSame( 'wish', ( new Taxonomy() )->get_post_kind( $wish )->slug, 'The wish stays a wish.' );
		$this->assertSame( 'publish', get_post_status( $wish ) );
	}

	public function test_fx_a6_repeating_the_conversion_returns_the_first_acquisition(): void {
		$wish = $this->wish();

		$first  = Game_Activity::convert_wish( $wish );
		$second = Game_Activity::convert_wish( $wish, [ 'cost' => self::PRICE ] );

		$this->assertSame( 'existing', $second['status'] );
		$this->assertSame( $first['post_id'], $second['post_id'] );
		$this->assertSame( [ $first['post_id'] ], $this->acquisitions() );
		$this->assertSame( '', get_post_meta( $first['post_id'], self::PRICE_KEY, true ), 'A repeat changes nothing.' );
	}

	public function test_a_conversion_after_the_acquisition_is_deleted_creates_one_again(): void {
		$wish  = $this->wish();
		$first = Game_Activity::convert_wish( $wish );
		wp_delete_post( $first['post_id'], true );

		$again = Game_Activity::convert_wish( $wish );

		$this->assertSame( 'created', $again['status'] );
		$this->assertSame( [ $again['post_id'] ], $this->acquisitions() );
	}

	public function test_a_trashed_acquisition_is_still_returned(): void {
		$wish  = $this->wish();
		$first = Game_Activity::convert_wish( $wish );
		wp_trash_post( $first['post_id'] );

		$this->assertSame( $first['post_id'], Game_Activity::convert_wish( $wish )['post_id'] );
		$this->assertSame( [ $first['post_id'] ], $this->acquisitions() );
	}

	public function test_a_draft_wish_converts(): void {
		$this->assertSame( 'created', Game_Activity::convert_wish( $this->wish( 'draft' ) )['status'] );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function refusals(): array {
		return [
			'not a wish'   => [ 'note' ],
			'trashed wish' => [ 'trash' ],
			'no post'      => [ 'missing' ],
			'subscriber'   => [ 'subscriber' ],
			'visitor'      => [ 'visitor' ],
			'other author' => [ 'contributor' ],
		];
	}

	/**
	 * @dataProvider refusals
	 *
	 * @param string $case Refusal case.
	 */
	public function test_a_refused_conversion_writes_nothing( string $case ): void {
		$wish = $this->wish();
		switch ( $case ) {
			case 'note':
				wp_set_object_terms( $wish, 'note', Taxonomy::TAXONOMY );
				break;
			case 'trash':
				wp_trash_post( $wish );
				break;
			case 'missing':
				$wish = PHP_INT_MAX;
				break;
			case 'visitor':
				wp_set_current_user( 0 );
				break;
			default:
				wp_set_current_user( self::factory()->user->create( [ 'role' => $case ] ) );
		}

		$result = Game_Activity::convert_wish( $wish );

		$this->assertWPError( $result );
		$this->assertNotSame( '', $result->get_error_message() );
		$this->assertSame( [], $this->acquisitions() );
		$this->assertSame( [], $this->catalog() );
	}

	public function test_a_held_conversion_returns_busy_and_writes_nothing(): void {
		$wish = $this->wish();
		$this->assertIsString( \PKIW\Write_Once::claim( Game_Activity::conversion_key( $wish ), '__return_true' ) );

		$result = Game_Activity::convert_wish( $wish );

		$this->assertWPError( $result );
		$this->assertSame( 'pkiw_conversion_busy', $result->get_error_code() );
		$this->assertSame( [], $this->acquisitions() );
	}

	/**
	 * FX-A6 with its price, published.
	 */
	private function priced_acquisition(): int {
		$id = Game_Activity::convert_wish( $this->wish(), [ 'cost' => self::PRICE ] )['post_id'];
		wp_publish_post( $id );
		wp_set_current_user( 0 );

		return $id;
	}

	public function test_fx_a6_the_price_is_stored(): void {
		$id = Game_Activity::convert_wish( $this->wish(), [ 'cost' => self::PRICE ] )['post_id'];

		$this->assertSame( self::PRICE, get_post_meta( $id, self::PRICE_KEY, true ) );
		$this->assertStringContainsString( self::PRICE, get_post_field( 'post_content', $id ), 'The card keeps its cost attribute.' );
		$this->assertSame( '', get_post_meta( $id, \PKIW\Meta_Fields::COST_PUBLIC_KEY, true ), 'Conversion never turns the cost public.' );
	}

	public function test_fx_a6_the_price_is_absent_from_the_rendered_card(): void {
		$id = $this->priced_acquisition();
		$this->go_to( get_permalink( $id ) );

		$html = do_blocks( (string) get_post_field( 'post_content', $id ) );

		$this->assertStringContainsString( 'Harbor Lights: Storm Season', $html, 'The card renders.' );
		$this->assertStringNotContainsString( self::PRICE, $html );
		$this->assertStringNotContainsString( '30.0', $html );
	}

	public function test_fx_a6_the_price_is_absent_from_rest_for_a_visitor(): void {
		$id = $this->priced_acquisition();

		$data = $this->rest( 'GET', '/wp/v2/posts/' . $id )->get_data();

		$this->assertSame( '', $data['meta'][ self::PRICE_KEY ] );
		$this->assertStringNotContainsString( self::PRICE, $data['content']['rendered'] );
		$this->assertStringNotContainsString( self::PRICE, (string) wp_json_encode( $data ) );
	}

	public function test_fx_a6_the_price_is_absent_from_the_feed(): void {
		$id = $this->priced_acquisition();
		$this->go_to( '/?feed=rss2' );
		$this->assertTrue( is_feed() );

		$content = null;
		while ( have_posts() ) {
			the_post();
			if ( get_the_ID() === $id ) {
				$content = get_the_content_feed( 'rss2' );
			}
		}

		$this->assertIsString( $content, 'The acquisition is in the feed loop.' );
		$this->assertStringContainsString( 'Harbor Lights: Storm Season', $content );
		$this->assertStringNotContainsString( self::PRICE, $content );
	}

	public function test_fx_a6_the_price_is_absent_from_the_atmosphere_document(): void {
		$id = $this->priced_acquisition();
		( new Atmosphere_Document_Map() )->register();
		$text = wp_strip_all_tags( html_entity_decode( (string) get_post_field( 'post_content', $id ), ENT_QUOTES, 'UTF-8' ) );

		$record = apply_filters(
			'atmosphere_transform_document',
			[
				'title'       => get_the_title( $id ),
				'description' => wp_trim_words( $text, 55, '...' ),
				'textContent' => $text,
			],
			get_post( $id )
		);

		$this->assertStringNotContainsString( self::PRICE, (string) wp_json_encode( $record ) );
	}

	public function test_acquisition_and_wish_stay_opt_in_for_standard_site(): void {
		$eligible = ( new Atmosphere_Eligibility() )->get_eligible_kinds();

		$this->assertNotContains( 'acquisition', $eligible );
		$this->assertNotContains( 'wish', $eligible );
	}
}
