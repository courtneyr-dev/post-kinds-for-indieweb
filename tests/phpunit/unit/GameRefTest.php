<?php
/**
 * Game identity: provider URLs and IDs normalized into game_ref.
 *
 * Fixtures FX-W1 to FX-W10 come from the Games Collector contract (§9).
 * Every ID is synthetic (9000001 and up) and no test sends a request.
 *
 * @package PKIW
 */

declare(strict_types=1);

namespace PKIW\Tests\Unit;

use PKIW\Game_Ref;
use WP_UnitTestCase;

/**
 * Covers \PKIW\Game_Ref's normalizer, citation URLs and sanitizer.
 *
 * @covers \PKIW\Game_Ref
 */
final class GameRefTest extends WP_UnitTestCase {

	/**
	 * A {provider, type, id} triple.
	 *
	 * @param string $provider Provider.
	 * @param string $type     Type.
	 * @param string $id       ID.
	 * @return array{provider: string, type: string, id: string}
	 */
	private static function id( string $provider, string $type, string $id ): array {
		return [
			'provider' => $provider,
			'type'     => $type,
			'id'       => $id,
		];
	}

	/**
	 * A snapshot with every key, empty unless given.
	 *
	 * @param array<string, string> $fields Snapshot fields.
	 * @return array<string, string>
	 */
	private static function snapshot( array $fields = [] ): array {
		return array_merge(
			[
				'title'       => '',
				'url'         => '',
				'year'        => '',
				'cover_url'   => '',
				'cover_alt'   => '',
				'captured_at' => '',
			],
			$fields
		);
	}

	/**
	 * A sanitized game_ref with every key, defaults unless given.
	 *
	 * @param array<string, mixed> $fields game_ref fields.
	 * @return array<string, mixed>
	 */
	private static function ref( array $fields = [] ): array {
		return array_merge(
			[
				'ids'            => [],
				'catalog'        => null,
				'classification' => '',
				'snapshot'       => self::snapshot(),
				'match'          => '',
				'expands'        => null,
				'standalone'     => false,
			],
			$fields
		);
	}

	// Every provider and type in CONTRACT §1.

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public function known_pairs(): array {
		return [
			'bgg boardgame'           => [ 'bgg', 'boardgame', '9000001' ],
			'bgg boardgameexpansion'  => [ 'bgg', 'boardgameexpansion', '9000003' ],
			'bgg boardgameversion'    => [ 'bgg', 'boardgameversion', '9000012' ],
			'rpggeek rpgitem'         => [ 'rpggeek', 'rpgitem', '9000005' ],
			'videogamegeek videogame' => [ 'videogamegeek', 'videogame', '9000013' ],
			'rawg game'               => [ 'rawg', 'game', '9000008' ],
			'steam app'               => [ 'steam', 'app', '9000009' ],
			'igdb game'               => [ 'igdb', 'game', '9000014' ],
		];
	}

	/**
	 * @dataProvider known_pairs
	 *
	 * @param string $provider Provider.
	 * @param string $type     Type.
	 * @param string $id       ID.
	 */
	public function test_a_triple_normalizes_to_itself( string $provider, string $type, string $id ): void {
		$expected = self::id( $provider, $type, $id );

		$this->assertSame( $expected, Game_Ref::normalize_id( $expected ) );
		$this->assertSame( $expected, Game_Ref::normalize_id( "{$provider}:{$type}:{$id}" ) );
		$this->assertSame( $expected, Game_Ref::normalize_id( strtoupper( $provider ) . ':' . strtoupper( $type ) . ':' . $id ) );
		$this->assertSame(
			$expected,
			Game_Ref::normalize_id(
				[
					'provider' => " {$provider} ",
					'type'     => $type,
					'id'       => (int) $id,
				]
			)
		);
	}

	/**
	 * @return array<string, array{string, array{provider: string, type: string, id: string}}>
	 */
	public function provider_urls(): array {
		return [
			'bgg boardgame'                 => [ 'https://boardgamegeek.com/boardgame/9000001/harbor-lights', self::id( 'bgg', 'boardgame', '9000001' ) ],
			'bgg boardgame, www, no slug'   => [ 'https://www.boardgamegeek.com/boardgame/9000002', self::id( 'bgg', 'boardgame', '9000002' ) ],
			'bgg boardgame, http'           => [ 'http://boardgamegeek.com/boardgame/9000002/', self::id( 'bgg', 'boardgame', '9000002' ) ],
			'bgg boardgameexpansion'        => [ 'https://boardgamegeek.com/boardgameexpansion/9000003/harbor-lights-storm-season', self::id( 'bgg', 'boardgameexpansion', '9000003' ) ],
			'bgg boardgameversion'          => [ 'https://boardgamegeek.com/boardgameversion/9000012/first-edition', self::id( 'bgg', 'boardgameversion', '9000012' ) ],
			'rpggeek rpgitem'               => [ 'https://rpggeek.com/rpgitem/9000005/lantern-wardens-core-rulebook', self::id( 'rpggeek', 'rpgitem', '9000005' ) ],
			'rpggeek rpgitem, www'          => [ 'https://www.rpggeek.com/rpgitem/9000005', self::id( 'rpggeek', 'rpgitem', '9000005' ) ],
			'rpgitem on boardgamegeek.com'  => [ 'https://boardgamegeek.com/rpgitem/9000005/lantern-wardens-core-rulebook', self::id( 'rpggeek', 'rpgitem', '9000005' ) ],
			'videogamegeek videogame'       => [ 'https://videogamegeek.com/videogame/9000013/night-ferry', self::id( 'videogamegeek', 'videogame', '9000013' ) ],
			'rawg game, numeric'            => [ 'https://rawg.io/games/9000008', self::id( 'rawg', 'game', '9000008' ) ],
			'steam app'                     => [ 'https://store.steampowered.com/app/9000009/Night_Ferry/', self::id( 'steam', 'app', '9000009' ) ],
			'steam app, query string'       => [ 'https://store.steampowered.com/app/9000009?l=english', self::id( 'steam', 'app', '9000009' ) ],
		];
	}

	/**
	 * @dataProvider provider_urls
	 *
	 * @param string                                             $url      Provider URL.
	 * @param array{provider: string, type: string, id: string} $expected Triple.
	 */
	public function test_a_provider_url_normalizes_to_its_own_type( string $url, array $expected ): void {
		$this->assertSame( $expected, Game_Ref::normalize_id( $url ) );
		$this->assertSame( $expected, Game_Ref::from_url( $url ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function urls_without_an_id(): array {
		return [
			'unknown host'                 => [ 'https://example.test/game/9000001' ],
			'bgg search page'              => [ 'https://boardgamegeek.com/geeksearch.php?q=harbor' ],
			'bgg non-numeric id'           => [ 'https://boardgamegeek.com/boardgame/harbor-lights' ],
			'bgg unknown type'             => [ 'https://boardgamegeek.com/boardgameaccessory/9000001' ],
			'rawg slug, no numeric id'     => [ 'https://rawg.io/games/night-ferry' ],
			'igdb slug, no numeric id'     => [ 'https://www.igdb.com/games/night-ferry' ],
			'look-alike host'              => [ 'https://boardgamegeek.com.example.test/boardgame/9000001' ],
			'not http'                     => [ 'ftp://boardgamegeek.com/boardgame/9000001' ],
			'no scheme'                    => [ '//boardgamegeek.com/boardgame/9000001' ],
			'id with a trailing letter'    => [ 'https://boardgamegeek.com/boardgame/9000001x' ],
		];
	}

	/**
	 * @dataProvider urls_without_an_id
	 *
	 * @param string $url URL.
	 */
	public function test_a_url_that_names_no_id_normalizes_to_null( string $url ): void {
		$this->assertNull( Game_Ref::from_url( $url ) );
		$this->assertNull( Game_Ref::normalize_id( $url ) );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public function invalid_ids(): array {
		return [
			'known pair, letters'   => [ 'bgg:boardgame:abc' ],
			'known pair, zero'      => [ self::id( 'bgg', 'boardgame', '0' ) ],
			'known pair, negative'  => [ self::id( 'steam', 'app', '-9000009' ) ],
			'missing id'            => [ [ 'provider' => 'bgg', 'type' => 'boardgame' ] ],
			'empty provider'        => [ self::id( '', 'thing', 'abc-1' ) ],
			'two parts'             => [ 'bgg:9000001' ],
			'not a string or array' => [ 9000001 ],
			'null'                  => [ null ],
			'nested array id'       => [ [ 'provider' => 'bgg', 'type' => 'boardgame', 'id' => [ '9000001' ] ] ],
		];
	}

	/**
	 * @dataProvider invalid_ids
	 *
	 * @param mixed $input Input.
	 */
	public function test_an_invalid_id_normalizes_to_null( mixed $input ): void {
		$this->assertNull( Game_Ref::normalize_id( $input ) );
	}

	// FX-W9: unknown providers are kept verbatim, never dropped.

	public function test_an_unknown_provider_is_kept_verbatim(): void {
		$expected = self::id( 'example-provider', 'thing', 'abc-1' );

		$this->assertSame( $expected, Game_Ref::normalize_id( $expected ) );
		$this->assertSame( $expected, Game_Ref::normalize_id( 'example-provider:thing:abc-1' ) );
		$this->assertSame( self::id( 'Example-Provider', 'Thing', 'ABC:1' ), Game_Ref::normalize_id( 'Example-Provider:Thing:ABC:1' ) );
	}

	public function test_a_known_provider_with_an_unknown_type_is_kept_verbatim(): void {
		$this->assertSame( self::id( 'bgg', 'thing', '9000001' ), Game_Ref::normalize_id( 'bgg:thing:9000001' ) );
		$this->assertFalse( Game_Ref::is_known( self::id( 'bgg', 'thing', '9000001' ) ) );
		$this->assertTrue( Game_Ref::is_known( self::id( 'bgg', 'boardgame', '9000001' ) ) );
	}

	// Citation URLs (kickoff §4 item 3).

	/**
	 * @return array<string, array{array{provider: string, type: string, id: string}, string}>
	 */
	public function citation_urls(): array {
		return [
			'bgg boardgame'           => [ self::id( 'bgg', 'boardgame', '9000001' ), 'https://boardgamegeek.com/boardgame/9000001' ],
			'FX-W3 expansion'         => [ self::id( 'bgg', 'boardgameexpansion', '9000003' ), 'https://boardgamegeek.com/boardgameexpansion/9000003' ],
			'bgg version'             => [ self::id( 'bgg', 'boardgameversion', '9000012' ), 'https://boardgamegeek.com/boardgameversion/9000012' ],
			'FX-W5 rpgitem'           => [ self::id( 'rpggeek', 'rpgitem', '9000005' ), 'https://rpggeek.com/rpgitem/9000005' ],
			'videogamegeek videogame' => [ self::id( 'videogamegeek', 'videogame', '9000013' ), 'https://videogamegeek.com/videogame/9000013' ],
			'rawg game'               => [ self::id( 'rawg', 'game', '9000008' ), 'https://rawg.io/games/9000008' ],
			'steam app'               => [ self::id( 'steam', 'app', '9000009' ), 'https://store.steampowered.com/app/9000009' ],
			'igdb: pages use slugs'   => [ self::id( 'igdb', 'game', '9000014' ), '' ],
			'FX-W9 unknown provider'  => [ self::id( 'example-provider', 'thing', 'abc-1' ), '' ],
		];
	}

	/**
	 * @dataProvider citation_urls
	 *
	 * @param array{provider: string, type: string, id: string} $id       Triple.
	 * @param string                                             $expected URL.
	 */
	public function test_each_known_pair_cites_its_own_page( array $id, string $expected ): void {
		$this->assertSame( $expected, Game_Ref::citation_url( $id ) );
	}

	public function test_a_citation_url_parses_back_to_the_same_id(): void {
		foreach ( $this->known_pairs() as [ $provider, $type, $id ] ) {
			$triple = self::id( $provider, $type, $id );
			$url    = Game_Ref::citation_url( $triple );
			if ( '' === $url ) {
				continue;
			}
			$this->assertSame( $triple, Game_Ref::from_url( $url ), $url );
		}
	}

	public function test_no_rpgitem_or_expansion_citation_uses_the_boardgame_path(): void {
		$this->assertStringNotContainsString( '/boardgame/', Game_Ref::citation_url( self::id( 'rpggeek', 'rpgitem', '9000005' ) ) );
		$this->assertStringNotContainsString( '/boardgame/', Game_Ref::citation_url( self::id( 'bgg', 'boardgameexpansion', '9000003' ) ) );
	}

	/**
	 * @return array<string, array{string, string, array{provider: string, type: string, id: string}|null}>
	 */
	public function geek_types(): array {
		return [
			'boardgame'          => [ 'boardgame', '9000001', self::id( 'bgg', 'boardgame', '9000001' ) ],
			'boardgameexpansion' => [ 'boardgameexpansion', '9000003', self::id( 'bgg', 'boardgameexpansion', '9000003' ) ],
			'boardgameversion'   => [ 'boardgameversion', '9000012', self::id( 'bgg', 'boardgameversion', '9000012' ) ],
			'rpgitem'            => [ 'rpgitem', '9000005', self::id( 'rpggeek', 'rpgitem', '9000005' ) ],
			'videogame'          => [ 'videogame', '9000013', self::id( 'videogamegeek', 'videogame', '9000013' ) ],
			'accessory: unknown' => [ 'boardgameaccessory', '9000015', null ],
			'empty id'           => [ 'boardgame', '', null ],
		];
	}

	/**
	 * @dataProvider geek_types
	 *
	 * @param string     $type     BGG XML API item type.
	 * @param string     $id       Item ID.
	 * @param array|null $expected Triple.
	 */
	public function test_a_geek_item_type_maps_to_its_provider( string $type, string $id, ?array $expected ): void {
		$this->assertSame( $expected, Game_Ref::from_geek_type( $type, $id ) );
	}

	// Fixtures FX-W1 to FX-W10 through the sanitizer.

	/**
	 * @return array<string, array{array<string, mixed>, array<string, mixed>}>
	 */
	public function fixture_works(): array {
		return [
			'FX-W1 Harbor Lights (1998)'           => [
				[
					'ids'      => [ 'https://boardgamegeek.com/boardgame/9000001/harbor-lights' ],
					'snapshot' => [
						'title' => 'Harbor Lights',
						'url'   => 'https://boardgamegeek.com/boardgame/9000001',
						'year'  => 1998,
					],
					'match'    => 'id',
				],
				self::ref(
					[
						'ids'      => [ self::id( 'bgg', 'boardgame', '9000001' ) ],
						'snapshot' => self::snapshot(
							[
								'title' => 'Harbor Lights',
								'url'   => 'https://boardgamegeek.com/boardgame/9000001',
								'year'  => '1998',
							]
						),
						'match'    => 'id',
					]
				),
			],
			'FX-W2 Harbor Lights (2021)'           => [
				[
					'ids'      => [ self::id( 'bgg', 'boardgame', '9000002' ) ],
					'snapshot' => [
						'title' => 'Harbor Lights',
						'year'  => '2021',
					],
				],
				self::ref(
					[
						'ids'      => [ self::id( 'bgg', 'boardgame', '9000002' ) ],
						'snapshot' => self::snapshot(
							[
								'title' => 'Harbor Lights',
								'year'  => '2021',
							]
						),
					]
				),
			],
			'FX-W3 Storm Season expansion'         => [
				[
					'ids'      => [ 'bgg:boardgameexpansion:9000003' ],
					'expands'  => 'bgg:boardgame:9000001',
					'snapshot' => [
						'title' => 'Harbor Lights: Storm Season',
						'url'   => 'https://boardgamegeek.com/boardgameexpansion/9000003',
						'year'  => '2000',
					],
				],
				self::ref(
					[
						'ids'      => [ self::id( 'bgg', 'boardgameexpansion', '9000003' ) ],
						'expands'  => self::id( 'bgg', 'boardgame', '9000001' ),
						'snapshot' => self::snapshot(
							[
								'title' => 'Harbor Lights: Storm Season',
								'url'   => 'https://boardgamegeek.com/boardgameexpansion/9000003',
								'year'  => '2000',
							]
						),
					]
				),
			],
			'FX-W4 Lone Keeper standalone'         => [
				[
					'ids'        => [ 'bgg:boardgameexpansion:9000004' ],
					'expands'    => [
						'provider' => 'bgg',
						'type'     => 'boardgame',
						'id'       => '9000001',
					],
					'standalone' => true,
				],
				self::ref(
					[
						'ids'        => [ self::id( 'bgg', 'boardgameexpansion', '9000004' ) ],
						'expands'    => self::id( 'bgg', 'boardgame', '9000001' ),
						'standalone' => true,
					]
				),
			],
			'FX-W5 Lantern Wardens RPG'            => [
				[
					'ids'            => [ 'https://rpggeek.com/rpgitem/9000005/lantern-wardens-core-rulebook' ],
					'classification' => 'rpg',
					'snapshot'       => [ 'url' => 'https://rpggeek.com/rpgitem/9000005' ],
				],
				self::ref(
					[
						'ids'            => [ self::id( 'rpggeek', 'rpgitem', '9000005' ) ],
						'classification' => 'rpg',
						'snapshot'       => self::snapshot( [ 'url' => 'https://rpggeek.com/rpgitem/9000005' ] ),
					]
				),
			],
			'FX-W6 Kitchen Table Dice, no IDs'     => [
				[
					'ids'            => [],
					'classification' => 'dice',
					'match'          => 'selected',
					'snapshot'       => [
						'title'       => 'Kitchen Table Dice',
						'cover_url'   => 'https://example.test/covers/kitchen-table-dice.jpg',
						'cover_alt'   => 'Five wooden dice on a kitchen table',
						'captured_at' => '2026-12-06T13:00:00Z',
					],
				],
				self::ref(
					[
						'classification' => 'dice',
						'match'          => 'selected',
						'snapshot'       => self::snapshot(
							[
								'title'       => 'Kitchen Table Dice',
								'cover_url'   => 'https://example.test/covers/kitchen-table-dice.jpg',
								'cover_alt'   => 'Five wooden dice on a kitchen table',
								'captured_at' => '2026-12-06T13:00:00Z',
							]
						),
					]
				),
			],
			'FX-W7 Salt and Ink, journaling RPG'   => [
				[
					'ids'            => [],
					'classification' => 'journaling-rpg',
					'snapshot'       => [ 'title' => 'Salt and Ink' ],
				],
				self::ref(
					[
						'classification' => 'journaling-rpg',
						'snapshot'       => self::snapshot( [ 'title' => 'Salt and Ink' ] ),
					]
				),
			],
			'FX-W8 Night Ferry, RAWG and Steam'    => [
				[
					'ids' => [ 'rawg:game:9000008', 'https://store.steampowered.com/app/9000009/Night_Ferry/' ],
				],
				self::ref(
					[
						'ids' => [ self::id( 'rawg', 'game', '9000008' ), self::id( 'steam', 'app', '9000009' ) ],
					]
				),
			],
			'FX-W9 Paper Kingdoms, unknown'        => [
				[
					'ids'      => [ 'example-provider:thing:abc-1' ],
					'snapshot' => [ 'title' => 'Paper Kingdoms' ],
				],
				self::ref(
					[
						'ids'      => [ self::id( 'example-provider', 'thing', 'abc-1' ) ],
						'snapshot' => self::snapshot( [ 'title' => 'Paper Kingdoms' ] ),
					]
				),
			],
			'FX-W10 harbour lights, unresolved'    => [
				[
					'ids'      => [],
					'match'    => 'unresolved',
					'snapshot' => [ 'title' => 'harbour lights' ],
				],
				self::ref(
					[
						'match'    => 'unresolved',
						'snapshot' => self::snapshot( [ 'title' => 'harbour lights' ] ),
					]
				),
			],
		];
	}

	/**
	 * @dataProvider fixture_works
	 *
	 * @param array<string, mixed> $input    Raw game_ref.
	 * @param array<string, mixed> $expected Sanitized game_ref.
	 */
	public function test_a_fixture_work_sanitizes_to_its_game_ref( array $input, array $expected ): void {
		$this->assertSame( $expected, Game_Ref::sanitize( $input ) );
	}

	/**
	 * @dataProvider fixture_works
	 *
	 * @param array<string, mixed> $input Raw game_ref.
	 */
	public function test_sanitizing_twice_changes_nothing( array $input ): void {
		$once = Game_Ref::sanitize( $input );

		$this->assertSame( $once, Game_Ref::sanitize( $once ) );
	}

	// Rule 1: the same work only when two refs share a namespaced ID.

	public function test_the_same_title_with_different_ids_is_two_works(): void {
		$fixtures = $this->fixture_works();
		$w1       = $fixtures['FX-W1 Harbor Lights (1998)'][0];
		$w2       = $fixtures['FX-W2 Harbor Lights (2021)'][0];

		$this->assertFalse( Game_Ref::same_work( $w1, $w2 ) );
		$this->assertTrue( Game_Ref::same_work( $w1, [ 'ids' => [ 'bgg:boardgame:9000001' ] ] ) );
	}

	public function test_refs_without_ids_are_never_the_same_work(): void {
		$fixtures = $this->fixture_works();
		$w10      = $fixtures['FX-W10 harbour lights, unresolved'][0];

		$this->assertFalse( Game_Ref::same_work( $w10, $w10 ) );
		$this->assertFalse( Game_Ref::same_work( $w10, $fixtures['FX-W1 Harbor Lights (1998)'][0] ) );
	}

	public function test_an_expansion_is_not_the_same_work_as_its_base(): void {
		$fixtures = $this->fixture_works();

		$this->assertFalse( Game_Ref::same_work( $fixtures['FX-W3 Storm Season expansion'][0], $fixtures['FX-W1 Harbor Lights (1998)'][0] ) );
	}

	// Rules 2 and 3: no invented IDs, no automatic upgrades.

	public function test_an_unresolved_ref_is_never_upgraded(): void {
		$ref = Game_Ref::sanitize(
			[
				'ids'      => [ 'bgg:boardgame:9000001' ],
				'match'    => 'unresolved',
				'snapshot' => [ 'title' => 'harbour lights' ],
			]
		);

		$this->assertSame( 'unresolved', $ref['match'] );
		$this->assertSame( 'harbour lights', $ref['snapshot']['title'] );
	}

	public function test_a_ref_without_ids_gets_no_placeholder_id(): void {
		$ref = Game_Ref::sanitize(
			[
				'classification' => 'dice',
				'snapshot'       => [ 'title' => 'Kitchen Table Dice' ],
			]
		);

		$this->assertSame( [], $ref['ids'] );
	}

	// Sanitizer edges.

	public function test_duplicate_ids_collapse_to_one(): void {
		$ref = Game_Ref::sanitize(
			[
				'ids' => [
					'bgg:boardgame:9000001',
					'https://boardgamegeek.com/boardgame/9000001/harbor-lights',
					self::id( 'BGG', 'boardgame', '9000001' ),
				],
			]
		);

		$this->assertSame( [ self::id( 'bgg', 'boardgame', '9000001' ) ], $ref['ids'] );
	}

	public function test_invalid_ids_are_dropped_and_the_rest_kept_in_order(): void {
		$ref = Game_Ref::sanitize(
			[
				'ids' => [ 'steam:app:9000009', 'bgg:boardgame:abc', 'https://example.test/', 'example-provider:thing:abc-1', 'rawg:game:9000008' ],
			]
		);

		$this->assertSame(
			[ self::id( 'steam', 'app', '9000009' ), self::id( 'example-provider', 'thing', 'abc-1' ), self::id( 'rawg', 'game', '9000008' ) ],
			$ref['ids']
		);
	}

	public function test_catalog_holds_only_a_games_collector_post_id(): void {
		$this->assertSame(
			[
				'plugin'  => 'games-collector',
				'post_id' => 12,
			],
			Game_Ref::sanitize(
				[
					'catalog' => [
						'plugin'  => 'games-collector',
						'post_id' => '12',
						'title'   => 'Harbor Lights',
					],
				]
			)['catalog']
		);
		$this->assertNull( Game_Ref::sanitize( [ 'catalog' => [ 'plugin' => 'other-plugin', 'post_id' => 12 ] ] )['catalog'] );
		$this->assertNull( Game_Ref::sanitize( [ 'catalog' => [ 'plugin' => 'games-collector', 'post_id' => 0 ] ] )['catalog'] );
		$this->assertNull( Game_Ref::sanitize( [ 'catalog' => 'games-collector' ] )['catalog'] );
	}

	public function test_unknown_classification_and_match_values_are_cleared(): void {
		$ref = Game_Ref::sanitize(
			[
				'classification' => 'boardgame',
				'match'          => 'guessed',
			]
		);

		$this->assertSame( '', $ref['classification'] );
		$this->assertSame( '', $ref['match'] );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function classifications(): array {
		return array_combine(
			[ 'tabletop', 'card', 'dice', 'rpg', 'solo-rpg', 'journaling-rpg', 'video' ],
			[ [ 'tabletop' ], [ 'card' ], [ 'dice' ], [ 'rpg' ], [ 'solo-rpg' ], [ 'journaling-rpg' ], [ 'video' ] ]
		);
	}

	/**
	 * @dataProvider classifications
	 *
	 * @param string $classification Classification.
	 */
	public function test_every_contract_classification_is_kept( string $classification ): void {
		$this->assertSame( $classification, Game_Ref::sanitize( [ 'classification' => $classification ] )['classification'] );
	}

	public function test_snapshot_urls_must_be_http(): void {
		$snapshot = Game_Ref::sanitize(
			[
				'snapshot' => [
					'title'       => '<b>Harbor Lights</b>',
					'url'         => 'javascript:alert(1)',
					'year'        => 'about 1998',
					'cover_url'   => 'data:image/png;base64,AAAA',
					'cover_alt'   => "Box art\n<script>x</script>",
					'captured_at' => 'yesterday',
					'extra'       => 'dropped',
				],
			]
		)['snapshot'];

		$this->assertSame(
			self::snapshot(
				[
					'title'     => 'Harbor Lights',
					'cover_alt' => 'Box art',
				]
			),
			$snapshot
		);
	}

	public function test_an_expands_reference_must_be_a_valid_id(): void {
		$this->assertNull( Game_Ref::sanitize( [ 'expands' => 'bgg:boardgame:abc' ] )['expands'] );
		$this->assertNull( Game_Ref::sanitize( [ 'expands' => 'https://example.test/' ] )['expands'] );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public function not_a_ref(): array {
		return [
			'empty string' => [ '' ],
			'null'         => [ null ],
			'number'       => [ 9000001 ],
			'empty array'  => [ [] ],
		];
	}

	/**
	 * @dataProvider not_a_ref
	 *
	 * @param mixed $value Value.
	 */
	public function test_a_value_that_is_not_a_ref_sanitizes_to_the_empty_ref( mixed $value ): void {
		$this->assertSame( self::ref(), Game_Ref::sanitize( $value ) );
	}

	public function test_network_and_filtered_own_hosts_count_as_same_site(): void {
		$network_home = static fn(): string => 'https://network.example.org/';
		$network_site = static fn(): string => 'https://cms.example.org/';
		$extra_hosts  = static fn( array $hosts ): array => array_merge( $hosts, [ 'games.example.org', 'https://www.media.example.org/', '//cdn.example.org/assets' ] );

		add_filter( 'network_home_url', $network_home );
		add_filter( 'network_site_url', $network_site );
		add_filter( 'pkiw_game_ref_own_hosts', $extra_hosts );

		try {
			foreach (
				[
					'https://network.example.org/?gc_game=harbor-lights',
					'https://WWW.network.example.org./wp-content/uploads/box.jpg',
					'https://cms.example.org/?p=42',
					'https://games.example.org/?gc_game=harbor-lights',
					'https://www.games.example.org./?p=12',
					'https://media.example.org/covers/box.jpg',
					'https://cdn.example.org/covers/box.jpg',
				] as $same_site
			) {
				$this->assertSame( '', Game_Ref::external_url( $same_site ), $same_site );
			}

			$this->assertSame(
				'https://boardgamegeek.com/boardgame/9000001',
				Game_Ref::external_url( 'https://boardgamegeek.com/boardgame/9000001' )
			);
		} finally {
			remove_filter( 'network_home_url', $network_home );
			remove_filter( 'network_site_url', $network_site );
			remove_filter( 'pkiw_game_ref_own_hosts', $extra_hosts );
		}

		// A filter that returns an empty array still cannot drop the site's own host.
		$empty = static fn(): array => [];
		add_filter( 'pkiw_game_ref_own_hosts', $empty );
		try {
			$this->assertSame( '', Game_Ref::external_url( home_url( '/?gc_game=harbor-lights' ) ) );
		} finally {
			remove_filter( 'pkiw_game_ref_own_hosts', $empty );
		}
	}
}
