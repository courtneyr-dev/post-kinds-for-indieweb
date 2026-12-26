<?php
/**
 * Venue lookup sends each API what it understands.
 *
 * @package PKIW
 */

namespace PKIW\Tests\Integration;

use PKIW\Tests\ApiTestCase;
use WP_REST_Request;

/**
 * Finding venues near a point.
 *
 * @covers \PKIW\REST_API::lookup_venue
 */
final class VenueLookupTest extends ApiTestCase {

	/**
	 * Ask as an administrator with a Foursquare key.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		update_option( 'pkiw_api_credentials', [ 'foursquare' => [ 'api_key' => 'fake' ] ] );
	}

	/**
	 * Foursquare gets both coordinates as a point, not a place name.
	 */
	public function test_foursquare_searches_around_the_point(): void {
		$this->mock_http_response( 'places/search', 'foursquare/search-places.json' );

		$sent = $this->sent_by_lookup( 'foursquare' );

		$this->assertSame( 'coffee', $sent['query'] );
		$this->assertSame( '40.4406,-79.9959', $sent['ll'] ?? null );
		$this->assertArrayNotHasKey( 'near', $sent );
	}

	/**
	 * Nominatim searches by phrase only and still answers when given a point.
	 */
	public function test_nominatim_searches_by_phrase(): void {
		$this->mock_http_response( 'nominatim', 'nominatim/search.json' );

		$sent = $this->sent_by_lookup( 'nominatim' );

		$this->assertSame( 'coffee', $sent['q'] );
		$this->assertArrayNotHasKey( 'near', $sent );
		$this->assertArrayNotHasKey( 'll', $sent );
	}

	/**
	 * Look up "coffee" near a point and read the query sent to the API.
	 *
	 * @param string $source Lookup source.
	 * @return array<string, string> Query parameters.
	 */
	private function sent_by_lookup( string $source ): array {
		$request = new WP_REST_Request( 'GET', '/post-kinds-indieweb/v1/lookup/venue' );
		$request->set_query_params(
			[
				'q'      => 'coffee',
				'lat'    => 40.4406,
				'lng'    => -79.9959,
				'source' => $source,
			]
		);
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertNotEmpty( $response->get_data() );

		$urls = $this->get_recorded_request_urls();
		$this->assertCount( 1, $urls );
		parse_str( (string) wp_parse_url( $urls[0], PHP_URL_QUERY ), $sent );

		return $sent;
	}
}
