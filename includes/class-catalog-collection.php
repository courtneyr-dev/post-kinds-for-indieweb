<?php
/**
 * Catalog games in collections: curated snapshot items and the live query.
 *
 * Two sources put Games Collector catalog records on a collection surface:
 *
 * - A curated collection item whose `gameRef` picks a catalog record. It
 *   prints the game_ref's public snapshot, and nothing at all unless
 *   Games_Collector::readable_record() accepts the record.
 * - The live query: a saved filter over readable catalog records by
 *   attribute, players, time and owned-but-unplayed. It reads no curated
 *   item and adds nothing to one.
 *
 * Artwork rule (Games Collector contract, question Q3, reuse off): the
 * only image either source prints is a snapshot's external cover URL.
 * Nothing here reads a catalog record's featured image or attachments,
 * and a snapshot URL on this site's own hosts (a catalog permalink or an
 * upload) is dropped, so no catalog URL or protected artwork prints.
 *
 * Reads only. This class writes no `gc_game` post and no `_gc_` meta.
 *
 * @package PKIW
 * @since 1.11.0
 */

declare(strict_types=1);

namespace PKIW;

use PKIW\Integrations\Games_Collector;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog collection items and the live catalog query.
 *
 * @since 1.11.0
 */
final class Catalog_Collection {

	/**
	 * Games Collector's attribute taxonomy on `gc_game`.
	 *
	 * @var string
	 */
	public const ATTRIBUTE_TAXONOMY = 'gc_attribute';

	/**
	 * Most records one live query returns.
	 *
	 * @var int
	 */
	public const MAX_RESULTS = 100;

	/**
	 * Keys a live-query filter may hold.
	 *
	 * @var string[]
	 */
	public const FILTER_KEYS = [ 'attribute', 'players', 'minutes', 'unplayed' ];

	/**
	 * The catalog record a game_ref picks, or 0.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $ref A game_ref.
	 * @return int Record ID, or 0 when the ref picks none.
	 */
	public static function catalog_id( mixed $ref ): int {
		if ( ! is_array( $ref ) ) {
			return 0;
		}

		$catalog = Game_Ref::sanitize( $ref )['catalog'];

		return null === $catalog ? 0 : (int) $catalog['post_id'];
	}

	/**
	 * Public display fields for a catalog game_ref.
	 *
	 * Null unless the ref picks a catalog record the viewer may read
	 * (Games_Collector::readable_record(): published, no password,
	 * readable) and its snapshot names the game by title or URL.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $ref A game_ref.
	 * @return array{title: string, url: string, year: string, cover_url: string, cover_alt: string}|null
	 */
	public static function item( mixed $ref ): ?array {
		$record = self::catalog_id( $ref );
		if ( 0 === $record || null === Games_Collector::readable_record( $record ) ) {
			return null;
		}

		return self::snapshot_fields( Game_Ref::sanitize( $ref )['snapshot'] );
	}

	/**
	 * Normalize a live-query filter.
	 *
	 * Keys: `attribute` (a `gc_attribute` slug or a list of them; a record
	 * needs every one), `players` (a count inside the record's player
	 * range), `minutes` (the record's longest play time fits) and
	 * `unplayed` (true lists only records no public play links). An
	 * unknown key or a value that doesn't parse makes the whole filter
	 * invalid, so a typo never widens the list.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $raw Raw filter.
	 * @return array{attribute: string[], players: int, minutes: int, unplayed: bool}|null Filter, or null when invalid.
	 */
	public static function filter( mixed $raw ): ?array {
		if ( ! is_array( $raw ) || [] !== array_diff( array_keys( $raw ), self::FILTER_KEYS ) ) {
			return null;
		}

		$filter = [
			'attribute' => [],
			'players'   => 0,
			'minutes'   => 0,
			'unplayed'  => false,
		];

		if ( array_key_exists( 'attribute', $raw ) ) {
			$slugs = is_array( $raw['attribute'] ) ? $raw['attribute'] : [ $raw['attribute'] ];
			foreach ( $slugs as $slug ) {
				$slug = is_string( $slug ) ? sanitize_title( $slug ) : '';
				if ( '' === $slug ) {
					return null;
				}
				$filter['attribute'][] = $slug;
			}
			if ( [] === $filter['attribute'] ) {
				return null;
			}
			$filter['attribute'] = array_values( array_unique( $filter['attribute'] ) );
		}

		foreach ( [ 'players', 'minutes' ] as $key ) {
			if ( array_key_exists( $key, $raw ) ) {
				$filter[ $key ] = self::positive_int( $raw[ $key ] );
				if ( 0 === $filter[ $key ] ) {
					return null;
				}
			}
		}

		if ( array_key_exists( 'unplayed', $raw ) ) {
			if ( ! is_bool( $raw['unplayed'] ) ) {
				return null;
			}
			$filter['unplayed'] = $raw['unplayed'];
		}

		return $filter;
	}

	/**
	 * Readable catalog record IDs that match a filter, by title then ID.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $raw Raw filter; see filter().
	 * @return int[]
	 */
	public static function record_ids( mixed $raw ): array {
		return array_map( static fn( \WP_Post $post ): int => $post->ID, self::records( $raw ) );
	}

	/**
	 * Display items for the records a filter matches.
	 *
	 * Each item has the keys Collection_Items::resolve_item() returns.
	 * Its title, citation URL, year and cover come from the snapshot of
	 * the newest published, password-free activity that links the
	 * record. With no such activity, the item shows the record's title
	 * alone: the record is public, so its live title may print.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $raw           Raw filter; see filter().
	 * @param int   $heading_level Heading level for item titles, 2 to 4.
	 * @return array<int, array<string, mixed>>
	 */
	public static function items( mixed $raw, int $heading_level = 2 ): array {
		$records = self::records( $raw );
		if ( [] === $records ) {
			return [];
		}

		$snapshots = self::public_links()['snapshots'];
		$items     = [];
		foreach ( $records as $record ) {
			$fields = isset( $snapshots[ $record->ID ] ) ? self::snapshot_fields( $snapshots[ $record->ID ] ) : null;
			if ( null === $fields ) {
				$fields = [
					'title'     => html_entity_decode( get_the_title( $record ), ENT_QUOTES, 'UTF-8' ),
					'url'       => '',
					'year'      => '',
					'cover_url' => '',
					'cover_alt' => '',
				];
			}

			$items[] = self::display_item( $fields, '', '', $heading_level ) + [ 'position' => count( $items ) + 1 ];
		}

		return $items;
	}

	/**
	 * Render the live query as a cabinet of h-cite items.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $raw           Raw filter; see filter().
	 * @param int   $heading_level Heading level for item titles, 2 to 4.
	 * @return string Markup, or '' when nothing matches.
	 */
	public static function render( mixed $raw, int $heading_level = 2 ): string {
		$items = self::items( $raw, $heading_level );
		if ( [] === $items ) {
			return '';
		}

		$out = '<div class="pkiw-collection pkiw-collection--query">';
		foreach ( $items as $item ) {
			$out .= Collection_Items::item_html( $item );
		}

		return $out . '</div>';
	}

	/**
	 * Build a resolved collection item from catalog display fields.
	 *
	 * @since 1.11.0
	 *
	 * @param array<string, string> $fields        Fields from item() or snapshot_fields().
	 * @param string                $source        Author's source note.
	 * @param string                $added_at      Stored addedAt value.
	 * @param int                   $heading_level Heading level, 2 to 4.
	 * @return array<string, mixed>
	 */
	public static function display_item( array $fields, string $source, string $added_at, int $heading_level ): array {
		return [
			'post_id'       => 0,
			'title'         => (string) $fields['title'],
			'title_is_name' => '' !== (string) $fields['title'],
			'url'           => (string) $fields['url'],
			'date_iso'      => '',
			'date_display'  => '',
			'source'        => $source,
			'media_id'      => 0,
			'added_at'      => $added_at,
			'heading_level' => max( 2, min( 4, $heading_level ) ),
			'year'          => (string) $fields['year'],
			'cover_url'     => (string) $fields['cover_url'],
			'cover_alt'     => (string) $fields['cover_alt'],
		];
	}

	/**
	 * Readable catalog records that match a filter.
	 *
	 * @param mixed $raw Raw filter.
	 * @return \WP_Post[]
	 */
	private static function records( mixed $raw ): array {
		$filter = self::filter( $raw );
		if ( null === $filter || ! post_type_exists( Games_Collector::POST_TYPE ) ) {
			return [];
		}
		if ( [] !== $filter['attribute'] && ! taxonomy_exists( self::ATTRIBUTE_TAXONOMY ) ) {
			return [];
		}

		$query = new \WP_Query(
			[
				'post_type'           => Games_Collector::POST_TYPE,
				'post_status'         => 'publish',
				'has_password'        => false,
				'perm'                => 'readable',
				'orderby'             => [
					'title' => 'ASC',
					'ID'    => 'ASC',
				],
				'posts_per_page'      => -1,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			]
		);

		$played  = $filter['unplayed'] ? self::public_links()['played'] : [];
		$records = [];
		foreach ( $query->posts as $post ) {
			if ( ! Games_Collector::is_readable_record( $post ) || ! self::matches( $post->ID, $filter, $played ) ) {
				continue;
			}
			$records[] = $post;
			if ( count( $records ) >= self::MAX_RESULTS ) {
				break;
			}
		}

		return $records;
	}

	/**
	 * Whether a record passes every condition a filter names.
	 *
	 * @param int                  $record Record ID.
	 * @param array<string, mixed> $filter Normalized filter.
	 * @param array<int, true>     $played Record IDs a public play links.
	 * @return bool
	 */
	private static function matches( int $record, array $filter, array $played ): bool {
		foreach ( $filter['attribute'] as $slug ) {
			if ( ! has_term( $slug, self::ATTRIBUTE_TAXONOMY, $record ) ) {
				return false;
			}
		}

		if ( $filter['players'] > 0 ) {
			$min = self::positive_int( get_post_meta( $record, '_gc_min_players', true ) );
			$max = self::positive_int( get_post_meta( $record, '_gc_max_players', true ) );
			if ( 0 === $min || $max < $min || $filter['players'] < $min || $filter['players'] > $max ) {
				return false;
			}
		}

		if ( $filter['minutes'] > 0 ) {
			$longest = self::longest_minutes( get_post_meta( $record, '_gc_time', true ) );
			if ( 0 === $longest || $longest > $filter['minutes'] ) {
				return false;
			}
		}

		return ! ( $filter['unplayed'] && isset( $played[ $record ] ) );
	}

	/**
	 * Catalog links from published, password-free activities.
	 *
	 * `snapshots` maps each linked record to the snapshot of the newest
	 * such activity. `played` holds the records a play links. Private,
	 * protected and unpublished activities never count, so neither
	 * reveals that a hidden post exists.
	 *
	 * @return array{snapshots: array<int, array<string, string>>, played: array<int, true>}
	 */
	private static function public_links(): array {
		$links = [
			'snapshots' => [],
			'played'    => [],
		];
		$types = array_values(
			array_filter(
				get_post_types(),
				static fn( string $type ): bool => isset( get_registered_meta_keys( 'post', $type )[ Game_Ref::META_KEY ] )
			)
		);
		if ( [] === $types ) {
			return $links;
		}

		$query = new \WP_Query(
			[
				'post_type'           => $types,
				'post_status'         => 'publish',
				'has_password'        => false,
				'meta_key'            => Game_Ref::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only posts that carry a game_ref.
				'orderby'             => [
					'date' => 'DESC',
					'ID'   => 'DESC',
				],
				'posts_per_page'      => -1,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			]
		);

		foreach ( $query->posts as $activity ) {
			$ref    = Game_Ref::sanitize( get_post_meta( $activity->ID, Game_Ref::META_KEY, true ) );
			$record = null === $ref['catalog'] ? 0 : (int) $ref['catalog']['post_id'];
			if ( 0 === $record ) {
				continue;
			}
			if ( ! isset( $links['snapshots'][ $record ] ) ) {
				$links['snapshots'][ $record ] = $ref['snapshot'];
			}
			if ( 'play' === Kind_Facts::kind_of( $activity ) ) {
				$links['played'][ $record ] = true;
			}
		}

		return $links;
	}

	/**
	 * Display fields from a sanitized snapshot, or null when it names nothing.
	 *
	 * @param array<string, string> $snapshot Sanitized snapshot.
	 * @return array{title: string, url: string, year: string, cover_url: string, cover_alt: string}|null
	 */
	private static function snapshot_fields( array $snapshot ): ?array {
		$fields = [
			'title'     => (string) ( $snapshot['title'] ?? '' ),
			'url'       => self::external_url( (string) ( $snapshot['url'] ?? '' ) ),
			'year'      => (string) ( $snapshot['year'] ?? '' ),
			'cover_url' => self::external_url( (string) ( $snapshot['cover_url'] ?? '' ) ),
			'cover_alt' => (string) ( $snapshot['cover_alt'] ?? '' ),
		];

		return '' === $fields['title'] && '' === $fields['url'] ? null : $fields;
	}

	/**
	 * An http(s) URL on another site, or ''.
	 *
	 * A snapshot holds external citation and cover URLs. A URL on this
	 * site's home, site or uploads host could be a catalog permalink or a
	 * catalog record's image, so it never prints.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function external_url( string $url ): string {
		$url  = esc_url_raw( trim( $url ), [ 'http', 'https' ] );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $url || '' === $host ) {
			return '';
		}

		$uploads = wp_get_upload_dir();
		foreach ( [ home_url(), site_url(), (string) ( $uploads['baseurl'] ?? '' ) ] as $own ) {
			if ( strtolower( (string) wp_parse_url( $own, PHP_URL_HOST ) ) === $host ) {
				return '';
			}
		}

		return $url;
	}

	/**
	 * The longest play time in a `_gc_time` value: `90` or `45-60`.
	 *
	 * @param mixed $value Stored value.
	 * @return int Minutes, or 0 when the value doesn't parse.
	 */
	private static function longest_minutes( mixed $value ): int {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( 1 !== preg_match( '/^([0-9]+)(?:\s*-\s*([0-9]+))?$/', $value, $matches ) ) {
			return 0;
		}

		return max( (int) $matches[1], (int) ( $matches[2] ?? 0 ) );
	}

	/**
	 * A positive integer from an int or a digit string, else 0.
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	private static function positive_int( mixed $value ): int {
		if ( is_int( $value ) ) {
			return max( 0, $value );
		}

		return is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]*$/', trim( $value ) ) ? (int) trim( $value ) : 0;
	}
}
