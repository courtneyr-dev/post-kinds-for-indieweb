<?php
/**
 * Write_Once TTL timestamps, bounded pruning, cron scheduling, and uninstall cleanup (SEC-05).
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Write_Once;

/**
 * Covers \PKIW\Write_Once::settle(), claim(), prune(), and cron/uninstall wiring.
 *
 * @group integration
 */
final class WriteOncePruneTest extends WP_UnitTestCase {

	public function tear_down(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", 'pkiw\_once\_%' ) );
		if ( defined( Write_Once::class . '::CURSOR_OPTION' ) ) {
			delete_option( Write_Once::CURSOR_OPTION );
		}
		if ( defined( Write_Once::class . '::PRUNE_HOOK' ) ) {
			wp_clear_scheduled_hook( Write_Once::PRUNE_HOOK );
		}
		parent::tear_down();
	}

	private function raw_option( string $key ): ?string {
		global $wpdb;
		$val = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
				Write_Once::option_name( $key )
			)
		);

		return is_string( $val ) ? $val : null;
	}

	private function put_raw_option( string $key, string $value ): void {
		global $wpdb;
		$wpdb->replace(
			$wpdb->options,
			[
				'option_name'  => Write_Once::option_name( $key ),
				'option_value' => $value,
				'autoload'     => 'off',
			],
			[ '%s', '%s', '%s' ]
		);
	}

	public function test_settle_stores_timestamp_and_claim_accepts_both_timestamped_and_legacy_rows(): void {
		$post_id = self::factory()->post->create();
		$key     = 'sec05|timestamped|' . $post_id;
		$exists  = static fn( int $id ): bool => get_post( $id ) instanceof WP_Post;

		$token = Write_Once::claim( $key, $exists );
		$this->assertIsString( $token );

		Write_Once::settle( $key, $token, $post_id );

		$stored = $this->raw_option( $key );
		$this->assertNotNull( $stored );
		$this->assertMatchesRegularExpression( '/^done:' . $post_id . ':\d+$/', $stored, 'Settled value must carry its Unix timestamp.' );
		$this->assertSame( $post_id, Write_Once::claim( $key, $exists ), 'Timestamped settled row returns its post ID on retry.' );

		// Legacy rows without a timestamp stay readable.
		$legacy_key = 'sec05|legacy|' . $post_id;
		$this->put_raw_option( $legacy_key, 'done:' . $post_id );
		$this->assertSame( $post_id, Write_Once::claim( $legacy_key, $exists ) );
	}

	public function test_prune_deletes_expired_stale_and_orphaned_rows_while_keeping_fresh_ones(): void {
		$live_post = self::factory()->post->create();
		$now       = time();

		$fresh_done   = 'sec05|fresh-done';
		$expired_done = 'sec05|expired-done';
		$fresh_pend   = 'sec05|fresh-pending';
		$stale_pend   = 'sec05|stale-pending';
		$orphan_leg   = 'sec05|orphan-legacy';
		$live_leg     = 'sec05|live-legacy';

		$this->put_raw_option( $fresh_done, 'done:' . $live_post . ':' . ( $now - DAY_IN_SECONDS ) );
		$this->put_raw_option( $expired_done, 'done:' . $live_post . ':' . ( $now - ( 31 * DAY_IN_SECONDS ) ) );
		$this->put_raw_option( $fresh_pend, 'pending:' . $now . ':abc123' );
		$this->put_raw_option( $stale_pend, 'pending:' . ( $now - Write_Once::STALE_AFTER - 60 ) . ':def456' );
		$this->put_raw_option( $orphan_leg, 'done:99999999' );
		$this->put_raw_option( $live_leg, 'done:' . $live_post );

		$deleted = Write_Once::prune();

		$this->assertSame( 3, $deleted );
		$this->assertNotNull( $this->raw_option( $fresh_done ) );
		$this->assertNull( $this->raw_option( $expired_done ) );
		$this->assertNotNull( $this->raw_option( $fresh_pend ) );
		$this->assertNull( $this->raw_option( $stale_pend ) );
		$this->assertNull( $this->raw_option( $orphan_leg ) );
		$this->assertNotNull( $this->raw_option( $live_leg ) );
	}

	public function test_cron_registration_and_uninstall_cleanup(): void {
		$this->assertSame( 'pkiw_prune_write_once', Write_Once::PRUNE_HOOK );
		$this->assertNotFalse( has_action( Write_Once::PRUNE_HOOK, [ Write_Once::class, 'run_scheduled_prune' ] ) );

		Write_Once::ensure_scheduled();
		$this->assertNotFalse( wp_next_scheduled( Write_Once::PRUNE_HOOK ) );

		Write_Once::unschedule();
		$this->assertFalse( wp_next_scheduled( Write_Once::PRUNE_HOOK ) );

		$uninstall = (string) file_get_contents( dirname( __DIR__, 3 ) . '/uninstall.php' );
		$this->assertStringContainsString( 'pkiw_once_', $uninstall );
		$this->assertStringContainsString( 'pkiw_prune_write_once', $uninstall );
		$this->assertStringContainsString( 'pkiw_write_once_prune_cursor', $uninstall );
	}

	public function test_prune_advances_rolling_cursor_across_limited_runs(): void {
		$post_id = self::factory()->post->create();
		$expired = 'done:' . $post_id . ':' . ( time() - ( 35 * DAY_IN_SECONDS ) );

		$this->put_raw_option( 'sec05|cursor-a', $expired );
		$this->put_raw_option( 'sec05|cursor-b', $expired );

		$this->assertSame( 1, Write_Once::prune( Write_Once::SETTLED_TTL, 1 ) );
		$this->assertNotSame( '', (string) get_option( Write_Once::CURSOR_OPTION, '' ), 'Partial run persists cursor.' );

		$this->assertSame( 1, Write_Once::prune( Write_Once::SETTLED_TTL, 1 ) );
		$this->assertSame( 0, Write_Once::prune( Write_Once::SETTLED_TTL, 10 ) );
		$this->assertFalse( get_option( Write_Once::CURSOR_OPTION ), 'Reaching EOF clears the cursor.' );
	}
}
