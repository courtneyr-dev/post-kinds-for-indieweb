<?php
/**
 * Catalog games in collections: curated snapshot items and the live query.
 *
 * Two sources put Games Collector catalog records on a collection surface:
 *
 * - A curated collection item whose `gameRef` picks a catalog record. It
 *   prints what Game_Display picks, live title or snapshot, and nothing
 *   at all unless the stored record is public
 *   (Games_Collector::is_public_row()), Games Collector active or not.
 * - The live query: a saved filter over public catalog records by
 *   attribute, players, time and owned-but-unplayed. It reads no curated
 *   item and adds nothing to one. A record a public activity links shows
 *   that activity's snapshot; any other public record shows only its
 *   title and BGG link (catalog rule 7).
 *
 * Artwork rule (Games Collector contract, question Q3, reuse off): the
 * only image either source prints is a snapshot's external cover URL.
 * Nothing here reads a catalog record's featured image or attachments,
 * and a snapshot URL on this site's own hosts (a catalog permalink or an
 * upload) is dropped (Game_Ref::external_url()), so no catalog URL or
 * protected artwork prints.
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
	 * Most records or items one live query returns.
	 *
	 * @var int
	 */
	public const MAX_RESULTS = 100;

	/**
	 * Most catalog records one live query reads, by title then ID.
	 *
	 * @var int
	 */
	public const CATALOG_SCAN_LIMIT = 1000;

	/**
	 * Most public activities one live query reads, newest first.
	 *
	 * @var int
	 */
	public const ACTIVITY_SCAN_LIMIT = 2000;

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
	 * Null unless the ref picks a stored catalog record that is published
	 * with no password (Games_Collector::is_public_row()) and the fields
	 * name the game by title or URL. That holds with Games Collector
	 * deactivated too: the snapshot renders (catalog §1). A private,
	 * protected, trashed or deleted record renders nothing, because a
	 * curated item claims the copy is in the collection. Game_Display
	 * picks the title: the live record's for a viewer who may read it,
	 * else the snapshot's (catalog rule 5).
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $ref A game_ref.
	 * @return array{title: string, url: string, year: string, cover_url: string, cover_alt: string}|null
	 */
	public static function item( mixed $ref ): ?array {
		$record = self::catalog_id( $ref );
		if ( 0 === $record || ! Games_Collector::is_public_row( get_post( $record ) ) ) {
			return null;
		}

		$fields = array_diff_key( Game_Display::fields( $ref ), [ 'source' => true ] );

		return '' === $fields['title'] && '' === $fields['url'] ? null : $fields;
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
	 * Public catalog record IDs that match a filter, by title then ID.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $raw Raw filter; see filter().
	 * @return int[]
	 */
	public static function record_ids( mixed $raw ): array {
		return array_column( self::matches_for( $raw, false ), 'id' );
	}

	/**
	 * Display items for the records a filter matches.
	 *
	 * Each item has the keys Collection_Items::resolve_item() returns.
	 * Its title, citation URL, year and cover come from the snapshot of
	 * the newest published, password-free activity that links the
	 * record. A record no such activity links prints only its title and
	 * BGG link, from Games_Collector::public_citation(), and only while
	 * Games Collector is active (catalog rule 7). No other live record
	 * field prints, and a record that isn't public prints nothing.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $raw           Raw filter; see filter().
	 * @param int   $heading_level Heading level for item titles, 2 to 4.
	 * @return array<int, array<string, mixed>>
	 */
	public static function items( mixed $raw, int $heading_level = 2 ): array {
		$items = [];
		foreach ( self::matches_for( $raw, true ) as $match ) {
			$items[] = self::display_item( $match['fields'], '', '', $heading_level ) + [ 'position' => count( $items ) + 1 ];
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
	 * Public catalog records that match a filter, up to MAX_RESULTS.
	 *
	 * Reads at most CATALOG_SCAN_LIMIT records and, when the filter or
	 * the caller needs it, one activity scan of at most
	 * ACTIVITY_SCAN_LIMIT. With $with_snapshot, each record carries
	 * display fields: its public activity snapshot, else its title and
	 * BGG link (rule 7). A record with neither counts toward no cap, so
	 * it never crowds out later records that print.
	 *
	 * @param mixed $raw           Raw filter.
	 * @param bool  $with_snapshot Keep only records with display fields.
	 * @return array<int, array{id: int, fields: array<string, string>|null}>
	 */
	private static function matches_for( mixed $raw, bool $with_snapshot ): array {
		$filter = self::filter( $raw );
		if ( null === $filter || ! post_type_exists( Games_Collector::POST_TYPE ) ) {
			return [];
		}
		if ( [] !== $filter['attribute'] && ! taxonomy_exists( self::ATTRIBUTE_TAXONOMY ) ) {
			return [];
		}

		$links = ( $with_snapshot || $filter['unplayed'] ) ? self::public_links() : [
			'snapshots' => [],
			'played'    => [],
		];

		$query = new \WP_Query(
			[
				'post_type'           => Games_Collector::POST_TYPE,
				'post_status'         => 'publish',
				'has_password'        => false,
				'orderby'             => [
					'title' => 'ASC',
					'ID'    => 'ASC',
				],
				'posts_per_page'      => self::CATALOG_SCAN_LIMIT,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			]
		);

		$matches = [];
		foreach ( $query->posts as $post ) {
			if ( ! Games_Collector::is_public_record( $post ) || ! self::matches( $post->ID, $filter, $links['played'] ) ) {
				continue;
			}
			$fields = $links['snapshots'][ $post->ID ] ?? null;
			if ( $with_snapshot && null === $fields ) {
				$fields = self::citation_fields( $post );
				if ( null === $fields ) {
					continue;
				}
			}
			$matches[] = [
				'id'     => $post->ID,
				'fields' => $fields,
			];
			if ( count( $matches ) >= self::MAX_RESULTS ) {
				break;
			}
		}

		return $matches;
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
	 * `snapshots` maps each linked record to the display fields of the
	 * newest such activity whose snapshot names something; an empty one
	 * never hides an older one. `played` holds the records a play links.
	 * Private, protected and unpublished activities never count, so
	 * neither reveals that a hidden post exists. Reads the newest
	 * ACTIVITY_SCAN_LIMIT activities only.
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
				'posts_per_page'      => self::ACTIVITY_SCAN_LIMIT,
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
				$fields = self::snapshot_fields( $ref['snapshot'] );
				if ( null !== $fields ) {
					$links['snapshots'][ $record ] = $fields;
				}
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
			'url'       => Game_Ref::external_url( (string) ( $snapshot['url'] ?? '' ) ),
			'year'      => (string) ( $snapshot['year'] ?? '' ),
			'cover_url' => Game_Ref::external_url( (string) ( $snapshot['cover_url'] ?? '' ) ),
			'cover_alt' => (string) ( $snapshot['cover_alt'] ?? '' ),
		];

		return '' === $fields['title'] && '' === $fields['url'] ? null : $fields;
	}

	/**
	 * Display fields for a public record no public activity links.
	 *
	 * Title and BGG link only, from Games_Collector::public_citation()
	 * (catalog rule 7): no year, no cover, no alt text.
	 *
	 * @param \WP_Post $post Catalog record.
	 * @return array{title: string, url: string, year: string, cover_url: string, cover_alt: string}|null
	 */
	private static function citation_fields( \WP_Post $post ): ?array {
		$citation = Games_Collector::public_citation( $post );
		if ( null === $citation ) {
			return null;
		}

		return [
			'title'     => $citation['title'],
			'url'       => $citation['url'],
			'year'      => '',
			'cover_url' => '',
			'cover_alt' => '',
		];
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
