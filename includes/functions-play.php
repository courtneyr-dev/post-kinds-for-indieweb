<?php
/**
 * Play kind: archive groups, facts and labels.
 *
 * A play is a video game or a board game. An explicit game_ref
 * classification decides first: 'video' files a play as a video game, and
 * tabletop, card, dice and the RPG classifications as a board game. With no
 * classification, the provider IDs it stores decide: a RAWG or Steam ID
 * makes it a video game, a BoardGameGeek ID a board game, and a video game
 * ID wins when a play has both. The archive sorts by that rule in SQL, and
 * play_group() gives the same answer in PHP for one post.
 * play_group_of_attrs() applies the ID rule to one card.
 *
 * @package PKIW
 * @since 1.9.0
 */

declare(strict_types=1);

namespace PKIW;

use PKIW\Grouping\Cases_Source;
use PKIW\Grouping\Label_Mode;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Id of the group source the play archive sorts by.
 *
 * @since 1.9.0
 */
const PLAY_GROUP_SOURCE = 'play_type';

/**
 * Provider ID meta keys by group, in precedence order: video first.
 *
 * @since 1.9.0
 */
const PLAY_GROUP_META = [
	'video' => [ '_pkiw_play_rawg_id', '_pkiw_play_steam_id' ],
	'board' => [ '_pkiw_play_bgg_id' ],
];

/**
 * The row a saved game_ref's classification is mirrored to.
 *
 * SQL can't read one field of the serialized game_ref exactly, so the
 * archive and play_group() both read this scalar row instead. Only the
 * game_ref save hooks write it.
 *
 * @since 1.11.0
 */
const PLAY_CLASSIFICATION_META = '_pkiw_game_classification';

/**
 * The game_ref classifications by the play group they file in.
 *
 * 'board' is the group the courtneyr-child board spine reads
 * (inc/play-board.php). Every value in Game_Ref::CLASSIFICATIONS but ''
 * appears once.
 *
 * @since 1.11.0
 */
const PLAY_CLASSIFICATION_GROUPS = [
	'video' => [ 'video' ],
	'board' => [ 'tabletop', 'card', 'dice', 'rpg', 'solo-rpg', 'journaling-rpg' ],
];

/**
 * Play-card provider ID attributes by group, in the same order.
 *
 * @since 1.9.0
 */
const PLAY_GROUP_ATTRS = [
	'video' => [
		'rawgId'  => '_pkiw_play_rawg_id',
		'steamId' => '_pkiw_play_steam_id',
	],
	'board' => [
		'bggId' => '_pkiw_play_bgg_id',
	],
];

/**
 * The play-card block name.
 *
 * @since 1.9.0
 */
const PLAY_CARD_BLOCK = 'post-kinds-indieweb/play-card';

/**
 * The group source the play archive sorts by, one instance per request.
 *
 * Plugin labels only: 'Video games' and 'Board games', and no empty label,
 * so the empty group takes the marker's emptyLabel or the engine's
 * 'Other'. A theme names its sections through the marker's groupLabels.
 *
 * @since 1.9.0
 *
 * @return Cases_Source
 */
function play_group_source(): Cases_Source {
	static $source = null;

	if ( null === $source ) {
		$source = new Cases_Source(
			PLAY_GROUP_SOURCE,
			PLAY_GROUP_META,
			array_keys( PLAY_GROUP_META ),
			Label_Mode::map( static fn(): array => play_group_labels() ),
			'',
			true,
			PLAY_CLASSIFICATION_META,
			PLAY_CLASSIFICATION_GROUPS
		);
	}

	return $source;
}

/**
 * Plugin labels for the play groups.
 *
 * @since 1.9.0
 *
 * @return array<string, string> Group key => label.
 */
function play_group_labels(): array {
	return [
		'video' => __( 'Video games', 'post-kinds-for-indieweb-in-block-themes' ),
		'board' => __( 'Board games', 'post-kinds-for-indieweb-in-block-themes' ),
	];
}

/**
 * Register the play kind's archive source and facts reader.
 *
 * Runs when this file loads. Safe to run again: each registry keeps one
 * entry per id.
 *
 * @since 1.9.0
 *
 * @return void
 */
function register_play_kind(): void {
	Grouped_Archive::register_source( play_group_source(), 'play' );
	Kind_Facts::register( 'play', __NAMESPACE__ . '\\play_facts' );
	add_action( 'added_post_meta', __NAMESPACE__ . '\\mirror_game_classification', 10, 4 );
	add_action( 'updated_post_meta', __NAMESPACE__ . '\\mirror_game_classification', 10, 4 );
	add_action( 'deleted_post_meta', __NAMESPACE__ . '\\drop_game_classification', 10, 3 );
}

/**
 * Mirror a saved game_ref's classification into its scalar row.
 *
 * Hooked to `added_post_meta` and `updated_post_meta`. Writes the
 * sanitized classification, or deletes the row when the ref has none, on
 * post types where game_ref is registered.
 *
 * @since 1.11.0
 *
 * @param int    $meta_id    Meta ID. Unused.
 * @param int    $post_id    Post ID.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value Saved value.
 * @return void
 */
function mirror_game_classification( $meta_id, $post_id, $meta_key, $meta_value ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Hook signature.
	if ( Game_Ref::META_KEY !== $meta_key || ! game_ref_registered_for( (int) $post_id ) ) {
		return;
	}

	$classification = Game_Ref::sanitize( $meta_value )['classification'];
	if ( '' === $classification ) {
		delete_post_meta( (int) $post_id, PLAY_CLASSIFICATION_META );
		return;
	}

	update_post_meta( (int) $post_id, PLAY_CLASSIFICATION_META, $classification );
}

/**
 * Delete the classification row when its game_ref is deleted.
 *
 * Hooked to `deleted_post_meta`. Unlike the provider keys, which the card
 * also writes, the row has no other source, so it goes with the ref.
 *
 * @since 1.11.0
 *
 * @param string[] $meta_ids Meta IDs. Unused.
 * @param int      $post_id  Post ID.
 * @param string   $meta_key Meta key.
 * @return void
 */
function drop_game_classification( $meta_ids, $post_id, $meta_key ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Hook signature.
	if ( Game_Ref::META_KEY !== $meta_key ) {
		return;
	}

	$post_id = (int) $post_id;
	if ( 0 === $post_id ) {
		delete_post_meta_by_key( PLAY_CLASSIFICATION_META );
		return;
	}

	if ( metadata_exists( 'post', $post_id, Game_Ref::META_KEY ) && game_ref_registered_for( $post_id ) ) {
		$classification = Game_Ref::sanitize( get_post_meta( $post_id, Game_Ref::META_KEY, true ) )['classification'];
		if ( '' !== $classification ) {
			sync_single_game_classification_row( $post_id, $classification );
			return;
		}
	}

	delete_post_meta( $post_id, PLAY_CLASSIFICATION_META );
}

/**
 * Store exactly one `_pkiw_game_classification` row for a post, collapsing duplicates.
 *
 * @param int    $post_id        Post ID.
 * @param string $classification Sanitized non-empty classification.
 * @return bool True when any meta row changed.
 */
function sync_single_game_classification_row( int $post_id, string $classification ): bool {
	$rows = get_post_meta( $post_id, PLAY_CLASSIFICATION_META, false );
	if ( is_array( $rows ) && 1 === count( $rows ) && (string) $rows[0] === $classification ) {
		return false;
	}

	delete_post_meta( $post_id, PLAY_CLASSIFICATION_META );
	add_post_meta( $post_id, PLAY_CLASSIFICATION_META, $classification, true );

	return true;
}

/**
 * Mirror `_pkiw_game_classification` for posts carrying `_pkiw_game_ref` or stale classification rows.
 *
 * Syncs missing, drifted, duplicate, or orphaned classification rows in bounded
 * batches so plays saved before the mirror existed sort into the right archive
 * group and orphaned rows left by older bulk deletes are removed.
 *
 * @since 1.11.0
 *
 * @param int $limit         Maximum posts to update per call (1 to 1000).
 * @param int $after_post_id Optional post ID cursor to resume from.
 * @return int Number of posts updated or cleaned.
 */
function backfill_game_classifications( int $limit = 200, int $after_post_id = 0 ): int {
	global $wpdb;

	$limit   = max( 1, min( 1000, $limit ) );
	$updated = 0;
	$last_id = max( 0, $after_post_id );

	while ( $updated < $limit ) {
		$post_ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded backfill scan over _pkiw_game_ref and _pkiw_game_classification rows.
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s) AND post_id > %d ORDER BY post_id ASC LIMIT 200",
				Game_Ref::META_KEY,
				PLAY_CLASSIFICATION_META,
				$last_id
			)
		);
		if ( ! is_array( $post_ids ) || [] === $post_ids ) {
			break;
		}

		$batch_ids = array_values( array_filter( array_map( 'intval', $post_ids ), static fn( int $id ): bool => $id > 0 ) );
		if ( [] !== $batch_ids ) {
			_prime_post_caches( $batch_ids, false, true );
		}

		foreach ( $post_ids as $raw_id ) {
			$post_id = (int) $raw_id;
			$last_id = $post_id;

			if ( $post_id <= 0 ) {
				continue;
			}

			$has_classification = metadata_exists( 'post', $post_id, PLAY_CLASSIFICATION_META );
			if ( ! game_ref_registered_for( $post_id ) || ! metadata_exists( 'post', $post_id, Game_Ref::META_KEY ) ) {
				if ( $has_classification ) {
					delete_post_meta( $post_id, PLAY_CLASSIFICATION_META );
					++$updated;
				}
			} else {
				$expected = Game_Ref::sanitize( get_post_meta( $post_id, Game_Ref::META_KEY, true ) )['classification'];
				if ( '' === $expected ) {
					if ( $has_classification ) {
						delete_post_meta( $post_id, PLAY_CLASSIFICATION_META );
						++$updated;
					}
				} elseif ( sync_single_game_classification_row( $post_id, $expected ) ) {
					++$updated;
				}
			}

			if ( $updated >= $limit ) {
				break;
			}
		}

		if ( count( $post_ids ) < 200 ) {
			break;
		}
	}

	return $updated;
}

/**
 * Whether a post's type registers the game_ref meta.
 *
 * @since 1.11.0
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function game_ref_registered_for( int $post_id ): bool {
	$post_type = get_post_type( $post_id );

	return false !== $post_type && registered_meta_key_exists( 'post', Game_Ref::META_KEY, $post_type );
}

/**
 * A play's group: 'video', 'board' or ''.
 *
 * '' unless the post has the play kind, so a watch post that kept a RAWG
 * ID from an earlier kind files nowhere. Otherwise the same rule the
 * archive's SQL sorts by, read from the stored rows: the group the
 * classification row names exactly, else the first group with a provider
 * ID row that isn't blank. A play with no classification keeps the group
 * the IDs give it.
 *
 * This reads the play source directly. A site that swaps the play
 * archive's source through `pkiw_archive_group_source` changes the
 * archive's sections, not this answer, so the two can then disagree.
 *
 * @since 1.9.0
 *
 * @param int $post_id Post ID.
 * @return string
 */
function play_group( int $post_id ): string {
	$post = get_post( $post_id );
	if ( ! $post instanceof \WP_Post || ! has_term( 'play', Taxonomy::TAXONOMY, $post ) ) {
		return '';
	}

	return play_group_source()->group_of( $post )->key();
}

/**
 * A play card's group from its attributes: 'video', 'board' or ''.
 *
 * The same video-first ID rule as play_group(). An attribute names a provider
 * when Card_Meta_Sync would store a non-empty row for it: a string that
 * stays non-empty after the clean, unslash and key sanitizer that write
 * runs. After any save path the card syncs through, this matches
 * play_group() for the post, with two exceptions: a card that names no
 * provider leaves the IDs the sidebar or Quick Post stored, so the post
 * can have a group while its card has none; and a card holds no game_ref
 * classification, so a classified play can file in another group than its
 * card's IDs name.
 *
 * @since 1.9.0
 *
 * @param array<string, mixed> $attrs Play-card attributes.
 * @return string
 */
function play_group_of_attrs( array $attrs ): string {
	foreach ( PLAY_GROUP_ATTRS as $group => $providers ) {
		foreach ( $providers as $attr => $meta_key ) {
			$value = $attrs[ $attr ] ?? '';
			if ( ! is_string( $value ) ) {
				continue;
			}
			$stored = sanitize_meta( $meta_key, wp_unslash( sanitize_text_field( sanitize_text_field( $value ) ) ), 'post', 'post' );
			if ( is_scalar( $stored ) && '' !== trim( (string) $stored ) ) {
				return $group;
			}
		}
	}

	return '';
}

/**
 * Labels for each play status the card and the sidebar store.
 *
 * @since 1.9.0
 *
 * @return array<string, string> Status => label.
 */
function play_status_labels(): array {
	return [
		'playing'   => __( 'Playing', 'post-kinds-for-indieweb-in-block-themes' ),
		'completed' => __( 'Completed', 'post-kinds-for-indieweb-in-block-themes' ),
		'abandoned' => __( 'Abandoned', 'post-kinds-for-indieweb-in-block-themes' ),
		'backlog'   => __( 'Backlog', 'post-kinds-for-indieweb-in-block-themes' ),
		'wishlist'  => __( 'Wishlist', 'post-kinds-for-indieweb-in-block-themes' ),
	];
}

/**
 * Hours played as text: '1 hour played', '3.5 hours played', or ''.
 *
 * Decimals stay, up to two places. Gettext has no plural form for a
 * fraction, so a fractional count picks the form for 2, which is the
 * plural in English and the form most languages use for decimals.
 *
 * @since 1.9.0
 *
 * @param float $hours Hours played.
 * @return string Label, or '' for hours that round to 0 or less.
 */
function play_hours_label( float $hours ): string {
	$hours = round( $hours, 2 );
	if ( $hours <= 0 ) {
		return '';
	}

	$whole = floor( $hours ) === $hours;
	$text  = $whole
		? number_format_i18n( $hours, 0 )
		: rtrim( rtrim( number_format_i18n( $hours, 2 ), '0' ), '.,' );

	return sprintf(
		/* translators: %s: hours played, a number that may have decimals. */
		_n( '%s hour played', '%s hours played', $whole ? (int) $hours : 2, 'post-kinds-for-indieweb-in-block-themes' ),
		$text
	);
}

/**
 * Link text for a play's game URL, by its host.
 *
 * 'View on BGG', 'View on RAWG' or 'View on Steam' for those sites, and
 * the host itself for any other.
 *
 * @since 1.9.0
 *
 * @param string $url Game URL.
 * @return string Label, or '' when the URL isn't an http(s) URL with a host.
 */
function play_game_url_label( string $url ): string {
	$url = web_url( $url );
	if ( '' === $url ) {
		return '';
	}

	$host = url_host( $url );

	return match ( $host ) {
		'boardgamegeek.com'      => __( 'View on BGG', 'post-kinds-for-indieweb-in-block-themes' ),
		'rawg.io'                => __( 'View on RAWG', 'post-kinds-for-indieweb-in-block-themes' ),
		'store.steampowered.com' => __( 'View on Steam', 'post-kinds-for-indieweb-in-block-themes' ),
		default                  => $host,
	};
}

/**
 * The first play-card block in a post, searched depth first.
 *
 * @since 1.9.0
 *
 * @param int $post_id Post ID.
 * @return array<string, mixed>|null The card's attributes, or null when the post has none.
 */
function play_card_attrs( int $post_id ): ?array {
	$post = get_post( $post_id );
	if ( ! $post instanceof \WP_Post || ! has_block( PLAY_CARD_BLOCK, $post ) ) {
		return null;
	}

	$find = static function ( array $blocks ) use ( &$find ): ?array {
		foreach ( $blocks as $block ) {
			if ( PLAY_CARD_BLOCK === ( $block['blockName'] ?? '' ) ) {
				return is_array( $block['attrs'] ?? null ) ? $block['attrs'] : [];
			}
			$found = $find( (array) ( $block['innerBlocks'] ?? [] ) );
			if ( null !== $found ) {
				return $found;
			}
		}

		return null;
	};

	return $find( parse_blocks( $post->post_content ) );
}

/**
 * The group a play post's classification or provider IDs name, for facts
 * a visitor may see: the same rule and rows as play_group().
 *
 * Unlike play_group(), this ignores the post password: play_facts() runs
 * only after Kind_Facts::can_show(), so an unlocked visitor and an editor
 * read the real group while a locked one never reaches it.
 *
 * @since 1.9.0
 *
 * @param int $post_id Post ID.
 * @return string 'video', 'board' or ''.
 */
function play_facts_group( int $post_id ): string {
	if ( ! has_term( 'play', Taxonomy::TAXONOMY, $post_id ) ) {
		return '';
	}

	$classified = array_map(
		static fn( $value ): string => is_scalar( $value ) ? (string) $value : '',
		(array) get_metadata_raw( 'post', $post_id, PLAY_CLASSIFICATION_META, false )
	);
	foreach ( PLAY_CLASSIFICATION_GROUPS as $group => $values ) {
		if ( [] !== array_intersect( $classified, $values ) ) {
			return (string) $group;
		}
	}

	foreach ( PLAY_GROUP_META as $group => $keys ) {
		foreach ( $keys as $key ) {
			foreach ( (array) get_metadata_raw( 'post', $post_id, $key, false ) as $value ) {
				if ( is_scalar( $value ) && '' !== trim( (string) $value, ' ' ) ) {
					return (string) $group;
				}
			}
		}
	}

	return '';
}

/**
 * The facts a theme prints for a play.
 *
 * Read from the meta Card_Meta_Sync mirrors from the card, never from
 * block attributes, so a stale card copy can't leak (X16). Kind_Facts
 * gives [] for a post the requester can't read or one behind a password.
 *
 * Two facts are the X16 exception: `played_at` and `cover_alt` come from
 * the post's first play card, because they're the only play-card fields
 * Card_Meta_Sync doesn't mirror to meta. A play with no card has neither.
 *
 * - `title`: the stored play title, else the game_ref's title as
 *   Game_Display::fields() picks it (live or snapshot, rule 5).
 * - `status_label`: the play_status_labels() label, or the stored status
 *   when it has none.
 * - `hours_label`: play_hours_label(), the text a theme prints for hours.
 * - `rating`: the stored rating, at most 5, as the card's stars show it.
 * - `game_url_label`: play_game_url_label().
 * - `group`: play_facts_group().
 * - `played_at`: card_calendar_date() of the card's playedAt, a machine
 *   date and a display date, or two empty strings.
 *
 * @since 1.9.0
 *
 * @param int $post_id Post ID.
 * @return array{title: string, platform: string, status: string, status_label: string, hours: float, hours_label: string, rating: float, rating_label: string, review: string, game_url: string, game_url_label: string, official_url: string, purchase_url: string, bgg_id: string, rawg_id: string, steam_id: string, group: string, played_at: array{0: string, 1: string}, cover_alt: string}
 */
function play_facts( int $post_id ): array {
	$meta = static fn( string $suffix ): string => trim( (string) get_post_meta( $post_id, Meta_Fields::PREFIX . $suffix, true ) );

	$status   = $meta( 'play_status' );
	$hours    = (float) get_post_meta( $post_id, Meta_Fields::PREFIX . 'play_hours', true );
	$rating   = card_star_counts( (float) get_post_meta( $post_id, Meta_Fields::PREFIX . 'play_rating', true ) )['value'];
	$game_url = web_url( $meta( 'play_game_url' ) );
	$card     = play_card_attrs( $post_id ) ?? [];
	$title    = $meta( 'play_title' );
	if ( '' === $title ) {
		$title = Game_Display::fields( get_post_meta( $post_id, Game_Ref::META_KEY, true ) )['title'];
	}

	return [
		'title'          => $title,
		'platform'       => $meta( 'play_platform' ),
		'status'         => $status,
		'status_label'   => play_status_labels()[ $status ] ?? $status,
		'hours'          => $hours,
		'hours_label'    => play_hours_label( $hours ),
		'rating'         => $rating,
		'rating_label'   => card_rating_label( $rating ),
		'review'         => (string) get_post_meta( $post_id, Meta_Fields::PREFIX . 'play_review', true ),
		'game_url'       => $game_url,
		'game_url_label' => play_game_url_label( $game_url ),
		'official_url'   => web_url( $meta( 'play_official_url' ) ),
		'purchase_url'   => web_url( $meta( 'play_purchase_url' ) ),
		'bgg_id'         => $meta( 'play_bgg_id' ),
		'rawg_id'        => $meta( 'play_rawg_id' ),
		'steam_id'       => $meta( 'play_steam_id' ),
		'group'          => play_facts_group( $post_id ),
		'played_at'      => card_calendar_date( is_string( $card['playedAt'] ?? null ) ? $card['playedAt'] : '' ),
		'cover_alt'      => is_string( $card['coverAlt'] ?? null ) ? trim( $card['coverAlt'] ) : '',
	];
}

register_play_kind();
