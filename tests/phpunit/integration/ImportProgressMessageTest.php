<?php
/**
 * What the Import screen says after the first batch of a slow import.
 *
 * @package PKIW
 */

namespace PKIW\Tests\Integration;

use PKIW\Admin\Import_Page;
use PKIW\APIs\API_Base;
use PKIW\Tests\ApiTestCase;
use ReflectionProperty;

/**
 * Readwise imports finish in the background, so the first answer reports progress.
 */
final class ImportProgressMessageTest extends ApiTestCase {

	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		update_option( 'pkiw_api_credentials', [ 'readwise' => [ 'access_token' => 'fake' ] ] );

		// No highlights, so a run makes one request and never waits for Readwise's rate limit.
		$books = $this->load_fixture( 'readwise/books.json' );
		$book  = array_merge( $books['results'][0], [ 'num_highlights' => 0 ] );

		$books['results'] = [
			array_merge( $book, [ 'id' => 1, 'title' => 'First Book' ] ),
			array_merge( $book, [ 'id' => 2, 'title' => 'Second Book' ] ),
		];
		$this->mock_http_response( 'readwise.io/api/v2/books/', $books );
		$this->mock_http_response( 'wp-cron.php', [] );
	}

	public function tear_down(): void {
		$_POST    = [];
		$_REQUEST = [];
		parent::tear_down();
	}

	public function test_the_message_counts_what_the_first_batch_did(): void {
		$existing = self::factory()->post->create( [ 'post_status' => 'draft', 'post_title' => 'Read First Book' ] );
		update_post_meta( $existing, '_pkiw_cite_name', 'First Book' );

		$this->assertSame( 'Import progress: 1 imported, 1 skipped. More items processing in background.', $this->start_import() );
		$this->assertSame( 'Import progress: 2 skipped. More items processing in background.', $this->start_import() );
	}

	/**
	 * Start a Readwise books import from the Import screen.
	 *
	 * @return string Message the screen shows.
	 */
	private function start_import(): string {
		( new ReflectionProperty( API_Base::class, 'last_request_times' ) )->setValue( null, [] );
		$_POST    = [
			'nonce'   => wp_create_nonce( 'pkiw_admin' ),
			'source'  => 'readwise_books',
			'options' => [ 'skip_existing' => '1', 'create_posts' => '1' ],
		];
		$_REQUEST = $_POST;

		// A real request ends at the first die. Here the handler catches what die throws and
		// answers again, so keep only what was sent by then.
		$sent = null;
		$die  = static function () use ( &$sent ): callable {
			return static function () use ( &$sent ): void {
				$sent ??= (string) ob_get_contents();
				throw new \WPDieException();
			};
		};
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $die );
		ob_start();
		try {
			( new Import_Page() )->ajax_start_import();
		} catch ( \WPDieException $e ) {
			unset( $e );
		} finally {
			ob_end_clean();
			remove_filter( 'wp_doing_ajax', '__return_true' );
			remove_filter( 'wp_die_ajax_handler', $die );
		}

		$answer = json_decode( (string) $sent, true );
		$this->assertTrue( $answer['success'] ?? false, (string) $sent );

		return $answer['data']['message'];
	}
}
