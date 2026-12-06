<?php
/**
 * Reviews linked to a game through game_ref.
 *
 * Fixtures FX-A7, FX-A8 and FX-W10 come from the Games Collector contract
 * (§9). Every ID is synthetic and no test sends a request. FX-C1 is a
 * stand-in post here: Games Collector isn't installed, and the test only
 * needs a record whose permalink and title must never reach a review.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Game_Ref;
use PKIW\Meta_Fields;
use PKIW\Review_Archive;
use PKIW\Taxonomy;

/**
 * A review carries game_ref to a catalog record or an external game, and a
 * review without one renders exactly as before.
 *
 * @group integration
 */
final class ReviewGameRefTest extends WP_UnitTestCase {

	/**
	 * The four per-provider play keys Game_Ref mirrors.
	 */
	private const PLAY_KEYS = [ '_pkiw_play_bgg_id', '_pkiw_play_rawg_id', '_pkiw_play_steam_id', '_pkiw_play_igdb_id' ];

	private string $original_stylesheet = '';

	private int $author_id = 0;

	public function set_up(): void {
		parent::set_up();
		$this->original_stylesheet = get_stylesheet();
		switch_theme( 'twentytwentyfive' );
		( new Taxonomy() )->create_default_terms();
		( new Meta_Fields() )->register_meta_fields();
		Game_Ref::register();
		\PKIW\register_play_kind();
		if ( null === \PKIW\Kind_Facts::reader( 'review' ) ) {
			( new Review_Archive() )->register();
		}
		update_option( 'posts_per_page', 20 );
		$this->set_permalink_structure( '/%postname%/' );
		get_taxonomy( Taxonomy::TAXONOMY )->add_rewrite_rules();
		flush_rewrite_rules( false );
		$this->author_id = self::factory()->user->create(
			[
				'display_name'  => 'Site Author',
				'user_nicename' => 'site-author',
				'user_email'    => 'site-author@example.org',
			]
		);
		// A server an earlier test built keeps the posts schema it cached then.
		$GLOBALS['wp_rest_server'] = null;
	}

	public function tear_down(): void {
		wp_reset_postdata();
		wp_set_current_user( 0 );
		$GLOBALS['wp_rest_server'] = null;
		switch_theme( $this->original_stylesheet );
		$this->set_permalink_structure( '' );
		parent::tear_down();
	}

	// FX-A7 and FX-A8: both reviews save and render.

	public function test_fx_a7_a_review_of_an_owned_game_saves_through_rest_and_renders(): void {
		$catalog = $this->catalog_stand_in();
		$ref     = $this->fx_a7_ref( $catalog );

		$id = $this->rest_review( 'Harbor Lights, revisited', $ref );

		$this->assertSame( Game_Ref::sanitize( $ref ), get_post_meta( $id, Game_Ref::META_KEY, true ), 'The review stores the sanitized game_ref.' );
		$this->assertSame( $catalog, get_post_meta( $id, Game_Ref::META_KEY, true )['catalog']['post_id'], 'The catalog link survives the save.' );

		$facts = Review_Archive::review_facts( $id );
		$this->assertSame( 'Harbor Lights', $facts['item_name'], 'The snapshot title names the reviewed item.' );
		$this->assertSame( 'https://boardgamegeek.com/boardgame/9000001', $facts['item_url'], 'The snapshot URL cites the work.' );

		$item = $this->top_review_item( $id );
		$this->assertSame( [ 'Harbor Lights' ], $item['properties']['name'] ?? [], 'The h-review item carries the game title.' );
		$this->assertSame( [ 'https://boardgamegeek.com/boardgame/9000001' ], $item['properties']['url'] ?? [], 'The h-review item cites BGG, not the catalog.' );

		// The single renders before the archive: an archive render runs
		// post_class, and Microformats then leaves the single unwrapped for
		// the rest of this process.
		$single = $this->render_single( $id );
		$entry  = $this->archive_entry_html( $id );
		$this->assertStringContainsString( '<p class="pkiw-review-entry__item p-item h-product"><span class="p-name">Harbor Lights</span></p>', $entry, 'The archive entry names the game.' );

		foreach ( [ $single, $entry ] as $html ) {
			$this->assertStringNotContainsString( (string) get_permalink( $catalog ), $html, 'No output links the catalog record (rule 6).' );
			$this->assertStringNotContainsString( '?p=' . $catalog, $html, 'No output links the catalog record by ID (rule 6).' );
			$this->assertStringNotContainsString( 'FX-C1 catalog record', $html, 'No output reads the catalog record (rule 5 is PKIW-PORTABLE\'s).' );
		}
	}

	public function test_fx_a8_a_review_of_a_game_played_elsewhere_saves_through_rest_and_renders(): void {
		$ref = [
			'ids'            => [
				[
					'provider' => 'rpggeek',
					'type'     => 'rpgitem',
					'id'       => '9000005',
				],
			],
			'classification' => 'rpg',
			'snapshot'       => [ 'title' => 'Lantern Wardens Core Rulebook' ],
			'match'          => 'id',
		];

		$id = $this->rest_review( 'Lantern Wardens at the club', $ref );

		$stored = get_post_meta( $id, Game_Ref::META_KEY, true );
		$this->assertSame( Game_Ref::sanitize( $ref ), $stored, 'The review stores the sanitized game_ref.' );
		$this->assertNull( $stored['catalog'], 'A review of a game played elsewhere claims no catalog record.' );

		$facts = Review_Archive::review_facts( $id );
		$this->assertSame( 'Lantern Wardens Core Rulebook', $facts['item_name'], 'The snapshot title names the reviewed item.' );
		$this->assertSame( 'https://rpggeek.com/rpgitem/9000005', $facts['item_url'], 'With no snapshot URL, the item cites the RPGGeek page.' );

		$item = $this->top_review_item( $id );
		$this->assertSame( [ 'Lantern Wardens Core Rulebook' ], $item['properties']['name'] ?? [], 'The h-review item carries the game title.' );
		$this->assertSame( [ 'https://rpggeek.com/rpgitem/9000005' ], $item['properties']['url'] ?? [], 'The h-review item cites rpggeek.com, never /boardgame/.' );

		$this->assertStringContainsString(
			'<p class="pkiw-review-entry__item p-item h-product"><span class="p-name">Lantern Wardens Core Rulebook</span></p>',
			$this->archive_entry_html( $id ),
			'The archive entry names the game.'
		);
	}

	public function test_an_unresolved_ref_renders_its_typed_title_as_plain_text(): void {
		$id = $this->review(
			'A ferry night',
			[],
			[
				'ids'      => [],
				'snapshot' => [
					'title' => 'harbour lights',
					'url'   => 'https://boardgamegeek.com/boardgame/9000001',
				],
				'match'    => 'unresolved',
			]
		);

		$facts = Review_Archive::review_facts( $id );

		$this->assertSame( 'harbour lights', $facts['item_name'], 'The typed title is kept (rule 3).' );
		$this->assertSame( '', $facts['item_url'], 'An unresolved ref links nowhere (rule 3).' );
		$this->assertSame( '<span class="p-item h-product"><span class="p-name">harbour lights</span></span>', Review_Archive::review_item_html( $facts, true ) );
	}

	public function test_a_ref_with_no_title_adds_no_item(): void {
		$id = $this->review( 'Untitled game night', [], [ 'ids' => [ 'bgg:boardgame:9000001' ] ] );

		$facts = Review_Archive::review_facts( $id );

		$this->assertSame( '', $facts['item_name'], 'No snapshot title means no item name; nothing is invented.' );
		$this->assertSame( '', $facts['item_url'], 'No item name means no item link.' );
		$this->assertSame( '', Review_Archive::review_item_html( $facts, true ) );
	}

	// review_item_name and review_item_url stay as they are.

	public function test_review_item_fields_outrank_game_ref_byte_for_byte(): void {
		$meta = [
			'rating'    => 4,
			'best'      => 5,
			'item_name' => 'Harbor Lights (1998 edition)',
			'item_url'  => 'https://items.example.com/harbor-lights',
		];
		$plain  = $this->review( 'Plain review', $meta, null, '2026-01-02 10:00:00' );
		$linked = $this->review( 'Plain review', $meta, $this->fx_a7_ref( $this->catalog_stand_in() ), '2026-01-02 10:00:00' );

		$this->assertSame( 'Harbor Lights (1998 edition)', Review_Archive::review_facts( $linked )['item_name'] );
		$this->assertSame( 'https://items.example.com/harbor-lights', Review_Archive::review_facts( $linked )['item_url'] );
		$this->assertSame(
			Review_Archive::review_item_html( Review_Archive::review_facts( $plain ), true ),
			Review_Archive::review_item_html( Review_Archive::review_facts( $linked ), true ),
			'A game_ref never rewrites the review fields.'
		);
	}

	public function test_a_review_item_name_without_url_gains_no_link_from_game_ref(): void {
		$id = $this->review( 'Named review', [ 'item_name' => 'My copy of Harbor Lights' ], $this->fx_a7_ref( $this->catalog_stand_in() ) );

		$facts = Review_Archive::review_facts( $id );

		$this->assertSame( 'My copy of Harbor Lights', $facts['item_name'] );
		$this->assertSame( '', $facts['item_url'], 'The game_ref fills an item only when the review names none.' );
	}

	public function test_a_star_rating_block_item_outranks_game_ref(): void {
		$content = '<!-- wp:post-kinds-indieweb/star-rating {"rating":4,"maxRating":5,"itemName":"Fictional Kettle","itemUrl":"https://items.example.com/kettle"} /-->';
		$id      = $this->review( 'Kettle review', [], $this->fx_a7_ref( $this->catalog_stand_in() ), '2026-01-01 10:00:00', $content );

		$facts = Review_Archive::review_facts( $id );

		$this->assertSame( 'Fictional Kettle', $facts['item_name'] );
		$this->assertSame( 'https://items.example.com/kettle', $facts['item_url'] );
	}

	public function test_an_existing_review_without_game_ref_renders_exactly_as_on_main(): void {
		$id = $this->review(
			'Lantern Review',
			[
				'rating'    => 4,
				'best'      => 5,
				'item_name' => 'Fictional Lantern',
				'item_url'  => 'https://items.example.com/lantern',
			],
			null,
			'2026-01-03 10:00:00',
			'<p>The beam held steady.</p>'
		);
		$category = get_term( (int) get_option( 'default_category' ), 'category' );

		$this->assertSame(
			[
				'rating'       => 4.0,
				'best'         => 5,
				'item_name'    => 'Fictional Lantern',
				'item_url'     => 'https://items.example.com/lantern',
				'rating_label' => 'Rated 4 of 5',
				'stars'        => [
					'value' => 4.0,
					'best'  => 5,
					'full'  => 4,
					'half'  => false,
					'empty' => 1,
				],
				'pullquote'    => '',
				'category'     => [
					'id'   => (int) $category->term_id,
					'name' => $category->name,
					'slug' => $category->slug,
					'link' => (string) get_term_link( $category ),
				],
			],
			Review_Archive::review_facts( $id ),
			'Every review fact matches main.'
		);
		$this->assertSame(
			'<span class="p-item h-product"><a class="p-name u-url" href="https://items.example.com/lantern">Fictional Lantern</a></span>',
			Review_Archive::review_item_html( Review_Archive::review_facts( $id ), true )
		);
		$this->assertSame(
			'<span class="pkiw-review-item"><a href="https://items.example.com/lantern">Fictional Lantern</a></span>',
			Review_Archive::review_item_html( Review_Archive::review_facts( $id ), false )
		);
		$this->assertSame(
			'<div class="h-review kind-review pkiw-singular-entry"><div class="e-content p-description"><p>The beam held steady.</p>' . "\n"
				. '</div><div class="post-kinds-indieweb-mf2-data" hidden><data class="p-rating" value="4"></data><data class="p-best" value="5"></data>'
				. '<span class="p-item h-product"><a class="p-name u-url" href="https://items.example.com/lantern">Fictional Lantern</a></span></div>'
				. '<a class="u-url" href="http://example.org/lantern-review/" hidden></a><time class="dt-published" datetime="2026-01-03T10:00:00+00:00" hidden></time>'
				. '<span hidden><span class="p-author h-card"><span class="p-name">Site Author</span><data class="u-url" value="http://example.org/author/site-author/"></data>'
				. '<data class="u-photo" value="https://secure.gravatar.com/avatar/25988e37d59d8dbf1b5d7923777c4994cb00bfe174ed42cf50aba2a896b2e2e6?s=96&#038;d=mm&#038;r=g"></data></span></span>'
				. '<span class="p-name" hidden>Lantern Review</span></div>',
			$this->filtered_content( $id ),
			'The single review body matches main.'
		);
		$this->assertSame(
			'<div class="pkiw-review-entry"><h3 class="pkiw-review-entry__title p-name"><a class="u-url" href="http://example.org/lantern-review/">Lantern Review</a></h3>'
				. '<p class="pkiw-review-entry__item p-item h-product"><span class="p-name">Fictional Lantern</span></p>'
				. '<data class="dt-published" value="2026-01-03T10:00:00+00:00" hidden></data>'
				. '<span hidden><span class="p-author h-card"><span class="p-name">Site Author</span><data class="u-url" value="http://example.org/author/site-author/"></data>'
				. '<data class="u-photo" value="https://secure.gravatar.com/avatar/25988e37d59d8dbf1b5d7923777c4994cb00bfe174ed42cf50aba2a896b2e2e6?s=96&amp;d=mm&amp;r=g"></data></span></span></div>',
			$this->archive_entry_html( $id ),
			'The archive entry matches main.'
		);
	}

	// The play keys: a review isn't a play.

	public function test_a_review_saved_through_rest_gets_no_play_keys(): void {
		$id = $this->rest_review( 'Harbor Lights, revisited', $this->fx_a7_ref( $this->catalog_stand_in() ) );

		$this->assertSame( array_fill_keys( self::PLAY_KEYS, false ), $this->play_key_rows( $id ), 'A review gets no _pkiw_play_* rows.' );
		$this->assertSame( '', \PKIW\play_group( $id ), 'A review joins no play group.' );
	}

	public function test_updating_a_reviews_game_ref_writes_no_play_keys(): void {
		$id = $this->review( 'Steam review', [], [ 'ids' => [ 'rawg:game:9000008', 'steam:app:9000009' ] ] );
		update_post_meta( $id, Game_Ref::META_KEY, [ 'ids' => [ 'bgg:boardgameexpansion:9000003', 'igdb:game:9000011' ] ] );

		$this->assertSame( array_fill_keys( self::PLAY_KEYS, false ), $this->play_key_rows( $id ) );
	}

	public function test_a_play_with_the_same_ref_still_mirrors(): void {
		$id = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		wp_set_object_terms( $id, 'play', Taxonomy::TAXONOMY );
		update_post_meta( $id, Game_Ref::META_KEY, $this->fx_a7_ref( $this->catalog_stand_in() ) );

		$this->assertSame( '9000001', get_post_meta( $id, '_pkiw_play_bgg_id', true ), 'Plays keep the mirror.' );
		$this->assertSame( 'board', \PKIW\play_group( $id ) );
	}

	// Helpers.

	/**
	 * FX-A7's game_ref: FX-W1 linked to the catalog record.
	 *
	 * @param int $catalog Catalog record post ID.
	 * @return array<string, mixed>
	 */
	private function fx_a7_ref( int $catalog ): array {
		return [
			'ids'      => [
				[
					'provider' => 'bgg',
					'type'     => 'boardgame',
					'id'       => '9000001',
				],
			],
			'catalog'  => [
				'plugin'  => 'games-collector',
				'post_id' => $catalog,
			],
			'snapshot' => [
				'title'       => 'Harbor Lights',
				'url'         => 'https://boardgamegeek.com/boardgame/9000001',
				'year'        => '1998',
				'captured_at' => '2026-12-06',
			],
			'match'    => 'selected',
		];
	}

	/**
	 * A published stand-in for catalog record FX-C1.
	 *
	 * @return int Post ID.
	 */
	private function catalog_stand_in(): int {
		return self::factory()->post->create(
			[
				'post_status' => 'publish',
				'post_title'  => 'FX-C1 catalog record',
				'post_name'   => 'fx-c1-catalog-record',
			]
		);
	}

	/**
	 * A published review, written the way existing tests write them.
	 *
	 * @param string                    $title   Title.
	 * @param array<string, mixed>      $meta    Review meta suffix => value.
	 * @param array<string, mixed>|null $ref     game_ref, or null for none.
	 * @param string                    $date    Post date.
	 * @param string                    $content Post content.
	 * @return int Post ID.
	 */
	private function review( string $title, array $meta, ?array $ref, string $date = '2026-01-01 10:00:00', string $content = '' ): int {
		$id = self::factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_author'  => $this->author_id,
				'post_date'    => $date,
				'post_content' => $content,
			]
		);
		$this->assertNotWPError( wp_set_object_terms( $id, 'review', Taxonomy::TAXONOMY ) );
		foreach ( $meta as $suffix => $value ) {
			update_post_meta( $id, Meta_Fields::PREFIX . 'review_' . $suffix, $value );
		}
		if ( null !== $ref ) {
			update_post_meta( $id, Game_Ref::META_KEY, $ref );
		}

		return $id;
	}

	/**
	 * Create a review through REST as an editor, kind and game_ref in one request.
	 *
	 * @param string               $title Title.
	 * @param array<string, mixed> $ref   game_ref.
	 * @return int Post ID.
	 */
	private function rest_review( string $title, array $ref ): int {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts' );
		// class_list runs post_class, which tells Microformats the theme wrapped
		// this post; a page render in the same process would then skip the
		// singular h-review wrapper. A real visit is a separate request.
		$request->set_query_params( [ '_fields' => 'id,meta' ] );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			(string) wp_json_encode(
				[
					'title'   => $title,
					'status'  => 'publish',
					'content' => '<!-- wp:paragraph --><p>A fine evening.</p><!-- /wp:paragraph -->',
					'kind'    => [ get_term_by( 'slug', 'review', Taxonomy::TAXONOMY )->term_id ],
					'meta'    => [ Game_Ref::META_KEY => $ref ],
				]
			)
		);

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 201, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$id = (int) $response->get_data()['id'];
		$this->assertTrue( has_term( 'review', Taxonomy::TAXONOMY, $id ), 'The REST post is a review.' );
		$this->assertSame( Game_Ref::sanitize( $ref ), $response->get_data()['meta'][ Game_Ref::META_KEY ], 'REST returns the stored game_ref.' );
		wp_set_current_user( 0 );

		return $id;
	}

	/**
	 * Whether each play key has a row.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, bool>
	 */
	private function play_key_rows( int $post_id ): array {
		$rows = [];
		foreach ( self::PLAY_KEYS as $key ) {
			$rows[ $key ] = metadata_exists( 'post', $post_id, $key );
		}

		return $rows;
	}

	/**
	 * The review's single page through the block template.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function render_single( int $post_id ): string {
		$this->go_to_post( $post_id );
		$template = resolve_block_template( 'single', [ 'single-post.php', 'single.php', 'singular.php', 'index.php' ], '' );
		$this->assertNotNull( $template, 'No block template resolved for the review single.' );

		global $_wp_current_template_id, $_wp_current_template_content;
		$_wp_current_template_id      = $template->id;
		$_wp_current_template_content = $template->content;

		$html = get_the_block_template_html();
		$this->assertStringContainsString( 'h-review', $html, 'The single rendered the review.' );

		return $html;
	}

	/**
	 * The review's filtered post content on its single page.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function filtered_content( int $post_id ): string {
		$this->go_to_post( $post_id );

		return apply_filters( 'the_content', get_post_field( 'post_content', $post_id ) );
	}

	/**
	 * Go to a post's single page as a visitor.
	 *
	 * @param int $post_id Post ID.
	 */
	private function go_to_post( int $post_id ): void {
		wp_set_current_user( 0 );
		$this->go_to( (string) get_permalink( $post_id ) );
		$this->assertTrue( is_singular(), 'The request resolves as singular.' );
		setup_postdata( get_post( $post_id ) );
	}

	/**
	 * The p-item of the page's one top-level h-review.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed>
	 */
	private function top_review_item( int $post_id ): array {
		$parsed = \Mf2\parse( $this->render_single( $post_id ), (string) get_permalink( $post_id ) );
		$this->assertCount( 1, $parsed['items'] ?? [], 'The page has exactly one top-level mf2 item.' );
		$this->assertSame( [ 'h-review' ], $parsed['items'][0]['type'] ?? [], 'The top-level item is the review.' );
		$this->assertCount( 1, $parsed['items'][0]['properties']['item'] ?? [], 'The h-review has one p-item.' );

		return $parsed['items'][0]['properties']['item'][0];
	}

	/**
	 * The review's entry on /kind/review/, serialized.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function archive_entry_html( int $post_id ): string {
		wp_set_current_user( 0 );
		$this->go_to( (string) get_term_link( 'review', Taxonomy::TAXONOMY ) );
		$template = resolve_block_template( 'taxonomy', [ 'taxonomy-kind-review.php', 'taxonomy-kind.php', 'taxonomy.php', 'archive.php', 'index.php' ], '' );
		$this->assertNotNull( $template, 'No block template resolved for the review archive.' );

		global $_wp_current_template_id, $_wp_current_template_content;
		$_wp_current_template_id      = $template->id;
		$_wp_current_template_content = $template->content;

		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8"?><div>' . get_the_block_template_html() . '</div>' );
		libxml_clear_errors();
		$href  = (string) get_permalink( $post_id );
		$nodes = ( new DOMXPath( $dom ) )->query( '//div[@class="pkiw-review-entry"][.//a[@href="' . $href . '"]]' );
		$this->assertSame( 1, $nodes ? $nodes->length : 0, 'The archive lists the review exactly once.' );

		return (string) $dom->saveHTML( $nodes->item( 0 ) );
	}
}
