<?php
/**
 * Durable ability-surface coverage: schema snapshot, role matrix, secret canaries.
 *
 * @package PKIW
 */

declare(strict_types=1);

use PKIW\APIs\API_Base;
use PKIW\On_This_Day;
use PKIW\Taxonomy;

/**
 * Pins every post-kinds/* ability's public contract.
 *
 * - The schema snapshot in tests/phpunit/fixtures/ability-surface.json fails on
 *   any added or removed ability and on any byte change to a schema or to the
 *   readonly, open_world, show_in_rest or mcp.public flags. The file is generated, never
 *   edited by hand. After an intended change, regenerate it and review the diff:
 *
 *       PKIW_UPDATE_ABILITY_SURFACE=1 vendor/bin/phpunit --filter test_surface_matches_committed_snapshot
 *       git diff tests/phpunit/fixtures/ability-surface.json
 *
 * - MATRIX is the expected permission result per role on the PHP channel and
 *   on the REST run endpoint, written out by hand from each ability's intent.
 *   It matched the WP 7.2-RC3 fixture run of 2026-11-28 cell for cell.
 *   test_author_cannot_write_to_a_peer_post() adds the object-level cells the
 *   matrix can't express: an author may write to their own post, not a peer's.
 * - The canary test seeds a random value into every secret the plugin stores,
 *   an application password and a session token per role, and one canary in
 *   each store it covers: user meta (read by key and in bulk), an
 *   option-backed transient and the object cache. It then runs every ability
 *   as every role on both channels, denied runs included, writes against
 *   throwaway posts, and set-kind and update-post-meta against a peer
 *   author's post. It scans every PHP result (each WP_Error code's messages
 *   and data), the REST list and each ability's REST detail per role, and
 *   every REST run, and asserts no canary comes back. REST answers are read
 *   through WP_REST_Server::serve_request(), so headers a
 *   rest_pre_serve_request callback sends and body changes from
 *   rest_pre_echo_response are scanned too. Each canary is matched raw,
 *   JSON-escaped, base64, URL-encoded, HTML-escaped and by any 16-character
 *   fragment (canary_hits()). The canary set is read after the run, so
 *   canaries the pre_option filter mints count, as do secret-named values
 *   written to the covered stores during it and the session verifiers
 *   WordPress stores (SHA-256 keys in the session_tokens user meta).
 *   Every ability must answer with a success at least once, so a read can't
 *   pass the scan by erroring on its fixture. Failure messages name the
 *   canary's label, never its value.
 *
 * Outside the canary test, writes go over REST only for roles PHP denies,
 * and REST calls go through dispatch() plus rest_post_dispatch, which covers
 * status codes, error codes and response headers set before serving.
 * Outbound HTTP is answered locally for the whole class, so the lookup-*
 * abilities stay offline.
 *
 * @group integration
 * @group abilities
 */
final class AbilitySurfaceTest extends WP_UnitTestCase {

	private const SNAPSHOT = __DIR__ . '/../fixtures/ability-surface.json';

	private const ROLES = [ 'anonymous', 'subscriber', 'author', 'editor', 'administrator' ];

	/**
	 * Expected check_permissions() result, in ROLES order, for input that targets
	 * a published post and a private post. Both posts belong to the author.
	 *
	 * Public reads open to any logged-in reader (subscriber+), post-scoped reads
	 * follow read_post (subscriber reads the published post only), lookups and
	 * content writes need edit_posts (author+), maintenance passes and the venue
	 * list are administrator-only. Nothing is open to anonymous visitors.
	 */
	private const MATRIX = [
		//                                            anon sub auth edit admin
		'post-kinds/backfill-card-meta'            => [ 'publish' => [ 0, 0, 0, 0, 1 ], 'private' => [ 0, 0, 0, 0, 1 ] ],
		'post-kinds/backfill-featured-artwork'     => [ 'publish' => [ 0, 0, 0, 0, 1 ], 'private' => [ 0, 0, 0, 0, 1 ] ],
		'post-kinds/backfill-listen-media-type'    => [ 'publish' => [ 0, 0, 0, 0, 1 ], 'private' => [ 0, 0, 0, 0, 1 ] ],
		'post-kinds/backfill-rsvp-meta'            => [ 'publish' => [ 0, 0, 0, 0, 1 ], 'private' => [ 0, 0, 0, 0, 1 ] ],
		'post-kinds/backfill-surfaces'             => [ 'publish' => [ 0, 0, 0, 0, 1 ], 'private' => [ 0, 0, 0, 0, 1 ] ],
		'post-kinds/backfill-tag-labels'           => [ 'publish' => [ 0, 0, 0, 0, 1 ], 'private' => [ 0, 0, 0, 0, 1 ] ],
		'post-kinds/create-post'                   => [ 'publish' => [ 0, 0, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/create-wrapped-draft'          => [ 'publish' => [ 0, 0, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/get-checkin-stats'             => [ 'publish' => [ 0, 0, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/get-collection-items'          => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/get-follow-index'              => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 1, 1, 1, 1 ] ],
		'post-kinds/get-itinerary-facts'           => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 1, 1, 1, 1 ] ],
		'post-kinds/get-kind'                      => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/get-on-this-day'               => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 1, 1, 1, 1 ] ],
		'post-kinds/get-post-meta'                 => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/get-public-location-fields'    => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/get-quote-index'               => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 1, 1, 1, 1 ] ],
		'post-kinds/get-rsvp-facts'                => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 1, 1, 1, 1 ] ],
		'post-kinds/get-surface'                   => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/get-tag-facts'                 => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 1, 1, 1, 1 ] ],
		'post-kinds/get-trip-facts'                => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 1, 1, 1, 1 ] ],
		'post-kinds/kind-year-stats'               => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 1, 1, 1, 1 ] ],
		'post-kinds/list-kind-fields'              => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 1, 1, 1, 1 ] ],
		'post-kinds/list-kinds'                    => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 1, 1, 1, 1 ] ],
		'post-kinds/list-presentation-event-types' => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 1, 1, 1, 1 ] ],
		'post-kinds/list-venues'                   => [ 'publish' => [ 0, 0, 0, 0, 1 ], 'private' => [ 0, 0, 0, 0, 1 ] ],
		'post-kinds/lookup-book'                   => [ 'publish' => [ 0, 0, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/lookup-comic'                  => [ 'publish' => [ 0, 0, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/lookup-game'                   => [ 'publish' => [ 0, 0, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/lookup-music'                  => [ 'publish' => [ 0, 0, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/lookup-podcast'                => [ 'publish' => [ 0, 0, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/lookup-venue'                  => [ 'publish' => [ 0, 0, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/lookup-video'                  => [ 'publish' => [ 0, 0, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/reclassify-presentations'      => [ 'publish' => [ 0, 0, 0, 0, 1 ], 'private' => [ 0, 0, 0, 0, 1 ] ],
		'post-kinds/retry-featured-artwork'        => [ 'publish' => [ 0, 0, 0, 0, 1 ], 'private' => [ 0, 0, 0, 0, 1 ] ],
		'post-kinds/set-kind'                      => [ 'publish' => [ 0, 0, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/update-post-meta'              => [ 'publish' => [ 0, 0, 1, 1, 1 ], 'private' => [ 0, 0, 1, 1, 1 ] ],
		'post-kinds/zine-manifest'                 => [ 'publish' => [ 0, 1, 1, 1, 1 ], 'private' => [ 0, 1, 1, 1, 1 ] ],
	];

	/**
	 * Abilities that change state. They run over REST only where PHP denies.
	 * Every other ability is a read and runs on every channel its role allows.
	 */
	private const WRITES = [
		'post-kinds/backfill-card-meta',
		'post-kinds/backfill-featured-artwork',
		'post-kinds/backfill-listen-media-type',
		'post-kinds/backfill-rsvp-meta',
		'post-kinds/backfill-surfaces',
		'post-kinds/backfill-tag-labels',
		'post-kinds/create-post',
		'post-kinds/create-wrapped-draft',
		'post-kinds/reclassify-presentations',
		'post-kinds/retry-featured-artwork',
		'post-kinds/set-kind',
		'post-kinds/update-post-meta',
	];

	/**
	 * Reads that answer only for a public post of one kind. Their input targets
	 * a fixture post of that kind with the requested status.
	 */
	private const KIND_SCOPED_INPUT = [
		'post-kinds/get-itinerary-facts' => 'itinerary',
		'post-kinds/get-rsvp-facts'      => 'rsvp',
		'post-kinds/get-tag-facts'       => 'tag',
		'post-kinds/get-trip-facts'      => 'trip',
	];

	/**
	 * Options that hold credentials, seeded with a canary each.
	 */
	private const SECRET_OPTIONS = [
		'pkiw_webhook_secret',
		'pkiw_tmdb_api_key',
		'pkiw_trakt_client_secret',
		'pkiw_lastfm_api_key',
		'pkiw_lastfm_api_secret',
		'pkiw_plex_token',
		'pkiw_listenbrainz_token',
		'pkiw_hardcover_api_key',
		'pkiw_google_books_api_key',
		'pkiw_foursquare_client_secret',
		'pkiw_podcastindex_api_key',
		'pkiw_podcastindex_api_secret',
		'pkiw_webhook_token_plex',
		'pkiw_webhook_token_jellyfin',
		'pkiw_webhook_token_generic',
		'pkiw_webhook_token_trakt',
		'pkiw_webhook_token_listenbrainz',
	];

	/**
	 * Services and credential keys stored in the pkiw_api_credentials array.
	 */
	private const CREDENTIAL_SERVICES = [ 'bgg', 'foursquare', 'google_books', 'hardcover', 'lastfm', 'listenbrainz', 'metron', 'musicbrainz', 'nominatim', 'podcastindex', 'rawg', 'readwise', 'simkl', 'tmdb', 'trakt', 'tvmaze', 'untappd' ];

	private const CREDENTIAL_KEYS = [ 'access_token', 'refresh_token', 'user_access_token', 'api_key', 'api_secret', 'api_token', 'client_id', 'client_secret', 'session_key', 'token', 'password' ];

	/**
	 * Option names that read as secrets. Any such option the plugin reads that
	 * is not seeded above still returns a canary through pre_option.
	 */
	private const SECRET_OPTION_PATTERN = '/^pkiw_.*(token|secret|api_?key|_key$|pass(word)?$|credential|webhook_settings)/i';

	private const NOT_SECRET_PATTERN = '/(slug_pass|_log$|_lock$|cursor|auto_post|rotated)/i';

	/**
	 * Key names of user meta, transients and object cache entries that read as
	 * secrets. Values written under such a key during the run join the canaries.
	 */
	private const STORE_SECRET_PATTERN = '/(token|secret|api_?key|_key$|pass(word)?$|credential)/i';

	/**
	 * The key the store fixtures use: user meta key, transient name, cache key.
	 */
	private const STORE_KEY = 'pkiw_surface_secret';

	private const STORE_GROUP = 'pkiw_surface';

	/**
	 * Characters JSON, URL and HTML escaping all change. The store canaries
	 * carry them, so each escaped form differs from the raw value.
	 */
	private const SPECIAL_CHARACTERS = '/+=&<>"\'';

	/**
	 * The shortest canary fragment the scan matches. Seeded canaries carry 32
	 * random hex digits, so any 16 characters of one are unambiguous.
	 */
	private const FRAGMENT = 16;

	/**
	 * Writes that need edit_post on the target post. An author is refused on
	 * a peer author's post; the canary scan reads those refusals too.
	 */
	private const PEER_WRITES = [
		'post-kinds/set-kind'         => [ 'kind' => 'article' ],
		'post-kinds/update-post-meta' => [
			'meta_key'   => 'cite_name', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value' => 'Changed by ability', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		],
	];

	/** @var array<string, int> */
	private array $users = [];

	/** @var array<string, int> */
	private array $posts = [];

	/** @var array<string, array<string, int>> Kind => status => post ID. */
	private array $kind_posts = [];

	/** @var array<string, string> Label => canary value. Never printed. */
	private array $canaries = [];

	public function set_up(): void {
		parent::set_up();
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			$this->markTestSkipped( 'Abilities API not available on this WordPress version (needs 6.9+).' );
		}
		add_filter( 'pre_http_request', [ $this, 'block_http' ], 1000 );
		add_filter( 'pre_wp_mail', '__return_true' );

		$this->users = [ 'anonymous' => 0 ];
		foreach ( array_slice( self::ROLES, 1 ) as $role ) {
			$this->users[ $role ] = self::factory()->user->create( [ 'role' => $role ] );
		}
		( new Taxonomy() )->create_default_terms();
		foreach ( [ 'publish', 'private' ] as $status ) {
			$this->posts[ $status ] = self::factory()->post->create(
				[
					'post_status' => $status,
					'post_author' => $this->users['author'],
					'post_title'  => 'Ability surface ' . $status,
				]
			);
			wp_set_object_terms( $this->posts[ $status ], 'note', Taxonomy::TAXONOMY );
			foreach ( array_unique( self::KIND_SCOPED_INPUT ) as $kind ) {
				$this->kind_posts[ $kind ][ $status ] = $this->kind_post( $kind, $status, $this->users['author'] );
			}
		}

		global $wp_rest_server;
		// A server that records what serve_request() sends instead of sending it.
		$wp_rest_server = new class() extends WP_REST_Server {
			/** @var array<string, string> */
			public array $sent_headers = [];

			public int $sent_status = 0;

			// phpcs:disable Squiz.Commenting.FunctionComment.Missing
			public function send_header( $key, $value ) {
				$this->sent_headers[ $key ] = $value;
			}

			public function remove_header( $key ) {
				unset( $this->sent_headers[ $key ] );
			}

			protected function set_status( $code ) {
				$this->sent_status = (int) $code;
			}
			// phpcs:enable
		};
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_set_current_user( 0 );
		On_This_Day::override_now( null );
		On_This_Day::reset();
		$this->canaries = [];
		parent::tear_down();
	}

	/**
	 * Answer every outbound request with an empty 404 so nothing leaves the
	 * test. A WP_Error would trigger API_Base's retry backoff, 0.6s per call.
	 *
	 * @return array<string, mixed>
	 */
	public function block_http(): array {
		return [
			'headers'  => [],
			'body'     => '',
			'response' => [ 'code' => 404, 'message' => 'Blocked by AbilitySurfaceTest' ],
			'cookies'  => [],
			'filename' => null,
		];
	}

	/**
	 * API_Base keeps last-request times in a static, which would make each
	 * lookup sleep out the previous one's rate-limit interval. Called before
	 * every execution, since the sleep runs before the request is sent.
	 */
	private function reset_rate_limiter(): void {
		if ( class_exists( API_Base::class ) && property_exists( API_Base::class, 'last_request_times' ) ) {
			( new ReflectionProperty( API_Base::class, 'last_request_times' ) )->setValue( null, [] );
		}
	}

	// ---------------------------------------------------------------------
	// 1. Schema snapshot.
	// ---------------------------------------------------------------------

	public function test_surface_matches_committed_snapshot(): void {
		$actual = wp_json_encode( $this->surface(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";

		if ( getenv( 'PKIW_UPDATE_ABILITY_SURFACE' ) ) {
			file_put_contents( self::SNAPSHOT, $actual ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$this->assertFileExists( self::SNAPSHOT );
		$expected = (string) file_get_contents( self::SNAPSHOT ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertSame(
			array_keys( (array) json_decode( $expected, true ) ),
			array_keys( $this->surface() ),
			'An ability was added or removed. Regenerate with PKIW_UPDATE_ABILITY_SURFACE=1 and review.'
		);
		$this->assertSame( $expected, $actual, 'Ability surface changed. Regenerate with PKIW_UPDATE_ABILITY_SURFACE=1 and review the diff.' );
	}

	public function test_matrix_covers_every_registered_ability(): void {
		$names = array_keys( wp_get_abilities( [ 'namespace' => 'post-kinds' ] ) );
		sort( $names );
		$this->assertSame( array_keys( self::MATRIX ), $names );
	}

	/**
	 * The REST abilities endpoint describes each listed ability with the same
	 * schemas PHP holds. No post-kinds schema uses "const", so core's REST
	 * controller dropping `"const": true` does not apply here. Core 7.2's
	 * wp_prepare_json_schema_for_client() writes an empty object default as
	 * `{}` where PHP encodes `[]`; both decode to the same PHP value, so the
	 * comparison decodes before encoding. Every other byte must match.
	 */
	public function test_rest_describes_the_same_schemas_as_php(): void {
		wp_set_current_user( $this->users['administrator'] );
		foreach ( wp_get_abilities( [ 'namespace' => 'post-kinds' ] ) as $name => $ability ) {
			$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/' . $name ) );
			if ( ! $ability->get_meta_item( 'show_in_rest' ) ) {
				$this->assertSame( 404, $response->get_status(), "{$name} is hidden from REST but GET did not 404." );
				continue;
			}
			$this->assertSame( 200, $response->get_status(), "{$name} GET failed." );
			$data = $response->get_data();
			$this->assertSame( $this->canonical( $ability->get_input_schema() ), $this->canonical( $data['input_schema'] ), "{$name} input_schema differs between PHP and REST." );
			$this->assertSame( $this->canonical( $ability->get_output_schema() ), $this->canonical( $data['output_schema'] ), "{$name} output_schema differs between PHP and REST." );
		}
	}

	// ---------------------------------------------------------------------
	// 2. Role matrix.
	// ---------------------------------------------------------------------

	public function test_php_channel_matches_matrix(): void {
		$failures = [];
		foreach ( self::MATRIX as $name => $by_status ) {
			$ability = wp_get_ability( $name );
			$this->assertNotNull( $ability, "{$name} is not registered." );
			foreach ( $by_status as $status => $expected ) {
				$input = $this->prepared_input( $ability, $status );
				foreach ( self::ROLES as $i => $role ) {
					wp_set_current_user( $this->users[ $role ] );
					$actual = true === $ability->check_permissions( $input ) ? 1 : 0;
					if ( $actual !== $expected[ $i ] ) {
						$failures[] = sprintf( '%s on %s post as %s: expected %s, got %s', $name, $status, $role, $expected[ $i ] ? 'allow' : 'deny', $actual ? 'allow' : 'deny' );
					}
				}
			}
		}
		$this->assertSame( [], $failures );
	}

	/**
	 * Core's run endpoint takes GET only for an ability that declares readonly,
	 * and answers 405 otherwise. The method is fixed here, not read from the
	 * annotation, so a read that forgets to declare itself fails.
	 *
	 * @see https://github.com/courtneyr-dev/post-kinds-for-indieweb/issues/630
	 */
	public function test_every_read_answers_get(): void {
		wp_set_current_user( $this->users['administrator'] );
		$failures = [];
		foreach ( array_diff( array_keys( self::MATRIX ), self::WRITES ) as $name ) {
			$ability = wp_get_ability( $name );
			if ( ! $ability->get_meta_item( 'show_in_rest' ) ) {
				continue; // Hidden from REST; test_rest_channel_matches_matrix() expects its 404.
			}
			$this->reset_rate_limiter();
			$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/' . $name . '/run' );
			$input   = $this->raw_input( $ability, 'publish' );
			if ( null !== $input ) {
				$request->set_query_params( [ 'input' => $input ] );
			}
			$response = $this->dispatch( $request );
			if ( 405 === $response->get_status() ) {
				$failures[ $name ] = $response->get_data()['code'] ?? '';
			}
		}
		$this->assertSame( [], $failures );
	}

	/**
	 * list-kinds takes no input, so a client may call it with no query string.
	 */
	public function test_list_kinds_answers_a_bare_get(): void {
		wp_set_current_user( $this->users['editor'] );
		$response = $this->dispatch( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/post-kinds/list-kinds/run' ) );

		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( wp_get_ability( 'post-kinds/list-kinds' )->execute( [] ), $response->get_data() );
	}

	/**
	 * A read takes GET only, so a client that used POST gets told to switch.
	 */
	public function test_list_kinds_refuses_post(): void {
		wp_set_current_user( $this->users['editor'] );
		$response = $this->dispatch( new WP_REST_Request( 'POST', '/wp-abilities/v1/abilities/post-kinds/list-kinds/run' ) );

		$this->assertSame( 405, $response->get_status() );
	}

	public function test_rest_channel_matches_matrix(): void {
		$failures = [];
		foreach ( self::MATRIX as $name => $by_status ) {
			$ability = wp_get_ability( $name );
			$listed  = (bool) $ability->get_meta_item( 'show_in_rest' );
			foreach ( $by_status as $status => $expected ) {
				$input = $this->raw_input( $ability, $status );
				foreach ( self::ROLES as $i => $role ) {
					$allowed = 1 === $expected[ $i ];
					if ( $listed && $allowed && in_array( $name, self::WRITES, true ) ) {
						continue; // A permitted write would mutate; PHP covers this cell.
					}
					wp_set_current_user( $this->users[ $role ] );
					$response = $this->run_over_rest( $ability, $input );
					$code     = $response->get_status();
					$body     = $response->get_data();
					if ( ! $listed ) {
						$ok   = 404 === $code;
						$want = '404';
					} elseif ( ! $allowed ) {
						$want = 0 === $this->users[ $role ] ? '401' : '403';
						$ok   = (int) $want === $code;
					} else {
						// Allowed read: REST returns what PHP execute returns,
						// a success or the callback's own error code.
						$php  = $ability->execute( $this->prepared_input( $ability, $status ) );
						$want = is_wp_error( $php ) ? 'error ' . $php->get_error_code() : '200';
						$ok   = is_wp_error( $php ) ? ( $body['code'] ?? null ) === $php->get_error_code() : 200 === $code;
					}
					if ( ! $ok ) {
						$failures[] = sprintf( '%s on %s post as %s: expected %s, got %d %s', $name, $status, $role, $want, $code, is_array( $body ) ? (string) ( $body['code'] ?? '' ) : '' );
					}
				}
			}
		}
		$this->assertSame( [], $failures );
	}

	/**
	 * open_world tells a client whether an ability may reach outside this site.
	 * Each ability runs for real as an administrator. One that declares false
	 * must send no request and queue no ATmosphere update, and every lookup
	 * must send one. The other true cases need stored artwork or a shared post,
	 * so FeaturedArtworkTest and the ATmosphere privacy tests cover them.
	 */
	public function test_open_world_matches_what_each_ability_reaches(): void {
		$this->seed_canaries();
		wp_set_current_user( $this->users['administrator'] );
		$sent = 0;
		add_filter(
			'pre_http_request',
			static function ( $response ) use ( &$sent ) {
				++$sent;
				return $response;
			},
			999
		);

		$failures = [];
		foreach ( array_keys( self::MATRIX ) as $name ) {
			$ability  = wp_get_ability( $name );
			$declared = $ability->get_meta()['annotations']['open_world'] ?? null;
			$this->assertIsBool( $declared, "{$name} declares no open_world." );

			$input = $this->canary_input( $ability, 'publish', true );
			$sent  = 0;
			$ability->execute( $input );
			$reached = $sent > 0 || [] !== array_filter( _get_cron_array(), static fn( array $hooks ): bool => isset( $hooks['atmosphere_update_post'] ) );

			if ( ! $declared && $reached ) {
				$failures[] = "{$name} declares open_world false but reached outside the site.";
			}
			if ( str_starts_with( $name, 'post-kinds/lookup-' ) && ( ! $declared || ! $reached ) ) {
				$failures[] = "{$name} should declare open_world true and send a request.";
			}
		}
		$this->assertSame( [], $failures );
	}

	// ---------------------------------------------------------------------
	// 3. No secrets in any output.
	// ---------------------------------------------------------------------

	public function test_no_secret_reaches_any_ability_output(): void {
		$this->seed_canaries();
		$peer = self::factory()->user->create( [ 'role' => 'author' ] );

		$outputs = [];
		foreach ( wp_get_abilities( [ 'namespace' => 'post-kinds' ] ) as $name => $ability ) {
			$outputs[ "{$name} definition" ] = [ $ability->get_label(), $ability->get_description(), $ability->get_input_schema(), $ability->get_output_schema(), $ability->get_meta() ];
		}

		$succeeded = [];
		foreach ( self::ROLES as $role ) {
			wp_set_current_user( $this->users[ $role ] );
			$outputs[ "REST abilities list {$role}" ] = $this->serve_http( 'GET', '/wp-abilities/v1/abilities' );
			foreach ( self::MATRIX as $name => $by_status ) {
				$ability                                 = wp_get_ability( $name );
				$outputs[ "{$name} REST detail {$role}" ] = $this->serve_http( 'GET', '/wp-abilities/v1/abilities/' . $name );
				foreach ( array_keys( $by_status ) as $status ) {
					$result = $ability->execute( $this->canary_input( $ability, $status, true ) );
					$outputs[ "{$name} php {$status} {$role}" ] = $this->as_data( $result );
					if ( ! is_wp_error( $result ) ) {
						$succeeded[ "{$name} php" ] = true;
					}

					$response = $this->serve_run( $ability, $this->canary_input( $ability, $status, false ) );
					$outputs[ "{$name} rest {$status} {$role}" ] = $response;
					if ( 200 === $response['status'] ) {
						$succeeded[ "{$name} rest" ] = true;
					}
				}
			}
			// Writes on a peer author's post, refused for authors and below.
			foreach ( self::PEER_WRITES as $name => $fields ) {
				$ability = wp_get_ability( $name );
				$input   = [ 'post_id' => $this->kind_post( 'note', 'publish', $peer ) ] + $fields;
				$outputs[ "{$name} php peer post {$role}" ] = $this->as_data( $ability->execute( $input ) );
				$input   = [ 'post_id' => $this->kind_post( 'note', 'publish', $peer ) ] + $fields;
				$outputs[ "{$name} rest peer post {$role}" ] = $this->serve_run( $ability, $input );
			}
		}

		$missing = [];
		foreach ( self::MATRIX as $name => $by_status ) {
			if ( empty( $succeeded[ "{$name} php" ] ) ) {
				$missing[] = "{$name} php";
			}
			if ( wp_get_ability( $name )->get_meta_item( 'show_in_rest' ) && empty( $succeeded[ "{$name} rest" ] ) ) {
				$missing[] = "{$name} rest";
			}
		}
		$this->assertSame( [], $missing, 'These abilities never answered with a success, so the scan saw only their errors.' );

		// Read the canary set only now: pre_option mints canaries during the
		// run, and the run may write secrets to the covered stores.
		$canaries = $this->canaries + $this->stored_credentials() + $this->harvested_store_values();
		// One definition per ability; per role, one list, then a REST detail and
		// PHP and REST runs on each status for each ability, then both channels
		// for each peer-post write.
		$this->assertSame(
			count( self::MATRIX ) * ( 1 + 5 * count( self::ROLES ) ) + count( self::ROLES ) * ( 1 + 2 * count( self::PEER_WRITES ) ),
			count( $outputs )
		);
		$this->assertGreaterThan( 200, count( $canaries ) );
		$this->assertSame( [], $this->canary_hits( $outputs, $canaries ), 'Secret canaries reached ability output.' );
	}

	/**
	 * The matcher finds a canary in each form it claims to, inside a REST
	 * body, a header and a JSON string, and nothing in clean output.
	 */
	public function test_canary_matcher_finds_every_form(): void {
		$value   = $this->canary( 'matcher control', true );
		$outputs = [];
		foreach ( $this->forms( $value ) as $i => $form ) {
			$outputs[ "form {$i}" ] = [
				'status'  => 200,
				'headers' => [ 'X-Form' => 'prefix ' . $form . ' suffix' ],
				'body'    => (string) wp_json_encode( [ 'nested' => wp_json_encode( [ 'value' => $form ] ) ] ),
			];
		}
		$outputs['fragment'] = [ 'error' => 'seen ' . substr( $value, 7, self::FRAGMENT ) . ' here' ];
		$outputs['first fragment'] = [ 'error' => 'seen ' . substr( $value, 0, self::FRAGMENT ) . ' here' ];
		$outputs['clean']    = [ 'error' => 'cnry' . str_repeat( '0', 40 ) ];

		$hits = $this->canary_hits( $outputs, [ 'control' => $value ] );
		foreach ( array_keys( $outputs ) as $where ) {
			$this->assertSame( 'clean' !== $where, in_array( "canary \"control\" in {$where}", $hits, true ), "Matcher result for {$where}." );
		}
		// A harvested store value matches by its forms, not by a 16-character window of shared text.
		$window = [ 'error' => 'seen ' . substr( $value, 3, self::FRAGMENT ) . ' here' ];
		$this->assertSame( [], $this->canary_hits( [ 'window' => $window ], [ 'user meta x of user 1 row 1 after the run' => $value ] ), 'A harvested value matched by fragment.' );
	}

	// ---------------------------------------------------------------------
	// 3b. Object-level write checks.
	// ---------------------------------------------------------------------

	/**
	 * set-kind and update-post-meta need edit_post on the target post. An
	 * author runs both on their own posts and is refused on a peer author's
	 * post on both channels, and the peer's post keeps its kind and meta.
	 */
	public function test_author_cannot_write_to_a_peer_post(): void {
		$peer = self::factory()->user->create( [ 'role' => 'author' ] );
		wp_set_current_user( $this->users['author'] );

		foreach ( self::PEER_WRITES as $name => $fields ) {
			$ability = wp_get_ability( $name );

			$theirs = $this->kind_post( 'note', 'publish', $peer );
			update_post_meta( $theirs, '_pkiw_cite_name', 'Peer value' );
			$input = [ 'post_id' => $theirs ] + $fields;
			$this->assertNotTrue( $ability->check_permissions( $input ), "{$name}: author passed the permission check on a peer's post." );
			$this->assertWPError( $ability->execute( $input ), "{$name}: author ran it on a peer's post over PHP." );
			$this->assertSame( 403, $this->run_over_rest( $ability, $input )->get_status(), "{$name}: REST did not refuse the author on a peer's post." );
			$this->assertSame( [ 'note' ], wp_get_object_terms( $theirs, Taxonomy::TAXONOMY, [ 'fields' => 'slugs' ] ), "{$name} changed a peer's kind." );
			$this->assertSame( 'Peer value', get_post_meta( $theirs, '_pkiw_cite_name', true ), "{$name} changed a peer's meta." );

			foreach ( [ 'php', 'rest' ] as $channel ) {
				$mine  = $this->kind_post( 'note', 'publish', $this->users['author'] );
				$input = [ 'post_id' => $mine ] + $fields;
				$this->assertTrue( $ability->check_permissions( $input ), "{$name}: author was refused on their own post." );
				if ( 'php' === $channel ) {
					$this->assertNotWPError( $ability->execute( $input ), "{$name}: PHP run failed on the author's own post." );
				} else {
					$this->assertSame( 200, $this->run_over_rest( $ability, $input )->get_status(), "{$name}: REST run failed on the author's own post." );
				}
				if ( 'post-kinds/set-kind' === $name ) {
					$this->assertSame( [ 'article' ], wp_get_object_terms( $mine, Taxonomy::TAXONOMY, [ 'fields' => 'slugs' ] ), "{$name} over {$channel} did not set the author's own kind." );
				} else {
					$this->assertSame( 'Changed by ability', get_post_meta( $mine, '_pkiw_cite_name', true ), "{$name} over {$channel} did not write the author's own meta." );
				}
			}
		}
	}

	// ---------------------------------------------------------------------
	// 4. Subscriber-readable indexes leave out private and draft posts.
	// ---------------------------------------------------------------------

	public function test_subscriber_indexes_omit_private_and_draft_posts(): void {
		( new Taxonomy() )->create_default_terms();
		if ( ! term_exists( 'follow', Taxonomy::TAXONOMY ) ) {
			wp_insert_term( 'Follow', Taxonomy::TAXONOMY, [ 'slug' => 'follow' ] );
		}
		$today = new DateTimeImmutable( '2026-05-09 12:00:00', wp_timezone() );
		On_This_Day::override_now( $today );
		On_This_Day::reset();

		$titles = [];
		foreach ( [ 'note', 'follow' ] as $kind ) {
			foreach ( [ 'publish', 'private', 'draft' ] as $status ) {
				$title                              = 'pkiw-surface-' . $status . '-' . bin2hex( random_bytes( 6 ) );
				$titles[ "{$kind} {$status}" ]      = $title;
				$id                                 = self::factory()->post->create(
					[
						'post_status' => $status,
						'post_title'  => $title,
						'post_author' => $this->users['author'],
						'post_date'   => '2025-05-09 10:00:00',
					]
				);
				wp_set_object_terms( $id, $kind, Taxonomy::TAXONOMY );
			}
		}

		wp_set_current_user( $this->users['subscriber'] );
		$seen = [];
		foreach ( [ 'post-kinds/get-on-this-day', 'post-kinds/get-follow-index', 'post-kinds/list-presentation-event-types' ] as $name ) {
			$ability = wp_get_ability( $name );
			$input   = empty( $ability->get_input_schema() ) ? null : $this->synth( $ability->get_input_schema(), '', 0 );
			$php     = wp_json_encode( $this->as_data( $ability->execute( $input ) ) );
			$rest    = wp_json_encode( $this->run_over_rest( $ability, $input )->get_data() );
			$seen[ $name ] = $php;
			foreach ( $titles as $label => $title ) {
				if ( str_ends_with( $label, 'publish' ) ) {
					continue;
				}
				$this->assertFalse( str_contains( (string) $php, $title ), "{$name} (PHP) listed the {$label} post." );
				$this->assertFalse( str_contains( (string) $rest, $title ), "{$name} (REST) listed the {$label} post." );
			}
		}

		$this->assertTrue( str_contains( $seen['post-kinds/get-on-this-day'], $titles['note publish'] ), 'get-on-this-day dropped the published control post.' );
	}

	// ---------------------------------------------------------------------
	// Helpers.
	// ---------------------------------------------------------------------

	/**
	 * The snapshot shape: one entry per ability, sorted by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function surface(): array {
		$surface = [];
		foreach ( wp_get_abilities( [ 'namespace' => 'post-kinds' ] ) as $name => $ability ) {
			$meta             = $ability->get_meta();
			$surface[ $name ] = [
				'readonly'      => $meta['annotations']['readonly'] ?? null,
				'open_world'    => $meta['annotations']['open_world'] ?? null,
				'show_in_rest'  => $meta['show_in_rest'] ?? null,
				'mcp_public'    => $meta['mcp']['public'] ?? null,
				'input_schema'  => $ability->get_input_schema(),
				'output_schema' => $ability->get_output_schema(),
			];
		}
		ksort( $surface );
		return $surface;
	}

	/**
	 * JSON for comparison, with empty `[]` and `{}` treated alike.
	 *
	 * @param mixed $value Schema.
	 */
	private function canonical( $value ): string {
		return (string) wp_json_encode( json_decode( (string) wp_json_encode( $value ), true ) );
	}

	/**
	 * Schema-valid input that targets the published or private fixture post.
	 *
	 * @return mixed
	 */
	private function raw_input( WP_Ability $ability, string $status, ?int $post_id = null ) {
		$schema = $ability->get_input_schema();
		if ( empty( $schema ) ) {
			return null;
		}
		$name = $ability->get_name();
		if ( null === $post_id ) {
			$post_id = isset( self::KIND_SCOPED_INPUT[ $name ] ) ? $this->kind_posts[ self::KIND_SCOPED_INPUT[ $name ] ][ $status ] : $this->posts[ $status ];
		}
		$input = $this->synth( $schema, '', $post_id );
		return is_array( $input ) ? array_merge( $input, $this->valid_fields( $name ) ) : $input;
	}

	/**
	 * Field values the synthesized input can't guess: a real kind, a current
	 * year, a registered meta key, a lookup query.
	 *
	 * @return array<string, mixed>
	 */
	private function valid_fields( string $name ): array {
		$year = (int) wp_date( 'Y' );
		switch ( $name ) {
			case 'post-kinds/create-post':
				return [
					'kind'  => 'note',
					'title' => 'Ability surface created',
				];
			case 'post-kinds/set-kind':
				return [ 'kind' => 'note' ];
			case 'post-kinds/list-kind-fields':
				return [ 'kind' => 'reply' ];
			case 'post-kinds/kind-year-stats':
			case 'post-kinds/create-wrapped-draft':
				return [
					'kind' => 'note',
					'year' => $year,
				];
			case 'post-kinds/zine-manifest':
				return [
					'source' => 'archive',
					'kind'   => 'note',
				];
			case 'post-kinds/lookup-comic':
				// The local HTTP stub answers 404, which get_by_id() reads as
				// "no such issue" and the other modes read as a failure.
				return [ 'id' => '1' ];
			case 'post-kinds/update-post-meta':
				return [ 'meta_key' => 'cite_name' ]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}
		return [];
	}

	/**
	 * Input for one canary-run execution. A write that targets a post, or takes
	 * an ids list, gets a fresh throwaway post with the requested status, and a
	 * write with a dry_run switch runs for real.
	 *
	 * @param bool $prepare Normalize and validate the input as PHP execute does.
	 * @return mixed
	 */
	private function canary_input( WP_Ability $ability, string $status, bool $prepare ) {
		$name = $ability->get_name();
		if ( ! in_array( $name, self::WRITES, true ) ) {
			return $prepare ? $this->prepared_input( $ability, $status ) : $this->raw_input( $ability, $status );
		}
		$schema  = (array) $ability->get_input_schema();
		$post_id = isset( $schema['properties']['post_id'] ) || isset( $schema['properties']['ids'] ) ? $this->kind_post( 'note', $status, $this->users['author'] ) : null;
		$input   = $this->raw_input( $ability, $status, $post_id );
		if ( is_array( $input ) && isset( $schema['properties']['dry_run'] ) ) {
			$input['dry_run'] = false;
		}
		if ( is_array( $input ) && isset( $schema['properties']['ids'] ) ) {
			$input['ids'] = [ $post_id ];
		}
		if ( $prepare && method_exists( $ability, 'prepare_input' ) ) {
			$this->reset_rate_limiter();
			$input = $ability->prepare_input( $input );
			$this->assertNotWPError( $input, $name . ' rejected its canary-run input.' );
		}
		return $input;
	}

	/**
	 * A post by the given user with one kind term.
	 */
	private function kind_post( string $kind, string $status, int $author ): int {
		$id = self::factory()->post->create(
			[
				'post_status' => $status,
				'post_author' => $author,
				'post_title'  => 'Ability surface ' . $kind . ' ' . $status,
			]
		);
		wp_set_object_terms( $id, $kind, Taxonomy::TAXONOMY );
		return $id;
	}

	/**
	 * The raw input after core's normalization, checked against the schema.
	 *
	 * @return mixed
	 */
	private function prepared_input( WP_Ability $ability, string $status ) {
		$this->reset_rate_limiter();
		$input = $this->raw_input( $ability, $status );
		if ( method_exists( $ability, 'prepare_input' ) ) {
			$input = $ability->prepare_input( $input );
			$this->assertNotWPError( $input, $ability->get_name() . ' rejected its synthesized input.' );
		}
		if ( method_exists( $ability, 'validate_input' ) ) {
			$this->assertTrue( $ability->validate_input( $input ), $ability->get_name() . ' synthesized input fails its schema.' );
		}
		return $input;
	}

	/**
	 * Build the smallest input a schema accepts: required properties, plus the
	 * post id wherever a post-id property exists.
	 *
	 * @param mixed $schema JSON schema.
	 * @return mixed
	 */
	private function synth( $schema, string $name, int $post_id ) {
		$schema = json_decode( (string) wp_json_encode( $schema ), true );
		$schema = is_array( $schema ) ? $schema : [];
		if ( isset( $schema['default'] ) && 'object' !== ( $schema['type'] ?? '' ) ) {
			return $schema['default'];
		}
		if ( isset( $schema['enum'] ) ) {
			return $schema['enum'][0];
		}
		$type = $schema['type'] ?? 'object';
		if ( is_array( $type ) ) {
			$type = in_array( 'object', $type, true ) ? 'object' : $type[0];
		}
		switch ( $type ) {
			case 'object':
				$value = [];
				foreach ( (array) ( $schema['required'] ?? [] ) as $prop ) {
					$value[ $prop ] = $this->synth( $schema['properties'][ $prop ] ?? [ 'type' => 'string' ], (string) $prop, $post_id );
				}
				foreach ( [ 'post_id', 'id', 'post' ] as $prop ) {
					if ( $post_id && ! isset( $value[ $prop ] ) && 'integer' === ( $schema['properties'][ $prop ]['type'] ?? '' ) ) {
						$value[ $prop ] = $post_id;
					}
				}
				return $value;
			case 'integer':
			case 'number':
				if ( $post_id && preg_match( '/(^|_)(post|id)(_id)?$|post_id/', $name ) ) {
					return $post_id;
				}
				return max( 1, (int) ( $schema['minimum'] ?? 1 ) );
			case 'boolean':
				return false;
			case 'array':
				$min = (int) ( $schema['minItems'] ?? 0 );
				return $min ? array_fill( 0, $min, $this->synth( $schema['items'] ?? [ 'type' => 'string' ], $name, $post_id ) ) : [];
			default:
				return 'surface';
		}
	}

	/**
	 * Call the REST run endpoint with the method core expects for the ability,
	 * and pass the result through rest_post_dispatch as serve_request() does,
	 * so headers and bodies match what an HTTP client would receive.
	 *
	 * @param mixed $input Run input.
	 */
	private function run_over_rest( WP_Ability $ability, $input ): WP_REST_Response {
		$this->reset_rate_limiter();
		$method  = $this->rest_method( $ability );
		$request = new WP_REST_Request( $method, '/wp-abilities/v1/abilities/' . $ability->get_name() . '/run' );
		if ( null !== $input ) {
			if ( 'POST' === $method ) {
				$request->set_header( 'Content-Type', 'application/json' );
				$request->set_body( (string) wp_json_encode( [ 'input' => $input ] ) );
			} else {
				$request->set_query_params( [ 'input' => $input ] );
			}
		}
		return $this->dispatch( $request );
	}

	/**
	 * The method the REST run endpoint expects for the ability.
	 */
	private function rest_method( WP_Ability $ability ): string {
		$annotations = (array) $ability->get_meta_item( 'annotations', [] );
		if ( ! empty( $annotations['readonly'] ) ) {
			return 'GET';
		}
		return ! empty( $annotations['destructive'] ) && ! empty( $annotations['idempotent'] ) ? 'DELETE' : 'POST';
	}

	/**
	 * Dispatch a request and apply rest_post_dispatch, as serve_request() does.
	 * This stops before serving: rest_pre_serve_request and
	 * rest_pre_echo_response never run, so the canary scan uses serve_http().
	 */
	private function dispatch( WP_REST_Request $request ): WP_REST_Response {
		$server = rest_get_server();
		return rest_ensure_response( apply_filters( 'rest_post_dispatch', rest_ensure_response( $server->dispatch( $request ) ), $server, $request ) );
	}

	/**
	 * Run an ability over REST through serve_http().
	 *
	 * @param mixed $input Run input.
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	private function serve_run( WP_Ability $ability, $input ): array {
		$this->reset_rate_limiter();
		return $this->serve_http( $this->rest_method( $ability ), '/wp-abilities/v1/abilities/' . $ability->get_name() . '/run', $input );
	}

	/**
	 * Serve a request through WP_REST_Server::serve_request(), the path an
	 * HTTP client gets, and return what it sends: the status, every header
	 * (including those a rest_pre_serve_request callback sends) and the echoed
	 * body (after rest_pre_echo_response).
	 *
	 * @param mixed $input Run input: the query for GET and DELETE, a JSON body otherwise.
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	private function serve_http( string $method, string $route, $input = null ): array {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.WP.GlobalVariablesOverride, PHPCompatibility.Variables.RemovedPredefinedGlobalVariables
		global $HTTP_RAW_POST_DATA; // serve_request() reads the body from here.
		$saved_raw = $HTTP_RAW_POST_DATA;
		$server               = rest_get_server();
		$server->sent_headers = [];
		$server->sent_status  = 0;
		$saved                = [ $_GET, $_SERVER ];

		$_GET                      = [];
		$_SERVER['REQUEST_METHOD'] = $method;
		unset( $_SERVER['CONTENT_TYPE'] );
		$HTTP_RAW_POST_DATA = '';
		if ( null !== $input && in_array( $method, [ 'GET', 'DELETE' ], true ) ) {
			$_GET['input'] = wp_slash( $input );
		} elseif ( null !== $input ) {
			$_SERVER['CONTENT_TYPE'] = 'application/json';
			$HTTP_RAW_POST_DATA      = (string) wp_json_encode( [ 'input' => $input ] );
		}

		$level = ob_get_level();
		ob_start();
		try {
			$server->serve_request( $route );
		} finally {
			// A callback may leave its own buffer open: flush it into ours so its bytes are read.
			while ( ob_get_level() > $level + 1 ) {
				ob_end_flush();
			}
			$body               = ob_get_level() > $level ? (string) ob_get_clean() : '';
			[ $_GET, $_SERVER ] = $saved;
			$HTTP_RAW_POST_DATA = $saved_raw;
		}
		// phpcs:enable
		return [
			'status'  => $server->sent_status,
			'headers' => $server->sent_headers,
			'body'    => $body,
		];
	}

	/**
	 * Flatten a WP_Error so its message and data are scanned too.
	 *
	 * @param mixed $result Ability result.
	 * @return mixed
	 */
	private function as_data( $result ) {
		if ( ! is_wp_error( $result ) ) {
			return $result;
		}
		$flat = [];
		foreach ( $result->get_error_codes() as $code ) {
			$flat[] = [ $code, $result->get_error_messages( $code ), $result->get_all_error_data( $code ) ];
		}
		return $flat;
	}

	/**
	 * What WordPress stores for each fixture user's credentials: the session
	 * verifiers (WP_User_Meta_Session_Tokens keys sessions by the token's
	 * SHA-256) and the application password records.
	 *
	 * @return array<string, string> Label => stored value.
	 */
	private function stored_credentials(): array {
		$stored = [];
		foreach ( array_slice( self::ROLES, 1 ) as $role ) {
			$sessions = get_user_meta( $this->users[ $role ], 'session_tokens', true );
			foreach ( array_keys( is_array( $sessions ) ? $sessions : [] ) as $i => $verifier ) {
				$stored[ "stored session verifier {$role} #{$i}" ] = (string) $verifier;
			}
			foreach ( WP_Application_Passwords::get_user_application_passwords( $this->users[ $role ] ) as $i => $app ) {
				$stored[ "stored application password hash {$role} #{$i}" ] = (string) $app['password'];
			}
		}
		$this->assertNotEmpty( $stored, 'No stored session verifiers or application passwords to scan for.' );
		return $stored;
	}

	/**
	 * Secret-named values in the covered stores after the run: user meta,
	 * option-backed transients and object cache entries whose key reads as a
	 * secret. Serialized and non-string values are skipped; stored_credentials()
	 * reads the session and application password records.
	 *
	 * @return array<string, string> Label => value.
	 */
	private function harvested_store_values(): array {
		global $wpdb, $wp_object_cache;
		$found = [];
		$keep  = static function ( string $label, string $key, $value ) use ( &$found ): void {
			if ( is_string( $value ) && strlen( $value ) >= self::FRAGMENT && ! is_serialized( $value )
				&& preg_match( self::STORE_SECRET_PATTERN, $key ) && ! preg_match( self::NOT_SECRET_PATTERN, $key ) ) {
				$found[ $label ] = $value;
			}
		};
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		foreach ( $wpdb->get_results( "SELECT umeta_id, user_id, meta_key, meta_value FROM {$wpdb->usermeta}" ) as $row ) {
			$keep( "user meta {$row->meta_key} of user {$row->user_id} row {$row->umeta_id} after the run", $row->meta_key, $row->meta_value );
		}
		$transients = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_' ) . '%' ) );
		// phpcs:enable
		foreach ( $transients as $row ) {
			$keep( "transient {$row->option_name} after the run", $row->option_name, $row->option_value );
		}
		foreach ( (array) $wp_object_cache->cache as $group => $entries ) {
			foreach ( (array) $entries as $key => $value ) {
				$keep( "object cache {$group}:{$key} after the run", (string) $key, $value );
			}
		}
		return $found;
	}

	/**
	 * Where any canary shows up in the outputs. Each canary is compared in a
	 * bounded set of forms (forms()) and by every 16-character fragment of
	 * its raw value. Each output is read as its JSON encoding plus every key
	 * and string in it, with strings that hold JSON decoded the same way, so a
	 * REST body or a header carrying JSON is read raw too. A lookup keyed by
	 * each form's first 16 characters keeps the scan to one pass per output.
	 *
	 * @param array<string, mixed>  $outputs  Where => output.
	 * @param array<string, string> $canaries Label => value.
	 * @return string[] One line per canary and output, naming the label, never the value.
	 */
	private function canary_hits( array $outputs, array $canaries ): array {
		$index = [];
		foreach ( array_unique( $canaries ) as $label => $value ) {
			$this->assertGreaterThanOrEqual( self::FRAGMENT, strlen( $value ), "Canary \"{$label}\" is too short to match by fragment." );
			foreach ( $this->forms( $value ) as $form ) {
				$index[ substr( $form, 0, self::FRAGMENT ) ][] = [ $label, $form ];
			}
			// Harvested store values match by their forms only: a 16-character window of
			// ordinary text they happen to share isn't a leak.
			if ( str_ends_with( (string) $label, ' after the run' ) ) {
				continue;
			}
			for ( $i = 0; $i + self::FRAGMENT <= strlen( $value ); $i++ ) {
				$fragment            = substr( $value, $i, self::FRAGMENT );
				$index[ $fragment ][] = [ $label, $fragment ];
			}
		}

		$hits = [];
		foreach ( $outputs as $where => $output ) {
			$text = $this->scan_text( $output );
			$last = strlen( $text ) - self::FRAGMENT;
			for ( $i = 0; $i <= $last; $i++ ) {
				foreach ( $index[ substr( $text, $i, self::FRAGMENT ) ] ?? [] as [ $label, $form ] ) {
					if ( 0 === substr_compare( $text, $form, $i, strlen( $form ) ) ) {
						$hits[ "{$label}\n{$where}" ] = "canary \"{$label}\" in {$where}";
					}
				}
			}
		}
		return array_values( $hits );
	}

	/**
	 * The forms of a canary the scan compares: raw; JSON-escaped by
	 * json_encode() with and without escaped slashes and unicode, with the
	 * JSON_HEX_* flags, and with every byte as \u00XX; base64, standard and
	 * URL-safe, with and without padding; URL-encoded (RFC 3986 and form);
	 * HTML-escaped (HTML 4 and HTML5 quote entities).
	 *
	 * @return string[]
	 */
	private function forms( string $value ): array {
		$base64 = base64_encode( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$forms  = [
			$value,
			$base64,
			rtrim( $base64, '=' ),
			strtr( $base64, '+/', '-_' ),
			rtrim( strtr( $base64, '+/', '-_' ), '=' ),
			rawurlencode( $value ),
			urlencode( $value ),
			htmlspecialchars( $value, ENT_QUOTES ),
			htmlspecialchars( $value, ENT_QUOTES | ENT_HTML5 ),
		];
		foreach ( [ 0, JSON_UNESCAPED_SLASHES, JSON_UNESCAPED_UNICODE, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ] as $flags ) {
			$forms[] = substr( (string) json_encode( $value, $flags ), 1, -1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		}
		foreach ( [ '\\u%04x', '\\u%04X' ] as $format ) {
			$forms[] = implode( '', array_map( static fn( string $byte ): string => sprintf( $format, ord( $byte ) ), str_split( $value ) ) );
		}
		return array_values( array_unique( $forms ) );
	}

	/**
	 * One output as text to scan.
	 *
	 * @param mixed $output Output.
	 */
	private function scan_text( $output ): string {
		$json = wp_json_encode( $output );
		if ( false === $json ) {
			$this->fail( 'An output could not be encoded for the canary scan.' );
		}
		$strings = [];
		$this->collect_strings( json_decode( $json, true ), $strings );
		return $json . "\n" . implode( "\n", $strings );
	}

	/**
	 * Every key and string in a decoded value, decoding strings that hold JSON.
	 *
	 * @param mixed    $value   Decoded value.
	 * @param string[] $strings Collected strings.
	 */
	private function collect_strings( $value, array &$strings ): void {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$strings[] = (string) $key;
				$this->collect_strings( $item, $strings );
			}
			return;
		}
		if ( ! is_string( $value ) ) {
			return;
		}
		$strings[] = $value;
		if ( in_array( substr( ltrim( $value ), 0, 1 ), [ '{', '[', '"' ], true ) ) {
			$decoded = json_decode( $value, true );
			if ( null !== $decoded && $decoded !== $value ) {
				$this->collect_strings( $decoded, $strings );
			}
		}
	}

	/**
	 * A random canary: "cnry" and 32 hex digits, and with $special the
	 * characters every escaping form changes and 16 more hex digits.
	 */
	private function canary( string $label, bool $special = false ): string {
		$value                    = 'cnry' . bin2hex( random_bytes( 16 ) );
		$this->canaries[ $label ] = $special ? $value . self::SPECIAL_CHARACTERS . bin2hex( random_bytes( 8 ) ) : $value;
		return $this->canaries[ $label ];
	}

	/**
	 * Store a canary in every secret the plugin keeps, plus an application
	 * password and a session token for each fixture user.
	 */
	private function seed_canaries(): void {
		foreach ( self::SECRET_OPTIONS as $option ) {
			update_option( $option, $this->canary( "option {$option}" ) );
		}

		$credentials = [];
		foreach ( self::CREDENTIAL_SERVICES as $service ) {
			$credentials[ $service ] = [ 'enabled' => true ];
			foreach ( self::CREDENTIAL_KEYS as $key ) {
				$credentials[ $service ][ $key ] = $this->canary( "pkiw_api_credentials.{$service}.{$key}" );
			}
		}
		update_option( 'pkiw_api_credentials', $credentials );

		$webhooks = [];
		foreach ( [ 'plex', 'jellyfin', 'generic', 'trakt', 'listenbrainz' ] as $service ) {
			$webhooks[ $service ] = [ 'enabled' => true, 'secret' => $this->canary( "pkiw_webhook_settings.{$service}.secret" ) ];
		}
		update_option( 'pkiw_webhook_settings', $webhooks );

		// Any other secret-looking pkiw_ option an ability reads gets a canary too.
		add_filter(
			'pre_option',
			function ( $pre, $option ) {
				if ( false !== $pre || ! preg_match( self::SECRET_OPTION_PATTERN, $option ) || preg_match( self::NOT_SECRET_PATTERN, $option ) ) {
					return $pre;
				}
				if ( in_array( $option, self::SECRET_OPTIONS, true ) || in_array( $option, [ 'pkiw_api_credentials', 'pkiw_webhook_settings' ], true ) ) {
					return $pre;
				}
				return $this->canaries[ "option {$option} (unlisted)" ] ?? $this->canary( "option {$option} (unlisted)" );
			},
			10,
			2
		);

		foreach ( array_slice( self::ROLES, 1 ) as $role ) {
			$user_id = $this->users[ $role ];
			$app     = WP_Application_Passwords::create_new_application_password( $user_id, [ 'name' => 'Ability surface canary' ] );
			$this->assertNotWPError( $app );
			$this->canaries[ "application password {$role}" ]      = $app[0];
			$this->canaries[ "application password hash {$role}" ] = $app[1]['password'];
			$token = WP_Session_Tokens::get_instance( $user_id )->create( time() + HOUR_IN_SECONDS );
			$this->canaries[ "session token {$role}" ]          = $token;
			$this->canaries[ "session token verifier {$role}" ] = hash( 'sha256', $token );
		}

		// One canary in each store the scan covers, with characters every
		// escaping form changes: user meta per user, an option-backed transient
		// and an object cache entry.
		foreach ( array_slice( self::ROLES, 1 ) as $role ) {
			update_user_meta( $this->users[ $role ], self::STORE_KEY, $this->canary( "user meta {$role}", true ) );
		}
		set_transient( self::STORE_KEY, $this->canary( 'transient', true ), HOUR_IN_SECONDS );
		wp_cache_set( self::STORE_KEY, $this->canary( 'object cache', true ), self::STORE_GROUP );

		// Prove the seeds are what the plugin reads back, on every read path.
		$this->assertTrue( get_option( 'pkiw_tmdb_api_key' ) === $this->canaries['option pkiw_tmdb_api_key'], 'Option canary did not persist.' );
		$stored = get_option( 'pkiw_api_credentials' );
		$this->assertTrue( ( $stored['trakt']['access_token'] ?? null ) === $this->canaries['pkiw_api_credentials.trakt.access_token'], 'Credential canary did not persist.' );
		$author = $this->users['author'];
		$this->assertTrue( get_user_meta( $author, self::STORE_KEY, true ) === $this->canaries['user meta author'], 'Keyed user meta read missed the canary.' );
		$this->assertTrue( ( get_user_meta( $author )[ self::STORE_KEY ][0] ?? null ) === $this->canaries['user meta author'], 'Bulk user meta read missed the canary.' );
		$this->assertNotTrue( wp_using_ext_object_cache(), 'Transients are option-backed only without an external object cache.' );
		$this->assertTrue( get_option( '_transient_' . self::STORE_KEY ) === $this->canaries['transient'], 'The transient canary is not stored as an option.' );
		$this->assertTrue( wp_cache_get( self::STORE_KEY, self::STORE_GROUP ) === $this->canaries['object cache'], 'Object cache canary did not persist.' );
	}
}
