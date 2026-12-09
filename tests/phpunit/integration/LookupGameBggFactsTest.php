<?php
/**
 * `/lookup/game` returns BGG's minimum age and play-time range.
 *
 * Outpost's add-to-collection route reads these through `/lookup/game` and
 * passes them to the catalog writer as `age`, `min_time` and `max_time`
 * (outpost #392 R1 P2-1). Fixtures FX-W1, FX-W2 and FX-W8 come from the
 * Games Collector contract (§9). Every provider ID is synthetic (9000001
 * up) and every response is stubbed: ApiTestCase fails any unmocked
 * request, so no test reaches BGG or RAWG.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\REST_API;
use PKIW\Tests\ApiTestCase;

/**
 * Covers the BGG fields in REST_API::lookup_game().
 *
 * @group integration
 */
final class LookupGameBggFactsTest extends ApiTestCase {

	private const ROUTE = '/' . REST_API::REST_NAMESPACE . '/lookup/game';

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
	 * Synthetic BGG thing XML. Pass null to leave an element out.
	 *
	 * @param string   $id          Synthetic BGG ID.
	 * @param string   $title       Primary name.
	 * @param int|null $minage      `minage` value, or null.
	 * @param int|null $minplaytime `minplaytime` value, or null.
	 * @param int|null $maxplaytime `maxplaytime` value, or null.
	 * @param int      $playingtime `playingtime` value.
	 * @return string XML.
	 */
	private function thing_xml( string $id, string $title, ?int $minage, ?int $minplaytime, ?int $maxplaytime, int $playingtime ): string {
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
		<minplayers value="2"/>
		<maxplayers value="4"/>
		<playingtime value="' . $playingtime . '"/>
		' . $optional . '
	</item>
</items>';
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
	 * FX-W1 (45-60 minutes, age 10) and FX-W2 (90 minutes, age 12).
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
	 * @dataProvider fixture_works
	 *
	 * @param string $id  Synthetic BGG ID.
	 * @param int    $age Minimum age.
	 * @param int    $min Minimum play time.
	 * @param int    $max Maximum play time.
	 */
	public function test_an_id_lookup_returns_minimum_age_and_play_time_range( string $id, int $age, int $min, int $max ): void {
		$this->mock_http_raw_response( 'boardgamegeek.com', $this->thing_xml( $id, 'Harbor Lights', $age, $min, $max, $max ) );

		$data = $this->lookup(
			[
				'source' => 'bgg',
				'id'     => $id,
			]
		);

		$this->assertSame( $id, $data['id'] );
		$this->assertArrayHasKey( 'min_age', $data );
		$this->assertArrayHasKey( 'min_play_time', $data );
		$this->assertArrayHasKey( 'max_play_time', $data );
		$this->assertSame( $age, $data['min_age'] );
		$this->assertSame( $min, $data['min_play_time'] );
		$this->assertSame( $max, $data['max_play_time'] );
		$this->assertSame( 2, $data['min_players'] );
		$this->assertSame( 4, $data['max_players'] );
		$this->assertSame( $max, $data['play_time'] );
		$this->assert_api_request_made( 'id=' . $id );
	}

	/**
	 * A thing with no `minage`, `minplaytime` or `maxplaytime` answers 0 for
	 * each, the value the parser returns for any missing number.
	 */
	public function test_an_id_lookup_without_the_fields_returns_zero(): void {
		$this->mock_http_raw_response( 'boardgamegeek.com', $this->thing_xml( '9000016', 'Fixture Missing Facts', null, null, null, 30 ) );

		$data = $this->lookup(
			[
				'source' => 'bgg',
				'id'     => '9000016',
			]
		);

		foreach ( [ 'min_age', 'min_play_time', 'max_play_time' ] as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertSame( 0, $data[ $field ], $field );
		}
		$this->assertSame( 30, $data['play_time'] );
	}

	/**
	 * A game with no BGG ID keeps today's answer. FX-W8 is a RAWG game: its
	 * ID lookup gets no BGG fields and sends no BGG request.
	 */
	public function test_a_rawg_id_lookup_is_unchanged(): void {
		$this->mock_http_response(
			'api.rawg.io',
			[
				'id'       => 9000008,
				'slug'     => 'night-ferry',
				'name'     => 'Night Ferry',
				'released' => '2024-03-01',
				'playtime' => 6,
			]
		);

		$data = $this->lookup(
			[
				'source' => 'rawg',
				'id'     => '9000008',
			]
		);

		$this->assertSame( 'Night Ferry', $data['title'] );
		$this->assertSame( 6, $data['playtime'] );
		$this->assertSame( 'rawg', $data['source'] );
		foreach ( [ 'min_age', 'min_play_time', 'max_play_time' ] as $field ) {
			$this->assertArrayNotHasKey( $field, $data );
		}
		$this->assert_no_api_request( 'boardgamegeek.com' );
	}

	/**
	 * A title search, before the author picks a BGG ID, keeps its result
	 * keys. Enrichment copies covers and credits only, as before.
	 */
	public function test_a_bgg_title_search_keeps_its_result_keys(): void {
		$this->mock_http_raw_response(
			'xmlapi2/search',
			'<?xml version="1.0" encoding="utf-8"?>
<items total="1"><item type="boardgame" id="9000001"><name type="primary" value="Harbor Lights"/><yearpublished value="1998"/></item></items>'
		);
		$this->mock_http_raw_response( 'xmlapi2/thing', $this->thing_xml( '9000001', 'Harbor Lights', 10, 45, 60, 60 ) );

		$data = $this->lookup(
			[
				'source' => 'bgg',
				'q'      => 'Harbor Lights',
			]
		);

		$this->assertCount( 1, $data );
		$this->assertSame(
			[ 'cover', 'designers', 'id', 'publishers', 'source', 'thumbnail', 'title', 'type', 'url', 'year' ],
			self::sorted_keys( $data[0] )
		);
	}

	/**
	 * BGG search labels expansions `boardgame`; top-5 detail enrichment supplies
	 * the real `boardgameexpansion` type so the search row cites `/boardgameexpansion/`.
	 */
	public function test_bgg_search_expansion_row_uses_detail_type_for_type_and_url(): void {
		$this->mock_http_raw_response(
			'xmlapi2/search',
			'<?xml version="1.0" encoding="utf-8"?>
<items total="1"><item type="boardgame" id="9000004"><name type="primary" value="Harbor Lights: Lone Keeper"/><yearpublished value="2023"/></item></items>'
		);
		$this->mock_http_raw_response(
			'xmlapi2/thing',
			'<?xml version="1.0" encoding="utf-8"?>
<items termsofuse="https://boardgamegeek.com/xmlapi/termsofuse">
	<item type="boardgameexpansion" id="9000004">
		<name type="primary" sortindex="1" value="Harbor Lights: Lone Keeper"/>
		<yearpublished value="2023"/>
		<minplayers value="1"/>
		<maxplayers value="4"/>
		<playingtime value="45"/>
	</item>
</items>'
		);

		$data = $this->lookup(
			[
				'source' => 'bgg',
				'q'      => 'Lone Keeper',
			]
		);

		$this->assertCount( 1, $data );
		$this->assertSame( 'boardgameexpansion', $data[0]['type'] );
		$this->assertSame( 'https://boardgamegeek.com/boardgameexpansion/9000004', $data[0]['url'] );
	}

	/**
	 * Array keys, sorted.
	 *
	 * @param array<string, mixed> $row Result row.
	 * @return string[]
	 */
	private static function sorted_keys( array $row ): array {
		$keys = array_keys( $row );
		sort( $keys );

		return $keys;
	}
}
