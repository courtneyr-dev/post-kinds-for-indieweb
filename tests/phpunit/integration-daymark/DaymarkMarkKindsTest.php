<?php
/**
 * Real Daymark 0.23.0 Marks under each Post Kinds policy.
 *
 * Reproduces the saved mixed-media control
 * (daymark-interoperability/evidence/mixed-media-mark/mixed-mark.php): a
 * staged PNG and MP4 posted through Daymark's own REST endpoint, plus Reply,
 * Repost, Like and Check In Marks. Every outbound HTTP request is refused
 * and recorded.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Checkin_Map;
use PKIW\Follow_Archive;
use PKIW\Plugin;
use PKIW\Taxonomy;

/**
 * Daymark Mark kinds, archives and semantics.
 *
 * @group daymark
 */
final class DaymarkMarkKindsTest extends WP_UnitTestCase {

	private const INTEGRATION = 'PKIW\\Integrations\\Daymark_Marks';
	private const OPTION      = 'pkiw_daymark_marks';
	private const LAT         = 37.774929;
	private const LNG         = -122.419416;

	/**
	 * State seen by wp_after_insert_post listeners, per post ID.
	 *
	 * @var array<int, array<int, array{kind: string[], mark: string}>>
	 */
	private array $inserts = [];

	/**
	 * Outbound requests the fixture refused.
	 *
	 * @var string[]
	 */
	private array $blocked = [];

	public function set_up(): void {
		parent::set_up();

		// WordPress 7.2's WP_UnitTestCase_Base::set_up_before_class() calls
		// _delete_all_data(), wiping plugin-seeded terms created during
		// bootstrap while leaving default_term_kind pointing at the deleted ID.
		$taxonomy = Plugin::get_instance()->get_taxonomy();
		$this->assertInstanceOf( Taxonomy::class, $taxonomy, 'Post Kinds taxonomy component is loaded' );
		if (
			! is_array( term_exists( 'photo', Taxonomy::TAXONOMY ) )
			|| ! is_array( term_exists( 'note', Taxonomy::TAXONOMY ) )
		) {
			$taxonomy->create_default_terms();
		}
		$note = term_exists( 'note', Taxonomy::TAXONOMY );
		if ( ! is_array( $note ) ) {
			$this->fail( "Kind 'note' term is missing after seeding." );
		}
		update_option( 'default_term_' . Taxonomy::TAXONOMY, (int) $note['term_id'] );

		$GLOBALS['wp_rest_server'] = null;
		delete_option( self::OPTION );
		delete_transient( Follow_Archive::INDEX_TRANSIENT );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		add_action( 'wp_after_insert_post', [ $this, 'record_insert' ], 8 );
		add_filter( 'pre_http_request', [ $this, 'block_http' ], PHP_INT_MAX, 3 );
		// Daymark looks up Check In weather at Open-Meteo; its own switch keeps the request from starting.
		add_filter( 'daymark_capture_weather', '__return_false' );
	}

	public function tear_down(): void {
		remove_action( 'wp_after_insert_post', [ $this, 'record_insert' ], 8 );
		remove_filter( 'pre_http_request', [ $this, 'block_http' ], PHP_INT_MAX );
		remove_filter( 'daymark_capture_weather', '__return_false' );
		delete_option( self::OPTION );
		delete_transient( Follow_Archive::INDEX_TRANSIENT );
		$GLOBALS['wp_rest_server'] = null;
		$this->assertSame( [], $this->blocked, 'No outbound HTTP left the fixture' );

		parent::tear_down();
	}

	/**
	 * Record the kind and Mark flag visible at wp_after_insert_post.
	 *
	 * @param int $post_id Post ID.
	 */
	public function record_insert( $post_id ): void {
		$this->inserts[ (int) $post_id ][] = [
			'kind' => $this->kinds( (int) $post_id ),
			'mark' => (string) get_post_meta( (int) $post_id, '_daymark_is_mark', true ),
		];
	}

	/**
	 * Refuse and record every outbound request.
	 *
	 * @param mixed  $result Short-circuit value.
	 * @param array  $args   Request args.
	 * @param string $url    URL.
	 * @return WP_Error
	 */
	public function block_http( $result, $args, $url ): WP_Error {
		unset( $result, $args );
		$this->blocked[] = (string) wp_parse_url( (string) $url, PHP_URL_HOST );

		return new WP_Error( 'fixture_network_blocked', 'The fixture blocks outbound requests.' );
	}

	/**
	 * Kind slugs on a post.
	 *
	 * @return string[]
	 */
	private function kinds( int $id ): array {
		$terms = wp_get_object_terms( $id, Taxonomy::TAXONOMY, [ 'fields' => 'slugs' ] );

		return is_array( $terms ) ? $terms : [];
	}

	/**
	 * Stage the fixture PNG and MP4 the way Daymark's upload endpoint does.
	 *
	 * @return int[] Attachment IDs.
	 */
	private function stage_media(): array {
		$ids = [];

		foreach ( [ 'fixture.png' => 'image/png', 'fixture.mp4' => 'video/mp4' ] as $name => $mime ) {
			$bytes = file_get_contents( dirname( __DIR__ ) . '/fixtures/daymark/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$this->assertNotFalse( $bytes, "$name fixture" );

			$file = wp_upload_bits( $name, null, $bytes );
			$this->assertEmpty( $file['error'], "$name upload" );

			$id = wp_insert_attachment(
				[
					'post_mime_type' => $mime,
					'post_title'     => $name,
					'post_author'    => get_current_user_id(),
				],
				$file['file'],
				0,
				true
			);
			$this->assertIsInt( $id, "$name attachment" );

			update_post_meta( $id, Daymark_Uploads::STAGED_META, get_current_user_id() );
			update_post_meta( $id, Daymark_Uploads::STAGED_AT_META, time() );
			$ids[] = $id;
		}

		return $ids;
	}

	/**
	 * Send a JSON request to a Daymark route.
	 *
	 * @param string $path    Route.
	 * @param array  $payload Body.
	 * @return array Response data.
	 */
	private function request( string $path, array $payload ): array {
		( new Daymark_Rate_Limiter() )->reset( Daymark_Rate_Limiter::ACTION_PUBLISH );

		$request = new WP_REST_Request( 'POST', $path );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$request->set_body( (string) wp_json_encode( $payload ) );

		$response = rest_do_request( $request );
		$this->assertFalse( $response->is_error(), $path . ' ' . wp_json_encode( $response->get_data() ) );

		return (array) $response->get_data();
	}

	/**
	 * Create a Mark through Daymark's REST endpoint.
	 *
	 * @param array $payload Create payload.
	 * @return int Mark ID.
	 */
	private function create( array $payload ): int {
		$data = $this->request( '/daymark/v1/marks', $payload + [ 'targets_set' => true ] );
		$id   = (int) ( $data['id'] ?? 0 );
		$this->assertGreaterThan( 0, $id, wp_json_encode( $data ) );
		$this->assertSame( '1', get_post_meta( $id, '_daymark_is_mark', true ), "Mark $id flag" );

		return $id;
	}

	/**
	 * The five fixtures from the saved control and TASK-PKIW-MARKS.
	 *
	 * @return array<string, int> Fixture name => Mark ID.
	 */
	private function create_fixtures(): array {
		return [
			'mixed'   => $this->create(
				[
					'caption'   => 'Synthetic mixed-media Mark',
					'media_ids' => $this->stage_media(),
				]
			),
			'reply'   => $this->create(
				[
					'caption'     => 'Synthetic reply',
					'in_reply_to' => 'https://reply-target.example/post/1',
				]
			),
			'repost'  => $this->create(
				[
					'caption'   => 'Synthetic repost',
					'repost_of' => 'https://repost-target.example/post/2',
				]
			),
			'like'    => $this->create(
				[
					'caption' => 'Synthetic like',
					'like_of' => 'https://like-target.example/post/3',
				]
			),
			'checkin' => $this->create(
				[
					'caption'      => 'Synthetic check-in',
					'primary_type' => 'checkin',
					'place_name'   => 'Fixture Cafe',
					'location_lat' => self::LAT,
					'location_lng' => self::LNG,
				]
			),
		];
	}

	/**
	 * Media blocks on the mixed Mark.
	 *
	 * @return string[]
	 */
	private function blocks( int $id ): array {
		return array_values( array_filter( array_column( parse_blocks( (string) get_post_field( 'post_content', $id ) ), 'blockName' ) ) );
	}

	/**
	 * Assert Daymark's own targets are untouched.
	 *
	 * @param array<string, int> $marks Fixtures.
	 */
	private function assert_targets( array $marks, string $stage ): void {
		$this->assertSame( 'https://reply-target.example/post/1', get_post_meta( $marks['reply'], '_daymark_in_reply_to', true ), "$stage: reply target" );
		$this->assertSame( 'https://repost-target.example/post/2', get_post_meta( $marks['repost'], '_daymark_repost_of', true ), "$stage: repost target" );
		$this->assertSame( 'https://like-target.example/post/3', get_post_meta( $marks['like'], '_daymark_like_of', true ), "$stage: like target" );
	}

	/**
	 * Assert the read-only descriptor gives each fixture a distinct kind.
	 *
	 * @param array<string, int> $marks Fixtures.
	 */
	private function assert_descriptors( array $marks, string $stage ): void {
		$this->assertTrue( class_exists( self::INTEGRATION ), 'Daymark Mark integration class is loaded' );

		$expected = [
			'mixed'   => [ 'photo', '' ],
			'reply'   => [ 'reply', 'https://reply-target.example/post/1' ],
			'repost'  => [ 'repost', 'https://repost-target.example/post/2' ],
			'like'    => [ 'like', 'https://like-target.example/post/3' ],
			'checkin' => [ 'checkin', '' ],
		];

		foreach ( $expected as $name => [ $kind, $target ] ) {
			$found = call_user_func( [ self::INTEGRATION, 'describe' ], $marks[ $name ] );
			$this->assertIsArray( $found, "$stage: $name described" );
			$this->assertSame( $marks[ $name ], $found['post_id'], "$stage: $name post ID" );
			$this->assertSame( $kind, $found['kind'], "$stage: $name kind" );
			$this->assertSame( $target, $found['target'], "$stage: $name target" );
		}
	}

	public function test_plugins_loaded(): void {
		$this->assertSame( '0.23.0', DAYMARK_VERSION );
		$this->assertTrue( defined( 'PKIW_VERSION' ) );
		$this->assertSame( 'note', get_taxonomy( Taxonomy::TAXONOMY )->default_term['slug'] ?? null, 'PKIW owns the kind taxonomy and its default Note' );
		$this->assertTrue( Daymark_Post_Kinds::available(), 'Daymark sees the shared kind taxonomy' );
		$this->assertArrayHasKey( '/daymark/v1/marks', rest_get_server()->get_routes() );
	}

	public function test_default_note_term_daymark_assignment_and_first_block_sync(): void {
		$mixed = $this->create(
			[
				'caption'   => 'Synthetic mixed-media Mark',
				'media_ids' => $this->stage_media(),
			]
		);

		$this->assertSame(
			[
				'kind' => [ 'note' ],
				'mark' => '',
			],
			$this->inserts[ $mixed ][0] ?? null,
			'First wp_after_insert_post sees core\'s default Note before Daymark flags the Mark'
		);
		$this->assertNull( Taxonomy::resolve_auto_kind( get_post( $mixed ) ), 'First-block sync finds no kind card in Mark content' );
		$this->assertSame( '', get_post_meta( $mixed, Taxonomy::AUTO_KIND_META_KEY, true ), 'First-block sync wrote nothing' );
		$this->assertSame( [ 'photo' ], $this->kinds( $mixed ), 'Daymark files the mixed Mark as Photo' );
		$this->assertSame( [ 'core/image', 'core/video', 'core/paragraph' ], $this->blocks( $mixed ) );
	}

	public function test_post_kinds_policy_keeps_targets_and_distinct_kinds_through_edits(): void {
		$marks = $this->create_fixtures();

		$this->assertSame( [ 'photo' ], $this->kinds( $marks['mixed'] ) );
		$this->assertSame( [ 'reply' ], $this->kinds( $marks['reply'] ) );
		$this->assertSame( [ 'repost' ], $this->kinds( $marks['repost'] ) );
		$this->assertSame( [ 'checkin' ], $this->kinds( $marks['checkin'] ) );
		$this->assertSame( 'daymark_like', get_post_type( $marks['like'] ), 'Like Marks stay Daymark\'s non-public type' );
		$this->assertSame( [], $this->kinds( $marks['like'] ), 'A Like Mark gets no kind term' );
		$this->assert_targets( $marks, 'create' );
		$this->assert_descriptors( $marks, 'create' );

		$this->request(
			'/daymark/v1/marks/' . $marks['reply'],
			[
				'status'  => 'publish',
				'caption' => 'Edited reply',
			]
		);
		$this->assertSame( [ 'reply' ], $this->kinds( $marks['reply'] ), 'Later edit keeps Reply' );
		$this->assert_targets( $marks, 'later edit' );
		$this->assert_descriptors( $marks, 'later edit' );
	}

	public function test_no_classification_policy_leaves_marks_without_kinds(): void {
		update_option( self::OPTION, [ 'classification' => 'none' ] );
		$marks = $this->create_fixtures();

		foreach ( [ 'mixed', 'reply', 'repost', 'checkin', 'like' ] as $name ) {
			$this->assertSame( [], $this->kinds( $marks[ $name ] ), "$name Mark has no kind" );
		}
		$this->assertSame( [ 'core/image', 'core/video', 'core/paragraph' ], $this->blocks( $marks['mixed'] ) );
		$this->assert_targets( $marks, 'create' );
		$this->assert_descriptors( $marks, 'create' );

		$this->request(
			'/daymark/v1/marks/' . $marks['mixed'],
			[
				'status'  => 'publish',
				'caption' => 'Edited mixed Mark',
			]
		);
		$this->assertSame( [], $this->kinds( $marks['mixed'] ), 'Later edit adds no kind' );

		$ordinary = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		$this->assertSame( [ 'note' ], $this->kinds( $ordinary ), 'Ordinary posts keep the default Note' );
	}

	/**
	 * Under classification `none`, a Mark whose content the first-block sync
	 * reads as a kind.
	 *
	 * @param string $lead Block markup the Mark leads with.
	 * @param string $kind Kind the sync reads from it.
	 * @return int Mark ID.
	 */
	private function kindless_mark_leading_with( string $lead, string $kind ): int {
		update_option( self::OPTION, [ 'classification' => 'none' ] );
		$id = $this->create( [ 'caption' => 'Synthetic Mark' ] );
		$this->assertSame( [], $this->kinds( $id ), 'No kind after create' );

		wp_update_post(
			[
				'ID'           => $id,
				'post_content' => $lead . "\n<!-- wp:paragraph --><p>Edited Mark</p><!-- /wp:paragraph -->",
			]
		);
		$this->assertSame( $kind, Taxonomy::resolve_auto_kind( get_post( $id ) ), "The sync reads the Mark as $kind" );

		return $id;
	}

	public function test_no_classification_holds_for_a_card_led_mark_after_wp_update_post(): void {
		$id = $this->kindless_mark_leading_with( '<!-- wp:post-kinds-indieweb/checkin-card /-->', 'checkin' );
		$this->assertSame( [], $this->kinds( $id ), 'Card-led Mark stays kindless after a later wp_update_post' );
	}

	public function test_no_classification_holds_for_an_embed_led_mark_after_wp_update_post(): void {
		$id = $this->kindless_mark_leading_with( '<!-- wp:embed {"url":"https://wordpress.tv/2026/01/01/synthetic-talk/","type":"video","providerNameSlug":"wordpress-tv"} /-->', 'presentation' );
		$this->assertSame( [], $this->kinds( $id ), 'Embed-led Mark stays kindless after a later wp_update_post' );
	}

	public function test_no_classification_holds_after_a_daymark_update_request(): void {
		update_option( self::OPTION, [ 'classification' => 'none' ] );
		$id = $this->create( [ 'caption' => 'Synthetic talk Mark' ] );
		// Authored talk fields survive Daymark's content rebuild, so the sync reads a presentation.
		update_post_meta( $id, '_pkiw_presentation_event_name', 'Synthetic Camp' );

		$this->request(
			'/daymark/v1/marks/' . $id,
			[
				'status'  => 'publish',
				'caption' => 'Edited in Daymark',
			]
		);
		$this->assertSame( 'presentation', Taxonomy::resolve_auto_kind( get_post( $id ) ), 'The sync reads the Mark as a presentation' );
		$this->assertSame( [], $this->kinds( $id ), 'Mark stays kindless after a Daymark update request' );
	}

	public function test_mark_default_kind_after_an_explicit_rest_choice(): void {
		foreach ( [ 'note', 'reply' ] as $slug ) {
			update_option( self::OPTION, [ 'classification' => 'post-kinds' ] );
			$id      = $this->create( [ 'caption' => 'Synthetic Mark' ] );
			$term    = get_term_by( 'slug', $slug, Taxonomy::TAXONOMY );
			$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id );
			$request->set_param( 'kind', [ (int) $term->term_id ] );
			$this->assertFalse( rest_do_request( $request )->is_error() );
			$this->assertSame( [ $slug ], $this->kinds( $id ) );
			update_option( self::OPTION, [ 'classification' => 'none' ] );
			$this->assertSame( [ $slug ], $this->kinds( $id ), 'Setting alone' );
			$this->request( '/daymark/v1/marks/' . $id, [ 'status' => 'publish', 'caption' => 'Edited in Daymark' ] );
			$this->assertSame( 'note' === $slug ? [] : [ $slug ], $this->kinds( $id ), 'After Daymark edit' );
		}
	}

	/**
	 * Contract §2: the author's per-post choice outranks the site default.
	 * Under classification `none`, a kind the author picks stays on the Mark;
	 * a Mark with no pick still loses core's default Note.
	 */
	public function test_no_classification_keeps_an_author_picked_kind(): void {
		update_option( self::OPTION, [ 'classification' => 'none' ] );
		$reply = (int) get_term_by( 'slug', 'reply', Taxonomy::TAXONOMY )->term_id;

		// Picked at create: a Mark saved with its kind in one wp_insert_post().
		$created = wp_insert_post(
			[
				'post_status' => 'publish',
				'post_title'  => 'Synthetic Mark with a kind',
				'tax_input'   => [ Taxonomy::TAXONOMY => [ $reply ] ],
				'meta_input'  => [ '_daymark_is_mark' => '1' ],
			],
			true
		);
		$this->assertIsInt( $created );
		$this->assertSame( [ 'reply' ], $this->kinds( $created ), 'Kind picked at create survives the save' );
		wp_update_post(
			[
				'ID'           => $created,
				'post_content' => 'Edited',
			]
		);
		$this->assertSame( [ 'reply' ], $this->kinds( $created ), 'Kind picked at create survives a later save' );

		// Picked on update: a Daymark Mark, then the editor's Kind panel through core REST.
		$picked = $this->create( [ 'caption' => 'Synthetic Mark' ] );
		$plain  = $this->create( [ 'caption' => 'Synthetic Mark without a pick' ] );
		$this->assertSame( [], $this->kinds( $picked ), 'No kind after create' );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $picked );
		$request->set_param( 'kind', [ $reply ] );
		$response = rest_do_request( $request );
		$this->assertFalse( $response->is_error(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( [ 'reply' ], $this->kinds( $picked ), 'Kind picked on update survives the REST save' );

		foreach ( [ $picked, $plain ] as $id ) {
			$this->request(
				'/daymark/v1/marks/' . $id,
				[
					'status'  => 'publish',
					'caption' => 'Edited in Daymark',
				]
			);
			wp_update_post(
				[
					'ID'           => $id,
					'post_content' => get_post_field( 'post_content', $id ) . "\n<!-- wp:paragraph --><p>Edited again</p><!-- /wp:paragraph -->",
				]
			);
		}
		$this->assertSame( [ 'reply' ], $this->kinds( $picked ), 'Picked kind survives a Daymark update and a later save' );
		$this->assertSame( [], $this->kinds( $plain ), 'A Mark with no pick still loses the default Note' );

		$ordinary    = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		$picked_post = self::factory()->post->create(
			[
				'post_status' => 'publish',
				'tax_input'   => [ Taxonomy::TAXONOMY => [ $reply ] ],
			]
		);
		$this->assertSame( [ 'note' ], $this->kinds( $ordinary ), 'Ordinary posts keep the default Note' );
		$this->assertSame( [ 'reply' ], $this->kinds( $picked_post ), 'Ordinary posts keep a picked kind' );
	}

	public function test_defaults_add_no_target_markup_beyond_daymarks_own(): void {
		$reply = $this->create(
			[
				'caption'     => 'Synthetic reply',
				'in_reply_to' => 'https://reply-target.example/post/1',
			]
		);

		$this->go_to( get_permalink( $reply ) );
		the_post();
		$html = apply_filters( 'the_content', get_the_content() );
		$this->assertStringContainsString( 'class="u-in-reply-to"', $html, 'Main-loop render: Daymark names the target' );
		$this->assertStringNotContainsString( '<data class="u-', $html, 'Main-loop render: nothing added' );

		// Outside the loop Daymark prints nothing, and neither did this plugin before the Mark controls.
		$GLOBALS['wp_query']->in_the_loop = false;
		$this->assertStringNotContainsString( 'u-in-reply-to', apply_filters( 'the_content', 'BODY' ), 'Outside the loop: no target markup' );
		wp_reset_postdata();
	}

	public function test_archive_membership_changes_without_touching_terms(): void {
		$ids = static function (): array {
			$ids = array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
			sort( $ids );
			return $ids;
		};
		// Posts an earlier test left in the Photo archive stay part of the baseline.
		$this->go_to( get_term_link( 'photo', Taxonomy::TAXONOMY ) );
		$before          = $ids();
		$before_ordinary = array_values( array_filter( $before, static fn( int $id ): bool => '1' !== (string) get_post_meta( $id, '_daymark_is_mark', true ) ) );

		$mark_a   = $this->create(
			[
				'caption'   => 'Mark A',
				'media_ids' => $this->stage_media(),
			]
		);
		$mark_b   = $this->create(
			[
				'caption'   => 'Mark B',
				'media_ids' => $this->stage_media(),
			]
		);
		$ordinary = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		wp_set_object_terms( $ordinary, [ 'photo' ], Taxonomy::TAXONOMY );
		$term = get_term_by( 'slug', 'photo', Taxonomy::TAXONOMY );

		$all = array_merge( $before, [ $mark_a, $mark_b, $ordinary ] );
		sort( $all );
		$listed = array_merge( $before_ordinary, [ $ordinary ] );
		sort( $listed );
		$this->go_to( get_term_link( $term ) );
		$this->assertSame( $all, $ids(), 'Marks listed by default' );

		update_option( self::OPTION, [ 'archives' => 'exclude' ] );
		$this->go_to( get_term_link( $term ) );
		$this->assertSame( $listed, $ids(), 'Kind archive leaves Marks out' );
		$this->assertSame( count( $listed ), (int) $GLOBALS['wp_query']->found_posts );
		// Under plain permalinks the feed link carries `&amp;`, which go_to() would read as a variable name.
		$this->go_to( html_entity_decode( get_term_feed_link( (int) $term->term_id, Taxonomy::TAXONOMY ) ) );
		$this->assertTrue( is_feed() && is_tax( Taxonomy::TAXONOMY ), 'Kind feed request' );
		$this->assertSame( $listed, $ids(), 'Kind feed leaves Marks out' );
		$this->assertSame( [ 'photo' ], $this->kinds( $mark_a ), 'Term stays' );
		$this->assertSame( [ 'photo' ], $this->kinds( $mark_b ), 'Term stays' );
	}

	public function test_checkin_location_stays_out_of_post_kinds_output(): void {
		$checkin = $this->create(
			[
				'caption'      => 'Synthetic check-in',
				'primary_type' => 'checkin',
				'place_name'   => 'Fixture Cafe',
				'location_lat' => self::LAT,
				'location_lng' => self::LNG,
			]
		);
		$stored  = json_decode( (string) get_post_meta( $checkin, '_daymark_location', true ), true );
		$this->assertIsArray( $stored, 'Daymark stored the location' );
		// Daymark's Simple Location bridge writes these when that plugin is active.
		update_post_meta( $checkin, 'geo_latitude', (string) self::LAT );
		update_post_meta( $checkin, 'geo_longitude', (string) self::LNG );
		wp_set_current_user( 0 );

		$entries = Checkin_Map::entries( [ get_post( $checkin ) ] );
		$this->assertArrayHasKey( 0, $entries, 'Check-in map lists the Mark' );
		$this->assertNull( $entries[0]['lat'], 'Check-in map shows no Mark latitude' );
		$this->assertNull( $entries[0]['lng'], 'Check-in map shows no Mark longitude' );

		$this->assertTrue( class_exists( self::INTEGRATION ), 'Daymark Mark integration class is loaded' );
		$descriptor = (string) wp_json_encode( call_user_func( [ self::INTEGRATION, 'describe' ], $checkin ) );
		foreach ( [ '37.77', '122.41' ] as $needle ) {
			$this->assertStringNotContainsString( $needle, $descriptor, "Descriptor omits $needle" );
		}

		$render = function ( string $owner ) use ( $checkin ): string {
			update_option( self::OPTION, [ 'semantics' => $owner ] );
			$this->go_to( get_permalink( $checkin ) );
			the_post();
			$html = (string) apply_filters( 'the_content', get_post_field( 'post_content', $checkin ) );
			wp_reset_postdata();
			return $html;
		};
		$with_pkiw    = $render( 'post-kinds' );
		$without_pkiw = $render( 'daymark' );
		foreach ( [ '37.77', '122.41' ] as $needle ) {
			$this->assertSame(
				substr_count( $without_pkiw, $needle ),
				substr_count( $with_pkiw, $needle ),
				"Post Kinds semantic output adds no $needle"
			);
		}
	}

	public function test_follow_opml_keeps_private_subscriptions_out(): void {
		Daymark_Subscriptions::install();
		$subscription = Daymark_Plugin::instance()->subscriptions->create(
			[
				'site_url' => 'https://private-subscription.example/',
				'feed_url' => 'https://private-subscription.example/feed/',
			]
		);
		$this->assertIsInt( $subscription, 'Daymark subscription stored' );

		$follow = self::factory()->post->create(
			[
				'post_status' => 'publish',
				'post_title'  => 'Public follow',
			]
		);
		update_post_meta( $follow, '_pkiw_cite_url', 'https://public-follow.example/' );
		wp_set_object_terms( $follow, [ 'follow' ], Taxonomy::TAXONOMY );
		$this->create(
			[
				'caption'   => 'Mark next to a follow',
				'media_ids' => $this->stage_media(),
			]
		);

		foreach ( [ 'include', 'exclude' ] as $archives ) {
			update_option( self::OPTION, [ 'archives' => $archives ] );
			$opml = Follow_Archive::opml_document( Follow_Archive::served_index()['follows'] );
			$this->assertStringContainsString( 'https://public-follow.example/', $opml, "$archives: public follow listed" );
			$this->assertStringNotContainsString( 'private-subscription.example', $opml, "$archives: private subscription never listed" );
		}
	}
}
