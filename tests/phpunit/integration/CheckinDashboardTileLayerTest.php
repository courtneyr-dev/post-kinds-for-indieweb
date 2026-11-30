<?php
/**
 * The admin Check-ins screen draws its map from the filtered tile layer.
 *
 * Its script hard-coded https://{s}.tile.openstreetmap.org, so the
 * pkiw_map_tile_url and pkiw_map_tile_attribution filters reached the
 * archive map and the dashboard block but not this screen (issue 224).
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Admin\Admin;
use PKIW\Admin\Checkin_Dashboard;
use PKIW\Plugin;

/**
 * @group integration
 */
final class CheckinDashboardTileLayerTest extends WP_UnitTestCase {


	/**
	 * The registries the plugin filled at init, put back after each test so
	 * later tests still find its registered scripts and styles.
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
	}

	public function tear_down(): void {
		$GLOBALS['wp_scripts'] = $this->registries['scripts'];
		$GLOBALS['wp_styles']  = $this->registries['styles'];
		unset( $GLOBALS['admin_page_hooks']['post-kinds-for-indieweb-in-block-themes'] );
		parent::tear_down();
	}

	/**
	 * The object the screen's script reads, as localized for the page.
	 *
	 * @return array<string, mixed>
	 */
	private function localized(): array {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$admin = new Admin( Plugin::get_instance() );
		$admin->init();
		$admin->register_menu();
		( new Checkin_Dashboard( $admin ) )->enqueue_assets( (string) $admin->get_page_hook( 'checkin_dashboard' ) );

		$data = (string) wp_scripts()->get_data( 'pkiw-checkin-dashboard', 'data' );
		$this->assertMatchesRegularExpression( '/var pkiwCheckinDashboard = (\{.*\});/s', $data );
		preg_match( '/var pkiwCheckinDashboard = (\{.*\});/s', $data, $match );

		return (array) json_decode( $match[1], true );
	}

	public function test_the_screen_gets_the_default_tile_layer(): void {
		$data = $this->localized();

		$this->assertSame( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', $data['tileUrl'] ?? null );
		$this->assertStringContainsString( 'OpenStreetMap', (string) ( $data['tileAttribution'] ?? '' ) );
	}

	public function test_the_screen_follows_the_tile_filters(): void {
		add_filter( 'pkiw_map_tile_url', static fn() => 'https://tiles.example.test/{z}/{x}/{y}.png' );
		// No text inside a disallowed <script>: WP 7.0's kses keeps it and trunk's (r64233) drops it.
		add_filter( 'pkiw_map_tile_attribution', static fn() => '<a href="https://tiles.example.test/" onclick="steal()">Example tiles</a><img src="x" onerror="steal()">' );

		$data = $this->localized();

		$this->assertSame( 'https://tiles.example.test/{z}/{x}/{y}.png', $data['tileUrl'] ?? null );
		$this->assertSame( '<a href="https://tiles.example.test/">Example tiles</a>', $data['tileAttribution'] ?? null );
	}
}
