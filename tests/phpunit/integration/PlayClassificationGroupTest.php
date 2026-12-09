<?php
/**
 * An explicit game_ref classification outranks the provider-ID play rule.
 *
 * Fixtures FX-W6, FX-W7, FX-W8, FX-A4, FX-A11 and FX-A12 come from the
 * Games Collector contract (§9). Every ID is synthetic and no test sends a
 * request. FX-A4's player names and scores are session fields, which
 * PKIW-SESSION owns, so this file stores only its game_ref.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Game_Ref;
use PKIW\Grouped_Archive;
use PKIW\Grouping\Cases_Source;
use PKIW\Taxonomy;

/**
 * Covers \PKIW\play_group(), \PKIW\play_facts_group() and the play
 * archive's SQL for plays that carry a game_ref classification, the
 * classification mirror row they read, and the Cases_Source override that
 * makes the PHP and SQL answers agree.
 *
 * @group integration
 */
final class PlayClassificationGroupTest extends WP_UnitTestCase {

	private const REF = '_pkiw_game_ref';

	/**
	 * The scalar row a saved game_ref's classification is mirrored to.
	 */
	private const MIRROR = '_pkiw_game_classification';

	/**
	 * The group the theme's board spine reads: courtneyr-child
	 * inc/play-board.php:128 (`'board' !== $group`) and :328
	 * (`'board' !== \PKIW\play_group( $post_id )`).
	 */
	private const THEME_BOARD_GROUP = 'board';

	/**
	 * Stylesheet active before each test.
	 *
	 * @var string
	 */
	private string $original_stylesheet = '';

	public function set_up(): void {
		parent::set_up();
		( new Taxonomy() )->create_default_terms();
		( new \PKIW\Meta_Fields() )->register_meta_fields();
		Game_Ref::register();
		\PKIW\register_play_kind();
		$this->original_stylesheet = get_stylesheet();
		switch_theme( 'twentytwentyfive' );
		update_option( 'posts_per_page', 10 );
	}

	public function tear_down(): void {
		switch_theme( $this->original_stylesheet );
		parent::tear_down();
	}

	/**
	 * A published post of a kind, with meta rows written as given.
	 *
	 * @param string                $kind Kind slug.
	 * @param array<string, string> $meta Meta key => value, added as rows.
	 * @param array<string, mixed>  $args Post args.
	 */
	private function kind_post( string $kind, array $meta = [], array $args = [] ): int {
		$id = self::factory()->post->create( array_merge( [ 'post_status' => 'publish' ], $args ) );
		wp_set_object_terms( $id, $kind, Taxonomy::TAXONOMY );
		foreach ( $meta as $key => $value ) {
			add_post_meta( $id, $key, $value );
		}

		return $id;
	}

	/**
	 * A published play that saved a game_ref through update_post_meta().
	 *
	 * @param array<string, mixed>  $ref  game_ref.
	 * @param array<string, string> $meta Legacy rows written first.
	 * @param array<string, mixed>  $args Post args.
	 */
	private function play_with_ref( array $ref, array $meta = [], array $args = [] ): int {
		$id = $this->kind_post( 'play', $meta, $args );
		update_post_meta( $id, self::REF, $ref );

		return $id;
	}

	/**
	 * Write a meta row as stored, past any sanitizer.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @param string $value   Stored value.
	 */
	private function raw_row( int $post_id, string $key, string $value ): void {
		global $wpdb;
		$wpdb->insert(
			$wpdb->postmeta,
			[
				'post_id'    => $post_id,
				'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			]
		);
		wp_cache_delete( $post_id, 'post_meta' );
	}

	/**
	 * The SQL section key the play archive sorts each post by.
	 *
	 * @param int[] $ids Post IDs.
	 * @return array<int, string>
	 */
	private function sql_keys( array $ids ): array {
		global $wpdb;
		$sql  = Grouped_Archive::source( 'play_type' )->sql( new WP_Query() );
		$in   = implode( ', ', array_map( 'intval', $ids ) );
		$rows = $wpdb->get_results( "SELECT {$wpdb->posts}.ID AS id, {$sql['value']} AS k FROM {$wpdb->posts} WHERE {$wpdb->posts}.ID IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = [];
		foreach ( $rows as $row ) {
			$out[ (int) $row->id ] = (string) $row->k;
		}
		$this->assertCount( count( $ids ), $out, 'The SQL returned a key for every post.' );

		return $out;
	}

	/**
	 * play_group() and the archive SQL both give the expected group.
	 *
	 * @param int    $id       Post ID.
	 * @param string $expected Group.
	 * @param string $label    Case label.
	 */
	private function assert_group( int $id, string $expected, string $label ): void {
		clean_post_cache( $id );
		$this->assertSame( $expected, \PKIW\play_group( $id ), "play_group() for {$label}." );
		$this->assertSame( $expected, $this->sql_keys( [ $id ] )[ $id ], "The archive SQL key for {$label}." );
	}

	// Each classification's group.

	/**
	 * @return array<string, array{string, string}>
	 */
	public function classifications(): array {
		return [
			'tabletop'       => [ 'tabletop', self::THEME_BOARD_GROUP ],
			'card'           => [ 'card', self::THEME_BOARD_GROUP ],
			'dice'           => [ 'dice', self::THEME_BOARD_GROUP ],
			'rpg'            => [ 'rpg', self::THEME_BOARD_GROUP ],
			'solo-rpg'       => [ 'solo-rpg', self::THEME_BOARD_GROUP ],
			'journaling-rpg' => [ 'journaling-rpg', self::THEME_BOARD_GROUP ],
			'video'          => [ 'video', 'video' ],
		];
	}

	/**
	 * A play with no IDs files by its classification alone.
	 *
	 * @dataProvider classifications
	 *
	 * @param string $classification Classification.
	 * @param string $expected       Group.
	 */
	public function test_a_play_with_no_ids_files_by_its_classification( string $classification, string $expected ): void {
		$id = $this->play_with_ref(
			[
				'ids'            => [],
				'classification' => $classification,
			]
		);

		$this->assertSame( $classification, get_post_meta( $id, self::MIRROR, true ), 'The save mirrored the classification.' );
		$this->assert_group( $id, $expected, $classification );
		$this->assertSame( $expected, \PKIW\play_facts_group( $id ), "play_facts_group() for {$classification}." );
	}

	public function test_the_tabletop_group_is_the_one_the_theme_board_spine_reads(): void {
		$this->assertSame( 'board', self::THEME_BOARD_GROUP );
		$this->assertSame( 'Board games', \PKIW\play_group_labels()[ self::THEME_BOARD_GROUP ] ?? null, 'The board group is a plugin group with a label.' );
	}

	public function test_every_classification_the_schema_allows_has_a_group(): void {
		$listed = array_column( $this->classifications(), 0 );
		$schema = array_values( array_diff( Game_Ref::CLASSIFICATIONS, [ '' ] ) );

		sort( $listed );
		sort( $schema );
		$this->assertSame( $schema, $listed, 'Every non-empty classification is covered here.' );
	}

	/**
	 * The acceptance case: a solo-rpg play with no IDs files in the
	 * tabletop group in play_group() and in the served archive.
	 */
	public function test_a_solo_rpg_play_with_no_ids_files_as_tabletop_in_the_archive(): void {
		$solo  = $this->play_with_ref(
			[
				'ids'            => [],
				'classification' => 'solo-rpg',
				'snapshot'       => [ 'title' => 'Lone Lantern' ],
			],
			[],
			[ 'post_date' => '2026-09-03 10:00:00' ]
		);
		$video = $this->kind_post( 'play', [ '_pkiw_play_rawg_id' => '9000008' ], [ 'post_date' => '2026-09-01 10:00:00' ] );
		$none  = $this->kind_post( 'play', [], [ 'post_date' => '2026-09-05 10:00:00' ] );

		$this->assertSame( self::THEME_BOARD_GROUP, \PKIW\play_group( $solo ) );
		$this->assertSame( self::THEME_BOARD_GROUP, Grouped_Archive::group_of_post( 'play', $solo )->key() );

		$url = get_term_link( 'play', Taxonomy::TAXONOMY );
		$this->assertIsString( $url );
		$this->go_to( $url );
		$this->assertTrue( is_tax( Taxonomy::TAXONOMY, 'play' ) );
		$served = wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );

		$this->assertSame( [ $video, $solo, $none ], array_map( 'intval', $served ), 'Video, then board, then none, though the solo play is newer than the video play.' );
	}

	// Precedence over the provider-ID rule.

	public function test_a_tabletop_classification_outranks_a_video_id(): void {
		$id = $this->play_with_ref(
			[
				'ids'            => [ 'rawg:game:9000008', 'steam:app:9000009' ],
				'classification' => 'card',
			]
		);

		$this->assertSame( '9000008', get_post_meta( $id, '_pkiw_play_rawg_id', true ), 'The ID mirror still ran.' );
		$this->assert_group( $id, self::THEME_BOARD_GROUP, 'card over RAWG and Steam' );
	}

	public function test_a_video_classification_outranks_a_bgg_id(): void {
		$id = $this->play_with_ref(
			[
				'ids'            => [ 'bgg:boardgame:9000001' ],
				'classification' => 'video',
			]
		);

		$this->assert_group( $id, 'video', 'video over BGG' );
	}

	public function test_a_classification_outranks_legacy_rows_the_ref_leaves_alone(): void {
		$id = $this->play_with_ref(
			[
				'ids'            => [],
				'classification' => 'video',
			],
			[ '_pkiw_play_bgg_id' => '9000001' ]
		);

		$this->assertSame( '9000001', get_post_meta( $id, '_pkiw_play_bgg_id', true ), 'A ref without IDs left the legacy row.' );
		$this->assert_group( $id, 'video', 'video over a legacy BGG row' );
	}

	// No classification: today's rule, unchanged.

	/**
	 * @return array<string, array{array<string, string>, array<string, mixed>|null, string}>
	 */
	public function unclassified(): array {
		return [
			'FX-A11 legacy BGG only'       => [ [ '_pkiw_play_bgg_id' => '9000001' ], null, 'board' ],
			'FX-A12 legacy RAWG and Steam' => [
				[
					'_pkiw_play_rawg_id'  => '9000008',
					'_pkiw_play_steam_id' => '9000009',
				],
				null,
				'video',
			],
			'FX-W8 ref, no classification' => [ [], [ 'ids' => [ 'rawg:game:9000008', 'steam:app:9000009' ] ], 'video' ],
			'BGG ref, empty classification' => [
				[],
				[
					'ids'            => [ 'bgg:boardgame:9000001' ],
					'classification' => '',
				],
				'board',
			],
			'invalid classification'       => [
				[ '_pkiw_play_bgg_id' => '9000001' ],
				[
					'ids'            => [],
					'classification' => 'Board',
				],
				'board',
			],
			'no IDs, no classification'    => [ [], [ 'ids' => [] ], '' ],
			'nothing at all'               => [ [], null, '' ],
		];
	}

	/**
	 * @dataProvider unclassified
	 *
	 * @param array<string, string>     $meta     Legacy rows.
	 * @param array<string, mixed>|null $ref      game_ref, or null for none.
	 * @param string                    $expected Group.
	 */
	public function test_a_play_with_no_classification_keeps_its_group( array $meta, ?array $ref, string $expected ): void {
		$id = null === $ref ? $this->kind_post( 'play', $meta ) : $this->play_with_ref( $ref, $meta );

		$this->assertSame( [], get_post_meta( $id, self::MIRROR ), 'No classification row.' );
		$this->assert_group( $id, $expected, 'an unclassified play' );
		$this->assertSame( $expected, \PKIW\play_facts_group( $id ), 'play_facts_group().' );
	}

	// The mirror row follows the game_ref.

	public function test_clearing_the_classification_returns_the_play_to_the_id_rule(): void {
		$id = $this->play_with_ref(
			[
				'ids'            => [ 'rawg:game:9000008' ],
				'classification' => 'dice',
			]
		);
		$this->assert_group( $id, self::THEME_BOARD_GROUP, 'dice over RAWG' );

		update_post_meta(
			$id,
			self::REF,
			[
				'ids'            => [ 'rawg:game:9000008' ],
				'classification' => '',
			]
		);

		$this->assertSame( [], get_post_meta( $id, self::MIRROR ), 'Clearing the classification deleted its row.' );
		$this->assert_group( $id, 'video', 'RAWG after the classification cleared' );
	}

	public function test_changing_the_classification_moves_the_play(): void {
		$id = $this->play_with_ref(
			[
				'ids'            => [],
				'classification' => 'video',
			]
		);
		$this->assert_group( $id, 'video', 'video' );

		update_post_meta(
			$id,
			self::REF,
			[
				'ids'            => [],
				'classification' => 'rpg',
			]
		);

		$this->assertSame( [ 'rpg' ], get_post_meta( $id, self::MIRROR ), 'One row, the new value.' );
		$this->assert_group( $id, self::THEME_BOARD_GROUP, 'rpg after video' );
	}

	public function test_deleting_the_game_ref_deletes_its_classification_row(): void {
		$id = $this->play_with_ref(
			[
				'ids'            => [],
				'classification' => 'journaling-rpg',
			],
			[ '_pkiw_play_rawg_id' => '9000008' ]
		);
		$this->assert_group( $id, self::THEME_BOARD_GROUP, 'journaling-rpg over a legacy RAWG row' );

		delete_post_meta( $id, self::REF );

		$this->assertSame( [], get_post_meta( $id, self::MIRROR ) );
		$this->assert_group( $id, 'video', 'the legacy RAWG row after the ref was deleted' );
	}

	public function test_a_game_ref_saved_through_rest_mirrors_its_classification(): void {
		$id                        = $this->kind_post( 'play' );
		$GLOBALS['wp_rest_server'] = null;
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id );
		$request->set_body_params(
			[
				'meta' => [
					self::REF => [
						'ids'            => [],
						'classification' => 'journaling-rpg',
						'snapshot'       => [ 'title' => 'Salt and Ink' ],
					],
				],
			]
		);
		$response = rest_get_server()->dispatch( $request );
		wp_set_current_user( 0 );
		$GLOBALS['wp_rest_server'] = null;

		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'journaling-rpg', get_post_meta( $id, self::MIRROR, true ) );
		$this->assert_group( $id, self::THEME_BOARD_GROUP, 'a REST-saved journaling-rpg play' );
	}

	public function test_no_classification_row_on_a_post_type_without_game_ref(): void {
		$id = self::factory()->post->create( [ 'post_type' => 'page' ] );

		update_post_meta(
			$id,
			self::REF,
			[
				'ids'            => [],
				'classification' => 'dice',
			]
		);

		$this->assertSame( [], get_post_meta( $id, self::MIRROR ) );
	}

	// Gates that keep a group empty.

	public function test_a_password_protected_classified_play_files_in_no_group(): void {
		$id = $this->play_with_ref(
			[
				'ids'            => [],
				'classification' => 'tabletop',
			],
			[],
			[ 'post_password' => 'fixture-pass' ]
		);

		$this->assert_group( $id, '', 'a password-protected tabletop play' );
	}

	public function test_a_classified_post_of_another_kind_has_no_play_group(): void {
		$id = $this->kind_post( 'watch' );
		update_post_meta(
			$id,
			self::REF,
			[
				'ids'            => [],
				'classification' => 'dice',
			]
		);

		$this->assertSame( '', \PKIW\play_group( $id ) );
		$this->assertSame( '', \PKIW\play_facts_group( $id ) );
	}

	// Rows written past the sanitizer: PHP and SQL still agree.

	/**
	 * @return array<string, array{string[], string}>
	 */
	public function raw_classification_rows(): array {
		return [
			'exact dice'       => [ [ 'dice' ], self::THEME_BOARD_GROUP ],
			'exact video'      => [ [ 'video' ], 'video' ],
			'upper case'       => [ [ 'DICE' ], '' ],
			'leading space'    => [ [ ' dice' ], '' ],
			'trailing space'   => [ [ 'dice ' ], '' ],
			'trailing newline' => [ [ "video\n" ], '' ],
			'unknown value'    => [ [ 'board' ], '' ],
			'empty'            => [ [ '' ], '' ],
			'video and dice'   => [ [ 'dice', 'video' ], 'video' ],
			'bad then card'    => [ [ 'Card', 'card' ], self::THEME_BOARD_GROUP ],
		];
	}

	/**
	 * A row only an exact classification string can match, in either gate.
	 * MySQL's default collations ignore case and trailing spaces, so a
	 * plain comparison would file 'DICE' or 'dice ' where PHP doesn't.
	 *
	 * @dataProvider raw_classification_rows
	 *
	 * @param string[] $rows     Stored classification rows.
	 * @param string   $expected Group.
	 */
	public function test_raw_classification_rows_file_the_same_in_php_and_sql( array $rows, string $expected ): void {
		$id = $this->kind_post( 'play' );
		foreach ( $rows as $row ) {
			$this->raw_row( $id, self::MIRROR, $row );
		}

		$this->assert_group( $id, $expected, implode( '|', $rows ) );
		$this->assertSame( $expected, \PKIW\play_facts_group( $id ), 'play_facts_group().' );
	}

	public function test_a_classification_inside_the_serialized_ref_alone_files_nothing(): void {
		$id = $this->kind_post( 'play' );
		$this->raw_row(
			$id,
			self::REF,
			maybe_serialize(
				[
					'ids'            => [],
					'classification' => 'dice',
				]
			)
		);

		$this->assertSame( [], get_post_meta( $id, self::MIRROR ), 'A raw ref write skips the save hooks.' );
		$this->assert_group( $id, '', 'a raw ref with no mirror row' );
	}

	// The override on Cases_Source itself.

	public function test_cases_source_checks_the_override_key_before_its_cases(): void {
		$source = new Cases_Source(
			'g8_override',
			[
				'video' => [ '_pkiw_g8_video' ],
				'board' => [ '_pkiw_g8_board' ],
			],
			[],
			null,
			'',
			false,
			'_pkiw_g8_class',
			[
				'board' => [ 'tile', 'deck' ],
				'video' => [ 'screen' ],
			]
		);

		$cases = [
			'override over a case'  => [ [ '_pkiw_g8_video' => '1', '_pkiw_g8_class' => 'deck' ], 'board' ],
			'no override row'       => [ [ '_pkiw_g8_video' => '1' ], 'video' ],
			'unmapped override'     => [ [ '_pkiw_g8_board' => '1', '_pkiw_g8_class' => 'Deck' ], 'board' ],
			'override, no case row' => [ [ '_pkiw_g8_class' => 'screen' ], 'video' ],
			'nothing'               => [ [], '' ],
		];

		global $wpdb;
		$sql = $source->sql( new WP_Query() );
		foreach ( $cases as $label => [ $rows, $expected ] ) {
			$id = self::factory()->post->create();
			foreach ( $rows as $key => $value ) {
				$this->raw_row( $id, $key, $value );
			}
			$sql_key = $wpdb->get_var( $wpdb->prepare( "SELECT {$sql['value']} FROM {$wpdb->posts} WHERE {$wpdb->posts}.ID = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

			$this->assertSame( $expected, $source->group_of( get_post( $id ) )->key(), "group_of() for {$label}." );
			$this->assertSame( $expected, (string) $sql_key, "SQL for {$label}." );
		}
	}

	public function test_cases_source_rejects_an_override_for_an_unknown_case(): void {
		$this->expectException( \InvalidArgumentException::class );

		new Cases_Source( 'g8_bad', [ 'video' => [ '_pkiw_g8_video' ] ], [], null, '', false, '_pkiw_g8_class', [ 'board' => [ 'tile' ] ] );
	}

	// Every fixture, both gates.

	public function test_play_group_and_the_archive_sql_agree_for_every_fixture(): void {
		$fixtures = [
			'FX-W6 Kitchen Table Dice'   => [
				$this->play_with_ref(
					[
						'ids'            => [],
						'classification' => 'dice',
						'match'          => 'selected',
						'snapshot'       => [ 'title' => 'Kitchen Table Dice' ],
					]
				),
				self::THEME_BOARD_GROUP,
			],
			'FX-W7 Salt and Ink'         => [
				$this->play_with_ref(
					[
						'ids'            => [],
						'classification' => 'journaling-rpg',
						'snapshot'       => [ 'title' => 'Salt and Ink' ],
					]
				),
				self::THEME_BOARD_GROUP,
			],
			'FX-A4 play of FX-W7'        => [
				$this->play_with_ref(
					[
						'ids'            => [],
						'classification' => 'journaling-rpg',
						'match'          => 'selected',
						'snapshot'       => [ 'title' => 'Salt and Ink' ],
					]
				),
				self::THEME_BOARD_GROUP,
			],
			'solo-rpg, no IDs'           => [
				$this->play_with_ref(
					[
						'ids'            => [],
						'classification' => 'solo-rpg',
					]
				),
				self::THEME_BOARD_GROUP,
			],
			'FX-W8 Night Ferry'          => [ $this->play_with_ref( [ 'ids' => [ 'rawg:game:9000008', 'steam:app:9000009' ] ] ), 'video' ],
			'FX-A11 legacy BGG'          => [ $this->kind_post( 'play', [ '_pkiw_play_bgg_id' => '9000001' ] ), 'board' ],
			'FX-A12 legacy RAWG, Steam'  => [
				$this->kind_post(
					'play',
					[
						'_pkiw_play_rawg_id'  => '9000008',
						'_pkiw_play_steam_id' => '9000009',
					]
				),
				'video',
			],
			'card over RAWG'             => [
				$this->play_with_ref(
					[
						'ids'            => [ 'rawg:game:9000008' ],
						'classification' => 'card',
					]
				),
				self::THEME_BOARD_GROUP,
			],
			'video over BGG'             => [
				$this->play_with_ref(
					[
						'ids'            => [ 'bgg:boardgame:9000001' ],
						'classification' => 'video',
					]
				),
				'video',
			],
			'protected tabletop'         => [
				$this->play_with_ref(
					[
						'ids'            => [],
						'classification' => 'tabletop',
					],
					[],
					[ 'post_password' => 'fixture-pass' ]
				),
				'',
			],
			'unclassified, no IDs'       => [ $this->play_with_ref( [ 'ids' => [] ] ), '' ],
		];

		$keys = $this->sql_keys( array_column( $fixtures, 0 ) );
		foreach ( $fixtures as $label => [ $id, $expected ] ) {
			$this->assertSame( $expected, \PKIW\play_group( $id ), "play_group() for {$label}." );
			$this->assertSame( $expected, $keys[ $id ], "SQL key for {$label}." );
			$this->assertSame( $expected, Grouped_Archive::group_of_post( 'play', $id )->key(), "The archive's group for {$label}." );
		}
	}

	/** #647 P3-a: delete_post_meta_by_key( '_pkiw_game_ref' ) drops all mirrored classifications. */
	public function test_delete_post_meta_by_key_drops_all_mirrored_classifications(): void {
		$board = $this->play_with_ref( [ 'classification' => 'tabletop' ] );
		$video = $this->play_with_ref( [ 'classification' => 'video' ] );

		$this->assertSame( 'tabletop', get_post_meta( $board, \PKIW\PLAY_CLASSIFICATION_META, true ) );
		$this->assertSame( 'video', get_post_meta( $video, \PKIW\PLAY_CLASSIFICATION_META, true ) );

		delete_post_meta_by_key( Game_Ref::META_KEY );

		$this->assertFalse( metadata_exists( 'post', $board, \PKIW\PLAY_CLASSIFICATION_META ) );
		$this->assertFalse( metadata_exists( 'post', $video, \PKIW\PLAY_CLASSIFICATION_META ) );
	}

	/** #647 P3-a: deleting one of multiple _pkiw_game_ref rows keeps the remaining row's classification. */
	public function test_deleting_one_of_two_game_ref_rows_keeps_remaining_classification(): void {
		$id    = $this->kind_post( 'play' );
		$first = add_post_meta( $id, Game_Ref::META_KEY, [ 'classification' => 'video' ], false );
		add_post_meta( $id, Game_Ref::META_KEY, [ 'classification' => 'card' ], false );
		$this->assertIsInt( $first );

		delete_metadata_by_mid( 'post', $first );

		$this->assertSame( 'card', get_post_meta( $id, \PKIW\PLAY_CLASSIFICATION_META, true ) );
	}

	/** #647 P3-a: backfill_game_classifications() syncs missing, drifted, orphaned, and duplicate classifications idempotently. */
	public function test_backfill_game_classifications_mirrors_missing_and_drifted_rows_idempotently(): void {
		$missing    = $this->kind_post( 'play' );
		$drifted    = $this->kind_post( 'play' );
		$orphan     = $this->kind_post( 'play' );
		$no_ref     = $this->kind_post( 'play' );
		$duplicated = $this->kind_post( 'play' );

		remove_action( 'added_post_meta', 'PKIW\\mirror_game_classification', 10 );
		remove_action( 'updated_post_meta', 'PKIW\\mirror_game_classification', 10 );
		try {
			add_post_meta( $missing, Game_Ref::META_KEY, [ 'classification' => 'journaling-rpg' ], true );
			add_post_meta( $drifted, Game_Ref::META_KEY, [ 'classification' => 'card' ], true );
			add_post_meta( $drifted, \PKIW\PLAY_CLASSIFICATION_META, 'video', true );
			add_post_meta( $orphan, Game_Ref::META_KEY, [ 'ids' => [ 'bgg:boardgame:9000001' ] ], true );
			add_post_meta( $orphan, \PKIW\PLAY_CLASSIFICATION_META, 'tabletop', true );
			add_post_meta( $no_ref, \PKIW\PLAY_CLASSIFICATION_META, 'dice', true );
			add_post_meta( $duplicated, Game_Ref::META_KEY, [ 'classification' => 'rpg' ], true );
			add_post_meta( $duplicated, \PKIW\PLAY_CLASSIFICATION_META, 'rpg', false );
			add_post_meta( $duplicated, \PKIW\PLAY_CLASSIFICATION_META, 'video', false );
		} finally {
			add_action( 'added_post_meta', 'PKIW\\mirror_game_classification', 10, 4 );
			add_action( 'updated_post_meta', 'PKIW\\mirror_game_classification', 10, 4 );
		}

		$this->assertFalse( metadata_exists( 'post', $missing, \PKIW\PLAY_CLASSIFICATION_META ) );

		$updated = \PKIW\backfill_game_classifications( 200 );

		$this->assertSame( 5, $updated );
		$this->assertSame( 'journaling-rpg', get_post_meta( $missing, \PKIW\PLAY_CLASSIFICATION_META, true ) );
		$this->assertSame( 'card', get_post_meta( $drifted, \PKIW\PLAY_CLASSIFICATION_META, true ) );
		$this->assertFalse( metadata_exists( 'post', $orphan, \PKIW\PLAY_CLASSIFICATION_META ) );
		$this->assertFalse( metadata_exists( 'post', $no_ref, \PKIW\PLAY_CLASSIFICATION_META ), 'Orphaned classification with no game_ref is removed.' );
		$this->assertSame( [ 'rpg' ], get_post_meta( $duplicated, \PKIW\PLAY_CLASSIFICATION_META, false ), 'Duplicate classification rows collapse to one.' );
		$this->assertSame( 0, \PKIW\backfill_game_classifications( 200 ), 'Second run is a no-op.' );
	}
}
