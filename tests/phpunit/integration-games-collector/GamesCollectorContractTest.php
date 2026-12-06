<?php
/**
 * Contract test: PKIW's catalog writer and Games Collector 2.0.0's own
 * importer write the same `_gc_` keys (CONTRACT §3, D5).
 *
 * Runs against the pinned release zip CI downloads and checks by sha256
 * (see phpunit-games-collector.xml.dist and the `phpunit-games-collector`
 * job). No Games Collector code is copied here; the test calls the
 * release's own `BGG\insert_game()` with a stubbed BGG response. Every
 * HTTP request is answered by the stub and none is sent: an unexpected
 * URL fails the test. The fixture is FX-W1, IDs from 9000001.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\Integrations\Games_Collector;
use PKIW\Integrations\Games_Collector_Writer;

/**
 * Covers the key set \PKIW\Integrations\Games_Collector_Writer shares with
 * Games Collector 2.0.0's importer.
 *
 * @group games-collector-contract
 */
final class GamesCollectorContractTest extends WP_UnitTestCase {

	/**
	 * The six keys CONTRACT §3 names.
	 */
	private const SIX = [ '_gc_age', '_gc_bgg_id', '_gc_link', '_gc_max_players', '_gc_min_players', '_gc_time' ];

	private const BGG_ID    = 9000001;
	private const IMAGE_URL = 'https://images.example.invalid/harbor-lights-9000001.png';

	/**
	 * A 1x1 PNG, so Games Collector's image sideload finishes.
	 */
	private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

	/**
	 * Every URL a request tried to reach, with its headers.
	 *
	 * @var array<int, array{url: string, headers: array<string, string>}>
	 */
	private array $requests = [];

	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$this->requests = [];
		add_filter( 'pre_http_request', [ $this, 'stub_http' ], 10, 3 );
		add_filter( 'pkiw_feature_flag_' . Games_Collector_Writer::FLAG, '__return_true' );
	}

	public function tear_down(): void {
		unset( $_POST['nonce_CMB2phpbgg-search-2'], $_POST['bgg_search_results'] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Answer the two URLs Games Collector's importer asks for. Nothing is
	 * sent; any other URL is recorded and fails the test.
	 *
	 * @param false|array|WP_Error $pre  Short-circuit value.
	 * @param array<string, mixed> $args Request arguments.
	 * @param string               $url  URL.
	 * @return array<string, mixed>|WP_Error
	 */
	public function stub_http( $pre, $args, $url ) {
		$this->requests[] = [
			'url'     => (string) $url,
			'headers' => (array) ( $args['headers'] ?? [] ),
		];

		if ( 'https://boardgamegeek.com/xmlapi2/thing?id=' . self::BGG_ID === $url ) {
			return $this->response( $this->thing_xml() );
		}

		if ( self::IMAGE_URL === $url && ! empty( $args['filename'] ) ) {
			file_put_contents( $args['filename'], base64_decode( self::PNG ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Test fixture image.

			return $this->response( '' );
		}

		return new WP_Error( 'pkiw_test_offline', 'Unexpected request.' );
	}

	/**
	 * A 200 response.
	 *
	 * @param string $body Body.
	 * @return array<string, mixed>
	 */
	private function response( string $body ): array {
		return [
			'headers'  => [],
			'body'     => $body,
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'cookies'  => [],
			'filename' => null,
		];
	}

	/**
	 * FX-W1 as BGG's XML API 2 `thing` response, synthetic.
	 */
	private function thing_xml(): string {
		return '<?xml version="1.0" encoding="utf-8"?>'
			. '<items><item type="boardgame" id="' . self::BGG_ID . '">'
			. '<image>' . self::IMAGE_URL . '</image>'
			. '<name type="primary" sortindex="1" value="Harbor Lights"/>'
			. '<yearpublished value="1998"/>'
			. '<minplayers value="2"/><maxplayers value="4"/>'
			. '<minplaytime value="45"/><maxplaytime value="60"/>'
			. '<minage value="10"/>'
			. '<link type="boardgamecategory" id="9000101" value="Nautical"/>'
			. '</item></items>';
	}

	/**
	 * Run Games Collector's own import path for FX-W1, as its "Add from
	 * BGG" form posts it. Runs logged out: the importer redirects and
	 * exits for a logged-in user, and checks no capability either way.
	 *
	 * @return int The record it wrote.
	 */
	private function import_with_games_collector(): int {
		$before = $this->catalog();
		wp_set_current_user( 0 );
		$_POST['nonce_CMB2phpbgg-search-2'] = wp_create_nonce( 'nonce_CMB2phpbgg-search-2' );
		$_POST['bgg_search_results']        = (string) self::BGG_ID;

		\GC\GamesCollector\BGG\insert_game();

		$new = array_values( array_diff( $this->catalog(), $before ) );
		$this->assertCount( 1, $new, 'Games Collector\'s importer wrote one record.' );

		return $new[0];
	}

	/**
	 * Run PKIW's writer for FX-W1 as an editor.
	 *
	 * @return array{status: string, post_id: int}
	 */
	private function write_with_pkiw(): array {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$result = Games_Collector_Writer::create_draft(
			[
				'source'   => '00000000-0000-4000-8000-000000000003',
				'game_ref' => [
					'ids'      => [ [ 'provider' => 'bgg', 'type' => 'boardgame', 'id' => (string) self::BGG_ID ] ],
					'snapshot' => [ 'title' => 'Harbor Lights', 'year' => '1998' ],
					'match'    => 'selected',
				],
				'facts'    => [ 'min_players' => 2, 'max_players' => 4, 'age' => 10, 'min_time' => 45, 'max_time' => 60 ],
			]
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );

		return $result;
	}

	/**
	 * Every `gc_game` post in any status.
	 *
	 * @return int[]
	 */
	private function catalog(): array {
		return array_map(
			'intval',
			get_posts(
				[
					'post_type'      => Games_Collector::POST_TYPE,
					'post_status'    => array_keys( get_post_stati() ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
				]
			)
		);
	}

	/**
	 * A record's `_gc_` meta, sorted by key, single values.
	 *
	 * @param int $id Post ID.
	 * @return array<string, string>
	 */
	private function gc_meta( int $id ): array {
		$meta = [];
		foreach ( get_post_meta( $id ) as $key => $values ) {
			if ( str_starts_with( (string) $key, '_gc_' ) ) {
				$this->assertCount( 1, $values, "{$key} holds one value." );
				$meta[ (string) $key ] = (string) $values[0];
			}
		}
		ksort( $meta );

		return $meta;
	}

	/**
	 * The stubbed requests went only to the two URLs the importer needs.
	 */
	private function assert_only_stubbed_requests(): void {
		$urls = array_column( $this->requests, 'url' );
		$this->assertSame( [], array_diff( $urls, [ 'https://boardgamegeek.com/xmlapi2/thing?id=' . self::BGG_ID, self::IMAGE_URL ] ), 'No unexpected request.' );
		foreach ( $this->requests as $request ) {
			$this->assertArrayNotHasKey( 'Authorization', $request['headers'], 'No BGG token is used.' );
		}
	}

	public function test_the_pinned_release_loads_without_activation(): void {
		$this->assertSame( '2.0.0', Games_Collector::version() );
		$this->assertTrue( Games_Collector::is_supported_version() );
		$this->assertTrue( post_type_exists( Games_Collector::POST_TYPE ), 'Games Collector registered gc_game itself.' );
		$this->assertTrue( function_exists( '\GC\GamesCollector\BGG\insert_game' ) );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->assertNull( Games_Collector_Writer::gate() );

		$games_pages = get_posts(
			[
				'post_type'   => 'page',
				'post_status' => array_keys( get_post_stati() ),
				'title'       => 'Games',
				'fields'      => 'ids',
			]
		);
		$this->assertSame( [], $games_pages, 'Activation never ran, so no "Games" page exists.' );
	}

	public function test_the_writer_and_the_importer_write_the_same_six_keys(): void {
		$pkiw = $this->write_with_pkiw();
		$this->assertSame( 'created', $pkiw['status'] );

		// Games Collector's title-only duplicate check ignores drafts (O4),
		// so its importer writes its own record beside PKIW's draft.
		$games_collector = $this->import_with_games_collector();

		$theirs = $this->gc_meta( $games_collector );
		$ours   = $this->gc_meta( $pkiw['post_id'] );

		$this->assertSame( self::SIX, array_keys( $theirs ), 'Games Collector 2.0.0 writes exactly the six keys.' );
		$this->assertSame( array_keys( $theirs ), array_keys( $ours ), 'PKIW writes the same key set.' );
		$this->assertSame( $theirs, $ours, 'PKIW writes the same values for the same game.' );

		$all_ours = array_keys( get_post_meta( $pkiw['post_id'] ) );
		sort( $all_ours );
		$this->assertSame( self::SIX, $all_ours, 'PKIW writes no meta outside the six.' );
		$this->assertSame( 'draft', get_post_status( $pkiw['post_id'] ) );
		$this->assertSame( 'draft', get_post_status( $games_collector ) );
		$this->assert_only_stubbed_requests();
	}

	public function test_the_writer_returns_the_record_the_importer_wrote(): void {
		$games_collector = $this->import_with_games_collector();

		$pkiw = $this->write_with_pkiw();

		$this->assertSame( 'match', $pkiw['status'], 'Same _gc_bgg_id, draft included (D4).' );
		$this->assertSame( $games_collector, $pkiw['post_id'] );
		$this->assertSame( [ $games_collector ], $this->catalog() );
		$this->assert_only_stubbed_requests();
	}
}
