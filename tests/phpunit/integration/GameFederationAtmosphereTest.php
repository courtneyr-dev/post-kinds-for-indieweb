<?php
/**
 * standard.site eligibility and payloads of the game fixtures, through a real ATmosphere.
 *
 * @package PKIW
 */

declare(strict_types=1);

require_once __DIR__ . '/GameFederationFixtures.php';

use PKIW\Game_Ref;
use PKIW\Taxonomy;

/**
 * Runs ATmosphere's own publish gate and its Document and Bluesky Post
 * transformers. Composer installs the plugin (see tests/phpunit/bootstrap.php);
 * without it these tests fail rather than skip, because a skipped
 * federation guarantee is an untested one.
 *
 * A wish and an acquisition stay off standard.site until their author opts
 * in, even with a game_ref; a play and a review are on unless the author
 * opts out. Once a post is published, its document and Bluesky post carry
 * no player name, score, price or catalog link.
 *
 * @group integration
 * @group atmosphere
 */
final class GameFederationAtmosphereTest extends WP_UnitTestCase {

	use Game_Federation_Fixtures;

	public function set_up(): void {
		parent::set_up();
		if ( ! defined( 'ATMOSPHERE_VERSION' ) ) {
			$this->fail( 'Run composer install, or set PKIW_TESTS_ATMOSPHERE_FILE to an ATmosphere checkout: these guarantees run against its code.' );
		}
		( new Taxonomy() )->create_default_terms();
		( new \PKIW\Meta_Fields() )->register_meta_fields();
		Game_Ref::register();
		\PKIW\register_play_kind();
		// The test framework unregisters every meta key between tests.
		if ( ! registered_meta_key_exists( 'post', 'atmosphere_disabled', 'post' ) ) {
			( new \Atmosphere\Atmosphere() )->register_share_meta();
		}
		add_filter( 'pre_http_request', [ $this, 'refuse_request' ], 10, 3 );
		add_filter( 'pkiw_set_featured_from_artwork', '__return_false' );
		$this->register_catalog();
		wp_set_current_user( 0 );
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		$this->unregister_catalog();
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
	 * Whether ATmosphere would publish the post now.
	 *
	 * @param int $id Post ID.
	 */
	private function publishable( int $id ): bool {
		clean_post_cache( $id );

		return (bool) \Atmosphere\is_post_publishable( get_post( $id ) );
	}

	public function test_fx_a5_wish_and_fx_a6_acquisition_stay_off_standard_site_by_default(): void {
		$wish        = $this->fx_a5();
		$acquisition = $this->fx_a6( $wish );

		$this->assertIsArray( get_post_meta( $wish, Game_Ref::META_KEY, true ), 'FX-A5 has a game_ref.' );
		$this->assertIsArray( get_post_meta( $acquisition, Game_Ref::META_KEY, true ), 'FX-A6 has a game_ref.' );
		$this->assertSame( 'publish', get_post_status( $acquisition ) );
		$this->assertFalse( $this->publishable( $wish ), 'A wish with a game_ref is opt-in.' );
		$this->assertFalse( $this->publishable( $acquisition ), 'An acquisition with a game_ref is opt-in.' );
	}

	public function test_an_authors_opt_in_publishes_a_wish_and_an_acquisition(): void {
		$wish        = $this->fx_a5();
		$acquisition = $this->fx_a6( $wish );

		update_post_meta( $wish, 'atmosphere_disabled', '' );
		update_post_meta( $acquisition, 'atmosphere_disabled', '' );

		$this->assertTrue( $this->publishable( $wish ), 'The author opted the wish in.' );
		$this->assertTrue( $this->publishable( $acquisition ), 'The author opted the acquisition in.' );
	}

	public function test_plays_and_a_review_with_a_game_ref_stay_on_and_an_opt_out_wins(): void {
		$plays  = [ $this->fx_a1(), $this->fx_a4() ];
		$review = $this->fx_a7();

		foreach ( [ ...$plays, $review ] as $id ) {
			$this->assertTrue( $this->publishable( $id ), get_the_title( $id ) . ' is on by default.' );
		}

		update_post_meta( $plays[1], 'atmosphere_disabled', '1' );
		$this->assertFalse( $this->publishable( $plays[1] ), 'The author opted FX-A4 out.' );
	}

	/**
	 * Each fixture, opted in where it is opt-in.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function fixtures(): array {
		return [
			'FX-A1 play'        => [ 'fx_a1' ],
			'FX-A4 play'        => [ 'fx_a4' ],
			'FX-A5 wish'        => [ 'fx_a5' ],
			'FX-A6 acquisition' => [ 'fx_a6' ],
			'FX-A7 review'      => [ 'fx_a7' ],
		];
	}

	/**
	 * @dataProvider fixtures
	 *
	 * @param string $fixture Fixture method.
	 */
	public function test_the_document_and_bluesky_post_carry_no_private_value( string $fixture ): void {
		$id = $this->{$fixture}();
		update_post_meta( $id, 'atmosphere_disabled', '' );
		$this->assertTrue( $this->publishable( $id ), 'The post publishes.' );
		$post = get_post( $id );

		$document = ( new \Atmosphere\Transformer\Document( $post ) )->transform();
		$this->assertSame( 'site.standard.document', $document['$type'] ?? null, 'The Document transformer ran.' );
		$this->assertSame( get_the_title( $post ), $document['title'] ?? null, 'The document carries the post title.' );
		$this->assert_no_private_values( (string) wp_json_encode( $document, JSON_UNESCAPED_SLASHES ), 'The standard.site document' );

		$bsky = ( new \Atmosphere\Transformer\Post( $post ) )->transform();
		$this->assertSame( 'app.bsky.feed.post', $bsky['$type'] ?? null, 'The Post transformer ran.' );
		$this->assertNotSame( '', (string) ( $bsky['text'] ?? '' ), 'The Bluesky post has text.' );
		$this->assert_no_private_values( (string) wp_json_encode( $bsky, JSON_UNESCAPED_SLASHES ), 'The Bluesky post' );
	}
}
