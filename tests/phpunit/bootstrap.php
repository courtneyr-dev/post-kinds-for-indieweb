<?php
/**
 * PHPUnit bootstrap file for Post Kinds for IndieWeb in Block Themes.
 *
 * @package PKIW
 */

// Composer autoloader.
require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

// WordPress tests directory.
$_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

// Polyfills path for PHPUnit compatibility.
if ( file_exists( dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills/' );
}

// Check if WordPress test suite is available.
if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo "Could not find $_tests_dir/includes/functions.php. Please run bin/install-wp-tests.sh first.\n";
	exit( 1 );
}

// Give access to tests_add_filter() function.
require_once $_tests_dir . '/includes/functions.php';

/**
 * Manually load the plugin being tested.
 */
function _manually_load_plugin() {
	require dirname( __DIR__, 2 ) . '/post-kinds-for-indieweb-in-block-themes.php';
}

// Load the ATmosphere plugin so the integration suite runs with both plugins
// active. Composer installs the oldest supported release, 2.1.0. Point
// PKIW_TESTS_ATMOSPHERE_FILE at another checkout's atmosphere.php to test
// that one, or set it to an empty string to run without ATmosphere.
// Registered before the plugin loader so ATmosphere's constants and helpers
// exist by the time this plugin's init runs, as in production.
$_pkiw_atmosphere_file = getenv( 'PKIW_TESTS_ATMOSPHERE_FILE' );
if ( false === $_pkiw_atmosphere_file ) {
	$_pkiw_atmosphere_file = dirname( __DIR__, 2 ) . '/vendor/automattic/wordpress-atmosphere/atmosphere.php';
}
if ( $_pkiw_atmosphere_file && file_exists( $_pkiw_atmosphere_file ) ) {
	tests_add_filter(
		'muplugins_loaded',
		static function () use ( $_pkiw_atmosphere_file ) {
			require $_pkiw_atmosphere_file;
		}
	);
}

// Optionally load the real Simple Location plugin for the weather adapter
// tests. Point PKIW_TESTS_SIMPLE_LOCATION_FILE at a checkout's
// simple-location.php. Without it, SimpleLocationWeatherTest loads
// tests/phpunit/fixtures/simple-location/weather-stub.php, which mirrors the
// Simple Location functions the adapter reads.
$_pkiw_simple_location_file = getenv( 'PKIW_TESTS_SIMPLE_LOCATION_FILE' );
if ( $_pkiw_simple_location_file && file_exists( $_pkiw_simple_location_file ) ) {
	tests_add_filter(
		'muplugins_loaded',
		static function () use ( $_pkiw_simple_location_file ) {
			require $_pkiw_simple_location_file;
		}
	);
}

// Optionally load the real Micropub plugin so MicropubUpdateKindTest can send
// requests through its endpoint. Point PKIW_TESTS_MICROPUB_FILE at the
// plugin's micropub.php; the test skips without it. The plugin starts only
// when the IndieAuth plugin's version constant exists, so the constant stands
// in for it.
$_pkiw_micropub_file = getenv( 'PKIW_TESTS_MICROPUB_FILE' );
if ( $_pkiw_micropub_file && file_exists( $_pkiw_micropub_file ) ) {
	tests_add_filter(
		'muplugins_loaded',
		static function () use ( $_pkiw_micropub_file ) {
			if ( ! defined( 'INDIEAUTH_PLUGIN_VERSION' ) ) {
				define( 'INDIEAUTH_PLUGIN_VERSION', 'test' );
			}
			require $_pkiw_micropub_file;
		}
	);
}

tests_add_filter( 'muplugins_loaded', '_manually_load_plugin' );

// Start up the WP testing environment.
require $_tests_dir . '/includes/bootstrap.php';

// Default the book-completion service to a no-op stub for the whole suite.
// Book_Completion_Controller::complete_on_save fires on every save_post that
// carries a read-card block, so without this any test that creates such a
// post (CardMetaSyncTest, MicropubContentBuilderTest, ...) would construct
// the real API clients and make live HTTP requests — non-deterministic CI.
// Priority 5 so individual tests that install their own stub at the default
// priority 10 (BookCompletionControllerTest) still win.
add_filter(
	'pkiw_book_completion_service',
	static function () {
		return new class() {
			/**
			 * Return the book unchanged — no lookups, no HTTP.
			 *
			 * @param array<string, string> $book Partial book data.
			 * @return array<string, string> The same data, untouched.
			 */
			public function complete( array $book ): array {
				return $book;
			}
		};
	},
	5
);
