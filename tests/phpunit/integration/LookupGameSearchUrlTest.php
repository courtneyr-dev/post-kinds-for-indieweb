<?php
/**
 * `/lookup/game` title-search rows carry the game URL the ID lookup gives.
 *
 * Outpost's composer takes a lookup pick's game URL only from `url`, so a
 * search row without one leaves the Game URL empty (outpost #396 R1 Q6).
 * Each row's `url` must equal the ID lookup's `url` for the same ID and
 * type, and must come from data the search already holds, not from an
 * extra request per row. Fixtures FX-W1, FX-W3, FX-W5 and FX-W8 come from
 * the Games Collector contract (§9); IDs from 9000011 up are extra rows.
 * Every ID is synthetic and every response is stubbed: ApiTestCase fails
 * any unmocked request, so no test reaches BGG or RAWG.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\REST_API;
use PKIW\Tests\ApiTestCase;

/**
 * Covers the `url` field on REST_API::lookup_game() search rows.
 *
 * @group integration
 */
final class LookupGameSearchUrlTest extends ApiTestCase {

	private const ROUTE = '/' . REST_API::REST_NAMESPACE . '/lookup/game';

	/**
	 * BGG search rows in result order: ID, BGG item type, title.
	 *
	 * Rows 1-5 get a detail fetch for covers; rows 6-8 don't, so the URL
	 * on those must come from the search row alone.
	 *
	 * @var array<int, array{string, string, string}>
	 */
	private const BGG_ROWS = [
		[ '9000001', 'boardgame', 'Harbor Lights' ],
		[ '9000003', 'boardgameexpansion', 'Harbor Lights: Storm Season' ],
		[ '9000005', 'rpgitem', 'Lantern Wardens Core Rulebook' ],
		[ '9000011', 'boardgame', 'Fixture Harbor Board Six' ],
		[ '9000012', 'boardgame', 'Fixture Harbor Board Seven' ],
		[ '9000013', 'rpgitem', 'Fixture Harbor Supplement' ],
		[ '9000014', 'boardgameexpansion', 'Fixture Harbor Expansion' ],
		[ '9000015', 'boardgame', 'Fixture Harbor Board Nine' ],
	];

	/**
	 * The citation URL each BGG row must carry, by ID.
	 *
	 * @var array<string, string>
	 */
	private const BGG_URLS = [
		'9000001' => 'https://boardgamegeek.com/boardgame/9000001',
		'9000003' => 'https://boardgamegeek.com/boardgameexpansion/9000003',
		'9000005' => 'https://rpggeek.com/rpgitem/9000005',
		'9000011' => 'https://boardgamegeek.com/boardgame/9000011',
		'9000012' => 'https://boardgamegeek.com/boardgame/9000012',
		'9000013' => 'https://rpggeek.com/rpgitem/9000013',
		'9000014' => 'https://boardgamegeek.com/boardgameexpansion/9000014',
		'9000015' => 'https://boardgamegeek.com/boardgame/9000015',
	];

	public function set_up(): void {
		parent::set_up();
		update_option(
			'pkiw_api_credentials',
			[
				'bgg'  => [ 'api_token' => 'fixture-bgg-token' ],
				'rawg' => [ 'api_key' => 'fixture-rawg-key' ],
			]
		);
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$GLOBALS['wp_rest_server'] = null;
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * Synthetic BGG search XML for BGG_ROWS.
	 *
	 * @return string XML.
	 */
	private static function search_xml(): string {
		$items = '';
		foreach ( self::BGG_ROWS as [ $id, $type, $title ] ) {
			$items .= sprintf(
				'<item type="%s" id="%s"><name type="primary" value="%s"/><yearpublished value="2000"/></item>',
				$type,
				$id,
				$title
			);
		}

		return '<?xml version="1.0" encoding="utf-8"?><items total="' . count( self::BGG_ROWS ) . '">' . $items . '</items>';
	}

	/**
	 * Synthetic BGG thing XML for one row.
	 *
	 * @param string $id    Synthetic BGG ID.
	 * @param string $type  BGG item type.
	 * @param string $title Primary name.
	 * @return string XML.
	 */
	private static function thing_xml( string $id, string $type, string $title ): string {
		return '<?xml version="1.0" encoding="utf-8"?>
<items termsofuse="https://boardgamegeek.com/xmlapi/termsofuse">
	<item type="' . $type . '" id="' . $id . '">
		<thumbnail>https://cf.geekdo-images.com/fixture-' . $id . '-thumb.jpg</thumbnail>
		<image>https://cf.geekdo-images.com/fixture-' . $id . '.jpg</image>
		<name type="primary" sortindex="1" value="' . $title . '"/>
		<yearpublished value="2000"/>
		<minplayers value="2"/>
		<maxplayers value="4"/>
		<playingtime value="60"/>
	</item>
</items>';
	}

	/**
	 * Stub the BGG search and every row's thing response.
	 */
	private function mock_bgg(): void {
		$this->mock_http_raw_response( 'xmlapi2/search', self::search_xml() );
		foreach ( self::BGG_ROWS as [ $id, $type, $title ] ) {
			$this->mock_http_raw_response( 'id=' . $id, self::thing_xml( $id, $type, $title ) );
		}
	}

	/**
	 * Dispatch a lookup and return its data.
	 *
	 * @param array<string, string> $params Query parameters.
	 * @return array<mixed>
	 */
	private function lookup( array $params ): array {
		$request = new WP_REST_Request( 'GET', self::ROUTE );
		$request->set_query_params( $params );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );

		return $response->get_data();
	}

	/**
	 * Recorded request URLs that contain a substring.
	 *
	 * @param string $needle Substring.
	 * @return string[]
	 */
	private function requests_matching( string $needle ): array {
		return array_values(
			array_filter(
				$this->get_recorded_request_urls(),
				static fn( string $url ): bool => str_contains( $url, $needle )
			)
		);
	}

	/**
	 * Every BGG search row carries its own type's citation URL: a board
	 * game, an expansion and an RPG item, with and without the detail
	 * fetch that only the first 5 rows get.
	 */
	public function test_every_bgg_search_row_carries_its_citation_url(): void {
		$this->mock_bgg();

		$rows = $this->lookup(
			[
				'source' => 'bgg',
				'q'      => 'Harbor',
			]
		);

		$this->assertCount( count( self::BGG_ROWS ), $rows );
		foreach ( $rows as $index => $row ) {
			$this->assertSame( self::BGG_ROWS[ $index ][0], $row['id'] );
			$this->assertArrayHasKey( 'url', $row, 'Row ' . $row['id'] . ' has no url.' );
			$this->assertSame( self::BGG_URLS[ $row['id'] ], $row['url'], 'Row ' . $row['id'] );
		}
	}

	/**
	 * Each row's `url` equals what the ID lookup returns for that ID.
	 */
	public function test_each_bgg_search_row_url_equals_the_id_lookup_url(): void {
		$this->mock_bgg();

		$rows = $this->lookup(
			[
				'source' => 'bgg',
				'q'      => 'Harbor',
			]
		);

		$this->assertCount( count( self::BGG_ROWS ), $rows );
		foreach ( $rows as $row ) {
			$by_id = $this->lookup(
				[
					'source' => 'bgg',
					'id'     => $row['id'],
				]
			);

			$this->assertSame( $row['type'], $by_id['type'], 'Row ' . $row['id'] . ' type' );
			$this->assertArrayHasKey( 'url', $row, 'Row ' . $row['id'] . ' has no url.' );
			$this->assertSame( $by_id['url'], $row['url'], 'Row ' . $row['id'] );
		}
	}

	/**
	 * The URL costs no request: one search and the 5 detail fetches that
	 * already ran for covers, nothing for rows 6-8.
	 */
	public function test_the_bgg_search_url_adds_no_request(): void {
		$this->mock_bgg();

		$rows = $this->lookup(
			[
				'source' => 'bgg',
				'q'      => 'Harbor',
			]
		);

		$this->assertSame( self::BGG_URLS['9000015'], $rows[7]['url'] ?? null );
		$this->assertCount( 1, $this->requests_matching( 'xmlapi2/search' ) );
		$this->assertCount( 5, $this->requests_matching( 'xmlapi2/thing' ) );
		foreach ( [ '9000013', '9000014', '9000015' ] as $id ) {
			$this->assert_no_api_request( 'id=' . $id );
		}
	}

	/**
	 * Two RAWG games: one with a slug, one without.
	 *
	 * @var array<int, array<string, int|string>>
	 */
	private const RAWG_GAMES = [
		[
			'id'       => 9000008,
			'slug'     => 'night-ferry',
			'name'     => 'Night Ferry',
			'released' => '2024-03-01',
		],
		[
			'id'       => 9000016,
			'slug'     => '',
			'name'     => 'Fixture Night Ferry Without Slug',
			'released' => '2024-04-01',
		],
	];

	/**
	 * RAWG rows by ID, with the URL each must carry.
	 *
	 * One ID lookup per case: RAWG::get_by_id() passes the ID as a second
	 * argument that get_cache_key() ignores, so a second RAWG ID lookup in
	 * one test reads the first one's cached game.
	 *
	 * @return array<string, array{int, string}>
	 */
	public function rawg_rows(): array {
		return [
			'FX-W8 with slug' => [ 9000008, 'https://rawg.io/games/night-ferry' ],
			'no slug'         => [ 9000016, '' ],
		];
	}

	/**
	 * RAWG search rows carry the same `url` as the RAWG ID lookup: the
	 * game's rawg.io page from its slug, or '' when RAWG sends no slug.
	 *
	 * @dataProvider rawg_rows
	 *
	 * @param int    $id  Synthetic RAWG ID.
	 * @param string $url Expected URL.
	 */
	public function test_a_rawg_search_row_url_equals_the_id_lookup_url( int $id, string $url ): void {
		$this->mock_http_response( 'api/games?', [ 'results' => self::RAWG_GAMES ] );
		foreach ( self::RAWG_GAMES as $game ) {
			$this->mock_http_response( 'api/games/' . $game['id'], $game );
		}

		$rows = $this->lookup(
			[
				'source' => 'rawg',
				'q'      => 'Night Ferry',
			]
		);

		$this->assertCount( 2, $rows );
		foreach ( $rows as $row ) {
			$this->assertArrayHasKey( 'url', $row, 'Row ' . $row['id'] . ' has no url.' );
		}
		$matches = array_values( array_filter( $rows, static fn( array $row ): bool => $id === $row['id'] ) );
		$this->assertCount( 1, $matches );
		$this->assertSame( $url, $matches[0]['url'] );

		$by_id = $this->lookup(
			[
				'source' => 'rawg',
				'id'     => (string) $id,
			]
		);
		$this->assertSame( $id, $by_id['id'] );
		$this->assertSame( $by_id['url'], $matches[0]['url'] );
		$this->assert_no_api_request( 'boardgamegeek.com' );
	}
}
