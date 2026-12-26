<?php
/**
 * An import stays cancelled, and shows up on screen, for as long as it should.
 *
 * WP-Cron runs a batch in one process while the Cancel button or the REST
 * route answers in another, so these tests cancel partway through a batch and
 * hide the change from the batch's own object cache.
 *
 * @package PKIW
 */

namespace PKIW\Tests\Integration;

use PKIW\Admin\Admin;
use PKIW\Admin\Import_Page;
use PKIW\Admin\Settings_Page;
use PKIW\Import_Manager;
use PKIW\Plugin;
use PKIW\Tests\ApiTestCase;
use WP_REST_Request;

/**
 * Import jobs from start to finish.
 *
 * @covers \PKIW\Import_Manager
 * @covers \PKIW\REST_API::import_from_service
 * @covers \PKIW\REST_API::get_import_status
 * @covers \PKIW\REST_API::cancel_import
 */
final class ImportJobLifecycleTest extends ApiTestCase {

	/**
	 * Import manager under test.
	 *
	 * @var Import_Manager
	 */
	private Import_Manager $manager;

	/**
	 * Mock two Last.fm scrobbles per page as an administrator.
	 */
	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		update_option( 'pkiw_api_credentials', [ 'lastfm' => [ 'api_key' => 'fake' ] ] );
		$this->mock_scrobbles( 5 );

		$this->manager = new Import_Manager();
	}

	/**
	 * A cancel that lands during the fetch stops the import before its first post.
	 */
	public function test_a_cancel_during_the_fetch_imports_nothing(): void {
		$job_id = $this->start();
		$this->cancel_on( 'pre_http_request', $job_id );

		$this->run_batch( $job_id );

		$this->assert_cancelled( $job_id, 0 );
	}

	/**
	 * A cancel that lands between two items keeps the first and skips the second.
	 */
	public function test_a_cancel_between_items_stops_at_the_next_item(): void {
		$job_id = $this->start();
		$this->cancel_on( 'wp_after_insert_post', $job_id );

		$this->run_batch( $job_id );

		$this->assert_cancelled( $job_id, 1 );
	}

	/**
	 * A cancel during the last page isn't replaced by "completed".
	 *
	 * @dataProvider last_page_provider
	 *
	 * @param int $scrobbles Scrobbles on the last page.
	 */
	public function test_a_cancel_during_the_last_page_stands( int $scrobbles ): void {
		$this->mock_scrobbles( 1, $scrobbles );
		$job_id = $this->start();
		$this->cancel_on( 'pre_http_request', $job_id );

		$this->run_batch( $job_id );

		$this->assert_cancelled( $job_id, 0 );
	}

	/**
	 * A last page with items, and one without.
	 *
	 * @return array<string, array{0: int}>
	 */
	public function last_page_provider(): array {
		return [
			'items'    => [ 2 ],
			'no items' => [ 0 ],
		];
	}

	/**
	 * A batch that fails after the cancel doesn't replace it with "failed".
	 */
	public function test_a_failure_after_a_cancel_leaves_it_cancelled(): void {
		$job_id = $this->start();
		$this->cancel_on( 'pre_option_pkiw_settings', $job_id, 'Service unavailable' );

		$this->run_batch( $job_id );

		$this->assert_cancelled( $job_id, 0 );
		$this->assertSame( [ 'Service unavailable' ], $this->manager->get_status( $job_id )['errors'] );
	}

	/**
	 * A cancel between batches removes the queued batch.
	 */
	public function test_a_cancel_between_batches_removes_the_next_batch(): void {
		$job_id = $this->start();
		$this->run_batch( $job_id );
		$this->assertNotFalse( $this->next_batch( $job_id ), 'The first batch should queue a second.' );

		$this->assertSame( 200, $this->cancel_over_rest( $job_id )->get_status() );

		$this->assert_cancelled( $job_id, 2 );
	}

	/**
	 * A finished import keeps its result when someone tries to cancel it.
	 */
	public function test_a_completed_import_cannot_be_cancelled(): void {
		$this->mock_scrobbles( 1 );
		$job_id = $this->start();
		$this->run_batch( $job_id );
		$before = $this->manager->get_status( $job_id );
		$this->assertSame( 'completed', $before['status'] );

		$response = $this->cancel_over_rest( $job_id );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( $before['status'], $this->manager->get_status( $job_id )['status'] );
		$this->assertSame( $before['completed_at'], $this->manager->get_status( $job_id )['completed_at'] );
	}

	/**
	 * The Import screen offers Cancel for a started import and drops it afterwards.
	 */
	public function test_the_screens_list_a_started_import_until_it_ends(): void {
		$job_id = $this->start();
		$this->run_batch( $job_id );

		$cancel_button = 'import-cancel-button" data-import-id="' . $job_id . '"';
		$page          = $this->render_import_page();
		$this->assertStringContainsString( $cancel_button, $page );
		$this->assertStringContainsString( 'Items processed: 2', $page );
		$this->assertStringContainsString( '1 import is currently running', $this->render_notices() );
		$this->assertSame( '1', $this->active_imports_on_the_tools_tab() );

		$this->manager->cancel_import( $job_id );

		$this->assertStringNotContainsString( $job_id, $this->render_import_page() );
		$this->assertStringNotContainsString( 'currently running', $this->render_notices() );
		$this->assertSame( '0', $this->active_imports_on_the_tools_tab() );
	}

	/**
	 * Someone who can't open the Import screen isn't told to.
	 */
	public function test_an_author_gets_no_import_notice(): void {
		$this->start();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );

		$this->assertStringNotContainsString( 'currently running', $this->render_notices() );
	}

	/**
	 * Starting an import over REST answers with the job's ID.
	 */
	public function test_rest_answers_with_the_job_id(): void {
		update_option( 'pkiw_api_credentials', [ 'hardcover' => [ 'api_token' => 'fake' ] ] );

		$data = $this->start_over_rest( 'hardcover' )->get_data();

		$this->assertIsString( $data['job_id'] );
		$this->assertSame( 'hardcover', $this->manager->get_status( $data['job_id'] )['source'] );
	}

	/**
	 * An import that can't start is an error, not "Import started".
	 */
	public function test_rest_reports_an_import_that_cannot_start(): void {
		$response = $this->start_over_rest( 'hardcover' );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'import_failed', $response->as_error()->get_error_code() );
		$this->assertStringContainsString( 'Authentication required', $response->as_error()->get_error_message() );
	}

	/**
	 * A job ID in the request body doesn't replace the one in the URL.
	 */
	public function test_the_job_in_the_url_wins_over_the_body(): void {
		$in_url  = $this->start();
		$in_body = $this->start();

		$status = new WP_REST_Request( 'GET', '/post-kinds-indieweb/v1/import/status/' . $in_url );
		$status->set_query_params( [ 'job_id' => $in_body ] );
		$this->assertSame( $in_url, rest_do_request( $status )->get_data()['id'] );

		$cancel = new WP_REST_Request( 'POST', '/post-kinds-indieweb/v1/import/cancel/' . $in_url );
		$cancel->set_header( 'Content-Type', 'application/json' );
		$cancel->set_body( wp_json_encode( [ 'job_id' => $in_body ] ) );
		rest_do_request( $cancel );

		$this->assertSame( 'cancelled', $this->manager->get_status( $in_url )['status'] );
		$this->assertSame( 'pending', $this->manager->get_status( $in_body )['status'] );
	}

	/**
	 * Old finished jobs are removed with everything stored for them.
	 */
	public function test_cleanup_removes_every_option_of_an_old_import(): void {
		global $wpdb;

		$job_id = $this->start();
		$this->manager->cancel_import( $job_id );
		$rows = "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%{$job_id}'";
		$this->assertNotSame( '0', $wpdb->get_var( $rows ) );

		$this->manager->cleanup_old_jobs();
		$this->assertSame( 'cancelled', $this->manager->get_status( $job_id )['status'], 'A recent job should stay.' );

		$wpdb->query( "UPDATE {$wpdb->options} SET option_value = REPLACE( option_value, " . $this->manager->get_status( $job_id )['completed_at'] . ", 1000000000 ) WHERE option_name LIKE '%{$job_id}'" );
		wp_cache_flush();
		$this->manager->cleanup_old_jobs();

		$this->assertSame( '0', $wpdb->get_var( $rows ) );
	}

	/**
	 * Mock a user's scrobbles.
	 *
	 * @param int $pages     Pages Last.fm reports.
	 * @param int $scrobbles Scrobbles on each page.
	 */
	private function mock_scrobbles( int $pages, int $scrobbles = 2 ): void {
		$body  = $this->load_fixture( 'lastfm/recent-tracks.json' );
		$track = $body['recenttracks']['track'][0];

		$body['recenttracks']['@attr']['totalPages'] = (string) $pages;
		$body['recenttracks']['track']               = [];
		for ( $i = 1; $i <= $scrobbles; $i++ ) {
			$body['recenttracks']['track'][] = array_replace(
				$track,
				[
					'name' => 'Track ' . $i,
					'mbid' => 'mbid-' . $i,
					'date' => [ 'uts' => (string) ( 1700000000 + $i * DAY_IN_SECONDS ) ],
				]
			);
		}

		$this->mock_http_response( 'audioscrobbler.com', $body );
	}

	/**
	 * Start a Last.fm import.
	 */
	private function start(): string {
		$started = $this->manager->start_import( 'lastfm', [ 'username' => 'testuser' ] );
		$this->assertTrue( $started['success'], $started['error'] ?? '' );

		return $started['job_id'];
	}

	/**
	 * Run a batch the way WP-Cron does: take it off the queue, then call it.
	 *
	 * @param string $job_id Job ID.
	 */
	private function run_batch( string $job_id ): void {
		wp_clear_scheduled_hook( 'pkiw_process_import', [ $job_id, 'lastfm' ] );
		$this->manager->process_import_batch( $job_id, 'lastfm' );
	}

	/**
	 * Cancel an import from another process the first time a hook runs.
	 *
	 * @param string $hook   Hook the batch reaches.
	 * @param string $job_id Job to cancel.
	 * @param string $error  Message to fail the batch with afterwards.
	 */
	private function cancel_on( string $hook, string $job_id, string $error = '' ): void {
		$cancel = function ( $value ) use ( &$cancel, $hook, $job_id, $error ) {
			global $wp_object_cache;

			remove_filter( $hook, $cancel, 1 );
			$cache = clone $wp_object_cache;
			$this->assertSame( 200, $this->cancel_over_rest( $job_id )->get_status() );
			$wp_object_cache = $cache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The batch's process hasn't seen the cancel.

			if ( '' !== $error ) {
				throw new \RuntimeException( $error );
			}

			return $value;
		};
		add_filter( $hook, $cancel, 1 );
	}

	/**
	 * Assert an import is cancelled for good.
	 *
	 * @param string $job_id Job ID.
	 * @param int    $posts  Posts it should have created.
	 */
	private function assert_cancelled( string $job_id, int $posts ): void {
		wp_cache_flush();
		$status = $this->manager->get_status( $job_id );

		$this->assertSame( 'cancelled', $status['status'] );
		$this->assertNotNull( $status['completed_at'] );
		$this->assertSame( $posts, $status['imported'] );
		$this->assertCount( $posts, get_posts( [ 'post_status' => 'any' ] ) );
		$this->assertFalse( $this->next_batch( $job_id ), 'No batch should be queued.' );

		$this->run_batch( $job_id );
		$this->assertCount( $posts, get_posts( [ 'post_status' => 'any' ] ), 'A late batch should do nothing.' );
	}

	/**
	 * When the next batch runs.
	 *
	 * @param string $job_id Job ID.
	 * @return int|false
	 */
	private function next_batch( string $job_id ) {
		return wp_next_scheduled( 'pkiw_process_import', [ $job_id, 'lastfm' ] );
	}

	/**
	 * Cancel over REST.
	 *
	 * @param string $job_id Job ID.
	 */
	private function cancel_over_rest( string $job_id ): \WP_REST_Response {
		return rest_do_request( new WP_REST_Request( 'POST', '/post-kinds-indieweb/v1/import/cancel/' . $job_id ) );
	}

	/**
	 * Start an import over REST.
	 *
	 * @param string $service Service name.
	 */
	private function start_over_rest( string $service ): \WP_REST_Response {
		return rest_do_request( new WP_REST_Request( 'POST', '/post-kinds-indieweb/v1/import/' . $service ) );
	}

	/**
	 * The Import screen's HTML.
	 */
	private function render_import_page(): string {
		return get_echo( [ new Import_Page(), 'render' ] );
	}

	/**
	 * The plugin's admin notices.
	 */
	private function render_notices(): string {
		return get_echo( [ new Admin( Plugin::get_instance() ), 'admin_notices' ] );
	}

	/**
	 * The Active Imports count in the settings screen's status table.
	 */
	private function active_imports_on_the_tools_tab(): string {
		$page   = new Settings_Page( new Admin( Plugin::get_instance() ) );
		$render = new \ReflectionMethod( $page, 'render_tools_tab' );
		$html   = get_echo( [ $render, 'invoke' ], [ $page ] );
		preg_match( '#Active Imports</th>\s*<td>\s*(\d+)#', $html, $matches );

		return $matches[1] ?? 'missing';
	}
}
