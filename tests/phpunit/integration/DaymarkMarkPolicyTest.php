<?php
/**
 * Daymark Mark policy: classification, kind archive membership and semantic
 * output, without Daymark loaded.
 *
 * Marks here are posts carrying the meta Daymark 0.23.0 writes
 * (`_daymark_is_mark`, `_daymark_primary_type`, `_daymark_in_reply_to`,
 * `_daymark_repost_of`, `_daymark_like_of`, `_daymark_location`). The real
 * Daymark lifecycle runs in tests/phpunit/integration-daymark.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Checkin_Map;
use PKIW\Follow_Archive;
use PKIW\Integrations\WP_Recipe_Maker;
use PKIW\Micropub_Content_Builder;
use PKIW\Taxonomy;

/**
 * Daymark Mark policy without Daymark.
 *
 * @group integration
 * @group daymark
 */
final class DaymarkMarkPolicyTest extends WP_UnitTestCase {

	private const INTEGRATION = 'PKIW\\Integrations\\Daymark_Marks';
	private const OPTION      = 'pkiw_daymark_marks';
	private const POST_META   = '_pkiw_mark_archives';
	private const LAT         = '37.774929';
	private const LNG         = '-122.419416';

	public function set_up(): void {
		parent::set_up();

		delete_option( self::OPTION );
		delete_transient( Follow_Archive::INDEX_TRANSIENT );
		// Daymark isn't loaded here: stand in for it, then register what init would have.
		add_filter( 'pkiw_daymark_marks_active', '__return_true' );
		if ( class_exists( self::INTEGRATION ) ) {
			if ( false === has_action( 'pre_get_posts', [ self::INTEGRATION, 'flag_kind_archive_query' ] ) ) {
				$integration = self::INTEGRATION;
				( new $integration() )->register();
			}
			call_user_func( [ self::INTEGRATION, 'register_setting' ] );
			// The test library unregisters meta between tests; MoodFactsTest re-registers the same way.
			call_user_func( [ self::INTEGRATION, 'register_post_meta' ] );
		}
		if ( ! post_type_exists( 'daymark_like' ) ) {
			register_post_type(
				'daymark_like',
				[
					'public'             => false,
					'publicly_queryable' => true,
				]
			);
		}
		foreach ( [ 'note', 'photo', 'reply', 'repost', 'checkin', 'follow', 'like', 'recipe' ] as $slug ) {
			if ( ! term_exists( $slug, Taxonomy::TAXONOMY ) ) {
				wp_insert_term( ucfirst( $slug ), Taxonomy::TAXONOMY, [ 'slug' => $slug ] );
			}
		}
		// register_taxonomy() points this option at the Note term on every
		// request. The test library's _delete_all_data() deletes terms after
		// each class but keeps options, so a later class would see a deleted
		// term ID here and core would stamp nothing.
		update_option( 'default_term_' . Taxonomy::TAXONOMY, (int) get_term_by( 'slug', 'note', Taxonomy::TAXONOMY )->term_id );
	}

	public function tear_down(): void {
		delete_option( self::OPTION );
		delete_transient( Follow_Archive::INDEX_TRANSIENT );
		unregister_setting( 'pkiw_settings', self::OPTION );
		unregister_post_meta( 'post', self::POST_META );
		$GLOBALS['wp_rest_server'] = null;
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * A post shaped the way Daymark 0.23.0 leaves a published Mark.
	 *
	 * @param string               $type  Primary Mark type.
	 * @param string               $kind  Kind term, or '' for none.
	 * @param array<string, mixed> $extra Extra meta and post fields.
	 * @return int Post ID.
	 */
	private function mark( string $type, string $kind, array $extra = [] ): int {
		$id = self::factory()->post->create(
			[
				'post_status'  => $extra['post_status'] ?? 'publish',
				'post_type'    => $extra['post_type'] ?? 'post',
				'post_content' => $extra['post_content'] ?? '<!-- wp:paragraph --><p>Synthetic Mark</p><!-- /wp:paragraph -->',
				'post_date'    => $extra['post_date'] ?? '2026-12-01 10:00:00',
			]
		);
		update_post_meta( $id, '_daymark_is_mark', '1' );
		update_post_meta( $id, '_daymark_primary_type', $type );
		foreach ( (array) ( $extra['meta'] ?? [] ) as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		wp_set_object_terms( $id, '' === $kind ? [] : [ $kind ], Taxonomy::TAXONOMY );

		return $id;
	}

	/**
	 * An ordinary post under a kind.
	 */
	private function ordinary( string $kind, string $date = '2026-11-30 10:00:00' ): int {
		$id = self::factory()->post->create(
			[
				'post_status' => 'publish',
				'post_date'   => $date,
			]
		);
		wp_set_object_terms( $id, [ $kind ], Taxonomy::TAXONOMY );

		return $id;
	}

	/**
	 * Kind slugs on a post.
	 *
	 * @return string[]
	 */
	private function kinds( int $id ): array {
		return wp_get_object_terms( $id, Taxonomy::TAXONOMY, [ 'fields' => 'slugs' ] );
	}

	/**
	 * Post IDs the main kind archive query returns for a URL.
	 *
	 * @return int[]
	 */
	private function archive_ids( string $url ): array {
		$this->go_to( $url );
		$this->assertTrue( is_tax( Taxonomy::TAXONOMY ), "$url resolves to a kind archive" );

		$ids = array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
		sort( $ids );

		return $ids;
	}

	/**
	 * Post IDs from rerunning the current main query without go_to().
	 *
	 * @return int[]
	 */
	private function rerun_main_query_ids(): array {
		$GLOBALS['wp_the_query']->get_posts();
		$ids = array_map( 'intval', wp_list_pluck( $GLOBALS['wp_the_query']->posts, 'ID' ) );
		sort( $ids );

		return $ids;
	}

	private function integration_exists(): void {
		$this->assertTrue( class_exists( self::INTEGRATION ), 'Daymark Mark integration class is loaded' );
	}

	public function test_setting_is_registered_with_existing_behavior_as_plugin_default(): void {
		$settings = get_registered_settings();
		$this->assertArrayHasKey( self::OPTION, $settings, 'Mark policy setting is registered' );
		$this->assertNotEmpty( $settings[ self::OPTION ]['show_in_rest'], 'Mark policy setting is editable over REST' );

		$this->integration_exists();
		$mark = $this->mark( 'mixed', 'photo' );
		$this->assertSame( 'post-kinds', call_user_func( [ self::INTEGRATION, 'policy' ], 'classification', $mark ) );
		$this->assertSame( 'include', call_user_func( [ self::INTEGRATION, 'policy' ], 'archives', $mark ) );
		$this->assertSame( 'post-kinds', call_user_func( [ self::INTEGRATION, 'policy' ], 'semantics', $mark ) );
	}

	public function test_setting_rejects_unknown_values(): void {
		update_option(
			self::OPTION,
			[
				'classification' => 'everything',
				'archives'       => 'exclude',
				'semantics'      => '<script>',
			]
		);

		$this->assertSame(
			[
				'classification' => 'post-kinds',
				'archives'       => 'exclude',
				'semantics'      => 'post-kinds',
			],
			get_option( self::OPTION )
		);
	}

	public function test_partial_rest_settings_write_keeps_the_other_choices(): void {
		update_option(
			self::OPTION,
			[
				'classification' => 'none',
				'archives'       => 'exclude',
				'semantics'      => 'daymark',
			]
		);
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$GLOBALS['wp_rest_server'] = null;

		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( [ self::OPTION => [ 'archives' => 'include' ] ] ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );

		$this->assertSame(
			[
				'classification' => 'none',
				'archives'       => 'include',
				'semantics'      => 'daymark',
			],
			get_option( self::OPTION ),
			'Only the sent choice changes'
		);
		$this->assertFalse( apply_filters( 'daymark_set_post_kind', true ), 'Daymark kind writer stays off' );
	}

	public function test_default_archive_runs_the_opt_out_lookup_once_until_meta_changes(): void {
		$mark = $this->mark( 'mixed', 'photo' );
		$post = $this->ordinary( 'photo' );
		$link = get_term_link( 'photo', Taxonomy::TAXONOMY );

		$lookups = 0;
		$count   = static function ( $sql ) use ( &$lookups ) {
			if ( str_contains( (string) $sql, self::POST_META ) && str_contains( (string) $sql, 'LIMIT 1' ) ) {
				++$lookups;
			}
			return $sql;
		};
		add_filter( 'query', $count );

		$expected = [ $mark, $post ];
		sort( $expected );
		$this->assertSame( $expected, $this->archive_ids( $link ) );
		$this->assertSame( 1, $lookups, 'The first archive query looks up opt-outs once' );

		// go_to() flushes the object cache; rerun the main query in the same request, as a persistent cache would keep it.
		$this->assertSame( $expected, $this->rerun_main_query_ids(), 'Same posts on the rerun' );
		$this->assertSame( 1, $lookups, 'The rerun reuses the cached answer' );

		update_post_meta( $mark, self::POST_META, 'exclude' );
		$this->assertSame( [ $post ], $this->rerun_main_query_ids(), 'A new per-post exclude takes effect on the next query' );
		$this->assertSame( 2, $lookups, 'The new choice expires the cached answer' );
		remove_filter( 'query', $count );
	}

	public function test_archive_exclusion_keeps_terms_and_removes_marks_from_kind_archive(): void {
		$mark_a = $this->mark( 'mixed', 'photo' );
		$mark_b = $this->mark( 'image', 'photo' );
		$post_a = $this->ordinary( 'photo' );
		$post_b = $this->ordinary( 'photo' );
		$link   = get_term_link( 'photo', Taxonomy::TAXONOMY );

		$all = [ $mark_a, $mark_b, $post_a, $post_b ];
		sort( $all );
		$this->assertSame( $all, $this->archive_ids( $link ), 'Marks listed by default' );

		update_option( self::OPTION, [ 'archives' => 'exclude' ] );
		$ordinary = [ $post_a, $post_b ];
		sort( $ordinary );
		$this->assertSame( $ordinary, $this->archive_ids( $link ), 'Marks left out of the kind archive' );

		$this->assertSame( [ 'photo' ], $this->kinds( $mark_a ), 'Exclusion leaves the Mark term in place' );
		$this->assertSame( [ 'photo' ], $this->kinds( $mark_b ), 'Exclusion leaves the Mark term in place' );
		$this->assertTrue( has_term( 'photo', Taxonomy::TAXONOMY, $mark_a ) );
	}

	public function test_archive_exclusion_paginates_over_remaining_posts(): void {
		update_option( 'posts_per_page', 1 );
		$this->mark( 'mixed', 'photo', [ 'post_date' => '2026-12-03 10:00:00' ] );
		$this->mark( 'mixed', 'photo', [ 'post_date' => '2026-12-02 10:00:00' ] );
		$newer = $this->ordinary( 'photo', '2026-11-30 10:00:00' );
		$older = $this->ordinary( 'photo', '2026-11-29 10:00:00' );
		update_option( self::OPTION, [ 'archives' => 'exclude' ] );

		$link = get_term_link( 'photo', Taxonomy::TAXONOMY );
		$this->assertSame( [ $newer ], $this->archive_ids( $link ) );
		$this->assertSame( 2, (int) $GLOBALS['wp_query']->found_posts, 'found_posts counts only listed posts' );
		$this->assertSame( 2, (int) $GLOBALS['wp_query']->max_num_pages, 'Pagination counts only listed posts' );

		$this->assertSame( [ $older ], $this->archive_ids( add_query_arg( 'paged', 2, $link ) ) );
	}

	public function test_kind_archive_feed_follows_archive_policy(): void {
		$mark = $this->mark( 'mixed', 'photo' );
		$post = $this->ordinary( 'photo' );
		// Under plain permalinks the feed link carries `&amp;`, which go_to() would read as a variable name.
		$feed = html_entity_decode( get_term_feed_link( (int) get_term_by( 'slug', 'photo', Taxonomy::TAXONOMY )->term_id, Taxonomy::TAXONOMY ) );

		$this->go_to( $feed );
		$this->assertTrue( is_feed() && is_tax( Taxonomy::TAXONOMY ), 'Kind feed request' );
		$this->assertContains( $mark, array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) ) );

		update_option( self::OPTION, [ 'archives' => 'exclude' ] );
		$this->go_to( $feed );
		$this->assertTrue( is_feed() && is_tax( Taxonomy::TAXONOMY ), 'Kind feed request' );
		$this->assertSame( [ $post ], array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) ), 'Kind feed leaves Marks out' );
	}

	public function test_archive_exclusion_leaves_other_queries_alone(): void {
		$mark = $this->mark( 'mixed', 'photo' );
		update_option( self::OPTION, [ 'archives' => 'exclude' ] );

		$this->go_to( home_url( '/' ) );
		$this->assertContains( $mark, array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) ), 'Home stays a Stream choice, not a kind archive one' );

		$this->go_to( get_permalink( $mark ) );
		$this->assertTrue( is_singular() );
		$this->assertSame( $mark, (int) get_queried_object_id(), 'A Mark keeps its single URL' );

		$query = new WP_Query(
			[
				'tax_query' => [
					[
						'taxonomy' => Taxonomy::TAXONOMY,
						'field'    => 'slug',
						'terms'    => 'photo',
					],
				],
				'fields'    => 'ids',
			]
		);
		$this->assertContains( $mark, array_map( 'intval', $query->posts ), 'Secondary queries keep Marks' );
	}

	public function test_per_post_setting_overrides_site_default_both_ways(): void {
		$kept    = $this->mark( 'mixed', 'photo', [ 'meta' => [ self::POST_META => 'include' ] ] );
		$dropped = $this->mark( 'mixed', 'photo', [ 'meta' => [ self::POST_META => 'exclude' ] ] );
		$inherit = $this->mark( 'mixed', 'photo' );
		$post    = $this->ordinary( 'photo' );
		$link    = get_term_link( 'photo', Taxonomy::TAXONOMY );

		update_option( self::OPTION, [ 'archives' => 'exclude' ] );
		$expected = [ $kept, $post ];
		sort( $expected );
		$this->assertSame( $expected, $this->archive_ids( $link ), 'Per-post include beats a site exclude' );

		update_option( self::OPTION, [ 'archives' => 'include' ] );
		$expected = [ $kept, $inherit, $post ];
		sort( $expected );
		$this->assertSame( $expected, $this->archive_ids( $link ), 'Per-post exclude beats a site include' );
	}

	public function test_per_post_setting_is_rest_registered_and_needs_edit_rights(): void {
		$keys = get_registered_meta_keys( 'post', 'post' );
		$this->assertArrayHasKey( self::POST_META, $keys );
		$this->assertSame( [ '', 'include', 'exclude' ], $keys[ self::POST_META ]['show_in_rest']['schema']['enum'] ?? null );

		$mark = $this->mark( 'mixed', 'photo' );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->assertFalse( current_user_can( 'edit_post_meta', $mark, self::POST_META ), 'A subscriber cannot set the per-post choice' );
	}

	public function test_eligibility_comes_before_a_per_post_include(): void {
		$private = $this->mark(
			'mixed',
			'photo',
			[
				'post_status' => 'private',
				'meta'        => [ self::POST_META => 'include' ],
			]
		);
		$post    = $this->ordinary( 'photo' );
		update_option( self::OPTION, [ 'archives' => 'include' ] );
		wp_set_current_user( 0 );

		$this->assertSame( [ $post ], $this->archive_ids( get_term_link( 'photo', Taxonomy::TAXONOMY ) ), 'A private Mark never lists for a visitor' );
	}

	public function test_follow_opml_with_and_without_marks(): void {
		$follow = self::factory()->post->create(
			[
				'post_status' => 'publish',
				'post_title'  => 'Public follow',
			]
		);
		update_post_meta( $follow, '_pkiw_cite_url', 'https://public-follow.example/' );
		wp_set_object_terms( $follow, [ 'follow' ], Taxonomy::TAXONOMY );
		$mark = $this->mark(
			'note',
			'follow',
			[ 'post_content' => '<!-- wp:paragraph --><p><a class="u-follow-of" href="https://mark-follow.example/">Mark</a></p><!-- /wp:paragraph -->' ]
		);

		$ids  = static fn(): array => array_map( static fn( array $row ): int => (int) $row['post_id'], Follow_Archive::served_index()['follows'] );
		$opml = static fn(): string => Follow_Archive::opml_document( Follow_Archive::served_index()['follows'] );

		$this->assertContains( $mark, $ids(), 'Mark follow listed when Marks are included' );
		$this->assertStringContainsString( 'https://mark-follow.example/', $opml() );
		$this->assertStringContainsString( 'https://public-follow.example/', $opml() );

		update_option( self::OPTION, [ 'archives' => 'exclude' ] );
		$this->assertSame( [ $follow ], $ids(), 'Only the ordinary follow lists without Marks' );
		$this->assertStringNotContainsString( 'https://mark-follow.example/', $opml() );
		$this->assertStringContainsString( 'https://public-follow.example/', $opml(), 'Public follow data stays' );
	}

	public function test_descriptor_is_read_only_and_keeps_targets_and_distinct_kinds(): void {
		$this->integration_exists();
		$reply   = $this->mark( 'note', 'reply', [ 'meta' => [ '_daymark_in_reply_to' => 'https://example.org/reply-target' ] ] );
		$repost  = $this->mark( 'note', 'repost', [ 'meta' => [ '_daymark_repost_of' => 'https://example.org/repost-target' ] ] );
		$like    = $this->mark(
			'note',
			'',
			[
				'post_type' => 'daymark_like',
				'meta'      => [ '_daymark_like_of' => 'https://example.org/like-target' ],
			]
		);
		$mixed   = $this->mark( 'mixed', 'photo' );
		$checkin = $this->mark( 'checkin', 'checkin', [ 'meta' => [ '_daymark_location' => wp_json_encode( [ 'lat' => (float) self::LAT, 'lng' => (float) self::LNG ] ) ] ] );

		$expected = [
			$reply   => [ 'reply', 'https://example.org/reply-target', 'in-reply-to' ],
			$repost  => [ 'repost', 'https://example.org/repost-target', 'repost-of' ],
			$like    => [ 'like', 'https://example.org/like-target', 'like-of' ],
			$mixed   => [ 'photo', '', '' ],
			$checkin => [ 'checkin', '', '' ],
		];

		foreach ( $expected as $id => [ $kind, $target, $property ] ) {
			$before = get_post_meta( $id );
			$terms  = $this->kinds( $id );
			$found  = call_user_func( [ self::INTEGRATION, 'describe' ], $id );

			$this->assertIsArray( $found, "Mark $id described" );
			$this->assertSame( $id, $found['post_id'] );
			$this->assertSame( 'daymark', $found['origin'] );
			$this->assertSame( $kind, $found['kind'], "Mark $id kind" );
			$this->assertSame( $target, $found['target'], "Mark $id canonical target" );
			$this->assertSame( $property, $found['target_property'], "Mark $id target property" );
			$this->assertSame( $before, get_post_meta( $id ), "Describing Mark $id writes no meta" );
			$this->assertSame( $terms, $this->kinds( $id ), "Describing Mark $id writes no term" );
		}

		$kinds = array_column( array_values( $expected ), 0 );
		$this->assertSame( $kinds, array_unique( $kinds ), 'Each fixture keeps a distinct kind' );
		$this->assertNull( call_user_func( [ self::INTEGRATION, 'describe' ], $this->ordinary( 'photo' ) ), 'An ordinary post is not a Mark' );
	}

	public function test_checkin_mark_location_stays_out_of_pkiw_output(): void {
		$this->integration_exists();
		$checkin = $this->mark(
			'checkin',
			'checkin',
			[
				'meta' => [
					'_daymark_location' => wp_json_encode( [ 'lat' => (float) self::LAT, 'lng' => (float) self::LNG ] ),
					// Daymark's Simple Location bridge writes these when that plugin is active.
					'geo_latitude'      => self::LAT,
					'geo_longitude'     => self::LNG,
					'geo_address'       => '1 Private Street',
				],
			]
		);
		wp_set_current_user( 0 );

		$entries = Checkin_Map::entries( [ get_post( $checkin ) ] );
		$this->assertCount( 1, $entries );
		$this->assertNull( $entries[0]['lat'], 'Check-in map shows no Mark latitude' );
		$this->assertNull( $entries[0]['lng'], 'Check-in map shows no Mark longitude' );
		$this->assertSame( [], Checkin_Map::pins( $entries ), 'Check-in map pins nothing for the Mark' );

		$descriptor = (string) wp_json_encode( call_user_func( [ self::INTEGRATION, 'describe' ], $checkin ) );
		foreach ( [ self::LAT, self::LNG, '37.77', '122.41', 'Private Street' ] as $needle ) {
			$this->assertStringNotContainsString( $needle, $descriptor, "Descriptor omits $needle" );
		}

		foreach ( [ 'post-kinds', 'daymark' ] as $owner ) {
			update_option( self::OPTION, [ 'semantics' => $owner ] );
			$this->go_to( get_permalink( $checkin ) );
			$this->assertSame( $checkin, (int) get_queried_object_id() );
			the_post();
			$html = apply_filters( 'the_content', 'BODY' );
			foreach ( [ self::LAT, self::LNG, '37.77', '122.41', 'Private Street' ] as $needle ) {
				$this->assertStringNotContainsString( $needle, $html, "$owner semantic output omits $needle" );
			}
			wp_reset_postdata();
		}
	}

	public function test_daymark_semantic_owner_drops_pkiw_markup_on_marks_only(): void {
		$mark = $this->mark( 'note', 'reply', [ 'meta' => [ '_daymark_in_reply_to' => 'https://example.org/reply-target' ] ] );
		$post = $this->ordinary( 'reply' );

		update_option( self::OPTION, [ 'semantics' => 'daymark' ] );
		// Content first: once a theme prints post classes, the singular wrapper steps aside by design.
		$this->go_to( get_permalink( $mark ) );
		the_post();
		$html = apply_filters( 'the_content', 'BODY' );
		foreach ( [ 'pkiw-singular-entry', 'kind-reply', 'u-in-reply-to', 'dt-published' ] as $token ) {
			$this->assertStringNotContainsString( $token, $html, "No PKIW $token on a Mark" );
		}
		// Core adds kind-reply itself (a class per term); the h-entry root is this plugin's.
		$this->assertNotContains( 'h-entry', get_post_class( '', $mark ), 'No PKIW h-entry root on a Mark' );
		wp_reset_postdata();

		$this->go_to( get_permalink( $post ) );
		the_post();
		$this->assertStringContainsString( 'pkiw-singular-entry', apply_filters( 'the_content', 'BODY' ), 'Ordinary posts keep the PKIW wrapper' );
		$this->assertContains( 'h-entry', get_post_class( '', $post ), 'Ordinary posts keep the PKIW root' );
		wp_reset_postdata();
	}

	public function test_post_kinds_semantic_owner_names_the_canonical_target(): void {
		$reply  = $this->mark( 'note', 'reply', [ 'meta' => [ '_daymark_in_reply_to' => 'https://example.org/reply-target' ] ] );
		$repost = $this->mark( 'note', 'repost', [ 'meta' => [ '_daymark_repost_of' => 'https://example.org/repost-target' ] ] );

		foreach ( [
			$reply  => [ 'u-in-reply-to', 'https://example.org/reply-target' ],
			$repost => [ 'u-repost-of', 'https://example.org/repost-target' ],
		] as $id => [ $class, $url ] ) {
			$this->go_to( get_permalink( $id ) );
			the_post();
			$html = apply_filters( 'the_content', 'BODY' );
			$this->assertSame( 1, substr_count( $html, 'class="' . $class . '"' ), "One $class on Mark $id" );
			$this->assertStringContainsString( 'value="' . $url . '"', $html, "Mark $id names its Daymark target" );

			$daymark_markup = '<p><a class="' . $class . '" href="' . $url . '">target</a></p>';
			$this->assertSame( 1, substr_count( apply_filters( 'the_content', $daymark_markup ), $class ), "No second $class when Daymark already printed one" );
			wp_reset_postdata();
		}
	}

	public function test_no_classification_turns_off_daymark_writer_and_default_note(): void {
		update_option( self::OPTION, [ 'classification' => 'none' ] );
		$this->assertFalse( apply_filters( 'daymark_set_post_kind', true ), 'Daymark kind writer is off' );

		// Stands in for the Note core stamps at insert; the Daymark suite covers the real stamp.
		$id = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		wp_set_object_terms( $id, [ 'note' ], Taxonomy::TAXONOMY );
		update_post_meta( $id, '_daymark_is_mark', '1' );
		update_post_meta( $id, '_daymark_primary_type', 'mixed' );
		do_action( 'daymark_published', $id, [ 'post_id' => $id ] );
		$this->assertSame( [], $this->kinds( $id ), 'No kind once Daymark finishes the Mark' );

		wp_update_post(
			[
				'ID'           => $id,
				'post_content' => 'Edited',
			]
		);
		$this->assertSame( [], $this->kinds( $id ), 'Later edit does not bring Note back' );

		$ordinary = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		wp_set_object_terms( $ordinary, [ 'note' ], Taxonomy::TAXONOMY );
		do_action( 'daymark_published', $ordinary, [ 'post_id' => $ordinary ] );
		$this->assertSame( [ 'note' ], $this->kinds( $ordinary ), 'Ordinary posts keep the default Note' );

		update_option( self::OPTION, [ 'classification' => 'post-kinds' ] );
		$this->assertTrue( apply_filters( 'daymark_set_post_kind', true ), 'Daymark kind writer back on' );
	}

	public function test_no_classification_keeps_the_recipe_auto_kind_off_marks(): void {
		update_option( self::OPTION, [ 'classification' => 'none' ] );
		update_option( 'pkiw_settings', [ 'wprm_auto_kind' => true ] );
		// WP Recipe Maker isn't installed in CI. The filter stands in for its
		// detection; the integration finds the recipe block by name.
		add_filter( 'pkiw_recipe_plugin_active', '__return_true' );
		new WP_Recipe_Maker();
		$recipe = '<!-- wp:wp-recipe-maker/recipe {"id":4242} /-->';

		$mark = $this->mark( 'mixed', '' );
		wp_update_post(
			[
				'ID'           => $mark,
				'post_content' => $recipe,
			]
		);
		$this->assertSame( [], $this->kinds( $mark ), 'A Mark with a recipe takes no kind under none' );

		$ordinary = self::factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => $recipe,
			]
		);
		$this->assertSame( [ 'recipe' ], $this->kinds( $ordinary ), 'An ordinary post with a recipe still becomes a recipe' );
	}

	public function test_no_classification_clears_the_default_note_after_a_slug_change(): void {
		update_option( self::OPTION, [ 'classification' => 'none' ] );
		// An admin renames the Note term's slug and keeps its name. register_taxonomy()
		// finds it by name, so the option still names it and core still stamps it.
		$note = get_term_by( 'slug', 'note', Taxonomy::TAXONOMY );
		wp_update_term( $note->term_id, Taxonomy::TAXONOMY, [ 'slug' => 'status' ] );
		update_option( 'default_term_' . Taxonomy::TAXONOMY, (int) $note->term_id );
		// wp_insert_post() adds the default term only for a user who may assign kinds.
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$id = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		$this->assertSame( [ 'status' ], $this->kinds( $id ), 'Core stamps the renamed default' );
		update_post_meta( $id, '_daymark_is_mark', '1' );
		update_post_meta( $id, '_daymark_primary_type', 'mixed' );
		do_action( 'daymark_published', $id, [ 'post_id' => $id ] );
		$this->assertSame( [], $this->kinds( $id ), 'The renamed stamp is cleared from the Mark' );

		wp_update_post(
			[
				'ID'           => $id,
				'post_content' => 'Edited',
			]
		);
		$this->assertSame( [], $this->kinds( $id ), 'A later edit does not bring the stamp back' );

		$ordinary = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		$this->assertSame( [ 'status' ], $this->kinds( $ordinary ), 'Ordinary posts keep the renamed default' );
	}

	public function test_no_classification_keeps_micropub_inferred_kinds_off_marks(): void {
		update_option( self::OPTION, [ 'classification' => 'none' ] );
		$parent  = [ 'https://example.test/parent' ];
		$replace = static fn( int $id, array $props ): array => [
			'action'  => 'update',
			'url'     => get_permalink( $id ),
			'replace' => $props,
		];

		// The Micropub plugin stores an update's properties as mf2_ meta before after_micropub.
		$mark = $this->mark( 'mixed', '' );
		update_post_meta( $mark, 'mf2_in-reply-to', $parent );
		Micropub_Content_Builder::apply( $replace( $mark, [ 'in-reply-to' => $parent ] ), [ 'ID' => $mark ] );
		$this->assertSame( [], $this->kinds( $mark ), 'An update that adds in-reply-to gives a Mark no kind under none' );

		update_post_meta( $mark, 'mf2_pkiw-kind', [ 'reply' ] );
		Micropub_Content_Builder::apply( $replace( $mark, [ 'pkiw-kind' => [ 'reply' ] ] ), [ 'ID' => $mark ] );
		$this->assertSame( [ 'reply' ], $this->kinds( $mark ), 'A kind the client names in the update is a pick and stays' );

		$ordinary = $this->ordinary( 'note' );
		update_post_meta( $ordinary, 'mf2_in-reply-to', $parent );
		Micropub_Content_Builder::apply( $replace( $ordinary, [ 'in-reply-to' => $parent ] ), [ 'ID' => $ordinary ] );
		$this->assertSame( [ 'reply' ], $this->kinds( $ordinary ), 'An ordinary post still takes the inferred kind' );
	}

	public function test_classic_post_kinds_conflict_guard_still_stops_init(): void {
		$plugin = ( new ReflectionClass( PKIW\Plugin::class ) )->newInstanceWithoutConstructor();
		$detect = new ReflectionMethod( PKIW\Plugin::class, 'detect_pkiw_conflict' );

		$active = get_option( 'active_plugins' );
		update_option( 'active_plugins', [ 'indieweb-post-kinds/indieweb-post-kinds.php' ] );
		$this->assertTrue( $detect->invoke( $plugin ), 'Classic Post Kinds still blocks this plugin' );
		update_option( 'active_plugins', [ 'daymark/daymark.php' ] );
		$this->assertFalse( $detect->invoke( $plugin ), 'Daymark is not a conflict' );
		update_option( 'active_plugins', $active );
	}

	public function test_rest_kind_field_keeps_this_plugins_shape(): void {
		$mark = $this->mark( 'note', 'reply', [ 'meta' => [ '_daymark_in_reply_to' => 'https://example.org/reply-target' ] ] );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $mark ) );
		$kind     = $response->get_data()['kind'] ?? null;

		$this->assertIsArray( $kind, 'kind is this plugin\'s term-ID list, not the classic plugin\'s slug string' );
		$this->assertSame( [ (int) get_term_by( 'slug', 'reply', Taxonomy::TAXONOMY )->term_id ], array_map( 'intval', $kind ) );
	}
}
