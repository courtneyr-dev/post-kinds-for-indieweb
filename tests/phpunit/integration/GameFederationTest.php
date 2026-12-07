<?php
/**
 * Federation eligibility of the game fields on core surfaces (FED-AUDIT).
 *
 * @package PKIW
 */

declare(strict_types=1);

require_once __DIR__ . '/GameFederationFixtures.php';

use PKIW\Game_Ref;
use PKIW\Taxonomy;

/**
 * What a play, wish, acquisition and review linked to a game send out
 * through the page's microformats, RSS2 and Atom, and the text ActivityPub
 * builds a post from.
 *
 * A play's game is named in its microformats by the card's provider URL,
 * never by the catalog record. The classification row and the session
 * fields have no microformats property. Player names, scores and the
 * acquisition price reach no feed, no microformats and no ActivityPub
 * source text.
 *
 * ActivityPub isn't in the test runtime. Its surface is reasoned from
 * ActivityPub 9.3.1: the summary comes from raw post_content stripped of
 * tags (includes/functions-post.php:363-378), and the object content from
 * the_content. Both are asserted here; the plugin's own transformer isn't
 * run.
 *
 * Every absence check first proves the post rendered or appeared, so an
 * empty page fails instead of passing.
 *
 * @group integration
 */
final class GameFederationTest extends WP_UnitTestCase {

	use Game_Federation_Fixtures;

	public function set_up(): void {
		parent::set_up();
		( new Taxonomy() )->create_default_terms();
		// The test framework wipes registered meta between tests.
		( new \PKIW\Meta_Fields() )->register_meta_fields();
		Game_Ref::register();
		\PKIW\register_play_kind();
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
	 * The page's parsed microformats.
	 *
	 * @param int $id Post ID.
	 * @return array<string, mixed>
	 */
	private function mf2( int $id ): array {
		$mf2 = \Mf2\parse( $this->page_content( $id ), (string) get_permalink( $id ) );
		$this->assertNotEmpty( $mf2['items'], 'The page carries microformats.' );

		return $mf2;
	}

	/**
	 * The first h-cite under a play-of property, anywhere in the items.
	 *
	 * @param array<int, mixed> $items Parsed items.
	 * @return array<string, mixed>|null
	 */
	private function play_of( array $items ): ?array {
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			foreach ( $item['properties'] ?? [] as $name => $values ) {
				foreach ( $values as $value ) {
					if ( 'play-of' === $name && is_array( $value ) && in_array( 'h-cite', $value['type'] ?? [], true ) ) {
						return $value;
					}
				}
				$found = $this->play_of( array_filter( $values, 'is_array' ) );
				if ( null !== $found ) {
					return $found;
				}
			}
			$found = $this->play_of( $item['children'] ?? [] );
			if ( null !== $found ) {
				return $found;
			}
		}

		return null;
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

	// mf2.

	public function test_fx_a1_microformats_name_the_game_by_its_provider_url_and_not_the_catalog(): void {
		$id  = $this->fx_a1();
		$mf2 = $this->mf2( $id );

		$cite = $this->play_of( $mf2['items'] );
		$this->assertIsArray( $cite, 'The page has a play-of h-cite.' );
		$this->assertSame(
			[
				'name' => [ 'Harbor Lights' ],
				'uid'  => [ 'https://boardgamegeek.com/boardgame/9000001' ],
				'url'  => [ 'https://boardgamegeek.com/boardgame/9000001' ],
			],
			$this->sorted( $cite['properties'] ),
			'The h-cite names the game by its title and BGG URL only.'
		);
		$this->assertSame( $this->fx_c1, Game_Ref::sanitize( get_post_meta( $id, Game_Ref::META_KEY, true ) )['catalog']['post_id'] ?? null, 'FX-A1 is linked to FX-C1.' );
		$this->assert_no_private_values( (string) wp_json_encode( $mf2 ), 'FX-A1 microformats' );
	}

	public function test_fx_a4_microformats_carry_the_title_and_no_classification_session_or_players(): void {
		$id = $this->fx_a4();
		$this->assertSame( 'journaling-rpg', get_post_meta( $id, '_pkiw_game_classification', true ), 'FX-A4 has its classification row.' );
		$mf2 = $this->mf2( $id );

		$cite = $this->play_of( $mf2['items'] );
		$this->assertIsArray( $cite, 'The page has a play-of h-cite.' );
		$this->assertSame( [ 'name' => [ 'Salt and Ink' ] ], $this->sorted( $cite['properties'] ), 'A game with no IDs is named by its title only.' );

		$json = (string) wp_json_encode( $mf2 );
		$this->assertStringNotContainsString( 'journaling-rpg', $json, 'The classification has no microformats property.' );
		$this->assert_no_private_values( $json, 'FX-A4 microformats' );
	}

	public function test_players_stay_out_of_the_page_an_editor_views(): void {
		$id = $this->fx_a4();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$page = $this->page_content( $id );

		$this->assertStringContainsString( 'Salt and Ink', $page, 'The card rendered.' );
		$this->assert_no_private_values( $page, 'The page an editor views' );
	}

	// RSS2 and Atom.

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
	public function test_a_whole_feed_with_every_game_fixture_carries_no_private_value( string $type ): void {
		$this->fx_a1();
		$this->fx_a4();
		$this->fx_a6( $this->fx_a5() );
		$this->fx_a7();

		$doc = $this->feed_document( $type );

		foreach ( [ 'Played Harbor Lights', 'Played Salt and Ink', 'Wish: Storm Season', 'Harbor Lights: Storm Season', 'Harbor Lights, reviewed' ] as $title ) {
			$this->assertStringContainsString( $title, $doc, 'The ' . $type . ' feed lists ' . $title . '.' );
		}
		$this->assertStringContainsString( 'boardgamegeek.com/boardgame/9000001', $doc, 'FX-A1 names its game by provider URL.' );
		$this->assert_no_private_values( $doc, 'The ' . $type . ' feed' );
	}

	// ActivityPub (reasoned: not in the runtime).

	/**
	 * Each fixture that ActivityPub would federate.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function activitypub_fixtures(): array {
		return [
			'FX-A1 play'        => [ 'fx_a1', 'Harbor Lights' ],
			'FX-A4 play'        => [ 'fx_a4', 'Salt and Ink' ],
			'FX-A5 wish'        => [ 'fx_a5', 'Harbor Lights: Storm Season' ],
			'FX-A6 acquisition' => [ 'fx_a6', 'Harbor Lights: Storm Season' ],
			'FX-A7 review'      => [ 'fx_a7', 'A tight trading game.' ],
		];
	}

	/**
	 * @dataProvider activitypub_fixtures
	 *
	 * @param string $fixture Fixture method.
	 * @param string $visible Text the content must show.
	 */
	public function test_the_activitypub_content_and_summary_sources_carry_no_private_value( string $fixture, string $visible ): void {
		$id      = $this->{$fixture}();
		$content = $this->page_content( $id );
		$this->assertStringContainsString( $visible, $content, 'The content rendered.' );
		$this->assert_no_private_values( $content, 'The ActivityPub content source' );

		$post    = get_post( $id );
		$summary = html_entity_decode( wp_strip_all_tags( strip_shortcodes( sanitize_post_field( 'post_content', $post->post_content, $post->ID ) ) ), ENT_QUOTES, 'UTF-8' );
		$this->assert_no_private_values( $summary . ' ' . get_the_excerpt( $post ), 'The ActivityPub summary source' );
	}

	/**
	 * Properties sorted by name, for an order-free comparison.
	 *
	 * @param array<string, mixed> $properties Parsed properties.
	 * @return array<string, mixed>
	 */
	private function sorted( array $properties ): array {
		ksort( $properties );

		return $properties;
	}
}
