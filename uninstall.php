<?php
/**
 * Uninstall handler.
 *
 * Cleans up plugin data when the plugin is deleted via the WordPress admin.
 *
 * @package PKIW
 * @since 1.3.0
 */

// Abort if not called by WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove what the plugin stored on the current site.
 */
$pkiw_for_indieweb_clean_site = static function (): void {
	global $wpdb;

	// Core options.
	delete_option( 'pkiw_settings' );
	delete_option( 'pkiw_api_credentials' );
	delete_option( 'pkiw_api_cache_version' );
	delete_option( 'pkiw_webhook_settings' );
	delete_option( 'pkiw_flush_rewrite' );
	delete_option( 'pkiw_rewrite_version' );
	delete_option( 'pkiw_terms_created' );
	delete_option( 'pkiw_terms_version' );
	delete_option( 'pkiw_active_imports' );
	delete_option( 'pkiw_import_history' );
	delete_option( 'pkiw_last_sync' );
	delete_option( 'pkiw_public_eligibility_recount' );
	delete_option( 'pkiw_public_eligibility_recount_lock' );
	delete_option( 'pkiw_webhook_secret' );
	delete_option( 'pkiw_webhook_token_plex' );
	delete_option( 'pkiw_webhook_token_jellyfin' );
	delete_option( 'pkiw_webhook_log' );
	delete_option( 'pkiw_pending_scrobbles' );
	delete_option( 'pkiw_owntracks_last_location' );
	delete_option( 'pkiw_atmosphere' );
	delete_option( 'pkiw_title_slug_pass' );
	delete_option( 'pkiw_title_slug_pass_cursor' );
	delete_option( 'pkiw_title_slug_pass_lock' );
	delete_option( 'pkiw_write_once_prune_cursor' );

	// OAuth tokens for each service.
	$pkiw_for_indieweb_oauth_services = [ 'trakt', 'simkl', 'foursquare', 'untappd' ];
	foreach ( $pkiw_for_indieweb_oauth_services as $pkiw_for_indieweb_service ) {
		delete_option( 'pkiw_' . $pkiw_for_indieweb_service . '_access_token' );
		delete_option( 'pkiw_' . $pkiw_for_indieweb_service . '_refresh_token' );
		delete_option( 'pkiw_' . $pkiw_for_indieweb_service . '_token_expires' );
	}

	// Legacy individual API key options.
	$pkiw_for_indieweb_legacy_keys = [
		'tmdb_api_key',
		'trakt_client_id',
		'trakt_client_secret',
		'lastfm_api_key',
		'lastfm_api_secret',
		'listenbrainz_token',
		'simkl_client_id',
		'foursquare_client_id',
		'foursquare_client_secret',
		'hardcover_api_key',
		'podcastindex_api_key',
		'podcastindex_api_secret',
		'google_books_api_key',
	];
	foreach ( $pkiw_for_indieweb_legacy_keys as $pkiw_for_indieweb_key ) {
		delete_option( 'pkiw_' . $pkiw_for_indieweb_key );
	}

	// Clean up transients, write-once idempotency rows and import jobs.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_pkiw_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_pkiw_' ) . '%',
			$wpdb->esc_like( 'pkiw_once_' ) . '%',
			$wpdb->esc_like( 'pkiw_import_job_' ) . '%',
			$wpdb->esc_like( 'pkiw_import_end_' ) . '%'
		)
	);

	// Pre-1.0.0 development builds stored options under the old
	// `post_kinds_*` prefixes; remove any stragglers plus their transients.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'post_kinds_' ) . '%',
			'_transient_post_kinds_%',
			'_transient_timeout_post_kinds_%'
		)
	);
	delete_option( 'pkiw_prefix_migrated' );
	delete_option( 'pkiw_activated' );

	// Everything else stored under the plugin's prefix, so a new option can't be
	// left behind. delete_option() also clears the options cache.
	$pkiw_for_indieweb_options = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'pkiw_' ) . '%' )
	);
	foreach ( $pkiw_for_indieweb_options as $pkiw_for_indieweb_option ) {
		delete_option( $pkiw_for_indieweb_option );
	}

	// WordPress stores this for the plugin's `kind` taxonomy.
	delete_option( 'default_term_kind' );

	// Unschedule cron events.
	wp_clear_scheduled_hook( 'pkiw_process_import' );
	wp_clear_scheduled_hook( 'pkiw_scheduled_sync' );
	wp_clear_scheduled_hook( 'pkiw_public_eligibility_recount' );
	wp_clear_scheduled_hook( 'pkiw_prune_write_once' );

	// And the rest, including events queued with arguments, such as an import's
	// job ID. wp_clear_scheduled_hook() leaves those.
	foreach ( _get_cron_array() as $pkiw_for_indieweb_tasks ) {
		foreach ( array_keys( $pkiw_for_indieweb_tasks ) as $pkiw_for_indieweb_hook ) {
			if ( str_starts_with( (string) $pkiw_for_indieweb_hook, 'pkiw_' ) ) {
				wp_unschedule_hook( $pkiw_for_indieweb_hook );
			}
		}
	}
};

if ( is_multisite() ) {
	// Deleting the plugin removes it from every site, and each site has its
	// own options and tasks.
	$pkiw_for_indieweb_sites = get_sites(
		[
			'fields' => 'ids',
			'number' => 0,
		]
	);
	foreach ( $pkiw_for_indieweb_sites as $pkiw_for_indieweb_site ) {
		switch_to_blog( $pkiw_for_indieweb_site );
		$pkiw_for_indieweb_clean_site();
		restore_current_blog();
	}
} else {
	$pkiw_for_indieweb_clean_site();
}
