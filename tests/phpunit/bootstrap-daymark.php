<?php
/**
 * PHPUnit bootstrap for the Daymark Mark suite.
 *
 * Loads Daymark before this plugin, in WordPress's alphabetical plugin
 * order, from the checkout named by PKIW_TESTS_DAYMARK_FILE. A missing
 * checkout stops the run instead of skipping it.
 *
 * @package PKIW
 */

$_pkiw_daymark_file = getenv( 'PKIW_TESTS_DAYMARK_FILE' );

if ( ! $_pkiw_daymark_file || ! file_exists( $_pkiw_daymark_file ) ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo "PKIW_TESTS_DAYMARK_FILE must point to a Daymark checkout's daymark.php.\n";
	exit( 1 );
}

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

$_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( file_exists( dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills/' );
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo "Could not find $_tests_dir/includes/functions.php. Please run bin/install-wp-tests.sh first.\n";
	exit( 1 );
}

require_once $_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $_pkiw_daymark_file ) {
		require $_pkiw_daymark_file;
		require dirname( __DIR__, 2 ) . '/post-kinds-for-indieweb-in-block-themes.php';
	}
);

require $_tests_dir . '/includes/bootstrap.php';
