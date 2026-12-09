<?php
/**
 * The only code that writes a Games Collector catalog record.
 *
 * @package PKIW
 * @since   1.11.0
 */

namespace PKIW\Integrations;

use PKIW\Feature_Flags;
use PKIW\Game_Ref;
use PKIW\Write_Once;
use WP_Error;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates `gc_game` drafts, as CONTRACT §3 (decision 10) specifies.
 *
 * Games Collector 2.0.0 has no write API, so this writes through core
 * WordPress: one `wp_insert_post` draft, then only the six meta keys
 * Games Collector's own importer writes. No terms, images or
 * attachments. Every gate is checked before any write:
 *
 * 1. The `games_collector_catalog_writes` feature flag, off by default.
 * 2. Games Collector active at exactly 2.0.0 (D1), and `gc_game`
 *    registered: Games Collector defines `GC_VERSION` before it checks
 *    its post-type library loaded.
 * 3. `current_user_can( get_post_type_object( 'gc_game' )->cap->create_posts )` (D2).
 *
 * A write is keyed by rule 4's `(source activity ID or client UUID, work
 * ID or normalized title)`, so a retry, a double confirm or a replay
 * returns the first record. A record with the same `_gc_bgg_id` in any
 * status is returned as a match and nothing is written, unless the user
 * confirmed a new copy (D4). Duplicates are never matched by title.
 *
 * The upstream creation service (`UP-PATCHES` item 4) replaces this class.
 *
 * @since 1.11.0
 */
final class Games_Collector_Writer {

	/**
	 * Feature flag for the opt-in setting.
	 *
	 * @since 1.11.0
	 * @var string
	 */
	public const FLAG = 'games_collector_catalog_writes';

	/**
	 * Games Collector 2.0.0's importer keys (CONTRACT §3). The contract
	 * test fails when Games Collector's own import writes a different set.
	 *
	 * @since 1.11.0
	 * @var array<string, string>
	 */
	private const META = [
		'min_players' => '_gc_min_players',
		'max_players' => '_gc_max_players',
		'age'         => '_gc_age',
		'link'        => '_gc_link',
		'bgg_id'      => '_gc_bgg_id',
		'time'        => '_gc_time',
	];

	/**
	 * Games Collector's link format. It hard-codes `/boardgame/` for
	 * expansions too; the typed ID lives in game_ref.
	 *
	 * @since 1.11.0
	 * @var string
	 */
	private const LINK = 'https://www.boardgamegeek.com/boardgame/%d/';

	/**
	 * BGG types Games Collector's importer handles.
	 *
	 * @since 1.11.0
	 * @var string[]
	 */
	private const BGG_TYPES = [ 'boardgame', 'boardgameexpansion' ];

	/**
	 * Check every gate.
	 *
	 * @since 1.11.0
	 *
	 * @return WP_Error|null The first closed gate's reason, or null when all pass.
	 */
	public static function gate(): ?WP_Error {
		if ( ! Feature_Flags::is_enabled( self::FLAG ) ) {
			return new WP_Error(
				'pkiw_catalog_writes_off',
				__( 'Creating Games Collector records is off. Turn on the "games_collector_catalog_writes" setting to create drafts from Post Kinds.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 409 ]
			);
		}

		if ( ! Games_Collector::is_supported_version() ) {
			$found = Games_Collector::active() ? Games_Collector::version() : '';

			return new WP_Error(
				'pkiw_catalog_unsupported',
				sprintf(
					/* translators: 1: supported Games Collector version, 2: active version or "none". */
					__( 'Creating Games Collector records needs Games Collector %1$s. Active version: %2$s.', 'post-kinds-for-indieweb-in-block-themes' ),
					Games_Collector::SUPPORTED_VERSION,
					'' !== $found ? $found : __( 'none', 'post-kinds-for-indieweb-in-block-themes' )
				),
				[ 'status' => 409 ]
			);
		}

		$type = get_post_type_object( Games_Collector::POST_TYPE );
		if ( ! $type instanceof \WP_Post_Type ) {
			return new WP_Error(
				'pkiw_catalog_type_missing',
				__( 'Games Collector is active, but its game post type isn\'t registered. Check that Games Collector loaded its libraries.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 409 ]
			);
		}

		if ( ! current_user_can( $type->cap->create_posts ) ) {
			return new WP_Error(
				'pkiw_catalog_forbidden',
				__( 'You can\'t create Games Collector records.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 403 ]
			);
		}

		return null;
	}

	/**
	 * Create a catalog draft, or return the record a key or BGG ID names.
	 *
	 * @since 1.11.0
	 *
	 * @param array<string, mixed> $request {
	 *     The write request.
	 *     @type int|string           $source   Source activity post ID or client UUID.
	 *     @type array<string, mixed> $game_ref The work, as game_ref.
	 *     @type string               $title    Optional. Record title; defaults to the snapshot title.
	 *     @type array<string, int>   $facts    Optional. `min_players`, `max_players`, `age`, `min_time`, `max_time`.
	 *     @type bool                 $new_copy Optional. The user confirmed a second copy of a matched work.
	 * }
	 * @return array{status: string, post_id: int}|WP_Error `created`, `existing`
	 *         (the key's first record) or `match` (same `_gc_bgg_id`), or why nothing was written.
	 */
	public static function create_draft( array $request ) {
		$closed = self::gate();
		if ( null !== $closed ) {
			return $closed;
		}

		$source = self::source( $request['source'] ?? null );
		if ( '' === $source ) {
			return new WP_Error( 'pkiw_catalog_invalid_source', __( 'A catalog write needs its source activity ID or client UUID.', 'post-kinds-for-indieweb-in-block-themes' ), [ 'status' => 400 ] );
		}

		if ( str_starts_with( $source, 'post:' ) ) {
			$source_id = (int) substr( $source, 5 );
			if ( $source_id <= 0 || 'post:' . $source_id !== $source || ! current_user_can( 'edit_post', $source_id ) ) {
				return new WP_Error( 'pkiw_catalog_source_forbidden', __( 'You can\'t edit that source post.', 'post-kinds-for-indieweb-in-block-themes' ), [ 'status' => 403 ] );
			}
		}

		$ref   = Game_Ref::sanitize( $request['game_ref'] ?? [] );
		$title = sanitize_text_field( (string) ( $request['title'] ?? '' ) );
		if ( '' === $title ) {
			$title = (string) ( $ref['snapshot']['title'] ?? '' );
		}
		if ( '' === trim( $title ) ) {
			return new WP_Error( 'pkiw_catalog_no_title', __( 'A catalog record needs a title.', 'post-kinds-for-indieweb-in-block-themes' ), [ 'status' => 400 ] );
		}

		$work   = self::work( $ref, $title );
		$bgg_id = self::bgg_id( $ref );
		$key    = self::key( $request['source'], $work );
		$exists = static fn( int $id ): bool => Games_Collector::POST_TYPE === get_post_type( $id );

		$token = Write_Once::claim( $key, $exists );
		if ( is_int( $token ) ) {
			return [
				'status'  => 'existing',
				'post_id' => $token,
			];
		}
		if ( null === $token ) {
			return self::busy();
		}

		$lock = self::work_lock( '' !== $bgg_id ? 'bgg:' . $bgg_id : $work );
		$held = Write_Once::claim( $lock, '__return_false' );
		if ( ! is_string( $held ) ) {
			Write_Once::release( $key, $token );

			return self::busy();
		}

		try {
			if ( '' !== $bgg_id && true !== ( $request['new_copy'] ?? false ) ) {
				$match = self::find( $bgg_id );
				if ( $match > 0 ) {
					Write_Once::release( $key, $token );

					return [
						'status'  => 'match',
						'post_id' => $match,
					];
				}
			}

			$post_id = wp_insert_post(
				wp_slash(
					[
						'post_type'   => Games_Collector::POST_TYPE,
						'post_status' => 'draft',
						'post_title'  => $title,
						'post_author' => get_current_user_id(),
					]
				),
				true
			);
			if ( is_wp_error( $post_id ) ) {
				Write_Once::release( $key, $token );

				return $post_id;
			}

			foreach ( self::meta( $bgg_id, is_array( $request['facts'] ?? null ) ? $request['facts'] : [] ) as $meta_key => $value ) {
				add_post_meta( $post_id, $meta_key, $value, true );
			}

			Write_Once::settle( $key, $token, $post_id );
		} finally {
			Write_Once::release( $lock, $held );
		}

		return [
			'status'  => 'created',
			'post_id' => $post_id,
		];
	}

	/**
	 * Rule 4's idempotency key.
	 *
	 * @since 1.11.0
	 *
	 * @param int|string $source Source activity post ID or client UUID.
	 * @param string     $work   Work ID or `title:` plus the normalized title.
	 * @return string
	 */
	public static function key( $source, string $work ): string {
		return 'gc-catalog|' . self::source( $source ) . '|' . $work;
	}

	/**
	 * The lock that serializes writes for one work across sources.
	 *
	 * Takes the BGG ID duplicate matching uses, so two refs that list one
	 * game's IDs in different orders share a lock.
	 *
	 * @since 1.11.0
	 *
	 * @param string $work `bgg:` plus the BGG ID when the ref has one, else the work ID or `title:` plus the normalized title.
	 * @return string
	 */
	public static function work_lock( string $work ): string {
		return 'gc-work|' . $work;
	}

	/**
	 * A source activity post ID or a client UUID, normalized; '' when invalid.
	 *
	 * @param mixed $source Raw source.
	 * @return string
	 */
	private static function source( $source ): string {
		if ( is_int( $source ) || ( is_string( $source ) && ctype_digit( $source ) ) ) {
			return (int) $source > 0 ? 'post:' . (int) $source : '';
		}

		if ( is_string( $source ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $source ) ) {
			return 'uuid:' . strtolower( $source );
		}

		return '';
	}

	/**
	 * The work: its first ID, or its normalized title when it has none.
	 *
	 * @param array<string, mixed> $ref   Sanitized game_ref.
	 * @param string               $title Title.
	 * @return string
	 */
	private static function work( array $ref, string $title ): string {
		if ( ! empty( $ref['ids'][0] ) ) {
			return implode( ':', $ref['ids'][0] );
		}

		return 'title:' . trim( (string) preg_replace( '/\s+/u', ' ', mb_strtolower( $title ) ) );
	}

	/**
	 * The BGG ID Games Collector's importer would store, or ''.
	 *
	 * @param array<string, mixed> $ref Sanitized game_ref.
	 * @return string
	 */
	private static function bgg_id( array $ref ): string {
		foreach ( $ref['ids'] as $id ) {
			if ( 'bgg' === $id['provider'] && in_array( $id['type'], self::BGG_TYPES, true ) && ctype_digit( $id['id'] ) && (int) $id['id'] > 0 ) {
				return (string) (int) $id['id'];
			}
		}

		return '';
	}

	/**
	 * The oldest record with a BGG ID, in any status (D4).
	 *
	 * @param string $bgg_id BGG ID.
	 * @return int Post ID, or 0.
	 */
	private static function find( string $bgg_id ): int {
		$ids = get_posts(
			[
				'post_type'      => Games_Collector::POST_TYPE,
				'post_status'    => array_values( array_diff( array_keys( get_post_stati() ), [ 'auto-draft', 'inherit' ] ) ),
				'meta_key'       => self::META['bgg_id'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- D4 matches on _gc_bgg_id.
				'meta_value'     => $bgg_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- D4 matches on _gc_bgg_id.
				'posts_per_page' => 1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			]
		);

		return isset( $ids[0] ) ? (int) $ids[0] : 0;
	}

	/**
	 * The importer keys and values for a work, the way Games Collector's
	 * importer computes them. Keys without a value are left out.
	 *
	 * @param string             $bgg_id BGG ID, or ''.
	 * @param array<string, int> $facts  Facts.
	 * @return array<string, int|string>
	 */
	private static function meta( string $bgg_id, array $facts ): array {
		$fact = static fn( string $name ): int => absint( $facts[ $name ] ?? 0 );
		$meta = [];

		foreach ( [ 'min_players', 'max_players', 'age' ] as $name ) {
			if ( $fact( $name ) > 0 ) {
				$meta[ self::META[ $name ] ] = $fact( $name );
			}
		}

		if ( '' !== $bgg_id ) {
			$meta[ self::META['link'] ]   = sprintf( self::LINK, (int) $bgg_id );
			$meta[ self::META['bgg_id'] ] = (int) $bgg_id;
		}

		$min = $fact( 'min_time' );
		$max = $fact( 'max_time' );
		if ( $min > 0 ) {
			$meta[ self::META['time'] ] = ( $max > 0 && $max !== $min ) ? $min . '-' . $max : (string) $min;
		}

		return $meta;
	}

	/**
	 * Another write holds the key.
	 *
	 * @return WP_Error
	 */
	private static function busy(): WP_Error {
		return new WP_Error( 'pkiw_catalog_busy', __( 'This catalog record is being created. Try again in a moment.', 'post-kinds-for-indieweb-in-block-themes' ), [ 'status' => 409 ] );
	}
}
