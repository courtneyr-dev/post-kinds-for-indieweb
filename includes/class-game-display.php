<?php
/**
 * Game display: the live-or-snapshot choice for a game_ref.
 *
 * Catalog rule 5: rendering reads the live catalog record only when
 * Games Collector is active, the record is published with no password,
 * and the viewer may read it. Otherwise the game_ref's public snapshot
 * renders. That covers Games Collector deactivated, and a record made
 * private, password-protected, trashed or deleted.
 *
 * The live record supplies its title only. The URL, year and cover
 * always come from the snapshot: a catalog record has no public
 * permalink (rule 6), its featured image never prints (Q3), Games
 * Collector stores no year, and its `_gc_link` cites every record under
 * `/boardgame/`, even an expansion.
 *
 * Reads only. This class writes no `gc_game` post and no `_gc_` meta.
 *
 * @package PKIW
 * @since 1.11.0
 */

declare(strict_types=1);

namespace PKIW;

use PKIW\Integrations\Games_Collector;
use WP_Post;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Picks live catalog data or the snapshot for a game_ref.
 *
 * @since 1.11.0
 */
final class Game_Display {

	/**
	 * Source value: the live catalog record supplies the title.
	 *
	 * @var string
	 */
	public const LIVE = 'live';

	/**
	 * Source value: the snapshot supplies every field.
	 *
	 * @var string
	 */
	public const SNAPSHOT = 'snapshot';

	/**
	 * Which source a game_ref renders from for the current viewer.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $ref A game_ref.
	 * @return string self::LIVE or self::SNAPSHOT.
	 */
	public static function source( mixed $ref ): string {
		return null === self::live_record( Game_Ref::sanitize( $ref ) ) ? self::SNAPSHOT : self::LIVE;
	}

	/**
	 * The game a game_ref names, as display fields.
	 *
	 * Every field comes from the sanitized snapshot, which holds external
	 * URLs only. With a live record, its title replaces the snapshot
	 * title. An unresolved ref keeps its typed title, never goes live and
	 * links nowhere (rule 3).
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $ref A game_ref.
	 * @return array{title: string, url: string, year: string, cover_url: string, cover_alt: string, source: string}
	 */
	public static function fields( mixed $ref ): array {
		$ref      = Game_Ref::sanitize( $ref );
		$snapshot = $ref['snapshot'];
		$fields   = [
			'title'     => trim( $snapshot['title'] ),
			'url'       => 'unresolved' === $ref['match'] ? '' : $snapshot['url'],
			'year'      => $snapshot['year'],
			'cover_url' => $snapshot['cover_url'],
			'cover_alt' => $snapshot['cover_alt'],
			'source'    => self::SNAPSHOT,
		];

		$record = self::live_record( $ref );
		if ( null !== $record ) {
			$title            = trim( Games_Collector::record_title( $record ) );
			$fields['title']  = '' !== $title ? $title : $fields['title'];
			$fields['source'] = self::LIVE;
		}

		return $fields;
	}

	/**
	 * The catalog record a sanitized game_ref may render live, or null.
	 *
	 * @param array<string, mixed> $ref Sanitized game_ref.
	 * @return WP_Post|null
	 */
	private static function live_record( array $ref ): ?WP_Post {
		if ( null === $ref['catalog'] || 'unresolved' === $ref['match'] || ! Games_Collector::active() ) {
			return null;
		}

		return Games_Collector::readable_record( (int) $ref['catalog']['post_id'] );
	}
}
