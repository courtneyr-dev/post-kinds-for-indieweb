<?php
/**
 * The Clear cache buttons make the next lookup ask the service again.
 *
 * @package PKIW
 */

declare(strict_types=1);

namespace PKIW\Tests\Integration;

use PKIW\Admin\Admin;
use PKIW\APIs\MusicBrainz;
use PKIW\Plugin;
use WP_Ajax_UnitTestCase;

/**
 * Clears a real saved lookup through the AJAX handler.
 *
 * @group ajax
 * @covers \PKIW\Admin\Admin::ajax_clear_cache
 * @covers \PKIW\APIs\API_Base::clear_all_caches
 */
final class ClearCacheTest extends WP_Ajax_UnitTestCase {

	/**
	 * Requests that reached MusicBrainz.
	 *
	 * @var int
	 */
	private int $requests = 0;

	/**
	 * Whether transients used an object cache before the test.
	 *
	 * @var bool
	 */
	private bool $ext_object_cache;

	/**
	 * Answer MusicBrainz searches with one recording and count them.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->ext_object_cache = (bool) wp_using_ext_object_cache();
		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) {
				if ( ! str_contains( $url, 'musicbrainz.org' ) ) {
					return $response;
				}

				++$this->requests;

				return [
					'response' => [
						'code'    => 200,
						'message' => 'OK',
					],
					'headers'  => [],
					'cookies'  => [],
					'body'     => '{"recordings":[{"id":"1","title":"Hyperballad"}]}',
				];
			},
			10,
			3
		);
	}

	/**
	 * Put the object cache setting back.
	 */
	public function tear_down(): void {
		wp_using_ext_object_cache( $this->ext_object_cache );
		parent::tear_down();
	}

	/**
	 * Every button, with transients in the database and in an object cache.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public function buttons(): array {
		return [
			'api, database'          => [ 'api', false ],
			'metadata, database'     => [ 'metadata', false ],
			'all, database'          => [ 'all', false ],
			'api, object cache'      => [ 'api', true ],
			'metadata, object cache' => [ 'metadata', true ],
			'all, object cache'      => [ 'all', true ],
		];
	}

	/**
	 * A saved lookup is gone after the button.
	 *
	 * @dataProvider buttons
	 *
	 * @param string $type         Button type.
	 * @param bool   $object_cache Whether transients live in an object cache.
	 */
	public function test_button_clears_a_saved_lookup( string $type, bool $object_cache ): void {
		wp_using_ext_object_cache( $object_cache );

		( new MusicBrainz() )->search( 'Hyperballad' );
		( new MusicBrainz() )->search( 'Hyperballad' );
		$this->assertSame( 1, $this->requests, 'The second search should come from the cache.' );

		$response = $this->press( 'administrator', $type );
		$this->assertTrue( $response['success'] );

		( new MusicBrainz() )->search( 'Hyperballad' );
		$this->assertSame( 2, $this->requests, 'The search after the button should ask MusicBrainz again.' );

		( new MusicBrainz() )->search( 'Hyperballad' );
		$this->assertSame( 2, $this->requests, 'New answers should be cached as before.' );
	}

	/**
	 * Someone who can't manage the site can't clear the cache.
	 */
	public function test_editor_cannot_clear_the_cache(): void {
		( new MusicBrainz() )->search( 'Hyperballad' );

		$response = $this->press( 'editor', 'all' );
		$this->assertFalse( $response['success'] );

		( new MusicBrainz() )->search( 'Hyperballad' );
		$this->assertSame( 1, $this->requests );
	}

	/**
	 * Press a Clear cache button.
	 *
	 * @param string $role User role.
	 * @param string $type Button type.
	 * @return array<string, mixed> Decoded answer.
	 */
	private function press( string $role, string $type ): array {
		$this->_setRole( $role );
		$_POST = [
			'nonce' => wp_create_nonce( 'pkiw_admin' ),
			'type'  => $type,
		];

		$_REQUEST             = $_POST;
		$this->_last_response = '';

		remove_all_actions( 'wp_ajax_pkiw_clear_cache' );
		add_action( 'wp_ajax_pkiw_clear_cache', [ new Admin( Plugin::get_instance() ), 'ajax_clear_cache' ] );

		try {
			$this->_handleAjax( 'pkiw_clear_cache' );
		} catch ( \WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		return json_decode( $this->_last_response, true );
	}
}
