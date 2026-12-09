<?php
/**
 * Games Collector integration: catalog reads, visibility and version check.
 *
 * Games Collector (https://github.com/jazzsequence/games-collector) stores
 * catalog records as `gc_game` posts. This class reads them through core
 * APIs only (WP_Query, get_post, get_post_meta). It never calls the
 * `gc/v1` REST routes, which in 2.0.0 list password-protected games to
 * anonymous visitors, and it never writes a `gc_game` post or `_gc_` meta.
 * PKIW-ACQ-WISH owns the only catalog writer.
 *
 * Three parts:
 *
 * - The local source for `/post-kinds-indieweb/v1/lookup/game` (`source=local`). It
 *   registers only while Games Collector is active (see maybe_register()),
 *   so without it the route's arguments and answers stay as they were.
 * - The visibility filter for `game_ref.catalog` in REST responses. It
 *   registers whether or not Games Collector is active: a play keeps its
 *   catalog reference after Games Collector is switched off, and a reader
 *   who can't read the linked record must not see its post ID either way.
 * - The version check. Catalog writes require Games Collector 2.0.0
 *   exactly (Games Collector contract, decision D1).
 *
 * @package PKIW
 * @since   1.11.0
 */

declare(strict_types=1);

namespace PKIW\Integrations;

use PKIW\APIs\BoardGameGeek;
use PKIW\Game_Ref;
use WP_Error;
use WP_Post;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads Games Collector catalog records without depending on its code.
 *
 * @since 1.11.0
 */
final class Games_Collector {

	/**
	 * Games Collector's catalog post type.
	 *
	 * @var string
	 */
	public const POST_TYPE = 'gc_game';

	/**
	 * The one Games Collector release catalog writes support (D1).
	 *
	 * @var string
	 */
	public const SUPPORTED_VERSION = '2.0.0';

	/**
	 * The lookup source this integration adds to `/lookup/game`.
	 *
	 * @var string
	 */
	public const SOURCE = 'local';

	/**
	 * Most records one local search returns.
	 *
	 * @var int
	 */
	public const MAX_RESULTS = 20;

	/**
	 * Whether Games Collector is loaded.
	 *
	 * Games Collector 2.0.0 defines `GC_VERSION` when its main file loads.
	 *
	 * @since 1.11.0
	 *
	 * @return bool
	 */
	public static function active(): bool {
		/**
		 * Filters whether the Games Collector integration acts.
		 *
		 * @since 1.11.0
		 *
		 * @param bool $active Default: whether Games Collector is loaded.
		 */
		return (bool) apply_filters( 'pkiw_games_collector_active', defined( 'GC_VERSION' ) );
	}

	/**
	 * The active Games Collector version, or '' when none is loaded.
	 *
	 * @since 1.11.0
	 *
	 * @return string
	 */
	public static function version(): string {
		$version = defined( 'GC_VERSION' ) ? (string) constant( 'GC_VERSION' ) : '';

		/**
		 * Filters the Games Collector version the integration reports.
		 *
		 * @since 1.11.0
		 *
		 * @param string $version Default: the `GC_VERSION` constant, or ''.
		 */
		$version = apply_filters( 'pkiw_games_collector_version', $version );

		return is_string( $version ) ? $version : '';
	}

	/**
	 * Whether the active Games Collector is the supported release.
	 *
	 * True only when Games Collector is active and its version is exactly
	 * SUPPORTED_VERSION. Any other version, 2.x included, is false until the
	 * catalog contract test passes against it (decision D1). The catalog
	 * writer checks this before any write.
	 *
	 * @since 1.11.0
	 *
	 * @return bool
	 */
	public static function is_supported_version(): bool {
		return self::active() && self::SUPPORTED_VERSION === self::version();
	}

	/**
	 * Register the integration when Games Collector is active.
	 *
	 * Also registers the visibility filter, which runs either way.
	 *
	 * @since 1.11.0
	 *
	 * @return bool Whether the integration registered.
	 */
	public static function maybe_register(): bool {
		self::register_visibility();

		if ( ! self::active() ) {
			return false;
		}

		( new self() )->register();

		return true;
	}

	/**
	 * Add the local lookup source.
	 *
	 * @since 1.11.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'pkiw_lookup_game_sources', [ self::class, 'add_source' ] );
		add_filter( 'pkiw_lookup_game_pre', [ self::class, 'lookup' ], 10, 2 );
	}

	/**
	 * Add the REST filters that hide unreadable catalog references.
	 *
	 * Safe to call more than once.
	 *
	 * @since 1.11.0
	 *
	 * @return void
	 */
	public static function register_visibility(): void {
		if ( false === has_action( 'rest_api_init', [ self::class, 'hook_rest_prepare' ] ) ) {
			add_action( 'rest_api_init', [ self::class, 'hook_rest_prepare' ], 99 );
		}
	}

	/**
	 * Filter every REST post type's response for game_ref.
	 *
	 * @since 1.11.0
	 *
	 * @return void
	 */
	public static function hook_rest_prepare(): void {
		foreach ( get_post_types( [ 'show_in_rest' => true ] ) as $post_type ) {
			add_filter( 'rest_prepare_' . $post_type, [ self::class, 'filter_rest_response' ], 10, 3 );
		}
	}

	/**
	 * Add the local source to the `/lookup/game` source enum.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $sources Allowed sources.
	 * @return string[]
	 */
	public static function add_source( $sources ): array {
		$sources = is_array( $sources ) ? array_values( array_map( 'strval', $sources ) ) : [];
		if ( ! in_array( self::SOURCE, $sources, true ) ) {
			$sources[] = self::SOURCE;
		}

		return $sources;
	}

	/**
	 * Answer `/lookup/game` requests for the local source.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed           $pre     Earlier answer, or null.
	 * @param WP_REST_Request $request Lookup request.
	 * @return mixed Null for other sources, else a response or error.
	 */
	public static function lookup( $pre, $request ) {
		if ( null !== $pre || ! $request instanceof WP_REST_Request || self::SOURCE !== $request->get_param( 'source' ) ) {
			return $pre;
		}

		$id = absint( $request->get_param( 'id' ) );
		if ( $id > 0 ) {
			$post = self::readable_record( $id );
			if ( ! $post ) {
				// One answer for missing and unreadable, so the ID's existence stays private.
				return new WP_Error(
					'game_not_found',
					__( 'Game not found.', 'post-kinds-for-indieweb-in-block-themes' ),
					[ 'status' => 404 ]
				);
			}

			return new WP_REST_Response( self::describe( [ $post ] )[0] );
		}

		return new WP_REST_Response( self::search( (string) $request->get_param( 'q' ) ) );
	}

	/**
	 * Search readable catalog records by title.
	 *
	 * Each record is its own result, so two copies of one work and two
	 * works with the same title stay apart.
	 *
	 * @since 1.11.0
	 *
	 * @param string $title Title words.
	 * @return array<int, array<string, mixed>>
	 */
	public static function search( string $title ): array {
		$title = trim( $title );
		if ( '' === $title || ! post_type_exists( self::POST_TYPE ) ) {
			return [];
		}

		$query = new WP_Query(
			[
				'post_type'           => self::POST_TYPE,
				'post_status'         => 'publish',
				'has_password'        => false,
				'perm'                => 'readable',
				's'                   => $title,
				'search_columns'      => [ 'post_title' ],
				'orderby'             => [
					'title' => 'ASC',
					'ID'    => 'ASC',
				],
				'posts_per_page'      => self::MAX_RESULTS,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			]
		);

		$posts = array_values( array_filter( $query->posts, [ self::class, 'is_readable_record' ] ) );

		return self::describe( $posts );
	}

	/**
	 * A catalog record the current user may read, or null.
	 *
	 * @since 1.11.0
	 *
	 * @param int $post_id Post ID.
	 * @return WP_Post|null
	 */
	public static function readable_record( int $post_id ): ?WP_Post {
		$post = $post_id > 0 ? get_post( $post_id ) : null;

		return ( $post instanceof WP_Post && self::is_readable_record( $post ) ) ? $post : null;
	}

	/**
	 * Whether the current user may read a catalog record.
	 *
	 * Readable means a registered `gc_game` post, published, with no
	 * password, that the user may read (catalog rule 5). Drafts, private,
	 * pending, scheduled and trashed records are never readable here, even
	 * for an administrator: the lookup and REST views show public records
	 * only.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $post Post object.
	 * @return bool
	 */
	public static function is_readable_record( $post ): bool {
		return self::is_public_record( $post ) && current_user_can( 'read_post', $post->ID );
	}

	/**
	 * Whether a catalog record is public, whoever is viewing.
	 *
	 * Public means a registered `gc_game` post, published, with no
	 * password, while Games Collector's post type is registered. There is
	 * no capability check: a logged-out visitor holds no `read` cap. Live
	 * record fields need is_readable_record().
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $post Post object.
	 * @return bool
	 */
	public static function is_public_record( $post ): bool {
		return post_type_exists( self::POST_TYPE ) && self::is_public_row( $post );
	}

	/**
	 * Whether a stored catalog row is public, with or without Games Collector.
	 *
	 * Public means a `gc_game` row, published, with no password. Unlike
	 * is_public_record() it doesn't need the post type registered, so it
	 * still answers after Games Collector is deactivated: the rows stay in
	 * the database. A trashed or deleted record isn't public. Collection
	 * items use this to choose snapshot or nothing (catalog rule 5).
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $post Post object.
	 * @return bool
	 */
	public static function is_public_row( $post ): bool {
		return $post instanceof WP_Post
			&& self::POST_TYPE === $post->post_type
			&& 'publish' === $post->post_status
			&& '' === (string) $post->post_password;
	}

	/**
	 * Title and BGG link of a public catalog record (catalog rule 7).
	 *
	 * For a live-query collection item that no public activity links, so
	 * it has no snapshot. Null unless Games Collector is active and the
	 * record is public (is_public_record()): drafts, pending, scheduled,
	 * private, trashed and password-protected records give nothing, not
	 * even a title. A public record gives the same fields to every
	 * viewer, logged in or not.
	 *
	 * The link is BoardGameGeek::get_game_url() for the record's
	 * `_gc_bgg_id`, typed `boardgame`: Games Collector doesn't type the ID,
	 * and its own `_gc_link` uses the `/boardgame/` path. An ID that isn't
	 * a positive whole number gives no link. Nothing else is read: no
	 * artwork, no other `_gc_` field, never the record's permalink
	 * (catalog rule 6).
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $post Post object.
	 * @return array{title: string, url: string}|null Null when hidden or naming nothing.
	 */
	public static function public_citation( $post ): ?array {
		if ( ! self::active() || ! self::is_public_record( $post ) ) {
			return null;
		}

		$bgg_id = trim( (string) get_post_meta( $post->ID, '_gc_bgg_id', true ) );
		$fields = [
			'title' => self::record_title( $post ),
			'url'   => 1 === preg_match( '/^[1-9][0-9]*$/', $bgg_id ) ? ( new BoardGameGeek() )->get_game_url( $bgg_id, 'boardgame' ) : '',
		];

		return '' === $fields['title'] && '' === $fields['url'] ? null : $fields;
	}

	/**
	 * A catalog record's title as plain text.
	 *
	 * @since 1.11.0
	 *
	 * @param WP_Post $post Catalog record.
	 * @return string
	 */
	public static function record_title( WP_Post $post ): string {
		return html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Remove an unreadable catalog reference from a REST response, and
	 * sanitize the snapshot it returns.
	 *
	 * The snapshot passes through Game_Ref::sanitize(), so a URL stored
	 * on this site's own hosts before that rule existed never reaches a
	 * reader (catalog rule 6). Leaves `edit` context alone for a user who may edit the activity:
	 * the editor writes back the meta it read, and dropping the reference
	 * there would erase it on save. Core's posts controller already
	 * requires that right for edit context; the check here covers
	 * controllers that don't.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $response REST response.
	 * @param mixed $post     Post the response describes.
	 * @param mixed $request  REST request.
	 * @return mixed
	 */
	public static function filter_rest_response( $response, $post, $request ) {
		if ( ! $response instanceof WP_REST_Response ) {
			return $response;
		}
		if (
			$request instanceof WP_REST_Request
			&& 'edit' === $request->get_param( 'context' )
			&& $post instanceof WP_Post
			&& current_user_can( 'edit_post', $post->ID )
		) {
			return $response;
		}

		$data = $response->get_data();
		if ( ! is_array( $data ) || ! isset( $data['meta'][ Game_Ref::META_KEY ] ) || ! is_array( $data['meta'][ Game_Ref::META_KEY ] ) ) {
			return $response;
		}

		$ref             = $data['meta'][ Game_Ref::META_KEY ];
		$ref['snapshot'] = Game_Ref::sanitize( $ref )['snapshot'];

		$catalog = $ref['catalog'] ?? null;
		$post_id = is_array( $catalog ) ? absint( $catalog['post_id'] ?? 0 ) : 0;
		if ( null !== $catalog && null === self::readable_record( $post_id ) ) {
			$ref['catalog'] = null;
		}

		$data['meta'][ Game_Ref::META_KEY ] = $ref;
		$response->set_data( $data );

		return $response;
	}

	/**
	 * Lookup results for catalog records.
	 *
	 * Games Collector stores no year and an untyped BGG ID. `year` comes
	 * from the snapshot of the newest public activity that links the
	 * record, or '' when none does. `provider` is `bgg` when the record
	 * carries `_gc_bgg_id`, else ''. The ID isn't typed here: Games
	 * Collector doesn't say whether it names a game or an expansion.
	 *
	 * @param WP_Post[] $posts Readable catalog records.
	 * @return array<int, array<string, mixed>>
	 */
	private static function describe( array $posts ): array {
		$years   = self::linked_years( array_map( static fn( WP_Post $post ): int => $post->ID, $posts ) );
		$results = [];

		foreach ( $posts as $post ) {
			$bgg_id = trim( (string) get_post_meta( $post->ID, '_gc_bgg_id', true ) );

			$results[] = [
				'id'          => $post->ID,
				'title'       => self::record_title( $post ),
				'year'        => $years[ $post->ID ] ?? '',
				'type'        => '',
				'source'      => self::SOURCE,
				'provider'    => '' === $bgg_id ? '' : 'bgg',
				'provider_id' => $bgg_id,
				'catalog'     => [
					'plugin'  => Game_Ref::CATALOG_PLUGIN,
					'post_id' => $post->ID,
				],
			];
		}

		return $results;
	}

	/**
	 * Snapshot years from public activities that link catalog records.
	 *
	 * Reads only published, password-free posts, so every year comes from
	 * a public snapshot.
	 *
	 * @param int[] $record_ids Catalog record IDs.
	 * @return array<int, string> Record ID => year.
	 */
	private static function linked_years( array $record_ids ): array {
		$record_ids = array_values( array_filter( array_map( 'absint', $record_ids ) ) );
		$types      = array_values(
			array_filter(
				get_post_types(),
				static fn( string $type ): bool => isset( get_registered_meta_keys( 'post', $type )[ Game_Ref::META_KEY ] )
			)
		);
		if ( [] === $record_ids || [] === $types ) {
			return [];
		}

		// game_ref is stored serialized; match its catalog post_id exactly.
		$clauses = [ 'relation' => 'OR' ];
		foreach ( $record_ids as $record_id ) {
			$clauses[] = [
				'key'     => Game_Ref::META_KEY,
				'value'   => '"post_id";i:' . $record_id . ';',
				'compare' => 'LIKE',
			];
		}

		$query = new WP_Query(
			[
				'post_type'           => $types,
				'post_status'         => 'publish',
				'has_password'        => false,
				'meta_query'          => $clauses, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Editor-only lookup, bounded by MAX_RESULTS records.
				'orderby'             => [
					'date' => 'DESC',
					'ID'   => 'DESC',
				],
				'posts_per_page'      => 100,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
				'fields'              => 'ids',
			]
		);

		$years = [];
		foreach ( $query->posts as $activity_id ) {
			$ref       = Game_Ref::sanitize( get_post_meta( (int) $activity_id, Game_Ref::META_KEY, true ) );
			$record_id = (int) ( $ref['catalog']['post_id'] ?? 0 );
			$year      = (string) ( $ref['snapshot']['year'] ?? '' );
			if ( '' !== $year && in_array( $record_id, $record_ids, true ) && ! isset( $years[ $record_id ] ) ) {
				$years[ $record_id ] = $year;
			}
		}

		return $years;
	}
}
