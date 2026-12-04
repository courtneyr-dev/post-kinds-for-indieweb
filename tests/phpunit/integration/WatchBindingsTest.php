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
use PKIW\Card_Meta_Sync;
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

	public function test_upgrade_schedules_backfill_for_a_saved_watch_date(): void {
		$content = '<!-- wp:post-kinds-indieweb/watch-card {"mediaTitle":"Arrival","watchedAt":"2026-11-27 01:00:00"} /-->';
		$post_id = self::factory()->post->create( [ 'post_content' => $content ] );
		delete_post_meta( $post_id, Meta_Fields::PREFIX . 'watch_watched_at' );
		update_option( Card_Meta_Sync::BACKFILL_OPTION, '10' );
		wp_clear_scheduled_hook( Card_Meta_Sync::BACKFILL_HOOK );

		Card_Meta_Sync::maybe_schedule_backfill();
		$this->assertIsInt( wp_next_scheduled( Card_Meta_Sync::BACKFILL_HOOK ) );
		Card_Meta_Sync::run_backfill_event();

		$this->assertSame( 'November 27, 2026 1:00 am', $this->binding( 'watch_watched_at', $post_id ) );
		$this->assertSame( $content, get_post_field( 'post_content', $post_id ) );
	}

	public function test_saving_the_watch_defaults_replaces_stale_metadata(): void {
		$episode = '<!-- wp:post-kinds-indieweb/watch-card {"mediaType":"episode","seasonNumber":2,"episodeNumber":7,"isRewatch":true,"rating":4,"tmdbId":"329865","watchedAt":"2026-11-27 01:00:00"} /-->';
		$post_id = self::factory()->post->create( [ 'post_content' => $episode ] );
		$this->assertSame( 'S2E7', $this->binding( 'watch_facts', $post_id ) );
		$this->assertSame( 'Rewatch', $this->binding( 'watch_is_rewatch', $post_id ) );
		$this->assertSame( '★★★★☆', $this->binding( 'watch_stars', $post_id ) );

		// The editor omits the Movie and Rewatch-off defaults from the block comment.
		$movie = '<!-- wp:post-kinds-indieweb/watch-card {"tmdbId":"329865","watchedAt":""} /-->';
		wp_update_post( [ 'ID' => $post_id, 'post_content' => $movie ] );
		$this->assertSame( 'Film', $this->binding( 'watch_facts', $post_id ) );
		$this->assertNull( $this->binding( 'watch_is_rewatch', $post_id ) );
		$this->assertNull( $this->binding( 'watch_watched_at', $post_id ) );
		$this->assertNull( $this->binding( 'watch_stars', $post_id ) );
		$this->assertSame( 'https://www.themoviedb.org/movie/329865', $this->binding( 'watch_tmdb_url', $post_id ) );

		// The REST controller can replay the previous metadata after save_post.
		update_post_meta( $post_id, Meta_Fields::PREFIX . 'watch_media_type', 'episode' );
		update_post_meta( $post_id, Meta_Fields::PREFIX . 'watch_is_rewatch', true );
		update_post_meta( $post_id, Meta_Fields::PREFIX . 'watch_rating', 4 );
		update_post_meta( $post_id, Meta_Fields::PREFIX . 'watch_watched_at', '2026-11-27 01:00:00' );
		do_action( 'wp_after_insert_post', $post_id, get_post( $post_id ), true, null );

		$this->assertSame( 'Film', $this->binding( 'watch_facts', $post_id ) );
		$this->assertNull( $this->binding( 'watch_is_rewatch', $post_id ) );
		$this->assertNull( $this->binding( 'watch_watched_at', $post_id ) );
		$this->assertNull( $this->binding( 'watch_stars', $post_id ) );
	}

	public function test_imported_episodes_keep_their_type_show_and_provider_links(): void {
		$post_id = $this->watch_post(
			[
				'watch_type'    => 'episode',
				'watch_show'    => 'Severance',
				'watch_season'  => '2',
				'watch_episode' => '7',
				'watch_tmdb'    => '95396',
				'watch_imdb'    => 'tt11280740',
			]
		);

		$this->assertSame( 'TV Episode', $this->binding( 'watch_media_type', $post_id ) );
		$this->assertSame( 'Severance', $this->binding( 'watch_show_title', $post_id ) );
		$this->assertSame( 'S2E7', $this->binding( 'watch_facts', $post_id ) );
		$this->assertNull( $this->binding( 'watch_tmdb_url', $post_id ) );

		update_post_meta( $post_id, Meta_Fields::PREFIX . 'watch_tmdb_id', '111111' );
		$this->assertSame( 'https://www.themoviedb.org/tv/111111', $this->binding( 'watch_tmdb_url', $post_id ) );
		$this->assertSame( 'https://www.imdb.com/title/tt11280740', $this->binding( 'watch_imdb_url', $post_id ) );

		wp_update_post(
			[
				'ID'           => $post_id,
				'post_content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:post-kinds-indieweb/watch-card {"tmdbId":"329865"} /--></div><!-- /wp:group -->',
			]
		);
		$this->assertSame( 'Film', $this->binding( 'watch_facts', $post_id ) );
		$this->assertSame( 'https://www.themoviedb.org/movie/329865', $this->binding( 'watch_tmdb_url', $post_id ) );
	}

	public function test_legacy_episode_with_stored_movie_default_has_no_tmdb_movie_link(): void {
		$post_id = $this->watch_post(
			[
				'watch_type'       => 'episode',
				'watch_media_type' => 'movie',
				'watch_tmdb'       => '222222',
				'watch_tmdb_id'    => '222222',
			]
		);

		$this->assertNull( $this->binding( 'watch_tmdb_url', $post_id ) );

		update_post_meta( $post_id, Meta_Fields::PREFIX . 'watch_tmdb_id', '111111' );
		$this->assertNull( $this->binding( 'watch_tmdb_url', $post_id ) );
	}

	public function test_rating_save_keeps_legacy_watch_identity_until_explicitly_changed(): void {
		$post_id = $this->watch_post(
			[
				'watch_type' => 'episode',
				'watch_show' => 'Severance',
				'watch_imdb' => 'tt11280740',
			]
		);
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$defaults = [
			'_pkiw_watch_media_type' => 'movie',
			'_pkiw_watch_show_title' => '',
			'_pkiw_watch_imdb_id'    => '',
		];

		$request = new WP_REST_Request( 'POST', "/wp/v2/posts/{$post_id}" );
		$request->set_body_params(
			[
				'meta'                               => $defaults + [ '_pkiw_watch_rating' => 4 ],
				Block_Bindings::UNTOUCHED_STATUS_KEYS => array_keys( $defaults ),
			]
		);
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		foreach ( array_keys( $defaults ) as $key ) {
			$this->assertFalse( metadata_exists( 'post', $post_id, $key ), $key );
		}
		$this->assertSame( '★★★★☆', $this->binding( 'watch_stars', $post_id ) );
		$this->assertSame( 'TV Episode', $this->binding( 'watch_media_type', $post_id ) );
		$this->assertSame( 'Severance', $this->binding( 'watch_show_title', $post_id ) );
		$this->assertSame( 'https://www.imdb.com/title/tt11280740', $this->binding( 'watch_imdb_url', $post_id ) );

		$request = new WP_REST_Request( 'POST', "/wp/v2/posts/{$post_id}" );
		$request->set_body_params( [ 'meta' => $defaults ] );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( 'Movie', $this->binding( 'watch_media_type', $post_id ) );
		$this->assertNull( $this->binding( 'watch_imdb_url', $post_id ) );
	}

	public function test_episode_import_uses_the_series_tmdb_id(): void {
		$class   = new ReflectionClass( \PKIW\Import_Manager::class );
		$manager = $class->newInstanceWithoutConstructor();
		$build   = $class->getMethod( 'build_watch_payload' );
		$item    = [
			'type'    => 'episode',
			'tmdb_id' => 222222,
			'show'    => [ 'tmdb_id' => 111111 ],
		];
		[, $meta] = $build->invoke( $manager, $item );
		$this->assertSame( '111111', $meta['_pkiw_watch_tmdb_id'] );
		$this->assertSame( 222222, $meta['_pkiw_watch_tmdb'] );

		unset( $item['show'] );
		[, $meta] = $build->invoke( $manager, $item );
		$this->assertSame( '', $meta['_pkiw_watch_tmdb_id'] );
	}

	public function test_watch_stars_stop_at_five(): void {
		$post_id = $this->watch_post( [ 'watch_rating' => '8' ] );
		$this->assertSame( '★★★★★', $this->binding( 'watch_stars', $post_id ) );
	}

	public function test_watch_card_keeps_its_embed_classes(): void {
		$embed = static fn() => '<iframe src="https://example.invalid/embed/film"></iframe>';
		add_filter( 'pkiw_card_embed_html', $embed );
		try {
			$html = do_blocks( '<!-- wp:post-kinds-indieweb/watch-card {"mediaTitle":"Arrival","watchUrl":"https://example.invalid/film"} /-->' );
		} finally {
			remove_filter( 'pkiw_card_embed_html', $embed );
		}

		$tags = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( [ 'class_name' => 'pk-embed' ] ) );
		$this->assertTrue( $tags->has_class( 'pk-embed--video' ) );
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
