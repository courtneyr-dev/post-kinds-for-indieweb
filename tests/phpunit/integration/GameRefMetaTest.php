<?php
/**
 * The game_ref post meta: registration, REST, and the per-provider mirror.
 *
 * Fixtures FX-W1 to FX-W9, FX-A11 and FX-A12 come from the Games
 * Collector contract (§9). Every ID is synthetic and no test sends a
 * request.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Game_Ref;
use PKIW\Taxonomy;

/**
 * Covers \PKIW\Game_Ref's meta registration and mirror, and the legacy
 * play keys it leaves alone.
 *
 * @group integration
 */
final class GameRefMetaTest extends WP_UnitTestCase {

	private const KEY = '_pkiw_game_ref';

	/**
	 * The four per-provider play keys the mirror writes.
	 */
	private const MIRRORED = [ '_pkiw_play_bgg_id', '_pkiw_play_rawg_id', '_pkiw_play_steam_id', '_pkiw_play_igdb_id' ];

	/**
	 * Leave a posts controller built while no meta was registered.
	 *
	 * The test library unregisters every meta key after each test, and a
	 * controller built in that gap stays on the `post` type object. In
	 * shard 2 of CI 47706277981 and 47709385197,
	 * DaymarkAbsentTest::test_nothing_registers built it that way. Doing
	 * it here puts every run of this class in that state, whatever ran
	 * before it.
	 */
	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		$registered                                      = $GLOBALS['wp_meta_keys'];
		$GLOBALS['wp_meta_keys']                         = [];
		$GLOBALS['wp_rest_server']                       = null;
		get_post_type_object( 'post' )->rest_controller = null;
		rest_get_server();
		$GLOBALS['wp_meta_keys']   = $registered;
		$GLOBALS['wp_rest_server'] = null;
	}

	public function set_up(): void {
		parent::set_up();
		( new Taxonomy() )->create_default_terms();
		( new \PKIW\Meta_Fields() )->register_meta_fields();
		Game_Ref::register();
		\PKIW\register_play_kind();
		$this->drop_cached_posts_schema();
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		$this->drop_cached_posts_schema();
		parent::tear_down();
	}

	/**
	 * Drop the REST server and the posts controller an earlier test built.
	 *
	 * A new server reuses the controller on the `post` type object, and
	 * that controller keeps the schema it built first. Dropping both
	 * rebuilds the schema from the meta registered now.
	 */
	private function drop_cached_posts_schema(): void {
		$GLOBALS['wp_rest_server']                       = null;
		get_post_type_object( 'post' )->rest_controller = null;
	}

	/**
	 * A published play post, with meta rows written as given.
	 *
	 * @param array<string, string> $meta    Meta key => value, added as rows.
	 * @param string                $content Post content.
	 */
	private function play( array $meta = [], string $content = 'Played tonight.' ): int {
		$id = self::factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => $content,
			]
		);
		wp_set_object_terms( $id, 'play', Taxonomy::TAXONOMY );
		foreach ( $meta as $key => $value ) {
			add_post_meta( $id, $key, $value );
		}

		return $id;
	}

	/**
	 * The four mirrored keys as stored, '' for a missing row.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, string>
	 */
	private function mirrored( int $post_id ): array {
		$values = [];
		foreach ( self::MIRRORED as $key ) {
			$values[ $key ] = metadata_exists( 'post', $post_id, $key ) ? (string) get_post_meta( $post_id, $key, true ) : '';
		}

		return $values;
	}

	/**
	 * Expected mirror: the given keys set, every other key ''.
	 *
	 * @param array<string, string> $set Key => value.
	 * @return array<string, string>
	 */
	private function expect( array $set = [] ): array {
		return array_merge( array_fill_keys( self::MIRRORED, '' ), $set );
	}

	/**
	 * A play-card block comment.
	 *
	 * @param array<string, mixed> $attrs Card attributes.
	 */
	private function card( array $attrs ): string {
		return '<!-- wp:post-kinds-indieweb/play-card ' . wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES ) . ' /-->';
	}

	// Registration and REST (O5).

	public function test_game_ref_is_registered_on_posts_as_a_single_object(): void {
		$registered = get_registered_meta_keys( 'post', 'post' );

		$this->assertArrayHasKey( self::KEY, $registered );
		$this->assertSame( 'object', $registered[ self::KEY ]['type'] );
		$this->assertTrue( $registered[ self::KEY ]['single'] );
		$this->assertSame( self::KEY, Game_Ref::META_KEY );
	}

	public function test_the_rest_schema_names_every_contract_field(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$response = rest_get_server()->dispatch( new WP_REST_Request( 'OPTIONS', '/wp/v2/posts' ) );
		$schema   = $response->get_data()['schema']['properties']['meta']['properties'][ self::KEY ] ?? [];

		$this->assertSame( 'object', $schema['type'] ?? null );
		foreach ( [ 'ids', 'catalog', 'classification', 'snapshot', 'match', 'expands', 'standalone' ] as $field ) {
			$this->assertArrayHasKey( $field, $schema['properties'], $field );
		}
		$this->assertSame( [ 'provider', 'type', 'id' ], array_keys( $schema['properties']['ids']['items']['properties'] ) );
		$this->assertContains( 'journaling-rpg', $schema['properties']['classification']['enum'] );
		$this->assertContains( 'unresolved', $schema['properties']['match']['enum'] );
	}

	public function test_an_editor_saves_a_game_ref_through_rest_and_it_mirrors(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$id      = $this->play();
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				[
					'meta' => [
						self::KEY => [
							'ids'      => [
								[
									'provider' => 'bgg',
									'type'     => 'boardgame',
									'id'       => '9000001',
								],
								[
									'provider' => 'example-provider',
									'type'     => 'thing',
									'id'       => 'abc-1',
								],
							],
							'match'    => 'selected',
							'snapshot' => [ 'title' => 'Harbor Lights' ],
						],
					],
				]
			)
		);

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$stored = get_post_meta( $id, self::KEY, true );
		$this->assertSame( 'example-provider', $stored['ids'][1]['provider'] );
		$this->assertSame( 'selected', $stored['match'] );
		$this->assertSame( $stored, $response->get_data()['meta'][ self::KEY ] );
		$this->assertSame( '9000001', get_post_meta( $id, '_pkiw_play_bgg_id', true ) );
		$this->assertSame( 'board', \PKIW\play_group( $id ) );
	}

	public function test_a_contributor_cannot_save_a_game_ref_on_someone_elses_post(): void {
		$id = $this->play();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'contributor' ] ) );

		$this->assertFalse( current_user_can( 'edit_post_meta', $id, self::KEY ) );
	}

	public function test_a_password_protected_play_hides_game_ref_from_rest(): void {
		$id = $this->play();
		wp_update_post(
			[
				'ID'            => $id,
				'post_password' => 'fixture-pass',
			]
		);
		update_post_meta( $id, self::KEY, [ 'ids' => [ 'bgg:boardgame:9000001' ] ] );

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $id ) );

		$this->assertArrayNotHasKey( self::KEY, (array) ( $response->get_data()['meta'] ?? [] ) );
	}

	public function test_the_stored_value_is_the_sanitized_ref(): void {
		$id = $this->play();
		update_post_meta(
			$id,
			self::KEY,
			[
				'ids'            => [ 'https://rpggeek.com/rpgitem/9000005/lantern-wardens-core-rulebook', 'bgg:boardgame:abc' ],
				'classification' => 'rpg',
			]
		);

		$stored = get_post_meta( $id, self::KEY, true );

		$this->assertSame(
			[
				[
					'provider' => 'rpggeek',
					'type'     => 'rpgitem',
					'id'       => '9000005',
				],
			],
			$stored['ids']
		);
		$this->assertSame( 'rpg', $stored['classification'] );
	}

	// The mirror.

	/**
	 * @return array<string, array{array<string, mixed>, array<string, string>, string}>
	 */
	public function mirrors(): array {
		return [
			'FX-W1 boardgame'             => [ [ 'ids' => [ 'bgg:boardgame:9000001' ] ], [ '_pkiw_play_bgg_id' => '9000001' ], 'board' ],
			'FX-W3 expansion'             => [ [ 'ids' => [ 'bgg:boardgameexpansion:9000003' ] ], [ '_pkiw_play_bgg_id' => '9000003' ], 'board' ],
			'FX-W8 RAWG and Steam'        => [
				[ 'ids' => [ 'rawg:game:9000008', 'steam:app:9000009' ] ],
				[
					'_pkiw_play_rawg_id'  => '9000008',
					'_pkiw_play_steam_id' => '9000009',
				],
				'video',
			],
			'IGDB'                        => [ [ 'ids' => [ 'igdb:game:9000014' ] ], [ '_pkiw_play_igdb_id' => '9000014' ], '' ],
			'FX-W5 rpgitem: no board key' => [ [ 'ids' => [ 'rpggeek:rpgitem:9000005' ] ], [], '' ],
			'bgg version: no board key'   => [ [ 'ids' => [ 'bgg:boardgameversion:9000012' ] ], [], '' ],
			'videogamegeek: no key'       => [ [ 'ids' => [ 'videogamegeek:videogame:9000013' ] ], [], '' ],
			'FX-W9 unknown: no key'       => [ [ 'ids' => [ 'example-provider:thing:abc-1' ] ], [], '' ],
			'first bgg id wins'           => [ [ 'ids' => [ 'bgg:boardgameexpansion:9000003', 'bgg:boardgame:9000001' ] ], [ '_pkiw_play_bgg_id' => '9000003' ], 'board' ],
		];
	}

	/**
	 * @dataProvider mirrors
	 *
	 * @param array<string, mixed>  $ref    game_ref.
	 * @param array<string, string> $keys   Expected mirrored keys.
	 * @param string                $group  Expected play group.
	 */
	public function test_saving_a_game_ref_mirrors_the_provider_keys( array $ref, array $keys, string $group ): void {
		$id = $this->play();

		update_post_meta( $id, self::KEY, $ref );

		$this->assertSame( $this->expect( $keys ), $this->mirrored( $id ) );
		$this->assertSame( $group, \PKIW\play_group( $id ) );
	}

	public function test_a_changed_game_ref_moves_the_play_to_its_new_group(): void {
		$id = $this->play();
		update_post_meta( $id, self::KEY, [ 'ids' => [ 'bgg:boardgame:9000001' ] ] );
		$this->assertSame( 'board', \PKIW\play_group( $id ) );

		update_post_meta( $id, self::KEY, [ 'ids' => [ 'rawg:game:9000008', 'steam:app:9000009' ] ] );

		$this->assertSame(
			$this->expect(
				[
					'_pkiw_play_rawg_id'  => '9000008',
					'_pkiw_play_steam_id' => '9000009',
				]
			),
			$this->mirrored( $id )
		);
		$this->assertSame( 'video', \PKIW\play_group( $id ) );
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public function refs_that_name_no_mirrored_id(): array {
		return [
			'FX-W6 no IDs'        => [
				[
					'ids'            => [],
					'classification' => 'dice',
					'match'          => 'selected',
					'snapshot'       => [ 'title' => 'Kitchen Table Dice' ],
				],
			],
			'FX-W9 unknown'       => [ [ 'ids' => [ 'example-provider:thing:abc-1' ] ] ],
			'FX-W10 unresolved'   => [
				[
					'match'    => 'unresolved',
					'snapshot' => [ 'title' => 'harbour lights' ],
				],
			],
			'FX-W5 rpgitem'       => [ [ 'ids' => [ 'rpggeek:rpgitem:9000005' ] ] ],
		];
	}

	/**
	 * A ref that names no mirrored provider leaves a legacy play's keys alone.
	 *
	 * @dataProvider refs_that_name_no_mirrored_id
	 *
	 * @param array<string, mixed> $ref game_ref.
	 */
	public function test_a_ref_without_a_mirrored_id_keeps_the_legacy_keys( array $ref ): void {
		$id = $this->play( [ '_pkiw_play_bgg_id' => '9000001' ] );

		update_post_meta( $id, self::KEY, $ref );

		$this->assertSame( $this->expect( [ '_pkiw_play_bgg_id' => '9000001' ] ), $this->mirrored( $id ) );
		$this->assertSame( 'board', \PKIW\play_group( $id ) );
	}

	public function test_deleting_a_game_ref_keeps_the_mirrored_keys(): void {
		$id = $this->play();
		update_post_meta( $id, self::KEY, [ 'ids' => [ 'bgg:boardgame:9000001' ] ] );

		delete_post_meta( $id, self::KEY );

		$this->assertSame( $this->expect( [ '_pkiw_play_bgg_id' => '9000001' ] ), $this->mirrored( $id ) );
	}

	public function test_no_mirror_on_a_post_type_without_game_ref(): void {
		$id = self::factory()->post->create( [ 'post_type' => 'page' ] );

		update_post_meta( $id, self::KEY, [ 'ids' => [ 'bgg:boardgame:9000001' ] ] );

		$this->assertSame( $this->expect(), $this->mirrored( $id ) );
	}

	// FX-A11 and FX-A12: legacy plays keep their group and card.

	/**
	 * @return array<string, array{array<string, string>, array<string, string>, string, string}>
	 */
	public function legacy_plays(): array {
		return [
			'FX-A11 BGG only'      => [
				[ '_pkiw_play_bgg_id' => '9000001' ],
				[
					'title' => 'Harbor Lights',
					'bggId' => '9000001',
				],
				'board',
				'https://boardgamegeek.com/boardgame/9000001',
			],
			'FX-A12 RAWG and Steam' => [
				[
					'_pkiw_play_rawg_id'  => '9000008',
					'_pkiw_play_steam_id' => '9000009',
				],
				[
					'title'   => 'Night Ferry',
					'rawgId'  => '9000008',
					'steamId' => '9000009',
				],
				'video',
				'https://store.steampowered.com/app/9000009',
			],
		];
	}

	/**
	 * @dataProvider legacy_plays
	 *
	 * @param array<string, string> $meta  Legacy keys.
	 * @param array<string, string> $attrs Play-card attributes.
	 * @param string                $group Group.
	 * @param string                $uid   A u-uid the card prints.
	 */
	public function test_a_legacy_play_keeps_its_group_and_card( array $meta, array $attrs, string $group, string $uid ): void {
		$id   = $this->play( $meta, $this->card( $attrs ) );
		$card = do_blocks( get_post( $id )->post_content );

		wp_update_post(
			[
				'ID'         => $id,
				'post_title' => 'Played again',
			]
		);

		$this->assertFalse( metadata_exists( 'post', $id, self::KEY ) );
		$this->assertSame( $group, \PKIW\play_group( $id ) );
		$this->assertSame( $group, \PKIW\play_group_of_attrs( $attrs ) );
		$this->assertSame( $group, \PKIW\play_facts_group( $id ) );
		$this->assertSame( $this->expect( $meta ), $this->mirrored( $id ) );
		$this->assertStringContainsString( 'value="' . $uid . '"', $card );
		$this->assertSame( $card, do_blocks( get_post( $id )->post_content ) );
	}
}
