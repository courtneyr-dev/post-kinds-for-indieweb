<?php
/**
 * Game identity: the game_ref post meta and its normalizer.
 *
 * A game_ref names the game an activity is about with namespaced provider
 * IDs, an optional catalog record, a classification, a public snapshot and
 * how the match was made. This class is the one place that turns provider
 * URLs and IDs into `{provider, type, id}` triples. Outpost, the theme and
 * abilities call it instead of mapping game metadata themselves.
 *
 * Saving a game_ref mirrors its IDs into the per-provider play keys the
 * play archive and cards already read, so existing groups keep working.
 *
 * @package PKIW
 * @since 1.11.0
 */

declare(strict_types=1);

namespace PKIW;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalizes game identity and owns the `_pkiw_game_ref` meta.
 *
 * @since 1.11.0
 */
final class Game_Ref {

	/**
	 * The game_ref post meta key.
	 *
	 * @var string
	 */
	public const META_KEY = '_pkiw_game_ref';

	/**
	 * Known providers and their types.
	 *
	 * @var array<string, string[]>
	 */
	public const TYPES = [
		'bgg'           => [ 'boardgame', 'boardgameexpansion', 'boardgameversion' ],
		'rpggeek'       => [ 'rpgitem' ],
		'videogamegeek' => [ 'videogame' ],
		'rawg'          => [ 'game' ],
		'steam'         => [ 'app' ],
		'igdb'          => [ 'game' ],
	];

	/**
	 * Values `classification` may hold. '' means none.
	 *
	 * @var string[]
	 */
	public const CLASSIFICATIONS = [ '', 'tabletop', 'card', 'dice', 'rpg', 'solo-rpg', 'journaling-rpg', 'video' ];

	/**
	 * Values `match` may hold. '' means not recorded.
	 *
	 * @var string[]
	 */
	public const MATCHES = [ '', 'id', 'selected', 'unresolved' ];

	/**
	 * The only catalog plugin a game_ref may point at.
	 *
	 * @var string
	 */
	public const CATALOG_PLUGIN = 'games-collector';

	/**
	 * Play meta keys the mirror writes, each with the `provider:type`
	 * pairs it takes, first match wins.
	 *
	 * A BGG version ID isn't a game ID, and the play card cites
	 * `_pkiw_play_bgg_id` under `/boardgame/`, so versions don't mirror.
	 * RPGGeek and VideoGameGeek IDs have no play key.
	 *
	 * @var array<string, string[]>
	 */
	public const MIRROR = [
		'_pkiw_play_bgg_id'   => [ 'bgg:boardgame', 'bgg:boardgameexpansion' ],
		'_pkiw_play_rawg_id'  => [ 'rawg:game' ],
		'_pkiw_play_steam_id' => [ 'steam:app' ],
		'_pkiw_play_igdb_id'  => [ 'igdb:game' ],
	];

	/**
	 * Kinds whose game_ref never writes the play keys.
	 *
	 * The play keys are play facts. A review names its game in game_ref
	 * alone, so it never joins a play group or a play count.
	 *
	 * @var string[]
	 */
	public const UNMIRRORED_KINDS = [ 'review' ];

	/**
	 * Snapshot fields, in stored order.
	 *
	 * @var string[]
	 */
	private const SNAPSHOT_FIELDS = [ 'title', 'url', 'year', 'cover_url', 'cover_alt', 'captured_at' ];

	/**
	 * Whether register() has run.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Add the mirror hooks. Safe to call more than once.
	 *
	 * @since 1.11.0
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;

		add_action( 'added_post_meta', [ self::class, 'on_meta_saved' ], 10, 4 );
		add_action( 'updated_post_meta', [ self::class, 'on_meta_saved' ], 10, 4 );
	}

	/**
	 * Register the game_ref meta on a post type.
	 *
	 * Meta_Fields calls this for every post type it registers its own
	 * fields on, so game_ref follows the same storage mode.
	 *
	 * @since 1.11.0
	 *
	 * @param string   $post_type     Post type.
	 * @param callable $auth_callback Meta auth callback.
	 * @return void
	 */
	public static function register_meta( string $post_type, callable $auth_callback ): void {
		register_post_meta(
			$post_type,
			self::META_KEY,
			[
				'type'              => 'object',
				'description'       => __( 'The game this post is about: provider IDs, catalog record, classification, public snapshot and match.', 'post-kinds-for-indieweb-in-block-themes' ),
				'single'            => true,
				'sanitize_callback' => [ self::class, 'sanitize' ],
				'auth_callback'     => $auth_callback,
				'show_in_rest'      => [ 'schema' => self::schema() ],
			]
		);
	}

	/**
	 * The game_ref REST schema.
	 *
	 * @since 1.11.0
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		$id = [
			'type'                 => 'object',
			'properties'           => [
				'provider' => [ 'type' => 'string' ],
				'type'     => [ 'type' => 'string' ],
				'id'       => [ 'type' => 'string' ],
			],
			'required'             => [ 'provider', 'type', 'id' ],
			'additionalProperties' => false,
		];

		$snapshot = [];
		foreach ( self::SNAPSHOT_FIELDS as $field ) {
			$snapshot[ $field ] = [ 'type' => 'string' ];
		}

		return [
			'type'                 => 'object',
			'description'          => __( 'The game this post is about.', 'post-kinds-for-indieweb-in-block-themes' ),
			'properties'           => [
				'ids'            => [
					'type'  => 'array',
					'items' => $id,
				],
				'catalog'        => [
					'type'                 => [ 'object', 'null' ],
					'properties'           => [
						'plugin'  => [
							'type' => 'string',
							'enum' => [ self::CATALOG_PLUGIN ],
						],
						'post_id' => [
							'type'    => 'integer',
							'minimum' => 1,
						],
					],
					'additionalProperties' => false,
				],
				'classification' => [
					'type' => 'string',
					'enum' => self::CLASSIFICATIONS,
				],
				'snapshot'       => [
					'type'                 => 'object',
					'properties'           => $snapshot,
					'additionalProperties' => false,
				],
				'match'          => [
					'type' => 'string',
					'enum' => self::MATCHES,
				],
				'expands'        => [ 'type' => [ 'object', 'null' ] ] + array_diff_key( $id, [ 'type' => true ] ),
				'standalone'     => [ 'type' => 'boolean' ],
			],
			'additionalProperties' => false,
		];
	}

	/**
	 * Normalize one game ID.
	 *
	 * Takes a `{provider, type, id}` array, a `provider:type:id` string or a
	 * provider URL. A known `provider:type` pair is lower-cased and needs a
	 * positive integer ID. Any other pair is kept verbatim, trimmed and
	 * stripped of tags, never dropped.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $input ID in any accepted form.
	 * @return array{provider: string, type: string, id: string}|null Triple, or null when the input names no valid ID.
	 */
	public static function normalize_id( mixed $input ): ?array {
		if ( is_string( $input ) ) {
			$input = trim( $input );
			if ( 1 === preg_match( '#^[a-z][a-z0-9+.-]*://#i', $input ) || str_starts_with( $input, '//' ) ) {
				return self::from_url( $input );
			}
			$parts = explode( ':', $input, 3 );
			if ( 3 !== count( $parts ) ) {
				return null;
			}
			$input = [
				'provider' => $parts[0],
				'type'     => $parts[1],
				'id'       => $parts[2],
			];
		}

		if ( ! is_array( $input ) ) {
			return null;
		}

		$parts = [];
		foreach ( [ 'provider', 'type', 'id' ] as $part ) {
			$value = $input[ $part ] ?? null;
			if ( is_int( $value ) ) {
				$value = (string) $value;
			}
			if ( ! is_string( $value ) ) {
				return null;
			}
			$value = sanitize_text_field( $value );
			if ( '' === $value ) {
				return null;
			}
			$parts[ $part ] = $value;
		}

		$provider = strtolower( $parts['provider'] );
		$type     = strtolower( $parts['type'] );
		if ( in_array( $type, self::TYPES[ $provider ] ?? [], true ) ) {
			if ( 1 !== preg_match( '/^[1-9][0-9]*$/', $parts['id'] ) ) {
				return null;
			}

			return [
				'provider' => $provider,
				'type'     => $type,
				'id'       => $parts['id'],
			];
		}

		return [
			'provider' => $parts['provider'],
			'type'     => $parts['type'],
			'id'       => $parts['id'],
		];
	}

	/**
	 * The game ID a provider URL names.
	 *
	 * BoardGameGeek, RPGGeek and VideoGameGeek item pages, RAWG game pages
	 * with a numeric ID and Steam store app pages. An `rpgitem` page on
	 * boardgamegeek.com is an RPGGeek item: the Geek sites share item IDs.
	 * IGDB pages and most RAWG pages are addressed by slug, so they name no
	 * ID here.
	 *
	 * @since 1.11.0
	 *
	 * @param string $url URL.
	 * @return array{provider: string, type: string, id: string}|null Triple, or null.
	 */
	public static function from_url( string $url ): ?array {
		$parts  = wp_parse_url( trim( $url ) );
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		if ( ! is_array( $parts ) || ! in_array( $scheme, [ 'http', 'https' ], true ) ) {
			return null;
		}

		$host = strtolower( (string) ( $parts['host'] ?? '' ) );
		$host = str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host;
		$path = (string) ( $parts['path'] ?? '' );

		$patterns = [
			'boardgamegeek.com'      => '#^/(boardgame|boardgameexpansion|boardgameversion|rpgitem)/([0-9]+)(?:/|$)#',
			'rpggeek.com'            => '#^/(rpgitem)/([0-9]+)(?:/|$)#',
			'videogamegeek.com'      => '#^/(videogame)/([0-9]+)(?:/|$)#',
			'rawg.io'                => '#^/(games)/([0-9]+)/?$#',
			'store.steampowered.com' => '#^/(app)/([0-9]+)(?:/|$)#',
		];
		if ( ! isset( $patterns[ $host ] ) || 1 !== preg_match( $patterns[ $host ], $path, $matches ) ) {
			return null;
		}

		$provider = match ( $host ) {
			'boardgamegeek.com'      => 'rpgitem' === $matches[1] ? 'rpggeek' : 'bgg',
			'rpggeek.com'            => 'rpggeek',
			'videogamegeek.com'      => 'videogamegeek',
			'rawg.io'                => 'rawg',
			default                  => 'steam',
		};

		return self::normalize_id(
			[
				'provider' => $provider,
				'type'     => 'rawg' === $provider ? 'game' : $matches[1],
				'id'       => $matches[2],
			]
		);
	}

	/**
	 * The game ID for a BGG XML API item type, the `type` attribute the
	 * BoardGameGeek client reads.
	 *
	 * @since 1.11.0
	 *
	 * @param string $type Item type: boardgame, boardgameexpansion, boardgameversion, rpgitem or videogame.
	 * @param string $id   Item ID.
	 * @return array{provider: string, type: string, id: string}|null Triple, or null for another type or a bad ID.
	 */
	public static function from_geek_type( string $type, string $id ): ?array {
		$provider = match ( $type ) {
			'boardgame', 'boardgameexpansion', 'boardgameversion' => 'bgg',
			'rpgitem'   => 'rpggeek',
			'videogame' => 'videogamegeek',
			default     => '',
		};
		if ( '' === $provider ) {
			return null;
		}

		$ref = self::normalize_id(
			[
				'provider' => $provider,
				'type'     => $type,
				'id'       => $id,
			]
		);

		return null !== $ref && self::is_known( $ref ) ? $ref : null;
	}

	/**
	 * Whether a triple is a known `provider:type` pair.
	 *
	 * @since 1.11.0
	 *
	 * @param array{provider: string, type: string, id: string} $id Triple from normalize_id().
	 * @return bool
	 */
	public static function is_known( array $id ): bool {
		return in_array( $id['type'] ?? '', self::TYPES[ $id['provider'] ?? '' ] ?? [], true );
	}

	/**
	 * The public page a game ID cites.
	 *
	 * Each type keeps its own path: an expansion cites `/boardgameexpansion/`
	 * and an RPGGeek item cites rpggeek.com, never `/boardgame/`.
	 *
	 * @since 1.11.0
	 *
	 * @param array{provider: string, type: string, id: string} $id Triple from normalize_id().
	 * @return string URL, or '' for IGDB (pages use slugs) and unknown providers.
	 */
	public static function citation_url( array $id ): string {
		if ( ! self::is_known( $id ) ) {
			return '';
		}

		return match ( $id['provider'] ) {
			'bgg'           => 'https://boardgamegeek.com/' . $id['type'] . '/' . $id['id'],
			'rpggeek'       => 'https://rpggeek.com/rpgitem/' . $id['id'],
			'videogamegeek' => 'https://videogamegeek.com/videogame/' . $id['id'],
			'rawg'          => 'https://rawg.io/games/' . $id['id'],
			'steam'         => 'https://store.steampowered.com/app/' . $id['id'],
			default         => '',
		};
	}

	/**
	 * Sanitize a game_ref.
	 *
	 * Returns every key, with an empty value for anything missing or
	 * invalid. Nothing is inferred: no placeholder ID for a game without
	 * IDs, and an `unresolved` match stays unresolved.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $value Raw game_ref.
	 * @return array{ids: array<int, array{provider: string, type: string, id: string}>, catalog: array{plugin: string, post_id: int}|null, classification: string, snapshot: array<string, string>, match: string, expands: array{provider: string, type: string, id: string}|null, standalone: bool}
	 */
	public static function sanitize( mixed $value ): array {
		$value = is_array( $value ) ? $value : [];

		$ids = [];
		foreach ( is_array( $value['ids'] ?? null ) ? $value['ids'] : [] as $raw ) {
			$id = self::normalize_id( $raw );
			if ( null !== $id ) {
				$ids[ implode( ':', $id ) ] = $id;
			}
		}

		$catalog = null;
		$raw     = $value['catalog'] ?? null;
		if ( is_array( $raw ) && self::CATALOG_PLUGIN === ( $raw['plugin'] ?? null ) && is_numeric( $raw['post_id'] ?? null ) && (int) $raw['post_id'] > 0 ) {
			$catalog = [
				'plugin'  => self::CATALOG_PLUGIN,
				'post_id' => (int) $raw['post_id'],
			];
		}

		$classification = $value['classification'] ?? '';
		$match          = $value['match'] ?? '';

		return [
			'ids'            => array_values( $ids ),
			'catalog'        => $catalog,
			'classification' => in_array( $classification, self::CLASSIFICATIONS, true ) ? $classification : '',
			'snapshot'       => self::sanitize_snapshot( $value['snapshot'] ?? null ),
			'match'          => in_array( $match, self::MATCHES, true ) ? $match : '',
			'expands'        => isset( $value['expands'] ) ? self::normalize_id( $value['expands'] ) : null,
			'standalone'     => true === ( $value['standalone'] ?? false ),
		];
	}

	/**
	 * Whether two game_refs name the same work: they share a namespaced ID.
	 *
	 * The same title with different or missing IDs is two works.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $a A game_ref.
	 * @param mixed $b Another game_ref.
	 * @return bool
	 */
	public static function same_work( mixed $a, mixed $b ): bool {
		$keys = static fn( mixed $ref ): array => array_map(
			static fn( array $id ): string => implode( ':', $id ),
			self::sanitize( $ref )['ids']
		);

		return [] !== array_intersect( $keys( $a ), $keys( $b ) );
	}

	/**
	 * Mirror a saved game_ref into the per-provider play keys.
	 *
	 * Hooked to `added_post_meta` and `updated_post_meta`.
	 *
	 * @since 1.11.0
	 *
	 * @param int    $meta_id    Meta ID. Unused.
	 * @param int    $post_id    Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Saved value.
	 * @return void
	 */
	public static function on_meta_saved( $meta_id, $post_id, $meta_key, $meta_value ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Hook signature.
		if ( self::META_KEY !== $meta_key ) {
			return;
		}

		$post_type = get_post_type( (int) $post_id );
		if ( false === $post_type || ! registered_meta_key_exists( 'post', self::META_KEY, $post_type ) ) {
			return;
		}

		if ( has_term( self::UNMIRRORED_KINDS, Taxonomy::TAXONOMY, (int) $post_id ) ) {
			return;
		}

		self::mirror( (int) $post_id, self::sanitize( $meta_value ) );
	}

	/**
	 * Write the per-provider play keys a game_ref names.
	 *
	 * A ref that names an ID for at least one key owns all four: each key
	 * gets its first matching ID, and a key with none is deleted, so a play
	 * moves to the group its new ref names. A ref that names none of them
	 * (no IDs, unknown providers, RPGGeek only) leaves the keys alone, so a
	 * legacy play keeps its group.
	 *
	 * @since 1.11.0
	 *
	 * @param int                  $post_id Post ID.
	 * @param array<string, mixed> $ref     Sanitized game_ref.
	 * @return void
	 */
	private static function mirror( int $post_id, array $ref ): void {
		$values = array_fill_keys( array_keys( self::MIRROR ), '' );
		foreach ( self::MIRROR as $key => $pairs ) {
			foreach ( $ref['ids'] as $id ) {
				if ( in_array( $id['provider'] . ':' . $id['type'], $pairs, true ) ) {
					$values[ $key ] = $id['id'];
					break;
				}
			}
		}

		if ( [] === array_filter( $values, static fn( string $v ): bool => '' !== $v ) ) {
			return;
		}

		foreach ( $values as $key => $value ) {
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
	}

	/**
	 * An http(s) URL on another site, or ''.
	 *
	 * A snapshot holds external citation and cover URLs. A URL on one of
	 * this site's own hosts (own_hosts()) or a sibling site on the same
	 * multisite network, with or without `www.` or a trailing dot, could be a
	 * catalog permalink or a catalog record's image, so it's dropped
	 * (catalog rule 6).
	 *
	 * @since 1.11.0
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function external_url( string $url ): string {
		$url  = self::web_url( $url );
		$host = self::bare_host( $url );
		if ( '' === $url || '' === $host ) {
			return '';
		}

		return self::is_own_host( $host ) ? '' : $url;
	}

	/**
	 * Per-request memoization of multisite host lookups.
	 *
	 * @var array<string, bool>
	 */
	private static array $network_host_cache = [];

	/**
	 * Whether a normalized host belongs to this site, its configured hosts, or
	 * a sibling site on the same multisite network.
	 *
	 * @param string $host Bare, lower-cased host.
	 * @return bool
	 */
	private static function is_own_host( string $host ): bool {
		if ( in_array( $host, self::own_hosts(), true ) ) {
			return true;
		}

		if ( is_multisite() && function_exists( 'get_sites' ) ) {
			if ( array_key_exists( $host, self::$network_host_cache ) ) {
				return self::$network_host_cache[ $host ];
			}

			$sites = get_sites(
				[
					'domain__in'             => [ $host, 'www.' . $host ],
					'network_id'             => null,
					'number'                 => 1,
					'fields'                 => 'ids',
					'update_site_cache'      => false,
					'update_site_meta_cache' => false,
				]
			);
			$found = is_array( $sites ) && [] !== $sites;
			if ( count( self::$network_host_cache ) >= 200 ) {
				self::$network_host_cache = [];
			}
			self::$network_host_cache[ $host ] = $found;

			return $found;
		}

		return false;
	}

	/**
	 * This site's own hosts, bare: home, site, network, and uploads, plus its
	 * Pantheon platform hosts when the Pantheon constants name the site and
	 * any extra hosts added via `pkiw_game_ref_own_hosts`.
	 *
	 * Content cloned between Pantheon environments carries the dev, test
	 * and live `pantheonsite.io` hosts, and a multidev carries its own.
	 * They come from PANTHEON_SITE_NAME and PANTHEON_ENVIRONMENT only;
	 * nothing reads Pantheon.
	 *
	 * @return string[]
	 */
	private static function own_hosts(): array {
		$uploads = wp_get_upload_dir();
		$hosts   = array_map(
			static fn( string $url ): string => self::bare_host( $url ),
			[
				home_url(),
				site_url(),
				network_home_url(),
				network_site_url(),
				(string) ( $uploads['baseurl'] ?? '' ),
			]
		);

		$site = defined( 'PANTHEON_SITE_NAME' ) ? strtolower( (string) constant( 'PANTHEON_SITE_NAME' ) ) : '';
		if ( 1 === preg_match( '/^[a-z0-9-]+$/', $site ) ) {
			$env  = defined( 'PANTHEON_ENVIRONMENT' ) ? strtolower( (string) constant( 'PANTHEON_ENVIRONMENT' ) ) : '';
			$envs = array_unique( array_filter( [ 'dev', 'test', 'live', 1 === preg_match( '/^[a-z0-9-]+$/', $env ) ? $env : '' ] ) );
			foreach ( $envs as $name ) {
				$hosts[] = $name . '-' . $site . '.pantheonsite.io';
			}
		}

		$base_hosts = array_values( array_unique( array_filter( $hosts ) ) );

		/**
		 * Filters additional hosts treated as same-site for `game_ref` snapshots.
		 *
		 * Entries may be bare hostnames or full URLs. The site's built-in hosts
		 * are always kept so a filter cannot weaken same-site checks.
		 *
		 * @since 1.11.0
		 *
		 * @param string[] $hosts Site's normalized own hosts.
		 */
		$filtered = apply_filters( 'pkiw_game_ref_own_hosts', $base_hosts );
		if ( is_array( $filtered ) ) {
			foreach ( $filtered as $entry ) {
				if ( ! is_string( $entry ) ) {
					continue;
				}
				$entry = trim( $entry );
				if ( '' === $entry ) {
					continue;
				}
				if ( str_starts_with( $entry, '//' ) ) {
					$candidate = self::bare_host( 'https:' . $entry );
				} elseif ( str_contains( $entry, '://' ) ) {
					$candidate = self::bare_host( $entry );
				} else {
					$candidate = self::bare_host( 'https://' . ltrim( $entry, '/' ) );
				}
				if ( '' !== $candidate ) {
					$base_hosts[] = $candidate;
				}
			}
		}

		return array_values( array_unique( $base_hosts ) );
	}

	/**
	 * A URL's lower-cased host without a trailing dot or a leading `www.`,
	 * or ''.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function bare_host( string $url ): string {
		$host = rtrim( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), '.' );

		return str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * Sanitize a snapshot: every field a string, URLs external http(s) only.
	 *
	 * @param mixed $raw Raw snapshot.
	 * @return array<string, string>
	 */
	private static function sanitize_snapshot( mixed $raw ): array {
		$raw    = is_array( $raw ) ? $raw : [];
		$string = static fn( string $field ): string => is_scalar( $raw[ $field ] ?? null ) ? (string) $raw[ $field ] : '';

		$year        = trim( $string( 'year' ) );
		$captured_at = sanitize_text_field( $string( 'captured_at' ) );

		return [
			'title'       => sanitize_text_field( $string( 'title' ) ),
			'url'         => self::external_url( $string( 'url' ) ),
			'year'        => 1 === preg_match( '/^[0-9]{4}$/', $year ) ? $year : '',
			'cover_url'   => self::external_url( $string( 'cover_url' ) ),
			'cover_alt'   => sanitize_text_field( $string( 'cover_alt' ) ),
			'captured_at' => 1 === preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}(?:[T ][0-9:.]+(?:Z|[+-][0-9]{2}:?[0-9]{2})?)?$/', $captured_at ) ? $captured_at : '',
		];
	}

	/**
	 * An http(s) URL, or ''.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function web_url( string $url ): string {
		$url = trim( $url );

		return '' === $url ? '' : esc_url_raw( $url, [ 'http', 'https' ] );
	}
}
