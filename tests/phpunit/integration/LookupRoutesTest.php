<?php
/**
 * Lookup routes that take something other than a search phrase.
 *
 * @package PKIW
 */

namespace PKIW\Tests\Integration;

use PKIW\Tests\ApiTestCase;
use WP_REST_Request;

/**
 * Looking up a podcast by its feed and a place by its coordinates.
 *
 * @covers \PKIW\REST_API::lookup_podcast
 * @covers \PKIW\REST_API::geocode
 */
final class LookupRoutesTest extends ApiTestCase {

	/**
	 * Ask as an administrator.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	/**
	 * A feed URL finds the podcast that publishes it.
	 */
	public function test_a_feed_url_finds_its_podcast(): void {
		update_option(
			'pkiw_api_credentials',
			[
				'podcastindex' => [
					'api_key'    => 'fake',
					'api_secret' => 'fake',
				],
			]
		);
		$this->mock_http_response(
			'podcasts/byfeedurl',
			[
				'feed' => [
					'id'    => 920666,
					'title' => 'Podcasting 2.0',
					'url'   => 'https://example.com/feed.xml',
				],
			]
		);

		$data = $this->get( '/lookup/podcast', [ 'q' => 'any', 'feed' => 'https://example.com/feed.xml' ] );

		$this->assertCount( 1, $data );
		$this->assertSame( 'Podcasting 2.0', $data[0]['title'] );
		$this->assertStringContainsString( 'url=https://example.com/feed.xml', urldecode( implode( ' ', $this->get_recorded_request_urls() ) ) );
	}

	/**
	 * Coordinates find the place at that point.
	 */
	public function test_coordinates_find_an_address(): void {
		$this->mock_http_response(
			'/reverse',
			[
				'place_id'     => 1,
				'lat'          => '40.4406',
				'lon'          => '-79.9959',
				'display_name' => 'Pittsburgh, Pennsylvania',
				'address'      => [ 'city' => 'Pittsburgh' ],
			]
		);

		$data = $this->get( '/geocode', [ 'lat' => 40.4406, 'lng' => -79.9959 ] );

		$this->assertStringContainsString( 'Pittsburgh', (string) wp_json_encode( $data ) );
		$this->assert_api_request_made( 'lon=-79.9959' );
	}

	/**
	 * Send a GET request and return its data.
	 *
	 * @param string               $route  Route after the namespace.
	 * @param array<string, mixed> $params Query parameters.
	 * @return mixed
	 */
	private function get( string $route, array $params ) {
		$request = new WP_REST_Request( 'GET', '/post-kinds-indieweb/v1' . $route );
		$request->set_query_params( $params );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );

		return $response->get_data();
	}
}
