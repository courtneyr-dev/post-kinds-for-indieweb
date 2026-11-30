<?php
/**
 * The IndieBlocks warning and the "Settings saved successfully." notice stay
 * on the plugin's own screens.
 *
 * Both ran on every wp-admin screen, so core's General Settings showed two
 * success notices after a save and a warning about another plugin.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Admin\Admin;
use PKIW\Plugin;

/**
 * @group integration
 */
final class AdminNoticesScopeTest extends WP_UnitTestCase {

	private Admin $admin;

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		update_option( 'active_plugins', [] );
		$this->admin = new Admin( Plugin::get_instance() );
		$this->admin->init();
		$this->admin->register_menu();
		$_GET['settings-updated'] = 'true';
	}

	public function tear_down(): void {
		unset( $_GET['settings-updated'], $GLOBALS['admin_page_hooks']['post-kinds-for-indieweb-in-block-themes'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function notices_on( string $screen ): string {
		set_current_screen( $screen );
		ob_start();
		$this->admin->admin_notices();
		return (string) ob_get_clean();
	}

	public function test_core_general_settings_gets_neither_notice(): void {
		$html = $this->notices_on( 'options-general' );

		$this->assertStringNotContainsString( 'Settings saved successfully.', $html );
		$this->assertStringNotContainsString( 'requires IndieBlocks', $html );
	}

	public function test_another_plugins_screen_gets_neither_notice(): void {
		$html = $this->notices_on( 'settings_page_xfn-link-extension' );

		$this->assertStringNotContainsString( 'Settings saved successfully.', $html );
		$this->assertStringNotContainsString( 'requires IndieBlocks', $html );
	}

	public function test_plugin_screens_keep_both_notices(): void {
		foreach ( [ 'settings', 'apis', 'webhooks' ] as $page ) {
			$hook = (string) $this->admin->get_page_hook( $page );
			$this->assertNotSame( '', $hook, "The {$page} page registered." );

			$html = $this->notices_on( $hook );

			$this->assertStringContainsString( 'Settings saved successfully.', $html, $hook );
			$this->assertStringContainsString( 'requires IndieBlocks', $html, $hook );
		}
	}
}
