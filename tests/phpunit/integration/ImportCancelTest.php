<?php
/**
 * Cancelling an import from the Import screen and over REST.
 *
 * @package PKIW
 */

namespace PKIW\Tests\Integration;

use PKIW\Admin\Admin;
use PKIW\Admin\Import_Page;
use PKIW\Plugin;
use WP_Ajax_UnitTestCase;
use WP_REST_Request;

/**
 * A running import stops, and a missing one reports failure.
 *
 * @covers \PKIW\Admin\Import_Page::ajax_cancel_import
 * @covers \PKIW\REST_API::cancel_import
 * @covers \PKIW\REST_API::get_import_status
 */
class ImportCancelTest extends WP_Ajax_UnitTestCase {

	private const JOB_ID = '0f8fad5b-d9cb-469f-a165-70867728950e';

	private const OPTION = 'pkiw_import_job_' . self::JOB_ID;

	/**
	 * Store a running import as an administrator.
	 */
	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		update_option(
			self::OPTION,
			[
				'id'           => self::JOB_ID,
				'source'       => 'listenbrainz',
				'status'       => 'running',
				'progress'     => 0,
				'imported'     => 0,
				'skipped'      => 0,
				'failed'       => 0,
				'errors'       => [],
				'started_at'   => null,
				'completed_at' => null,
			]
		);
	}

	/**
	 * The Import screen's button cancels a running import.
	 */
	public function test_the_import_screen_cancels_a_running_import(): void {
		$answer = $this->cancel_from_the_import_screen( self::JOB_ID );

		$this->assertTrue( $answer['success'] );
		$this->assertSame( 'cancelled', $this->job_status() );
	}

	/**
	 * The Import screen says so when there's nothing to cancel.
	 */
	public function test_the_import_screen_reports_a_missing_import(): void {
		$answer = $this->cancel_from_the_import_screen( 'gone' );

		$this->assertFalse( $answer['success'] );
		$this->assertNotSame( '', $answer['data']['message'] );
		$this->assertSame( 'running', $this->job_status() );
	}

	/**
	 * The REST status route finds a job by the ID the importer gave it.
	 */
	public function test_the_rest_route_reports_a_running_import(): void {
		$response = rest_do_request( new WP_REST_Request( 'GET', '/post-kinds-indieweb/v1/import/status/' . self::JOB_ID ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'running', $response->get_data()['status'] );
	}

	/**
	 * The REST route cancels a running import.
	 */
	public function test_the_rest_route_cancels_a_running_import(): void {
		$response = rest_do_request( new WP_REST_Request( 'POST', '/post-kinds-indieweb/v1/import/cancel/' . self::JOB_ID ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'cancelled', $this->job_status() );
	}

	/**
	 * The REST route answers with an error when there's nothing to cancel.
	 */
	public function test_the_rest_route_reports_a_missing_import(): void {
		$response = rest_do_request( new WP_REST_Request( 'POST', '/post-kinds-indieweb/v1/import/cancel/gone' ) );

		$this->assertSame( 'cancel_failed', $response->as_error()->get_error_code() );
		$this->assertSame( 'running', $this->job_status() );
	}

	/**
	 * Send the Import screen's cancel request.
	 *
	 * @param string $job_id Import job ID.
	 * @return array{success: bool, data: array<string, string>} Decoded answer.
	 */
	private function cancel_from_the_import_screen( string $job_id ): array {
		$_POST = [
			'nonce'     => wp_create_nonce( 'pkiw_admin' ),
			'import_id' => $job_id,
		];

		$_REQUEST = $_POST;

		$page = new Import_Page( new Admin( Plugin::get_instance() ) );
		remove_all_actions( 'wp_ajax_pkiw_cancel_import' );
		add_action( 'wp_ajax_pkiw_cancel_import', [ $page, 'ajax_cancel_import' ] );

		try {
			$this->_handleAjax( 'pkiw_cancel_import' );
		} catch ( \WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		return json_decode( $this->_last_response, true );
	}

	/**
	 * Read the stored job's status.
	 */
	private function job_status(): string {
		return get_option( self::OPTION )['status'];
	}
}
