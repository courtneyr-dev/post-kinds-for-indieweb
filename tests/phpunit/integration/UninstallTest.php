<?php
/**
 * Uninstalling removes the plugin's options and scheduled tasks.
 *
 * @package PKIW
 */

declare(strict_types=1);

namespace PKIW\Tests\Integration;

use WP_UnitTestCase;

/**
 * Runs uninstall.php against a site that has used every feature.
 */
final class UninstallTest extends WP_UnitTestCase {

	/**
	 * Tasks the plugin schedules, with the arguments they carry.
	 */
	private const TASKS = [
		'pkiw_card_meta_backfill'         => [],
		'pkiw_otd_midnight'               => [],
		'pkiw_process_import'             => [ 'job-1', 'trakt_movies' ],
		'pkiw_prune_write_once'           => [],
		'pkiw_public_eligibility_recount' => [],
		'pkiw_resolve_standard_site'      => [ 7 ],
		'pkiw_retry_featured_artwork'     => [ 7 ],
		'pkiw_scheduled_sync'             => [],
		'pkiw_trakt_token_refresh'        => [],
	];

	/**
	 * Options the plugin stores: two that uninstall.php names, then others.
	 */
	private const OPTIONS = [
		'pkiw_api_credentials',
		'pkiw_webhook_token_plex',
		'default_term_kind',
		'pkiw_artwork_retry_lock_7',
		'pkiw_card_meta_backfill',
		'pkiw_card_meta_backfill_cursor',
		'pkiw_daymark_marks',
		'pkiw_enable_ai',
		'pkiw_kind_descriptions_revision',
		'pkiw_plex_token_purge_version',
		'pkiw_trakt_reauth_required',
		'pkiw_trakt_refresh_lock',
		'pkiw_webhook_token_listenbrainz',
	];

	/**
	 * Everything the plugin stored for itself is gone. Posts, and what other
	 * plugins stored, stay.
	 */
	public function test_uninstall_leaves_no_options_or_tasks(): void {
		$post_id = $this->use_every_feature();

		$this->uninstall();

		$this->assert_clean( $post_id );
	}

	/**
	 * On a network, every site is cleaned, not only the one that ran the
	 * uninstall.
	 *
	 * @group ms-required
	 */
	public function test_uninstall_cleans_every_site_on_a_network(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Set WP_MULTISITE=1 to run this test.' );
		}

		$here  = get_current_blog_id();
		$sites = [ $here, ...self::factory()->blog->create_many( 2 ) ];
		$posts = [];
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			$posts[ $site ] = $this->use_every_feature();
			restore_current_blog();
		}

		$this->uninstall();

		$this->assertSame( $here, get_current_blog_id() );
		$this->assertFalse( ms_is_switched() );
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			$this->assert_clean( $posts[ $site ], "Site $site: " );
			restore_current_blog();
		}
	}

	/**
	 * Store every option and queue every task on the current site, along with
	 * a post and another plugin's data.
	 *
	 * @return int Post ID.
	 */
	private function use_every_feature(): int {
		foreach ( self::OPTIONS as $option ) {
			update_option( $option, 'x' );
		}

		foreach ( self::TASKS as $hook => $args ) {
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, $hook, $args );
		}

		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, '_pkiw_cite_name', 'A title' );
		update_option( 'pkiwi_fruit', 'x' );
		wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'pkiwi_ripen' );

		return $post_id;
	}

	/**
	 * Run the plugin's uninstaller.
	 */
	private function uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'post-kinds-for-indieweb-in-block-themes' );
		}

		require dirname( __DIR__, 3 ) . '/uninstall.php';
	}

	/**
	 * Check that the current site has only the post and the other plugin's data.
	 *
	 * @param int    $post_id Post that stays.
	 * @param string $where   Start of each failure message.
	 */
	private function assert_clean( int $post_id, string $where = '' ): void {
		$this->assertSame( [], $this->stored_options(), $where . 'Options left behind.' );
		$this->assertSame( [], $this->queued_tasks(), $where . 'Tasks left behind.' );

		foreach ( self::OPTIONS as $option ) {
			$this->assertFalse( get_option( $option ), "$where$option is still in the options cache." );
		}

		$this->assertSame( 'A title', get_post_meta( $post_id, '_pkiw_cite_name', true ) );
		$this->assertSame( 'x', get_option( 'pkiwi_fruit' ) );
		$this->assertNotFalse( wp_next_scheduled( 'pkiwi_ripen' ) );
	}

	/**
	 * Names of the plugin's options in the database.
	 *
	 * @return string[]
	 */
	private function stored_options(): array {
		global $wpdb;

		return $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name = 'default_term_kind' ORDER BY option_name",
				$wpdb->esc_like( 'pkiw_' ) . '%'
			)
		);
	}

	/**
	 * Names of the plugin's queued tasks.
	 *
	 * @return string[]
	 */
	private function queued_tasks(): array {
		$hooks = array_unique( array_merge( ...array_map( 'array_keys', array_values( _get_cron_array() ) ) ) );
		sort( $hooks );

		return array_values( array_filter( $hooks, static fn( string $hook ): bool => str_starts_with( $hook, 'pkiw_' ) ) );
	}
}
