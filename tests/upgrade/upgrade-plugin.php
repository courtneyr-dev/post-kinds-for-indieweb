<?php
/**
 * Replace the installed plugin the way the Plugins screen and automatic updates do.
 *
 * Usage: wp eval-file tests/upgrade/upgrade-plugin.php <plugin-file> <new.zip>
 *
 * @package PKIW
 */

require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

[ $pkiw_file, $pkiw_zip ] = $args;

$pkiw_marker = WP_PLUGIN_DIR . '/' . dirname( $pkiw_file ) . '/previous-release';
touch( $pkiw_marker ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Proves the folder was replaced.

set_site_transient(
	'update_plugins',
	(object) [
		'last_checked' => time(),
		'response'     => [
			$pkiw_file => (object) [
				'slug'        => dirname( $pkiw_file ),
				'plugin'      => $pkiw_file,
				'new_version' => 'next',
				'package'     => $pkiw_zip,
			],
		],
	]
);

$pkiw_skin   = new Automatic_Upgrader_Skin();
$pkiw_result = ( new Plugin_Upgrader( $pkiw_skin ) )->bulk_upgrade( [ $pkiw_file ] );
clearstatcache();

if ( ! is_array( $pkiw_result[ $pkiw_file ] ?? null ) || file_exists( $pkiw_marker ) || ! is_plugin_active( $pkiw_file ) ) {
	WP_CLI::error( "The upgrade didn't finish: " . implode( ' ', $pkiw_skin->get_upgrade_messages() ) );
}

WP_CLI::log( 'Upgraded, and still active.' );
