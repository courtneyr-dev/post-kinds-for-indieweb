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

		if ( 1 === preg_match( '/^done:(\d+)$/', $stored, $done ) ) {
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
			[ 'option_value' => 'done:' . $post_id ],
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
}
