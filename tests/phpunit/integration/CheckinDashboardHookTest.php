<?php
/**
 * The Check-ins screen loads its scripts on the hook WordPress gives it.
 *
 * The dashboard compared the screen hook against the literal
 * 'pkiw_page_post-kinds-indieweb-checkins'. WordPress builds that prefix from
 * the parent menu title, "Reactions", so the real hook is
 * 'reactions_page_post-kinds-indieweb-checkins' and nothing ever loaded. The
 * prefix also follows the translated title.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Admin\Admin;
use PKIW\Plugin;

/**
 * @group integration
 */
final class CheckinDashboardHookTest extends WP_UnitTestCase {

	/**
	 * Script and style registries in place before each test.
	 *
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
	 * Build the admin, register its menu, and return the dashboard's hook.
	 */
	private function registered_hook(): string {
		$admin = new Admin( Plugin::get_instance() );
		$admin->init();
		$admin->register_menu();

		$hook = (string) $admin->get_page_hook( 'checkin_dashboard' );
		$this->assertNotSame( '', $hook, 'The Check-ins submenu registered.' );

		return $hook;
	}

	/**
	 * Fire admin_enqueue_scripts the way wp-admin does: screen first.
	 */
	private function enqueue_for( string $hook ): void {
		set_current_screen( $hook );
		do_action( 'admin_enqueue_scripts', $hook );
	}

	public function test_assets_load_on_the_registered_checkins_screen(): void {
		$hook = $this->registered_hook();
		$this->assertSame( 'reactions_page_post-kinds-indieweb-checkins', $hook );

		$this->enqueue_for( $hook );

		$this->assertTrue( wp_script_is( 'pkiw-checkin-dashboard', 'enqueued' ), 'Dashboard script enqueued.' );
		$this->assertTrue( wp_script_is( 'leaflet', 'enqueued' ), 'Leaflet enqueued.' );
	}

	public function test_assets_follow_a_translated_menu_title(): void {
		add_filter(
			'gettext',
			static fn( $translation, $text ) => 'Reactions' === $text ? 'Antworten' : $translation,
			10,
			2
		);

		$hook = $this->registered_hook();
		$this->assertSame( 'antworten_page_post-kinds-indieweb-checkins', $hook );

		$this->enqueue_for( $hook );

		$this->assertTrue( wp_script_is( 'pkiw-checkin-dashboard', 'enqueued' ) );
	}

	public function test_assets_stay_off_other_screens(): void {
		$this->registered_hook();

		$this->enqueue_for( 'pkiw_page_post-kinds-indieweb-checkins' );
		$this->enqueue_for( 'reactions_page_post-kinds-indieweb-import' );

		$this->assertFalse( wp_script_is( 'pkiw-checkin-dashboard', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'leaflet', 'enqueued' ) );
	}
}
