<?php
/**
 * On the previous release: queue every kind of scheduled task, then record them.
 *
 * Run by bin/test-upgrade-tasks.sh. The plugin queues each task itself, so a
 * task that a later release renames still has its old name here.
 *
 * @package PKIW
 */

use PKIW\Featured_Artwork;
use PKIW\Import_Manager;
use PKIW\Plugin;
use PKIW\Trakt_Token_Refresher;

// Nothing in this test reaches another site. A failed download is also what queues an artwork retry.
add_filter( 'pre_http_request', static fn() => new WP_Error( 'http_request_failed', 'Blocked by the upgrade test.' ) );

wp_set_current_user( 1 );

// Loading the plugin has already queued the daily and one-time jobs. These need a setting or an action first.
update_option(
	'pkiw_settings',
	[
		'enable_background_sync' => true,
		'listen_auto_import'     => true,
	]
);
update_option( 'pkiw_api_credentials', [ 'trakt' => [ 'refresh_token' => 'upgrade-test' ] ] );
Plugin::get_instance()->get_scheduled_sync()->ensure_scheduled();
( new Trakt_Token_Refresher() )->ensure_scheduled();

$pkiw_import = ( new Import_Manager() )->start_import( 'listenbrainz', [ 'username' => 'upgrade-test' ] );
if ( empty( $pkiw_import['success'] ) ) {
	WP_CLI::error( 'Could not queue an import: ' . $pkiw_import['error'] );
}

$pkiw_post = wp_insert_post(
	[
		'post_title'  => 'Upgrade test',
		'post_status' => 'publish',
		'meta_input'  => [ '_pkiw_cite_url' => 'https://example.com/cited' ],
	]
);
wp_set_object_terms( $pkiw_post, 'watch', 'kind' );
Featured_Artwork::apply( $pkiw_post, 'https://image.tmdb.org/t/p/w500/upgrade-test.jpg' );

$pkiw_tasks = [];
foreach ( _get_cron_array() as $pkiw_events ) {
	foreach ( $pkiw_events as $pkiw_hook => $pkiw_queued ) {
		if ( str_starts_with( $pkiw_hook, 'pkiw_' ) ) {
			foreach ( $pkiw_queued as $pkiw_event ) {
				$pkiw_tasks[] = [
					'hook'     => $pkiw_hook,
					'args'     => $pkiw_event['args'],
					'schedule' => $pkiw_event['schedule'],
				];
			}
		}
	}
}

// Every task the latest release queues. After a release that adds or drops one, update this list.
$pkiw_expected = [
	'pkiw_card_meta_backfill',
	'pkiw_otd_midnight',
	'pkiw_process_import',
	'pkiw_prune_write_once',
	'pkiw_public_eligibility_recount',
	'pkiw_resolve_standard_site',
	'pkiw_retry_featured_artwork',
	'pkiw_scheduled_sync',
	'pkiw_trakt_token_refresh',
];
$pkiw_hooks    = array_column( $pkiw_tasks, 'hook' );
sort( $pkiw_hooks );

if ( $pkiw_expected !== $pkiw_hooks ) {
	WP_CLI::error(
		sprintf(
			"%s didn't queue the expected tasks.\n- missing: %s\n- unexpected: %s\n- queued: %s",
			PKIW_VERSION,
			implode( ', ', array_diff( $pkiw_expected, $pkiw_hooks ) ),
			implode( ', ', array_diff( $pkiw_hooks, $pkiw_expected ) ),
			implode( ', ', $pkiw_hooks )
		)
	);
}

update_option( 'upgrade_test_tasks', $pkiw_tasks, false );
WP_CLI::log( PKIW_VERSION . ' queued: ' . implode( ', ', array_column( $pkiw_tasks, 'hook' ) ) );
