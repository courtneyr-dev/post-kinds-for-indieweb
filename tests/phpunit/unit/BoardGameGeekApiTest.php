<?php
/**
 * Test the BoardGameGeek API client.
 *
 * @package PKIW
 */

namespace PKIW\Tests\Unit;

use PKIW\APIs\BoardGameGeek;
use PKIW\Tests\ApiTestCase;

/**
 * Test the BoardGameGeek API integration.
 *
 * @covers \PKIW\APIs\BoardGameGeek
 */
class BoardGameGeekApiTest extends ApiTestCase {

	/**
	 * BoardGameGeek instance.
	 *
	 * @var BoardGameGeek
	 */
	private BoardGameGeek $api;

	/**
	 * Sample search XML response.
	 *
	 * @var string
	 */
	private string $search_xml = '<?xml version="1.0" encoding="utf-8"?>
<items total="1" termsofuse="https://boardgamegeek.com/xmlapi/termsofuse">
	<item type="boardgame" id="13">
		<name type="primary" value="Catan"/>
		<yearpublished value="1995"/>
	</item>
</items>';

	/**
	 * Sample thing detail XML response.
	 *
	 * @var string
	 */
	private string $thing_xml = '<?xml version="1.0" encoding="utf-8"?>
<items termsofuse="https://boardgamegeek.com/xmlapi/termsofuse">
	<item type="boardgame" id="13">
		<thumbnail>https://cf.geekdo-images.com/catan_thumb.jpg</thumbnail>
		<image>https://cf.geekdo-images.com/catan.jpg</image>
		<name type="primary" sortindex="1" value="Catan"/>
		<name type="alternate" sortindex="1" value="Settlers of Catan"/>
		<description>In Catan, players try to be the dominant force on the island of Catan.</description>
		<yearpublished value="1995"/>
		<minplayers value="3"/>
		<maxplayers value="4"/>
		<playingtime value="120"/>
		<link type="boardgamecategory" id="1029" value="Negotiation"/>
		<link type="boardgamemechanic" id="2072" value="Dice Rolling"/>
		<link type="boardgamedesigner" id="11" value="Klaus Teuber"/>
		<link type="boardgamepublisher" id="267" value="999 Games"/>
		<statistics page="1">
			<ratings>
				<average value="7.1"/>
				<usersrated value="100000"/>
			</ratings>
		</statistics>
	</item>
</items>';

	/**
	 * Set up test fixtures.
	 */
	public function set_up(): void {
		parent::set_up();
		update_option(
			'pkiw_api_credentials',
			[ 'bgg' => [ 'api_token' => 'test-token-123' ] ]
		);
		$this->api = new BoardGameGeek();
	}

	/**
	 * Test search returns normalized results.
	 */
	public function test_search_returns_results(): void {
		$this->mock_http_raw_response( 'boardgamegeek.com', $this->search_xml );

		$results = $this->api->search( 'Catan' );

		$this->assertCount( 1, $results );
		$this->assertSame( '13', $results[0]['id'] );
		$this->assertSame( 'Catan', $results[0]['name'] );
		$this->assertSame( '1995', $results[0]['year'] );
		$this->assertSame( 'boardgame', $results[0]['type'] );
	}

	/**
	 * Test search returns empty for empty query.
	 */
	public function test_search_returns_empty_for_empty_query(): void {
		$results = $this->api->search( '' );

		$this->assertSame( [], $results );
	}

	/**
	 * Test search returns empty on error.
	 */
	public function test_search_returns_empty_on_error(): void {
		$this->mock_http_error( 'boardgamegeek.com', 'Connection failed' );

		$results = $this->api->search( 'Catan' );

		$this->assertSame( [], $results );
	}

	/**
	 * Test search returns empty on invalid XML.
	 */
	public function test_search_returns_empty_on_invalid_xml(): void {
		$this->mock_http_raw_response( 'boardgamegeek.com', 'not xml at all' );

		$results = $this->api->search( 'Catan' );

		$this->assertSame( [], $results );
	}

	/**
	 * Test get_by_id returns game details.
	 */
	public function test_get_by_id_returns_game_details(): void {
		$this->mock_http_raw_response( 'boardgamegeek.com', $this->thing_xml );

		$result = $this->api->get_by_id( '13' );

		$this->assertNotNull( $result );
		$this->assertSame( '13', $result['id'] );
		$this->assertSame( 'Catan', $result['name'] );
		$this->assertSame( '1995', $result['year'] );
		$this->assertSame( 'boardgame', $result['type'] );
		$this->assertSame( 3, $result['min_players'] );
		$this->assertSame( 4, $result['max_players'] );
		$this->assertSame( 120, $result['play_time'] );
		$this->assertSame( 7.1, $result['rating'] );
		$this->assertSame( 100000, $result['rating_count'] );
		$this->assertContains( 'Klaus Teuber', $result['designers'] );
		$this->assertContains( '999 Games', $result['publishers'] );
		$this->assertContains( 'Negotiation', $result['categories'] );
		$this->assertContains( 'Dice Rolling', $result['mechanics'] );
		$this->assertNotEmpty( $result['image'] );
		$this->assertNotEmpty( $result['thumbnail'] );
	}

	/**
	 * Synthetic thing XML for a fixture work (CONTRACT.md §9, IDs from 9000001).
	 *
	 * Pass null for a field to leave its element out of the response.
	 *
	 * @param string   $id          Synthetic BGG ID.
	 * @param string   $title       Primary name.
	 * @param int|null $minage      `minage` value, or null to omit it.
	 * @param int|null $minplaytime `minplaytime` value, or null to omit it.
	 * @param int|null $maxplaytime `maxplaytime` value, or null to omit it.
	 * @param int      $playingtime `playingtime` value.
	 * @return string XML.
	 */
	private function fixture_thing_xml( string $id, string $title, ?int $minage, ?int $minplaytime, ?int $maxplaytime, int $playingtime ): string {
		$optional = '';
		foreach ( [
			'minage'      => $minage,
			'minplaytime' => $minplaytime,
			'maxplaytime' => $maxplaytime,
		] as $element => $value ) {
			if ( null !== $value ) {
				$optional .= sprintf( '<%s value="%d"/>', $element, $value );
			}
		}

		return '<?xml version="1.0" encoding="utf-8"?>
<items termsofuse="https://boardgamegeek.com/xmlapi/termsofuse">
	<item type="boardgame" id="' . $id . '">
		<name type="primary" sortindex="1" value="' . $title . '"/>
		<yearpublished value="1998"/>
		<minplayers value="2"/>
		<maxplayers value="4"/>
		<playingtime value="' . $playingtime . '"/>
		' . $optional . '
	</item>
</items>';
	}

	/**
	 * FX-W1: get_by_id reads BGG's minimum age and play-time range.
	 */
	public function test_get_by_id_reads_minimum_age_and_play_time_range(): void {
		$this->mock_http_raw_response( 'boardgamegeek.com', $this->fixture_thing_xml( '9000001', 'Harbor Lights', 10, 45, 60, 60 ) );

		$result = $this->api->get_by_id( '9000001' );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'min_age', $result );
		$this->assertArrayHasKey( 'min_play_time', $result );
		$this->assertArrayHasKey( 'max_play_time', $result );
		$this->assertSame( 10, $result['min_age'] );
		$this->assertSame( 45, $result['min_play_time'] );
		$this->assertSame( 60, $result['max_play_time'] );
		$this->assertSame( 60, $result['play_time'], 'play_time still reads playingtime.' );
		$this->assertSame( 2, $result['min_players'] );
		$this->assertSame( 4, $result['max_players'] );
	}

	/**
	 * FX-W1 has a 45-60 minute range; FX-W2 plays in 90 minutes flat.
	 *
	 * @return array<string, array{string, int, int, int}>
	 */
	public function fixture_works(): array {
		return [
			'FX-W1 range'  => [ '9000001', 10, 45, 60 ],
			'FX-W2 single' => [ '9000002', 12, 90, 90 ],
		];
	}

	/**
	 * normalize_result returns the three new fields, the shape `/lookup/game`
	 * answers an ID lookup with.
	 *
	 * @dataProvider fixture_works
	 *
	 * @param string $id  Synthetic BGG ID.
	 * @param int    $age Minimum age.
	 * @param int    $min Minimum play time.
	 * @param int    $max Maximum play time.
	 */
	public function test_normalize_result_returns_minimum_age_and_play_time_range( string $id, int $age, int $min, int $max ): void {
		$this->mock_http_raw_response( 'boardgamegeek.com', $this->fixture_thing_xml( $id, 'Harbor Lights', $age, $min, $max, $max ) );

		$normalized = $this->api->normalize_result( $this->api->get_by_id( $id ) );

		$this->assertArrayHasKey( 'min_age', $normalized );
		$this->assertArrayHasKey( 'min_play_time', $normalized );
		$this->assertArrayHasKey( 'max_play_time', $normalized );
		$this->assertSame( $age, $normalized['min_age'] );
		$this->assertSame( $min, $normalized['min_play_time'] );
		$this->assertSame( $max, $normalized['max_play_time'] );
	}

	/**
	 * A missing or zero value comes back as 0, the value the parser returns
	 * today for a missing `minplayers`, `maxplayers` or `playingtime`.
	 *
	 * @return array<string, array{?int}>
	 */
	public function missing_or_zero_values(): array {
		return [
			'element missing' => [ null ],
			'value zero'      => [ 0 ],
		];
	}

	/**
	 * @dataProvider missing_or_zero_values
	 *
	 * @param int|null $value Value for all three elements, or null to omit them.
	 */
	public function test_missing_or_zero_age_and_time_return_zero( ?int $value ): void {
		$this->mock_http_raw_response( 'boardgamegeek.com', $this->fixture_thing_xml( '9000016', 'Fixture Missing Facts', $value, $value, $value, 30 ) );

		$result     = $this->api->get_by_id( '9000016' );
		$normalized = $this->api->normalize_result( $result );

		foreach ( [ 'min_age', 'min_play_time', 'max_play_time' ] as $field ) {
			$this->assertArrayHasKey( $field, $result, "get_by_id() returns $field." );
			$this->assertSame( 0, $result[ $field ], "get_by_id() $field." );
			$this->assertArrayHasKey( $field, $normalized, "normalize_result() returns $field." );
			$this->assertSame( 0, $normalized[ $field ], "normalize_result() $field." );
		}
	}

	/**
	 * normalize_result() given an item without the new fields, such as a
	 * cached result from before this change, fills them with 0 the way it
	 * fills a missing `play_time`.
	 */
	public function test_normalize_result_defaults_missing_fields_to_zero(): void {
		$normalized = $this->api->normalize_result(
			[
				'id'   => '9000001',
				'name' => 'Harbor Lights',
				'type' => 'boardgame',
			]
		);

		$this->assertSame( 0, $normalized['play_time'] );
		foreach ( [ 'min_age', 'min_play_time', 'max_play_time' ] as $field ) {
			$this->assertArrayHasKey( $field, $normalized );
			$this->assertSame( 0, $normalized[ $field ] );
		}
	}

	/**
	 * Test get_by_id returns null for empty ID.
	 */
	public function test_get_by_id_returns_null_for_empty_id(): void {
		$this->assertNull( $this->api->get_by_id( '' ) );
	}

	/**
	 * Test get_by_id returns null on error.
	 */
	public function test_get_by_id_returns_null_on_error(): void {
		$this->mock_http_error( 'boardgamegeek.com', 'Not found' );

		$this->assertNull( $this->api->get_by_id( '99999' ) );
	}

	/**
	 * Test normalize_result produces standard format.
	 */
	public function test_normalize_result(): void {
		$raw = [
			'id'          => '13',
			'name'        => 'Catan',
			'year'        => '1995',
			'type'        => 'boardgame',
			'image'       => 'https://example.com/image.jpg',
			'thumbnail'   => 'https://example.com/thumb.jpg',
			'description' => 'A trading game.',
			'designers'   => [ 'Klaus Teuber' ],
			'min_players' => 3,
			'max_players' => 4,
		];

		$normalized = $this->api->normalize_result( $raw );

		$this->assertSame( '13', $normalized['id'] );
		$this->assertSame( 'Catan', $normalized['title'] );
		$this->assertSame( 'bgg', $normalized['source'] );
		$this->assertStringContainsString( 'boardgamegeek.com/boardgame/13', $normalized['url'] );
	}

	/**
	 * Test normalize_result generates video game URL for video games.
	 */
	public function test_normalize_result_videogame_url(): void {
		$raw = [
			'id'   => '42',
			'name' => 'Test Game',
			'type' => 'videogame',
		];

		$normalized = $this->api->normalize_result( $raw );

		$this->assertStringContainsString( 'videogamegeek.com/videogame/42', $normalized['url'] );
	}

	/**
	 * Each BGG XML item type cites its own page, never /boardgame/ for an
	 * RPG item, an expansion or a version (kickoff §4 item 3).
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public function geek_item_urls(): array {
		return [
			'FX-W5 rpgitem'         => [ 'rpgitem', '9000005', 'https://rpggeek.com/rpgitem/9000005' ],
			'FX-W3 expansion'       => [ 'boardgameexpansion', '9000003', 'https://boardgamegeek.com/boardgameexpansion/9000003' ],
			'bgg version'           => [ 'boardgameversion', '9000012', 'https://boardgamegeek.com/boardgameversion/9000012' ],
			'FX-W1 boardgame'       => [ 'boardgame', '9000001', 'https://boardgamegeek.com/boardgame/9000001' ],
			'videogame'             => [ 'videogame', '9000013', 'https://videogamegeek.com/videogame/9000013' ],
			'unknown type: as 1.10' => [ 'boardgameaccessory', '9000015', 'https://boardgamegeek.com/boardgame/9000015' ],
		];
	}

	/**
	 * @dataProvider geek_item_urls
	 *
	 * @param string $type     BGG XML API item type.
	 * @param string $id       Item ID.
	 * @param string $expected Citation URL.
	 */
	public function test_normalize_result_cites_each_item_type_on_its_own_page( string $type, string $id, string $expected ): void {
		$normalized = $this->api->normalize_result(
			[
				'id'   => $id,
				'name' => 'Fixture',
				'type' => $type,
			]
		);

		$this->assertSame( $expected, $normalized['url'] );
	}

	/**
	 * Test is_configured returns false without token.
	 */
	public function test_is_configured_returns_false_without_token(): void {
		update_option( 'pkiw_api_credentials', [] );
		$api = new BoardGameGeek();

		$this->assertFalse( $api->is_configured() );
	}

	/**
	 * Test is_configured returns true with token.
	 */
	public function test_is_configured_returns_true_with_token(): void {
		$this->assertTrue( $this->api->is_configured() );
	}

	/**
	 * Test test_connection succeeds.
	 */
	public function test_test_connection_success(): void {
		$this->mock_http_raw_response( 'boardgamegeek.com', $this->search_xml );

		$this->assertTrue( $this->api->test_connection() );
	}

	/**
	 * Test test_connection fails without config.
	 */
	public function test_test_connection_fails_without_config(): void {
		update_option( 'pkiw_api_credentials', [] );
		$api = new BoardGameGeek();

		$this->assertFalse( $api->test_connection() );
	}

	/**
	 * Test get returns error when not configured.
	 */
	public function test_get_returns_error_when_not_configured(): void {
		update_option( 'pkiw_api_credentials', [] );
		$api = new BoardGameGeek();

		$result = $api->get( 'search', [ 'query' => 'test' ] );

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	/**
	 * Test get handles 401 auth error.
	 */
	public function test_get_handles_auth_error(): void {
		$this->mock_http_raw_response( 'boardgamegeek.com', 'Unauthorized', 401 );

		$result = $this->api->get( 'search', [ 'query' => 'test' ] );

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	/**
	 * Test search caches results.
	 */
	public function test_search_caches_results(): void {
		$this->mock_http_raw_response( 'boardgamegeek.com', $this->search_xml );

		$first = $this->api->search( 'Catan' );
		$this->assertCount( 1, $first );

		$api2 = new BoardGameGeek();
		$second = $api2->search( 'Catan' );

		$this->assertSame( $first, $second );
	}

	/**
	 * Test docs URL is valid.
	 */
	public function test_docs_url(): void {
		$this->assertStringContainsString( 'boardgamegeek', $this->api->get_docs_url() );
		$this->assertStringStartsWith( 'https://', $this->api->get_docs_url() );
	}

	/**
	 * Test get_game_types returns expected types.
	 */
	public function test_get_game_types(): void {
		$types = $this->api->get_game_types();

		$this->assertArrayHasKey( 'boardgame', $types );
		$this->assertArrayHasKey( 'videogame', $types );
		$this->assertArrayHasKey( 'rpgitem', $types );
	}

	/**
	 * Test get_config_fields returns token field.
	 */
	public function test_get_config_fields(): void {
		$fields = $this->api->get_config_fields();

		$this->assertArrayHasKey( 'bgg_api_token', $fields );
		$this->assertSame( 'password', $fields['bgg_api_token']['type'] );
	}
}
