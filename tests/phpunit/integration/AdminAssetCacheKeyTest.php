<?php
/**
 * Changed admin assets get a cache key from their content.
 *
 * Admin and Check-ins dashboard assets were enqueued with only
 * PKIW_VERSION, so a site that updated the PHP and markup kept serving the
 * old cached script under the same URL. The old admin.js opens the new
 * <dialog> with jQuery .show(), which never enters the modal state.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Admin\Admin;
use PKIW\Plugin;

/**
 * @group integration
 */
final class AdminAssetCacheKeyTest extends WP_UnitTestCase {

	/**
	 * @var array{scripts: WP_Scripts|null, styles: WP_Styles|null}
	 */
	private array $registries;

	public function set_up(): void {
		parent::set_up();
		$this->registries = [
			'scripts' => $GLOBALS['wp_scripts'] ?? null,
			'styles'  => $GLOBALS['wp_styles'] ?? null,
		];
		$GLOBALS['wp_scripts'] = new WP_Scripts();
		$GLOBALS['wp_styles']  = new WP_Styles();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	public function tear_down(): void {
		$GLOBALS['wp_scripts'] = $this->registries['scripts'];
		$GLOBALS['wp_styles']  = $this->registries['styles'];
		unset( $GLOBALS['admin_page_hooks']['post-kinds-for-indieweb-in-block-themes'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Load every plugin screen's assets and return the queued versions.
	 *
	 * @return array<string, string|false> Handle => version.
	 */
	private function enqueued_versions(): array {
		$admin = new Admin( Plugin::get_instance() );
		$admin->init();
		$admin->register_menu();
		foreach ( [ 'import', 'checkin_dashboard' ] as $page ) {
			$hook = (string) $admin->get_page_hook( $page );
			set_current_screen( $hook );
			do_action( 'admin_enqueue_scripts', $hook );
		}
		return [
			'admin.css'             => wp_styles()->registered['pkiw-admin']->ver ?? false,
			'admin.js'              => wp_scripts()->registered['pkiw-admin']->ver ?? false,
			'checkin-dashboard.css' => wp_styles()->registered['pkiw-checkin-dashboard']->ver ?? false,
			'checkin-dashboard.js'  => wp_scripts()->registered['pkiw-checkin-dashboard']->ver ?? false,
		];
	}

	public function test_changed_assets_carry_a_content_hash(): void {
		$files = [
			'admin.css'             => 'admin/css/admin.css',
			'admin.js'              => 'admin/js/admin.js',
			'checkin-dashboard.css' => 'assets/css/checkin-dashboard.css',
			'checkin-dashboard.js'  => 'assets/js/checkin-dashboard.js',
		];
		foreach ( $this->enqueued_versions() as $asset => $version ) {
			$this->assertIsString( $version, "{$asset} is enqueued" );
			$hash = substr( (string) md5_file( PKIW_PATH . $files[ $asset ] ), 0, 8 );
			$this->assertSame( PKIW_VERSION . '-' . $hash, $version, $asset );
		}
	}
}
