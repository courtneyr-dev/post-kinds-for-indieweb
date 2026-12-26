<?php
/**
 * On the new version, in a WP-Cron request: every task the previous release
 * queued is still queued, and something answers it.
 *
 * @package PKIW
 */

$pkiw_tasks = get_option( 'upgrade_test_tasks', [] );
$pkiw_lost  = [];

if ( [] === $pkiw_tasks ) {
	WP_CLI::error( 'The previous release queued nothing, so this proves nothing.' );
}

foreach ( $pkiw_tasks as $pkiw_task ) {
	$pkiw_event = wp_get_scheduled_event( $pkiw_task['hook'], $pkiw_task['args'] );

	if ( ! $pkiw_event ) {
		$pkiw_lost[] = $pkiw_task['hook'] . ' is no longer queued';
	} elseif ( $pkiw_event->schedule !== $pkiw_task['schedule'] ) {
		$pkiw_lost[] = $pkiw_task['hook'] . ' changed how often it runs';
	}

	if ( ! has_action( $pkiw_task['hook'] ) ) {
		$pkiw_lost[] = $pkiw_task['hook'] . ' has nothing to run it';
		continue;
	}

	// has_action() is happy with a method that doesn't exist.
	foreach ( array_merge( ...$GLOBALS['wp_filter'][ $pkiw_task['hook'] ]->callbacks ) as $pkiw_callback ) {
		if ( ! is_callable( $pkiw_callback['function'], false, $pkiw_name ) ) {
			$pkiw_lost[] = $pkiw_task['hook'] . " runs {$pkiw_name}, which can't be called";
		}
	}
}

if ( [] !== $pkiw_lost ) {
	WP_CLI::error( "Scheduled tasks didn't survive the upgrade:\n- " . implode( "\n- ", $pkiw_lost ) );
}

WP_CLI::success( count( $pkiw_tasks ) . ' scheduled tasks survived the upgrade.' );
