<?php
/**
 * Write-once keys: a confirmed action runs once per key, and a retry
 * returns the post the first run made.
 *
 * @package PKIW
 * @since   1.11.0
 */

namespace PKIW;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option-row keys for idempotent post creation (CONTRACT §1 rule 4).
 *
 * A key is one row in the options table. `INSERT IGNORE` on its unique
 * `option_name` lets exactly one caller claim it, the same lock pattern as
 * Featured_Artwork::acquire_retry_lock(). The claimer writes its post and
 * settles the key to that post's ID; every later claim returns the ID. A
 * key whose post was deleted can be claimed again, and a claim left
 * pending for 5 minutes is taken over. Rows bypass the options cache and
 * never autoload.
 *
 * @since 1.11.0
 */
final class Write_Once {

	/**
	 * Option name prefix.
	 *
	 * @since 1.11.0
	 * @var string
	 */
	private const PREFIX = 'pkiw_once_';

	/**
	 * Seconds after which a pending claim is taken over.
	 *
	 * @since 1.11.0
	 * @var int
	 */
	public const STALE_AFTER = 300;

	/**
	 * Seconds to retain a settled key before daily pruning removes it (30 days).
	 *
	 * @since 1.11.0
	 * @var int
	 */
	public const SETTLED_TTL = 2592000;

	/**
	 * WP-Cron hook that prunes expired write-once rows.
	 *
	 * @since 1.11.0
	 * @var string
	 */
	public const PRUNE_HOOK = 'pkiw_prune_write_once';

	/**
	 * Option storing the rolling `option_name` cursor between prune runs.
	 *
	 * Deliberately does not start with `pkiw_once_` so the prune query never
	 * scans or deletes its own cursor.
	 *
	 * @since 1.11.0
	 * @var string
	 */
	public const CURSOR_OPTION = 'pkiw_write_once_prune_cursor';

	/**
	 * Register daily pruning hooks and deactivation cleanup.
	 *
	 * @since 1.11.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::PRUNE_HOOK, [ self::class, 'run_scheduled_prune' ], 10, 0 );
		add_action( 'admin_init', [ self::class, 'ensure_scheduled' ], 10, 0 );
	}

	/**
	 * Schedule the daily pruning event if it isn't already scheduled.
	 *
	 * @since 1.11.0
	 *
	 * @return void
	 */
	public static function ensure_scheduled(): void {
		if ( ! wp_next_scheduled( self::PRUNE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PRUNE_HOOK );
		}
	}

	/**
	 * Clear the daily pruning event.
	 *
	 * @since 1.11.0
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::PRUNE_HOOK );
	}

	/**
	 * Cron callback for bounded write-once row pruning.
	 *
	 * @since 1.11.0
	 *
	 * @return void
	 */
	public static function run_scheduled_prune(): void {
		self::prune();
	}

	/**
	 * The option row holding a key.
	 *
	 * @since 1.11.0
	 *
	 * @param string $key Key.
	 * @return string Option name.
	 */
	public static function option_name( string $key ): string {
		return self::PREFIX . md5( $key );
	}

	/**
	 * Claim a key.
	 *
	 * @since 1.11.0
	 *
	 * @param string              $key    Key.
	 * @param callable(int): bool $exists Whether a settled post still exists.
	 * @return int|string|null The settled post ID, a token when this caller
	 *                         claimed the key, or null while another caller holds it.
	 */
	public static function claim( string $key, callable $exists ) {
		global $wpdb;

		$name  = self::option_name( $key );
		$token = 'pending:' . time() . ':' . wp_generate_password( 12, false );
		$rows  = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- INSERT IGNORE on option_name is the atomic claim.
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
				$name,
				$token
			)
		);
		if ( 1 === $rows ) {
			return $token;
		}

		$stored = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Keys bypass the options cache.
			$wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name )
		);
		if ( ! is_string( $stored ) ) {
			return null;
		}

		if ( 1 === preg_match( '/^done:(\d+)(?::(\d+))?$/', $stored, $done ) ) {
			$id = (int) $done[1];
			if ( $id > 0 && $exists( $id ) ) {
				return $id;
			}
		} elseif ( 1 === preg_match( '/^pending:(\d+):/', $stored, $pending ) && (int) $pending[1] >= time() - self::STALE_AFTER ) {
			return null;
		}

		$rows = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Comparing the stored value makes the takeover atomic.
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
				$token,
				$name,
				$stored
			)
		);

		return 1 === $rows ? $token : null;
	}

	/**
	 * Settle a claimed key to the post it made.
	 *
	 * @since 1.11.0
	 *
	 * @param string $key     Key.
	 * @param string $token   Token claim() returned.
	 * @param int    $post_id The post the action made.
	 * @return void
	 */
	public static function settle( string $key, string $token, int $post_id ): void {
		global $wpdb;

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Keys bypass the options cache.
			$wpdb->options,
			[ 'option_value' => 'done:' . $post_id . ':' . time() ],
			[
				'option_name'  => self::option_name( $key ),
				'option_value' => $token,
			],
			[ '%s' ],
			[ '%s', '%s' ]
		);
	}

	/**
	 * Release a claimed key that made nothing.
	 *
	 * @since 1.11.0
	 *
	 * @param string $key   Key.
	 * @param string $token Token claim() returned.
	 * @return void
	 */
	public static function release( string $key, string $token ): void {
		global $wpdb;

		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Keys bypass the options cache.
			$wpdb->options,
			[
				'option_name'  => self::option_name( $key ),
				'option_value' => $token,
			],
			[ '%s', '%s' ]
		);
	}

	/**
	 * Delete expired settled rows, stale pending claims, and orphaned legacy rows.
	 *
	 * Scans `pkiw_once_*` options in bounded `option_name` index order using a
	 * rolling cursor so live legacy rows never starve newer expired entries.
	 * Deletes use a compare-and-swap match on `option_value` so a concurrent
	 * claim takeover is never removed.
	 *
	 * @since 1.11.0
	 *
	 * @param int $older_than Settled row TTL in seconds. Defaults to 30 days.
	 * @param int $limit      Maximum rows to delete per run (1 to 500).
	 * @return int Number of deleted rows.
	 */
	public static function prune( int $older_than = self::SETTLED_TTL, int $limit = 100 ): int {
		global $wpdb;

		$older_than = max( 0, $older_than );
		$limit      = max( 1, min( 500, $limit ) );
		$like       = $wpdb->esc_like( self::PREFIX ) . '%';
		$now        = time();
		$deleted    = 0;
		$scanned    = 0;
		$cursor     = (string) get_option( self::CURSOR_OPTION, '' );
		$reached_end = false;

		while ( $deleted < $limit && $scanned < 2000 ) {
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Keys bypass the options cache; option_name has a unique index.
				$wpdb->prepare(
					"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name > %s AND option_name LIKE %s ORDER BY option_name ASC LIMIT 200",
					$cursor,
					$like
				)
			);
			if ( ! is_array( $rows ) || [] === $rows ) {
				$reached_end = true;
				break;
			}

			$legacy_ids = [];
			foreach ( $rows as $row ) {
				if ( 1 === preg_match( '/^done:(\d+)$/', (string) $row->option_value, $legacy ) && (int) $legacy[1] > 0 ) {
					$legacy_ids[] = (int) $legacy[1];
				}
			}
			if ( [] !== $legacy_ids ) {
				_prime_post_caches( array_values( array_unique( $legacy_ids ) ), false, false );
			}

			$hit_limit = false;
			foreach ( $rows as $row ) {
				$cursor = (string) $row->option_name;
				++$scanned;
				$value = (string) $row->option_value;

				$should_delete = false;
				if ( 1 === preg_match( '/^done:(\d+):(\d+)$/', $value, $done ) ) {
					$should_delete = (int) $done[1] <= 0 || (int) $done[2] <= $now - $older_than;
				} elseif ( 1 === preg_match( '/^done:(\d+)$/', $value, $legacy ) ) {
					$id            = (int) $legacy[1];
					$should_delete = $id <= 0 || ! ( get_post( $id ) instanceof \WP_Post );
				} elseif ( 1 === preg_match( '/^pending:(\d+):/', $value, $pending ) ) {
					$should_delete = (int) $pending[1] < $now - self::STALE_AFTER;
				}

				if ( ! $should_delete ) {
					continue;
				}

				$removed = $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-swap delete on exact stored value.
					$wpdb->options,
					[
						'option_name'  => $cursor,
						'option_value' => $value,
					],
					[ '%s', '%s' ]
				);
				if ( is_int( $removed ) && $removed > 0 ) {
					$deleted += $removed;
					if ( $deleted >= $limit ) {
						$hit_limit = true;
						break;
					}
				}
			}

			if ( $hit_limit ) {
				break;
			}

			if ( count( $rows ) < 200 ) {
				$reached_end = true;
				break;
			}
		}

		if ( $reached_end ) {
			delete_option( self::CURSOR_OPTION );
		} else {
			update_option( self::CURSOR_OPTION, $cursor, false );
		}

		return $deleted;
	}
}
