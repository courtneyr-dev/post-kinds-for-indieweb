<?php
/**
 * PHPUnit bootstrap for the Games Collector contract test (CONTRACT §3, D5).
 *
 * Loads the pinned Games Collector 2.0.0 release, unpacked from the zip CI
 * downloads and checks, before this plugin, in WordPress's alphabetical
 * plugin order. PKIW_TESTS_GC_FILE names its plugin.php. A missing
 * release stops the run instead of skipping it.
 *
 * Two Games Collector 2.0.0 quirks shape the setup:
 * - Its loader fatals when Extended CPTs sits only in a root vendor
 *   folder, so the run stops unless the release's own bundled copy is
 *   present.
 * - Activating it publishes a "Games" page, so the plugin loads without
 *   activation and its activation hook never runs.
 *
 * @package PKIW
 */

$_pkiw_gc_file = getenv( 'PKIW_TESTS_GC_FILE' );

if ( ! $_pkiw_gc_file || ! file_exists( $_pkiw_gc_file ) ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo "PKIW_TESTS_GC_FILE must point to the Games Collector 2.0.0 release's plugin.php.\n";
	exit( 1 );
}

if ( ! file_exists( dirname( $_pkiw_gc_file ) . '/vendor/johnbillion/extended-cpts/extended-cpts.php' ) ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo "The Games Collector release must carry its own vendor/johnbillion/extended-cpts.\n";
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
	static function () use ( $_pkiw_gc_file ) {
		require $_pkiw_gc_file;
		require dirname( __DIR__, 2 ) . '/post-kinds-for-indieweb-in-block-themes.php';
	}
);

require $_tests_dir . '/includes/bootstrap.php';
