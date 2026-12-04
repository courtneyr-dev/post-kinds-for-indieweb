<?php
/**
 * Watch bindings and the watch card's class contract (design-system slice "watch").
 *
 * A theme builds the watch single and the Stream's watch card from core blocks bound to
 * `post-kinds-indieweb/kind-meta`, so every field the theme prints needs a key, and the card
 * keeps the classes the theme styles.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Block_Bindings;
use PKIW\Meta_Fields;
use PKIW\Taxonomy;

/**
 * @group integration
 */
final class WatchBindingsTest extends WP_UnitTestCase {

	/**
	 * Every new key, the meta it needs and the value it must return.
	 *
	 * @return array<string, array{0: string, 1: array<string, string>, 2: string}>
	 */
	public static function keys(): array {
		return [
			'director'       => [ 'watch_director', [ 'watch_director' => 'Denis Villeneuve' ], 'Denis Villeneuve' ],
			'media type'     => [ 'watch_media_type', [ 'watch_media_type' => 'episode' ], 'TV Episode' ],
			'show title'     => [ 'watch_show_title', [ 'watch_show_title' => 'Severance' ], 'Severance' ],
			'season'         => [ 'watch_season', [ 'watch_season' => '2' ], '2' ],
			'episode'        => [ 'watch_episode', [ 'watch_episode' => '7' ], '7' ],
			'episode title'  => [ 'watch_episode_title', [ 'watch_episode_title' => 'Chikhai Bardo' ], 'Chikhai Bardo' ],
			'rewatch'        => [ 'watch_is_rewatch', [ 'watch_is_rewatch' => '1' ], 'Rewatch' ],
			'watched at'     => [ 'watch_watched_at', [ 'watch_watched_at' => '2026-11-27 01:00:00' ], 'November 27, 2026 1:00 am' ],
			'service label'  => [ 'watch_service_label', [ 'watch_url' => 'https://www.netflix.com/title/80117401' ], 'Netflix' ],
			'imdb id'        => [ 'watch_imdb_id', [ 'watch_imdb_id' => 'tt2543164' ], 'tt2543164' ],
			'tmdb id'        => [ 'watch_tmdb_id', [ 'watch_tmdb_id' => '329865' ], '329865' ],
			'imdb url'       => [ 'watch_imdb_url', [ 'watch_imdb_id' => 'tt2543164' ], 'https://www.imdb.com/title/tt2543164' ],
			'tmdb url, film' => [ 'watch_tmdb_url', [ 'watch_tmdb_id' => '329865', 'watch_media_type' => 'movie' ], 'https://www.themoviedb.org/movie/329865' ],
			'tmdb url, tv'   => [ 'watch_tmdb_url', [ 'watch_tmdb_id' => '95396', 'watch_media_type' => 'episode' ], 'https://www.themoviedb.org/tv/95396' ],
			'facts, film'    => [ 'watch_facts', [ 'watch_year' => '2016', 'watch_media_type' => 'movie', 'watch_director' => 'Denis Villeneuve' ], '2016 · Film · Denis Villeneuve' ],
			'facts, episode' => [ 'watch_facts', [ 'watch_media_type' => 'episode', 'watch_season' => '2', 'watch_episode' => '7' ], 'S2E7' ],
			'facts, season'  => [ 'watch_facts', [ 'watch_media_type' => 'tv', 'watch_season' => '3' ], 'Season 3' ],
			'stars'          => [ 'watch_stars', [ 'watch_rating' => '3.5' ], '★★★½☆' ],
		];
	}

	public function set_up(): void {
		parent::set_up();
		( new Meta_Fields() )->register_meta_fields();
		update_option( 'date_format', 'F j, Y' );
		update_option( 'time_format', 'g:i a' );
	}

	/**
	 * @dataProvider keys
	 *
	 * @param string                $key      Binding key.
	 * @param array<string, string> $meta     Meta to store, without the prefix.
	 * @param string                $expected Value the key returns.
	 */
	public function test_key_returns_the_stored_value( string $key, array $meta, string $expected ): void {
		$post_id = $this->watch_post( $meta );

		$this->assertSame( $expected, $this->binding( $key, $post_id ) );
	}

	/**
	 * @dataProvider keys
	 *
	 * @param string                $key  Binding key.
	 * @param array<string, string> $meta Meta to store, without the prefix.
	 */
	public function test_key_is_empty_when_nothing_is_stored( string $key, array $meta ): void {
		unset( $meta );
		$post_id = $this->watch_post( [] );

		// The registered default type is 'movie', and the card reads an unset type as a movie too.
		if ( 'watch_media_type' === $key ) {
			$this->assertSame( 'Movie', $this->binding( $key, $post_id ) );
			return;
		}
		if ( 'watch_facts' === $key ) {
			$this->assertSame( 'Film', $this->binding( $key, $post_id ) );
			return;
		}
		$this->assertContains( $this->binding( $key, $post_id ), [ null, '' ], $key );
	}

	/**
	 * @dataProvider keys
	 *
	 * @param string                $key  Binding key.
	 * @param array<string, string> $meta Meta to store, without the prefix.
	 */
	public function test_key_prints_nothing_behind_a_password( string $key, array $meta ): void {
		$post_id = $this->watch_post( $meta, [ 'post_password' => 'secret' ] );

		$this->assertSame( '', $this->binding( $key, $post_id ) );
	}

	/**
	 * @dataProvider keys
	 *
	 * @param string                $key  Binding key.
	 * @param array<string, string> $meta Meta to store, without the prefix.
	 */
	public function test_key_prints_nothing_when_public_eligibility_hides_the_post( string $key, array $meta ): void {
		$post_id = $this->watch_post( $meta, [ 'post_status' => 'draft' ], [ 'watch', 'follow' ] );
		$this->assertTrue( \PKIW\Public_Eligibility::hides( $post_id ) );

		$this->assertSame( '', $this->binding( $key, $post_id ) );
	}

	public function test_rewatch_false_prints_nothing(): void {
		$post_id = $this->watch_post( [ 'watch_is_rewatch' => '0' ] );

		$this->assertContains( $this->binding( 'watch_is_rewatch', $post_id ), [ null, '' ] );
	}

	public function test_unknown_host_reads_watch(): void {
		$post_id = $this->watch_post( [ 'watch_url' => 'https://films.example.invalid/arrival' ] );

		$this->assertSame( 'Watch', $this->binding( 'watch_service_label', $post_id ) );
	}

	public function test_lookalike_host_is_not_the_service(): void {
		$post_id = $this->watch_post( [ 'watch_url' => 'https://notnetflix.com/title/1' ] );

		$this->assertSame( 'Watch', $this->binding( 'watch_service_label', $post_id ) );
	}

	public function test_card_save_syncs_watched_at_to_meta(): void {
		$content = '<!-- wp:post-kinds-indieweb/watch-card {"mediaTitle":"Arrival","watchedAt":"2026-11-27 01:00:00"} /-->';
		$post_id = self::factory()->post->create( [ 'post_content' => $content ] );
		wp_set_object_terms( $post_id, 'watch', Taxonomy::TAXONOMY );
		wp_update_post( [ 'ID' => $post_id, 'post_content' => $content ] );

		$this->assertSame( '2026-11-27 01:00:00', get_post_meta( $post_id, Meta_Fields::PREFIX . 'watch_watched_at', true ) );
	}

	public function test_watched_at_is_registered_meta(): void {
		$this->assertTrue( registered_meta_key_exists( 'post', Meta_Fields::PREFIX . 'watch_watched_at', 'post' ) );
	}

	/**
	 * The classes a theme styles the watch card by. Changing one is a breaking change for themes.
	 */
	public function test_watch_card_keeps_its_class_contract(): void {
		$post_id = $this->watch_post( [] );
		$GLOBALS['post'] = get_post( $post_id );
		setup_postdata( $GLOBALS['post'] );

		$html = do_blocks(
			'<!-- wp:post-kinds-indieweb/watch-card {"mediaTitle":"Arrival","mediaType":"episode","showTitle":"Show","seasonNumber":1,"episodeNumber":2,"releaseYear":2016,"director":"Denis Villeneuve","rating":4,"isRewatch":true,"imdbId":"tt2543164","tmdbId":"329865","watchedAt":"2026-11-27 01:00:00","review":"Holds up.","posterImage":"https://example.invalid/p.jpg"} /-->'
		);
		wp_reset_postdata();

		$tags = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( 'article' ), 'The card is an <article>.' );
		foreach ( [ 'wp-block-post-kinds-indieweb-watch-card', 'pk-card', 'k-watch', 'h-cite', 'u-watch-of' ] as $class ) {
			$this->assertTrue( (bool) $tags->has_class( $class ), "The card carries .{$class}." );
		}

		foreach ( [ 'pk-badge', 'pk-body', 'pk-kindlabel', 'pk-caption', 'pk-title', 'pk-sub', 'pk-rewatch', 'pk-stars', 'pk-note', 'pk-meta', 'pk-link', 'pk-dot', 'dt-published' ] as $part ) {
			$tags = new WP_HTML_Tag_Processor( $html );
			$this->assertTrue( $tags->next_tag( [ 'class_name' => $part ] ), "The card prints a .{$part} part." );
		}
	}

	/**
	 * The Watch Log pattern paints with no theme palette slug, px size or radius, so it reads
	 * the same on any theme (plugin acceptance on default themes).
	 */
	public function test_watch_log_pattern_carries_no_theme_paint(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 3 ) . '/patterns/watch-log.php' );

		$this->assertDoesNotMatchRegularExpression( '/"(backgroundColor|textColor)"|has-[a-z-]+-(background-)?color/', $source );
		$this->assertDoesNotMatchRegularExpression( '/\\d+px/', $source );
		$this->assertStringNotContainsString( 'radius', $source );
	}

	/**
	 * A watch post with prefixed meta.
	 *
	 * @param array<string, string> $meta  Meta without the prefix.
	 * @param array<string, mixed>  $args  Post overrides.
	 * @param string[]              $kinds Kind slugs.
	 * @return int
	 */
	private function watch_post( array $meta, array $args = [], array $kinds = [ 'watch' ] ): int {
		$post_id = self::factory()->post->create( $args );
		wp_set_object_terms( $post_id, $kinds, Taxonomy::TAXONOMY );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $post_id, Meta_Fields::PREFIX . $key, $value );
		}
		return $post_id;
	}

	/**
	 * Resolve a binding key for a post, as a paragraph's content.
	 *
	 * @param string $key     Binding key.
	 * @param int    $post_id Post ID.
	 * @return string|null
	 */
	private function binding( string $key, int $post_id ): ?string {
		$block = new WP_Block(
			[
				'blockName' => 'core/paragraph',
				'attrs'     => [],
			]
		);
		$block->context['postId'] = $post_id;
		return ( new Block_Bindings() )->get_binding_value( [ 'key' => $key ], $block, 'content' );
	}
}
