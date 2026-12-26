<?php
/**
 * PHPStan stubs for symbols PHPStan cannot otherwise resolve.
 *
 * Three categories live here:
 *
 * 1. Plugin classes excluded from analysis in phpstan.neon's excludePaths
 *    (memory-exhaustion guard). Code outside those classes still calls
 *    them (`new REST_API()`, `REST_API::REST_NAMESPACE`, etc.) so we declare
 *    no-body stubs; PHPStan picks them up via `scanFiles`.
 *
 * 2. Plugin-defined constants from `post-kinds-for-indieweb-in-block-themes.php`. PHPStan
 *    sees the `define()` calls but doesn't always resolve their values
 *    through `plugin_dir_url(__FILE__)`-style dynamic expressions, so we
 *    re-declare them with literal placeholder values here.
 *
 * 3. WP_CLI's static API. WP-CLI isn't a composer dependency; the
 *    classes only exist when commands are run under `wp` CLI. PHPStan
 *    can't infer their signatures otherwise.
 *
 * 4. `External_APIs` — a runtime-optional component the plugin
 *    instantiates only when `class_exists()` succeeds. PHPStan doesn't
 *    track that class-existence guard, so we stub the class here.
 *
 * @phpstan-ignore-file
 */

// 1. Excluded plugin classes — only the methods/constants other code calls.
namespace PKIW {
	class REST_API {
		public const REST_NAMESPACE = 'post-kinds-indieweb/v1';
		public function __construct() {}
	}

	class Import_Manager {
		public function __construct() {}
		/**
		 * @param array<string, mixed> $options Import options.
		 * @return array<string, mixed>
		 */
		public function start_import( string $source, array $options = [] ): array {
			return [];
		}
		/**
		 * @return array<string, mixed>|null
		 */
		public function get_status( string $job_id ): ?array {
			return null;
		}
		public function process_import_batch( string $job_id, string $source ): void {}
		/**
		 * @return array<string, mixed>
		 */
		public function resync_metadata( string $source ): array {
			return [];
		}
		public function cancel_import( string $job_id ): bool {
			return true;
		}
		/**
		 * @return array{0: int, 1: string}
		 */
		public static function resolve_author_for_post_type( string $post_type ): array {
			return [ 0, '' ];
		}
	}

	class External_APIs {
		public function __construct() {}
	}
}

namespace PKIW\Admin {
	class Settings_Page {
		public function __construct( Admin $admin ) {}
		public function init(): void {}
	}

	class API_Settings {
		/**
		 * @param mixed $admin Optional admin context the real implementation accepts.
		 */
		public function __construct( $admin = null ) {}
		public function init(): void {}
	}
}

// 2. Plugin-defined constants (mirror of post-kinds-for-indieweb-in-block-themes.php).
namespace {
	if ( ! defined( 'PKIW_VERSION' ) ) {
		define( 'PKIW_VERSION', '1.0.1' );
	}
	if ( ! defined( 'PKIW_PATH' ) ) {
		define( 'PKIW_PATH', '' );
	}
	if ( ! defined( 'PKIW_URL' ) ) {
		define( 'PKIW_URL', '' );
	}
	if ( ! defined( 'PKIW_BASENAME' ) ) {
		define( 'PKIW_BASENAME', '' );
	}
	if ( ! defined( 'PKIW_PLUGIN_FILE' ) ) {
		define( 'PKIW_PLUGIN_FILE', '' );
	}
	if ( ! defined( 'PKIW_PLUGIN_URL' ) ) {
		define( 'PKIW_PLUGIN_URL', '' );
	}
	if ( ! defined( 'PKIW_MIN_PHP' ) ) {
		define( 'PKIW_MIN_PHP', '8.2' );
	}
	if ( ! defined( 'PKIW_MIN_WP' ) ) {
		define( 'PKIW_MIN_WP', '7.0' );
	}

	// 3. WP_CLI static API. Only the methods this plugin actually calls.
	if ( ! class_exists( 'WP_CLI' ) ) {
		class WP_CLI {
			public static function log( string $message ): void {}
			public static function error( string $message, $exit = true ): void {}
			public static function success( string $message ): void {}
			public static function warning( string $message ): void {}
			public static function colorize( string $message ): string {
				return $message;
			}
			public static function add_command( string $name, $callable, array $args = [] ): bool {
				return true;
			}
		}
	}
}

// 5. Calendar plugin functions (The Events Calendar, My Calendar). Both
// plugins are optional; the integrations only call these behind
// function_exists() guards, which PHPStan doesn't resolve to signatures.
namespace {
	if ( ! function_exists( 'tribe_get_start_date' ) ) {
		function tribe_get_start_date( $event = null, bool $display_time = true, ?string $date_format = '' ) {
			return '';
		}
	}
	if ( ! function_exists( 'tribe_get_end_date' ) ) {
		function tribe_get_end_date( $event = null, bool $display_time = true, ?string $date_format = '' ) {
			return '';
		}
	}
	if ( ! function_exists( 'tribe_get_venue' ) ) {
		function tribe_get_venue( $post_id = null ): string {
			return '';
		}
	}
	if ( ! class_exists( 'WPRM_Recipe' ) ) {
		class WPRM_Recipe {
			public function name(): string {
				return '';
			}
			/** @return mixed */
			public function servings() {}
			public function servings_unit(): string {
				return '';
			}
			/** @return mixed */
			public function prep_time() {}
			/** @return mixed */
			public function cook_time() {}
			/** @return mixed */
			public function total_time() {}
			/** @return mixed */
			public function image_id() {}
		}
	}
	if ( ! class_exists( 'WPRM_Recipe_Manager' ) ) {
		class WPRM_Recipe_Manager {
			/**
			 * @param mixed $post_or_recipe_id Recipe ID or post.
			 * @return WPRM_Recipe|false
			 */
			public static function get_recipe( $post_or_recipe_id, int $public_post_id = 0 ) {
				return false;
			}
		}
	}
	if ( ! function_exists( 'mc_get_event_core' ) ) {
		function mc_get_event_core( $id ) {
			return false;
		}
	}
	if ( ! function_exists( 'mc_get_event' ) ) {
		function mc_get_event( $id ) {
			return false;
		}
	}
	if ( ! function_exists( 'mc_get_location' ) ) {
		function mc_get_location( $location_id ) {
			return false;
		}
	}
}
