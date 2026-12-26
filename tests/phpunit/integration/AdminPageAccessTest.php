<?php
/**
 * Which roles can open which plugin admin page.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Admin\Admin;
use PKIW\Plugin;

/**
 * Every page sits under a parent menu that needs manage_options, but three
 * need only edit_posts. WordPress 7.2 started recording refused submenu pages
 * in add_submenu_page(), so this asks core itself who gets in.
 *
 * @group integration
 */
final class AdminPageAccessTest extends WP_UnitTestCase {

	private const EDIT_POSTS_PAGES = [
		'post-kinds-indieweb-quick-post',
		'post-kinds-indieweb-syndication',
		'post-kinds-indieweb-checkins',
	];

	private const ADMIN_PAGES = [
		'post-kinds-for-indieweb-in-block-themes',
		'post-kinds-indieweb-apis',
		'post-kinds-indieweb-import',
		'post-kinds-indieweb-webhooks',
	];

	private const MENU_GLOBALS = [ 'menu', 'submenu', 'admin_page_hooks', '_registered_pages', '_parent_pages', '_wp_menu_nopriv', '_wp_submenu_nopriv', '_wp_nopriv_pages', '_wp_real_parent_file' ];

	/** @var array<string, mixed> */
	private array $saved = [];

	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		foreach ( array_merge( self::MENU_GLOBALS, [ 'pagenow', 'plugin_page', 'parent_file', 'typenow' ] ) as $name ) {
			$this->saved[ $name ] = $GLOBALS[ $name ] ?? null;
		}
	}

	public function tear_down(): void {
		foreach ( $this->saved as $name => $value ) {
			$GLOBALS[ $name ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores what set_up() saved.
		}
		parent::tear_down();
	}

	/**
	 * @return array<string, array{string, string[]}>
	 */
	public static function roles(): array {
		return [
			'administrator' => [ 'administrator', array_merge( self::ADMIN_PAGES, self::EDIT_POSTS_PAGES ) ],
			'editor'        => [ 'editor', self::EDIT_POSTS_PAGES ],
			'contributor'   => [ 'contributor', self::EDIT_POSTS_PAGES ],
			'subscriber'    => [ 'subscriber', [] ],
		];
	}

	/**
	 * @dataProvider roles
	 * @param string   $role    Role under test.
	 * @param string[] $allowed Page slugs the role may open.
	 */
	public function test_each_role_opens_only_its_pages( string $role, array $allowed ): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );
		foreach ( self::MENU_GLOBALS as $name ) {
			$GLOBALS[ $name ] = []; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Builds this role's menu from nothing.
		}
		$admin = new Admin( Plugin::get_instance() );
		$admin->init();
		$admin->register_menu();

		$opened = [];
		foreach ( array_merge( self::ADMIN_PAGES, self::EDIT_POSTS_PAGES ) as $slug ) {
			// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Stands in for a request to admin.php?page=slug.
			$GLOBALS['pagenow']     = 'admin.php';
			$GLOBALS['typenow']     = '';
			$GLOBALS['parent_file'] = '';
			$GLOBALS['plugin_page'] = $slug;
			// phpcs:enable
			if ( user_can_access_admin_page() ) {
				$opened[] = $slug;
			}
		}
		$this->assertSame( $allowed, $opened );
	}
}
