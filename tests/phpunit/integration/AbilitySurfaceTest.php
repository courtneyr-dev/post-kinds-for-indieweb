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
 *   readonly, show_in_rest or mcp.public flags. After an intended change,
 *   regenerate it with PKIW_UPDATE_ABILITY_SURFACE=1 and review the diff.
 * - MATRIX is the expected permission result per role on the PHP channel and
 *   on the REST run endpoint, written out by hand from each ability's intent.
 *   It matched the WP 7.2-RC3 fixture run of 2026-11-28 cell for cell.
 * - The canary test seeds a random value into every secret the plugin stores
 *   plus an application password and a session token per role, runs every
 *   non-mutating ability as every role, and asserts no canary comes back.
 *   Failure messages name the canary's label, never its value.
 *
 * Writes go over REST only for roles PHP denies, so nothing mutates. Outbound
 * HTTP is answered locally for the whole class, so the lookup-* abilities stay offline.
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

	/** @var array<string, int> */
	private array $users = [];

	/** @var array<string, int> */
	private array $posts = [];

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
		foreach ( [ 'publish', 'private' ] as $status ) {
			$this->posts[ $status ] = self::factory()->post->create(
				[
					'post_status' => $status,
					'post_author' => $this->users['author'],
					'post_title'  => 'Ability surface ' . $status,
				]
			);
		}

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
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

	// ---------------------------------------------------------------------
	// 3. No secrets in any output.
	// ---------------------------------------------------------------------

	public function test_no_secret_reaches_any_ability_output(): void {
		$this->seed_canaries();

		$outputs = [];
		foreach ( wp_get_abilities( [ 'namespace' => 'post-kinds' ] ) as $name => $ability ) {
			$outputs[ "{$name} definition" ] = wp_json_encode(
				[ $ability->get_label(), $ability->get_description(), $ability->get_input_schema(), $ability->get_output_schema(), $ability->get_meta() ]
			);
		}

		foreach ( self::ROLES as $i => $role ) {
			wp_set_current_user( $this->users[ $role ] );
			if ( 'administrator' === $role ) {
				$list                                = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities' ) );
				$outputs['REST abilities list']      = wp_json_encode( $list->get_data() );
			}
			foreach ( self::MATRIX as $name => $by_status ) {
				if ( in_array( $name, self::WRITES, true ) ) {
					continue;
				}
				$ability = wp_get_ability( $name );
				foreach ( $by_status as $status => $expected ) {
					if ( 1 !== $expected[ $i ] ) {
						continue;
					}
					$outputs[ "{$name} php {$status} {$role}" ] = wp_json_encode( $this->as_data( $ability->execute( $this->prepared_input( $ability, $status ) ) ) );
					if ( $ability->get_meta_item( 'show_in_rest' ) ) {
						$response = $this->run_over_rest( $ability, $this->raw_input( $ability, $status ) );
						$outputs[ "{$name} rest {$status} {$role}" ] = wp_json_encode( [ $response->get_status(), $response->get_headers(), $response->get_data() ] );
					}
				}
			}
		}

		$this->assertGreaterThan( 100, count( $outputs ) );
		$this->assertGreaterThan( 200, count( $this->canaries ) );
		$hits = [];
		foreach ( $outputs as $where => $text ) {
			foreach ( $this->canaries as $label => $value ) {
				if ( str_contains( (string) $text, $value ) ) {
					$hits[] = "canary \"{$label}\" in {$where}";
				}
			}
		}
		$this->assertSame( [], $hits, 'Secret canaries reached ability output.' );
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
	private function raw_input( WP_Ability $ability, string $status ) {
		$schema = $ability->get_input_schema();
		return empty( $schema ) ? null : $this->synth( $schema, '', $this->posts[ $status ] );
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
	 * Call the REST run endpoint with the method core expects for the ability.
	 *
	 * @param mixed $input Run input.
	 */
	private function run_over_rest( WP_Ability $ability, $input ): WP_REST_Response {
		$this->reset_rate_limiter();
		$annotations = (array) $ability->get_meta_item( 'annotations', [] );
		$method      = 'POST';
		if ( ! empty( $annotations['readonly'] ) ) {
			$method = 'GET';
		} elseif ( ! empty( $annotations['destructive'] ) && ! empty( $annotations['idempotent'] ) ) {
			$method = 'DELETE';
		}
		$request = new WP_REST_Request( $method, '/wp-abilities/v1/abilities/' . $ability->get_name() . '/run' );
		if ( null !== $input ) {
			if ( 'POST' === $method ) {
				$request->set_header( 'Content-Type', 'application/json' );
				$request->set_body( (string) wp_json_encode( [ 'input' => $input ] ) );
			} else {
				$request->set_query_params( [ 'input' => $input ] );
			}
		}
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Flatten a WP_Error so its message and data are scanned too.
	 *
	 * @param mixed $result Ability result.
	 * @return mixed
	 */
	private function as_data( $result ) {
		if ( is_wp_error( $result ) ) {
			return [ $result->get_error_codes(), $result->get_error_messages(), $result->get_all_error_data() ];
		}
		return $result;
	}

	private function canary( string $label ): string {
		$this->canaries[ $label ] = 'cnry' . bin2hex( random_bytes( 12 ) );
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

		// Prove the seeds are what the plugin reads back.
		$this->assertTrue( get_option( 'pkiw_tmdb_api_key' ) === $this->canaries['option pkiw_tmdb_api_key'], 'Option canary did not persist.' );
		$stored = get_option( 'pkiw_api_credentials' );
		$this->assertTrue( ( $stored['trakt']['access_token'] ?? null ) === $this->canaries['pkiw_api_credentials.trakt.access_token'], 'Credential canary did not persist.' );
	}
}
