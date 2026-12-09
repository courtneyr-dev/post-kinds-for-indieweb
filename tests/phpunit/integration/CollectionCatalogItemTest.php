<?php
/**
 * Catalog games in curated collections render their game_ref snapshot.
 *
 * Fixtures FX-C1, FX-C5, FX-C6 and FX-A9 come from the Games Collector
 * contract (§9). Every provider ID is synthetic (9000001 up). Games
 * Collector isn't installed: a stand-in `gc_game` post type with the same
 * public flags takes its place, and no Games Collector code is loaded or
 * copied. A `pre_http_request` guard fails any outbound request.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Catalog_Collection;
use PKIW\Collection_Items;
use PKIW\Game_Ref;
use PKIW\Integrations\Games_Collector;

/**
 * Covers the catalog item source in \PKIW\Collection_Items and the artwork
 * rule in \PKIW\Catalog_Collection.
 *
 * @group integration
 */
final class CollectionCatalogItemTest extends WP_UnitTestCase {

	private const FX_C1_COVER = 'https://images.example.org/covers/harbor-lights-9000001.jpg';
	private const FX_C5_COVER = 'https://images.example.org/covers/lantern-wardens-9000005.jpg';
	private const FX_C6_COVER = 'https://images.example.org/covers/glasshouse-garden-9000010.jpg';

	/**
	 * URLs an outbound request tried to reach.
	 *
	 * @var string[]
	 */
	private array $requests = [];

	/**
	 * Fixture catalog record IDs by fixture name.
	 *
	 * @var array<string, int>
	 */
	private array $c = [];

	public function set_up(): void {
		parent::set_up();
		Game_Ref::register();
		register_post_type(
			Games_Collector::POST_TYPE,
			[
				'label'              => 'Games',
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_in_rest'       => true,
				'supports'           => [ 'title', 'thumbnail' ],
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

		$this->c['FX-C1'] = $this->record( 'Harbor Lights', 'publish' );
		$this->c['FX-C5'] = $this->record( 'Lantern Wardens Core Rulebook', 'private' );
		$this->c['FX-C6'] = $this->record( 'Glasshouse Garden', 'publish', 'fixture-pass' );

		wp_set_current_user( 0 );
		Collection_Items::reset_cache();
	}

	public function tear_down(): void {
		$this->assertSame( [], $this->requests, 'No test may send a provider request.' );
		wp_set_current_user( 0 );
		if ( post_type_exists( Games_Collector::POST_TYPE ) ) {
			unregister_post_type( Games_Collector::POST_TYPE );
		}
		Collection_Items::reset_cache();
		parent::tear_down();
	}

	/**
	 * A stand-in catalog record with the `_gc_` meta Games Collector's
	 * importer writes, stored as test data.
	 */
	private function record( string $title, string $status, string $password = '' ): int {
		$id = self::factory()->post->create(
			[
				'post_type'     => Games_Collector::POST_TYPE,
				'post_title'    => $title,
				'post_status'   => $status,
				'post_password' => $password,
			]
		);
		add_post_meta( $id, '_gc_link', 'https://www.boardgamegeek.com/boardgame/9000001/' );

		return $id;
	}

	/**
	 * A featured image on a catalog record.
	 *
	 * @param int $record Catalog record ID.
	 * @param int $parent Attachment parent: the record, or 0 for an unattached file.
	 */
	private function featured_image( int $record, int $parent ): int {
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $parent );
		set_post_thumbnail( $record, $image );

		return $image;
	}

	/**
	 * A game_ref that picks a catalog record, with its public snapshot.
	 *
	 * @param int    $record   Catalog record ID.
	 * @param string $provider Provider.
	 * @param string $type     Provider type.
	 * @param string $id       Synthetic provider ID.
	 * @param string $title    Snapshot title.
	 * @param string $url      Snapshot citation URL.
	 * @param string $year     Snapshot year.
	 * @param string $cover    Snapshot cover URL.
	 * @return array<string, mixed>
	 */
	private function ref( int $record, string $provider, string $type, string $id, string $title, string $url, string $year, string $cover ): array {
		return [
			'ids'            => [
				[
					'provider' => $provider,
					'type'     => $type,
					'id'       => $id,
				],
			],
			'catalog'        => [
				'plugin'  => Game_Ref::CATALOG_PLUGIN,
				'post_id' => $record,
			],
			'classification' => '',
			'snapshot'       => [
				'title'       => $title,
				'url'         => $url,
				'year'        => $year,
				'cover_url'   => $cover,
				'cover_alt'   => $title . ' box cover',
				'captured_at' => '2026-12-06',
			],
			'match'          => 'selected',
			'expands'        => null,
			'standalone'     => false,
		];
	}

	/** FX-C1's reference: FX-W1, Harbor Lights (1998). */
	private function fx_c1_ref(): array {
		return $this->ref( $this->c['FX-C1'], 'bgg', 'boardgame', '9000001', 'Harbor Lights', 'https://boardgamegeek.com/boardgame/9000001', '1998', self::FX_C1_COVER );
	}

	/** FX-C5's reference: FX-W5, an RPGGeek item. */
	private function fx_c5_ref(): array {
		return $this->ref( $this->c['FX-C5'], 'rpggeek', 'rpgitem', '9000005', 'Lantern Wardens Core Rulebook', 'https://rpggeek.com/rpgitem/9000005', '', self::FX_C5_COVER );
	}

	/** FX-C6's reference: FX-W11, Glasshouse Garden. */
	private function fx_c6_ref(): array {
		return $this->ref( $this->c['FX-C6'], 'bgg', 'boardgame', '9000010', 'Glasshouse Garden', 'https://boardgamegeek.com/boardgame/9000010', '', self::FX_C6_COVER );
	}

	/** A serialized collection item block. */
	private function item( array $attributes ): string {
		return '<!-- wp:post-kinds-indieweb/collection-item ' . serialize_block_attributes( $attributes ) . ' /-->';
	}

	/** FX-A9: a published collection whose cabinet holds FX-C1, FX-C5 and FX-C6. */
	private function fx_a9(): int {
		$items = $this->item( [ 'gameRef' => $this->fx_c1_ref() ] )
			. $this->item( [ 'gameRef' => $this->fx_c5_ref() ] )
			. $this->item( [ 'gameRef' => $this->fx_c6_ref() ] );

		return self::factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_title'   => 'Game shelf',
				'post_content' => '<!-- wp:group {"className":"pkiw-collection"} --><div class="wp-block-group pkiw-collection">' . $items . '</div><!-- /wp:group -->',
			]
		);
	}

	/** Render one collection item through the block parser. */
	private function render( array $attributes ): string {
		return do_blocks( $this->item( $attributes ) );
	}

	/**
	 * Assert markup names no catalog record: no permalink, no post type,
	 * no featured image file.
	 *
	 * @param string $html    Rendered markup.
	 * @param int[]  $records Catalog record IDs.
	 */
	private function assert_no_catalog_url( string $html, array $records ): void {
		$this->assertStringNotContainsString( Games_Collector::POST_TYPE, $html );
		foreach ( $records as $record ) {
			$this->assertStringNotContainsString( (string) get_permalink( $record ), $html );
			$this->assertStringNotContainsString( 'p=' . $record, $html );
		}
		$this->assertStringNotContainsString( '/wp-content/uploads/', $html );
		$this->assertStringNotContainsString( 'canola', $html );
	}

	/** FX-A9: FX-C1 renders its snapshot; FX-C5 and FX-C6 render nothing; no catalog URL. */
	public function test_fx_a9_renders_only_the_public_record_as_its_snapshot(): void {
		$this->featured_image( $this->c['FX-C1'], $this->c['FX-C1'] );
		$this->featured_image( $this->c['FX-C6'], $this->c['FX-C6'] );
		$collection = $this->fx_a9();

		$html = do_blocks( (string) get_post_field( 'post_content', $collection ) );

		$this->assertSame( 1, substr_count( $html, 'pkiw-collection-item h-cite' ) );
		$this->assertStringContainsString( '<h2 class="pkiw-collection-item__title p-name"><a class="pkiw-collection-item__link u-url" href="https://boardgamegeek.com/boardgame/9000001">Harbor Lights</a></h2>', $html );
		$this->assertStringContainsString( 'src="' . self::FX_C1_COVER . '"', $html );
		$this->assertStringContainsString( '<p class="pkiw-collection-item__year">1998</p>', $html );
		foreach ( [ 'Lantern Wardens', 'rpggeek.com', self::FX_C5_COVER, 'Glasshouse Garden', '9000010', self::FX_C6_COVER ] as $hidden ) {
			$this->assertStringNotContainsString( $hidden, $html );
		}
		$this->assert_no_catalog_url( $html, array_values( $this->c ) );

		$items = Collection_Items::items( $collection );
		$this->assertCount( 1, $items );
		$this->assertSame( 'Harbor Lights', $items[0]['title'] );
		$this->assertSame( 'https://boardgamegeek.com/boardgame/9000001', $items[0]['url'] );
		$this->assertSame( 0, $items[0]['post_id'], 'A catalog item names no internal post.' );
		$this->assertSame( 0, $items[0]['media_id'], 'A catalog item uses no media-library image.' );
	}

	/** Each non-public catalog status renders nothing, for a visitor, a subscriber and an administrator. */
	public function test_each_non_public_status_renders_nothing(): void {
		$cases = [
			'draft'    => $this->record( 'Draft record', 'draft' ),
			'pending'  => $this->record( 'Pending record', 'pending' ),
			'private'  => $this->c['FX-C5'],
			'future'   => self::factory()->post->create(
				[
					'post_type'   => Games_Collector::POST_TYPE,
					'post_title'  => 'Future record',
					'post_status' => 'future',
					'post_date'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
				]
			),
			'password' => $this->c['FX-C6'],
			'trash'    => $this->record( 'Trashed record', 'publish' ),
			'deleted'  => $this->record( 'Deleted record', 'publish' ),
		];
		wp_trash_post( $cases['trash'] );
		wp_delete_post( $cases['deleted'], true );
		$this->assertSame( 'future', get_post_status( $cases['future'] ) );

		foreach ( [ 0, self::factory()->user->create( [ 'role' => 'subscriber' ] ), self::factory()->user->create( [ 'role' => 'administrator' ] ) ] as $user ) {
			wp_set_current_user( $user );
			foreach ( $cases as $status => $record ) {
				$attributes = [ 'gameRef' => $this->ref( $record, 'bgg', 'boardgame', '9000001', 'Snapshot of ' . $status, 'https://boardgamegeek.com/boardgame/9000001', '1998', self::FX_C1_COVER ) ];
				$this->assertNull( Collection_Items::resolve_item( $attributes ), $status . ' as user ' . $user );
				$this->assertSame( '', $this->render( $attributes ), $status . ' as user ' . $user );
			}
		}
	}

	/** Contract rule 5: a public record the viewer may not read still renders its snapshot, and only its snapshot. */
	public function test_a_record_the_viewer_may_not_read_still_renders_only_its_snapshot(): void {
		$this->featured_image( $this->c['FX-C1'], $this->c['FX-C1'] );
		add_filter(
			'map_meta_cap',
			function ( $caps, $cap, $user_id, $args ) {
				if ( 'read_post' === $cap && (int) ( $args[0] ?? 0 ) === $this->c['FX-C1'] ) {
					return [ 'do_not_allow' ];
				}

				return $caps;
			},
			10,
			4
		);

		foreach ( [ 0, self::factory()->user->create( [ 'role' => 'subscriber' ] ) ] as $user ) {
			wp_set_current_user( $user );
			$this->assertFalse( current_user_can( 'read_post', $this->c['FX-C1'] ) );
			$html = $this->render( [ 'gameRef' => $this->fx_c1_ref() ] );
			$this->assertStringContainsString( '<h2 class="pkiw-collection-item__title p-name"><a class="pkiw-collection-item__link u-url" href="https://boardgamegeek.com/boardgame/9000001">Harbor Lights</a></h2>', $html, 'user ' . $user );
			$this->assertStringContainsString( 'src="' . self::FX_C1_COVER . '"', $html );
			$this->assert_no_catalog_url( $html, [ $this->c['FX-C1'] ] );
		}
	}

	/** A visitor, a subscriber and an administrator see the same snapshot for a public record. */
	public function test_every_viewer_sees_the_same_snapshot(): void {
		$this->featured_image( $this->c['FX-C1'], $this->c['FX-C1'] );
		$renders = [];
		foreach ( [ 0, self::factory()->user->create( [ 'role' => 'subscriber' ] ), self::factory()->user->create( [ 'role' => 'administrator' ] ) ] as $user ) {
			wp_set_current_user( $user );
			$renders[] = $this->render( [ 'gameRef' => $this->fx_c1_ref() ] );
		}

		$this->assertStringContainsString( '>Harbor Lights</a></h2>', $renders[0], 'A logged-out visitor sees the snapshot.' );
		$this->assertStringContainsString( '<p class="pkiw-collection-item__year">1998</p>', $renders[0] );
		$this->assertSame( [ $renders[0], $renders[0], $renders[0] ], $renders );
		$this->assert_no_catalog_url( $renders[0], [ $this->c['FX-C1'] ] );
	}

	/** The public rule drops only the capability check; the readable rule keeps it. */
	public function test_the_public_rule_does_not_loosen_the_readable_rule(): void {
		$public  = get_post( $this->c['FX-C1'] );
		$private = get_post( $this->c['FX-C5'] );
		$locked  = get_post( $this->c['FX-C6'] );

		wp_set_current_user( 0 );
		$this->assertTrue( Games_Collector::is_public_record( $public ) );
		$this->assertFalse( Games_Collector::is_readable_record( $public ), 'A visitor holds no read_post.' );
		$this->assertNull( Games_Collector::readable_record( $public->ID ) );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->assertTrue( Games_Collector::is_public_record( $public ) );
		$this->assertTrue( Games_Collector::is_readable_record( $public ) );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		foreach ( [ $private, $locked, null, 'gc_game', self::factory()->post->get_object_by_id( self::factory()->post->create() ) ] as $other ) {
			$this->assertFalse( Games_Collector::is_public_record( $other ) );
			$this->assertFalse( Games_Collector::is_readable_record( $other ) );
		}

		unregister_post_type( Games_Collector::POST_TYPE );
		$this->assertFalse( Games_Collector::is_public_record( $public ) );
	}

	/**
	 * With Games Collector off, FX-A9 still follows each stored record
	 * (contract §1: the snapshot renders while Games Collector is
	 * inactive): FX-C1 renders its snapshot; FX-C5 and FX-C6 render nothing.
	 */
	public function test_with_games_collector_off_fx_a9_follows_the_stored_records(): void {
		$collection = $this->fx_a9();
		unregister_post_type( Games_Collector::POST_TYPE );

		$html = do_blocks( (string) get_post_field( 'post_content', $collection ) );

		$this->assertSame( 1, substr_count( $html, 'pkiw-collection-item h-cite' ) );
		$this->assertStringContainsString( '<h2 class="pkiw-collection-item__title p-name"><a class="pkiw-collection-item__link u-url" href="https://boardgamegeek.com/boardgame/9000001">Harbor Lights</a></h2>', $html );
		$this->assertStringContainsString( 'src="' . self::FX_C1_COVER . '"', $html );
		foreach ( [ 'Lantern Wardens', 'rpggeek.com', self::FX_C5_COVER, 'Glasshouse Garden', '9000010', self::FX_C6_COVER ] as $hidden ) {
			$this->assertStringNotContainsString( $hidden, $html );
		}
		$this->assert_no_catalog_url( $html, array_values( $this->c ) );
	}

	/** A record with a featured image still renders the snapshot's external cover. */
	public function test_a_featured_image_never_replaces_the_snapshot_cover(): void {
		$attached   = $this->featured_image( $this->c['FX-C1'], $this->c['FX-C1'] );
		$html       = $this->render( [ 'gameRef' => $this->fx_c1_ref() ] );
		$unattached = $this->featured_image( $this->c['FX-C1'], 0 );
		$again      = $this->render( [ 'gameRef' => $this->fx_c1_ref() ] );

		foreach ( [ $html, $again ] as $markup ) {
			$this->assertStringContainsString( '<img class="pkiw-collection-item__img u-photo" src="' . self::FX_C1_COVER . '"', $markup );
			$this->assertSame( 1, substr_count( $markup, '<img' ) );
			$this->assert_no_catalog_url( $markup, [ $this->c['FX-C1'] ] );
		}
		$this->assertStringNotContainsString( 'wp-image-' . $attached, $html );
		$this->assertStringNotContainsString( 'wp-image-' . $unattached, $again );
	}

	/** Without a snapshot cover there is no image, not the record's featured image. */
	public function test_no_snapshot_cover_means_no_image(): void {
		$this->featured_image( $this->c['FX-C1'], 0 );
		$ref                          = $this->fx_c1_ref();
		$ref['snapshot']['cover_url'] = '';

		$html = $this->render( [ 'gameRef' => $ref ] );

		$this->assertStringContainsString( 'Harbor Lights', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( 'pkiw-collection-item__media', $html );
	}

	/** A snapshot that holds this site's URLs prints neither: the record's permalink and its upload are internal. */
	public function test_a_snapshot_holding_the_records_permalink_or_upload_prints_neither(): void {
		$image                        = $this->featured_image( $this->c['FX-C1'], 0 );
		$ref                          = $this->fx_c1_ref();
		$ref['snapshot']['url']       = (string) get_permalink( $this->c['FX-C1'] );
		$ref['snapshot']['cover_url'] = (string) wp_get_attachment_url( $image );
		$this->assertStringStartsWith( 'http://example.org/', $ref['snapshot']['url'] );
		$this->assertStringStartsWith( 'http://example.org/', $ref['snapshot']['cover_url'] );

		$html = $this->render( [ 'gameRef' => $ref ] );

		$this->assertStringContainsString( '<h2 class="pkiw-collection-item__title p-name">Harbor Lights</h2>', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( 'example.org', $html );
		$this->assert_no_catalog_url( $html, [ $this->c['FX-C1'] ] );
	}

	/** A catalog item ignores the stored title, URL, date and media; the author's source still prints. */
	public function test_a_catalog_item_prints_the_snapshot_not_stored_item_fields(): void {
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', 0 );
		$html  = $this->render(
			[
				'gameRef' => $this->fx_c1_ref(),
				'postId'  => self::factory()->post->create( [ 'post_title' => 'Internal post title' ] ),
				'title'   => 'Stored title',
				'url'     => 'https://stored.example.net/item',
				'date'    => '2020-01-02',
				'mediaId' => $image,
				'source'  => 'Shelf two',
			]
		);

		$this->assertStringContainsString( '>Harbor Lights</a>', $html );
		$this->assertStringContainsString( '<p class="pkiw-collection-item__source">Shelf two</p>', $html );
		foreach ( [ 'Stored title', 'stored.example.net', '2020', 'Internal post title', 'wp-image-' . $image ] as $ignored ) {
			$this->assertStringNotContainsString( $ignored, $html );
		}
	}

	/** A snapshot with no title links its citation URL by host; with neither, the item renders nothing. */
	public function test_an_empty_snapshot_renders_nothing(): void {
		$ref                      = $this->fx_c1_ref();
		$ref['snapshot']['title'] = '';
		$this->assertStringContainsString( '>boardgamegeek.com</a>', $this->render( [ 'gameRef' => $ref ] ) );

		$ref['snapshot'] = [];
		$this->assertSame( '', $this->render( [ 'gameRef' => $ref ] ) );
		$this->assertNull( Catalog_Collection::item( $ref ) );
	}

	/** A game_ref without a catalog record leaves the item to its stored fields, as before. */
	public function test_a_game_ref_without_a_catalog_record_is_not_a_catalog_item(): void {
		$ref            = $this->fx_c1_ref();
		$ref['catalog'] = null;

		$this->assertNull( Catalog_Collection::item( $ref ) );
		$this->assertSame( '', $this->render( [ 'gameRef' => $ref ] ) );
		$this->assertStringContainsString( 'External item', $this->render( [ 'gameRef' => $ref, 'title' => 'External item' ] ) );
	}

	/** The collection-item block registers gameRef as an object attribute. */
	public function test_the_block_registers_the_game_ref_attribute(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( Collection_Items::ITEM_BLOCK );

		$this->assertInstanceOf( WP_Block_Type::class, $type );
		$this->assertSame( [ 'type' => 'object' ], $type->attributes['gameRef'] ?? null );
	}

	/** Q21: saving a post sanitizes curated collection-item gameRef attributes before storage. */
	public function test_saving_a_collection_item_sanitizes_game_ref_in_stored_post_content(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$image = $this->featured_image( $this->c['FX-C1'], 0 );

		$dirty_ref                            = $this->fx_c1_ref();
		$dirty_ref['ids']                     = [ 'https://boardgamegeek.com/boardgame/9000001/harbor-lights', 'bgg:boardgame:abc' ];
		$dirty_ref['snapshot']['title']       = 'Harbor & "Lights" \'98';
		$dirty_ref['snapshot']['url']         = (string) get_permalink( $this->c['FX-C1'] );
		$dirty_ref['snapshot']['cover_url']   = (string) wp_get_attachment_url( $image );
		$dirty_ref['extra_field']             = 'should-be-dropped';

		$clean_ref = $this->fx_c1_ref();
		$content   = '<!-- wp:group {"className":"pkiw-collection"} --><div class="wp-block-group pkiw-collection">'
			. $this->item( [ 'gameRef' => $dirty_ref, 'source' => 'Shelf one' ] )
			. $this->item( [ 'gameRef' => $clean_ref ] )
			. '</div><!-- /wp:group -->';

		$post_id = wp_insert_post(
			wp_slash(
				[
					'post_status'  => 'publish',
					'post_title'   => 'Curated games',
					'post_content' => $content,
				]
			),
			true
		);
		$this->assertIsInt( $post_id );

		$stored_content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		$this->assertStringNotContainsString( 'http://example.org/', $stored_content );
		$this->assertStringNotContainsString( '/wp-content/uploads/', $stored_content );
		$this->assertStringNotContainsString( 'extra_field', $stored_content );
		$this->assertStringNotContainsString( 'bgg:boardgame:abc', $stored_content );

		$parsed = parse_blocks( $stored_content );
		$inner  = $parsed[0]['innerBlocks'] ?? [];
		$this->assertCount( 2, $inner );

		$first_ref = $inner[0]['attrs']['gameRef'] ?? [];
		$this->assertSame( 'Harbor & "Lights" \'98', $first_ref['snapshot']['title'] ?? null );
		$this->assertSame( '', $first_ref['snapshot']['url'] ?? null );
		$this->assertSame( '', $first_ref['snapshot']['cover_url'] ?? null );
		$this->assertSame(
			[
				[
					'provider' => 'bgg',
					'type'     => 'boardgame',
					'id'       => '9000001',
				],
			],
			$first_ref['ids'] ?? null
		);
		$this->assertSame( 'Shelf one', $inner[0]['attrs']['source'] ?? null );

		$second_ref = $inner[1]['attrs']['gameRef'] ?? [];
		$this->assertSame( 'https://boardgamegeek.com/boardgame/9000001', $second_ref['snapshot']['url'] ?? null );
		$this->assertSame( self::FX_C1_COVER, $second_ref['snapshot']['cover_url'] ?? null );

		// Unicode-escaped gameRef key cannot bypass the fast-path, and non-array gameRef is unset.
		$unicode_bypass = '<!-- wp:post-kinds-indieweb/collection-item {"\u0067ameRef":{"snapshot":{"title":"Escaped","url":"http://example.org/?gc_game=harbor-lights"}},"source":"Escaped"} /-->'
			. '<!-- wp:post-kinds-indieweb/collection-item {"gameRef":"bad","title":"Kept"} /-->';
		$post_id_2      = wp_insert_post(
			wp_slash(
				[
					'post_status'  => 'publish',
					'post_title'   => 'Unicode and non-array edge',
					'post_content' => $unicode_bypass,
				]
			),
			true
		);
		$this->assertIsInt( $post_id_2 );

		$stored_2 = (string) get_post_field( 'post_content', $post_id_2, 'raw' );
		$this->assertStringNotContainsString( 'example.org', $stored_2 );
		$blocks_2 = parse_blocks( $stored_2 );
		$this->assertSame( '', $blocks_2[0]['attrs']['gameRef']['snapshot']['url'] ?? null );
		$this->assertArrayNotHasKey( 'gameRef', $blocks_2[1]['attrs'] ?? [] );
		$this->assertSame( 'Kept', $blocks_2[1]['attrs']['title'] ?? null );
	}
}
