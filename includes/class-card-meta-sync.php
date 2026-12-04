<?php
/**
 * Card attrs → post meta sync.
 *
 * @package PKIW
 * @since   1.2.0
 */

declare(strict_types=1);

namespace PKIW;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mirrors the first kind-card block's attributes into _pkiw_* post
 * meta on save, so Block Bindings (and templates) can consume what the
 * card knows. Card attrs win when non-empty; existing meta survives
 * empty attrs (completion and manual edits are never erased), except the
 * provider IDs in PROVIDER_ATTRS, which a card that switches the play to
 * the other provider group clears.
 *
 * @since 1.2.0
 */
class Card_Meta_Sync {

	/** Ordered tag-label row key. */
	public const TAG_LABEL_KEY = '_pkiw_tag_label';

	/**
	 * Map of block name to attribute => meta suffix (appended to
	 * Meta_Fields::PREFIX). Each supported card block is one entry here;
	 * no new sync logic is needed to add another block.
	 *
	 * @var array<string, array<string, string>>
	 */
	public const ATTR_META_MAP = [
		'post-kinds-indieweb/read-card'    => [
			'bookTitle'   => 'read_title',
			'authorName'  => 'read_author',
			'isbn'        => 'read_isbn',
			'publisher'   => 'read_publisher',
			'publishDate' => 'read_publish_date',
			'pageCount'   => 'read_pages',
			'currentPage' => 'read_progress',
			'coverImage'  => 'read_cover',
			'bookUrl'     => 'read_url',
			'readStatus'  => 'read_status',
			'rating'      => 'read_rating',
			'startedAt'   => 'read_started_at',
			'finishedAt'  => 'read_finished_at',
			'review'      => 'read_review',
		],
		'post-kinds-indieweb/comic-card'   => [
			'title'         => 'comic_title',
			'creators'      => 'comic_creators',
			'series'        => 'comic_series',
			'volume'        => 'comic_volume',
			'issueNumber'   => 'comic_issue',
			'publisher'     => 'comic_publisher',
			'coverImage'    => 'comic_cover',
			'coverImageAlt' => 'comic_cover_alt',
			'sourceUrl'     => 'comic_url',
			'readStatus'    => 'comic_status',
			'rating'        => 'comic_rating',
			'startedAt'     => 'comic_started_at',
			'finishedAt'    => 'comic_finished_at',
			'review'        => 'comic_review',
			'metronId'      => 'comic_metron_id',
			'isbn'          => 'comic_isbn',
		],
		'post-kinds-indieweb/checkin-card' => [
			'venueName'       => 'checkin_name',
			'venueType'       => 'checkin_type',
			'address'         => 'checkin_address',
			'locality'        => 'checkin_locality',
			'region'          => 'checkin_region',
			'country'         => 'checkin_country',
			'latitude'        => 'geo_latitude',
			'longitude'       => 'geo_longitude',
			'locationPrivacy' => 'geo_privacy',
			'venueUrl'        => 'checkin_url',
			'osmId'           => 'checkin_osm_id',
			'photo'           => 'checkin_photo',
		],
		'post-kinds-indieweb/eat-card'     => [
			'restaurant'       => 'eat_restaurant',
			'restaurantUrl'    => 'eat_restaurant_url',
			'locationName'     => 'eat_location_name',
			'locationAddress'  => 'eat_location_address',
			'locationLocality' => 'eat_location_locality',
			'locationRegion'   => 'eat_location_region',
			'locationCountry'  => 'eat_location_country',
			'geoLatitude'      => 'eat_geo_latitude',
			'geoLongitude'     => 'eat_geo_longitude',
			// Menu fields (issue 230/233): the eat archive groups and lists
			// posts from these without re-parsing post content.
			'name'             => 'eat_name',
			'cuisine'          => 'eat_cuisine',
			'rating'           => 'eat_rating',
			'ateAt'            => 'eat_ate_at',
			'notes'            => 'eat_notes',
		],
		'post-kinds-indieweb/drink-card'   => [
			'venueUrl'         => 'drink_venue_url',
			'locationName'     => 'drink_location_name',
			'locationAddress'  => 'drink_location_address',
			'locationLocality' => 'drink_location_locality',
			'locationRegion'   => 'drink_location_region',
			'locationCountry'  => 'drink_location_country',
			'geoLatitude'      => 'drink_geo_latitude',
			'geoLongitude'     => 'drink_geo_longitude',
			// Menu fields (issue 230/233).
			'name'             => 'drink_name',
			'drinkType'        => 'drink_type',
			'brand'            => 'drink_brewery',
			'rating'           => 'drink_rating',
			'drankAt'          => 'drink_drank_at',
			'notes'            => 'drink_notes',
		],
		'post-kinds-indieweb/listen-card'  => [
			'trackTitle'    => 'listen_track',
			'artistName'    => 'listen_artist',
			'albumTitle'    => 'listen_album',
			'coverImage'    => 'listen_cover',
			'musicbrainzId' => 'listen_mbid',
			'listenUrl'     => 'listen_url',
			'rating'        => 'listen_rating',
			'releaseDate'   => 'listen_release_date',
			'listenedAt'    => 'listen_listened_at',
			'mediaType'     => 'listen_media_type',
		],
		'post-kinds-indieweb/wish-card'    => [
			'title'    => 'wish_name',
			'url'      => 'wish_url',
			'image'    => 'wish_photo',
			'wishType' => 'wish_type',
			'priority' => 'wish_priority',
		],
		'post-kinds-indieweb/watch-card'   => [
			'mediaTitle'    => 'watch_title',
			'releaseYear'   => 'watch_year',
			'posterImage'   => 'watch_poster',
			'tmdbId'        => 'watch_tmdb_id',
			'watchUrl'      => 'watch_url',
			'rating'        => 'watch_rating',
			'review'        => 'watch_review',
			'isRewatch'     => 'watch_is_rewatch',
			'mediaType'     => 'watch_media_type',
			'director'      => 'watch_director',
			'imdbId'        => 'watch_imdb_id',
			'showTitle'     => 'watch_show_title',
			'seasonNumber'  => 'watch_season',
			'episodeNumber' => 'watch_episode',
			'episodeTitle'  => 'watch_episode_title',
			'watchedAt'     => 'watch_watched_at',
		],
		'post-kinds-indieweb/jam-card'     => [
			'title'  => 'jam_track',
			'artist' => 'jam_artist',
			'album'  => 'jam_album',
			'cover'  => 'jam_cover',
			'url'    => 'jam_url',
		],
		'post-kinds-indieweb/play-card'    => [
			'title'       => 'play_title',
			'platform'    => 'play_platform',
			'status'      => 'play_status',
			'hoursPlayed' => 'play_hours',
			'cover'       => 'play_cover',
			'rating'      => 'play_rating',
			'review'      => 'play_review',
			'gameUrl'     => 'play_game_url',
			'officialUrl' => 'play_official_url',
			'purchaseUrl' => 'play_purchase_url',
			'steamId'     => 'play_steam_id',
			'bggId'       => 'play_bgg_id',
			'rawgId'      => 'play_rawg_id',
		],
		'post-kinds-indieweb/reply-card'   => [
			'url'         => 'cite_url',
			'title'       => 'cite_name',
			'author'      => 'cite_author',
			'description' => 'cite_summary',
			'image'       => 'cite_photo',
		],
		'post-kinds-indieweb/like-card'    => [
			'url'         => 'cite_url',
			'title'       => 'cite_name',
			'author'      => 'cite_author',
			'description' => 'cite_summary',
			'image'       => 'cite_photo',
		],
		'post-kinds-indieweb/repost-card'  => [
			'url'         => 'cite_url',
			'title'       => 'cite_name',
			'author'      => 'cite_author',
			'description' => 'cite_summary',
			'image'       => 'cite_photo',
		],
		// Other card blocks join this map in follow-on work; the class is
		// deliberately map-driven so each is one entry, no new code.
	];

	/**
	 * Defaults from block.json that the card renders when an attribute is absent from
	 * the serialized comment. Mirrored only when no non-empty row is stored
	 * (checked with get_metadata_raw(), which a registered default can't
	 * mask), so the archive files a post under what its card shows without
	 * ever overwriting a stored value.
	 *
	 * @var array<string, array<string, string>>
	 */
	public const ATTR_DEFAULTS = [
		'post-kinds-indieweb/read-card'  => [
			'readStatus' => 'reading',
		],
		'post-kinds-indieweb/comic-card' => [
			'readStatus' => 'reading',
		],
		'post-kinds-indieweb/wish-card'  => [
			'wishType' => 'item',
			'priority' => 'medium',
		],
	];

	/**
	 * Defaults a save writes over a stored row when the card leaves the
	 * attribute out. The editor drops an attribute that equals its
	 * block.json default, so a To Read card switched back to Currently
	 * Reading saves with no readStatus and would keep 'to-read' in meta.
	 * Only sync() applies these: the backfill stays fill-only through
	 * ATTR_DEFAULTS, so it never changes a stored status.
	 *
	 * @var array<string, array<string, string>>
	 */
	public const SAVE_DEFAULTS = [
		'post-kinds-indieweb/read-card'  => [
			'readStatus' => 'reading',
		],
		'post-kinds-indieweb/wish-card'  => [
			'wishType' => 'item',
			'priority' => 'medium',
		],
		'post-kinds-indieweb/watch-card' => [
			'mediaType' => 'movie',
			'isRewatch' => '0',
			'rating'    => '0',
		],
	];

	/**
	 * Provider IDs the card decides, as attribute => archive group: a BGG
	 * ID files a play as board, a RAWG or Steam ID as video. A card that
	 * names an ID from one group and none from the other switched the play
	 * to that group, so a stored ID of the other group is deleted, and a
	 * play switched from RAWG or Steam to BGG leaves the video group. IDs
	 * of one group sit side by side: a RAWG card keeps the Steam ID the
	 * sidebar stored. A card that names none, like a post with no such
	 * card, keeps the IDs Quick Post or the sidebar stored. Every other
	 * attribute keeps the never-erase rule.
	 *
	 * @var array<string, array<string, string>>
	 */
	public const PROVIDER_ATTRS = [
		'post-kinds-indieweb/play-card' => [
			'bggId'   => 'board',
			'rawgId'  => 'video',
			'steamId' => 'video',
		],
	];

	/**
	 * Card attributes the wp_after_insert_post pass writes again, once the
	 * REST controller has written the request's meta. The editor sends the
	 * meta it loaded, so a stale read status or provider ID would otherwise
	 * beat the card. Every other key, privacy settings included, keeps the
	 * request's value.
	 *
	 * @var array<string, string[]>
	 */
	public const AFTER_INSERT_ATTRS = [
		'post-kinds-indieweb/read-card'  => [ 'readStatus' ],
		'post-kinds-indieweb/play-card'  => [ 'bggId', 'rawgId', 'steamId' ],
		'post-kinds-indieweb/wish-card'  => [ 'wishType', 'priority', 'url', 'title', 'image' ],
		'post-kinds-indieweb/watch-card' => [ 'mediaType', 'isRewatch', 'rating', 'watchedAt' ],
	];

	/**
	 * Boolean card attributes the card always decides: on writes '1', off or
	 * absent deletes the row. ATTR_META_MAP never erases meta with an empty
	 * attr, and the block comment drops an attribute that equals its
	 * block.json default, so switching a toggle off would otherwise leave
	 * it on. Each toggle follows the first block of its own type, even when
	 * another kind's card comes first.
	 *
	 * @var array<string, array<string, string>>
	 */
	public const ATTR_TOGGLES = [
		'post-kinds-indieweb/acquisition-card' => [
			'showCostPublicly' => 'acquisition_cost_public',
		],
		'post-kinds-indieweb/exercise-card'    => [
			'showDetailsPublicly' => 'exercise_details_public',
			'personalBest'        => 'exercise_pb',
		],
		'post-kinds-indieweb/sleep-card'       => [
			'showTimesPublicly' => 'sleep_times_public',
		],
	];

	/**
	 * Cards that decide their rows outright (issues 245, 247 and 249): card
	 * name => attribute => meta suffix. ATTR_META_MAP never erases a row for
	 * an empty attribute, which would leave a distance the author cleared in
	 * meta and in everything that reads it. Here the first card of the type
	 * decides: a valid non-empty attribute writes its row; an empty, absent
	 * or invalid one deletes it; a post with no card of the type deletes
	 * every row in its entry. Valid means:
	 *
	 * - exercise: distance a number above 0, distanceUnit 'km' or 'mi' (absent
	 *   writes 'km', the block.json default the editor drops), duration an ISO
	 *   8601 duration above 0 seconds, splits a list of { i, t } with a whole
	 *   i and an ISO t (kept as JSON, in order), activity and pbCategory text,
	 *   origin a key.
	 * - sleep: durationMinutes a whole number 1-1440, bedtime and wakeTime a
	 *   site-local `YYYY-MM-DDTHH:MM` wall time, origin a key.
	 * - craft: craftType trimmed text, timeMinutes a whole number above 0.
	 *
	 * The map stays out of ATTR_META_MAP so it never blocks another card's map
	 * (find_first_mapped_block() matches ATTR_META_MAP only). Exercise and
	 * sleep keys are unregistered, so REST never writes one. The craft keys
	 * are registered, so resync_after_insert() replays the whole map once the
	 * REST controller has written its meta. A card toggle is in ATTR_TOGGLES.
	 *
	 * @var array<string, array<string, string>>
	 */
	public const CARD_DECIDES_MAP = [
		'post-kinds-indieweb/exercise-card' => [
			'activity'     => 'exercise_activity',
			'distance'     => 'exercise_distance',
			'distanceUnit' => 'exercise_distance_unit',
			'duration'     => 'exercise_duration',
			'splits'       => 'exercise_splits',
			'pbCategory'   => 'exercise_pb_category',
			'origin'       => 'exercise_origin',
		],
		'post-kinds-indieweb/sleep-card'    => [
			'durationMinutes' => 'sleep_duration',
			'bedtime'         => 'sleep_bedtime',
			'wakeTime'        => 'sleep_wake',
			'origin'          => 'sleep_origin',
		],
		'post-kinds-indieweb/craft-card'    => [
			'craftType'   => 'craft_type',
			'timeMinutes' => 'craft_minutes',
		],
	];

	/**
	 * RSVP card attributes mirrored outside ATTR_META_MAP so other card maps
	 * keep syncing regardless of document order.
	 *
	 * @var array<string, array<string, string>>
	 */
	public const RSVP_MAP = [
		'post-kinds-indieweb/rsvp-card' => [
			'eventName'  => 'cite_name',
			'eventUrl'   => 'cite_url',
			'rsvpStatus' => 'rsvp_status',
			'eventStart' => 'event_start',
			'eventEnd'   => 'event_end',
		],
	];

	/**
	 * RSVP rows whose card values may erase stored values.
	 *
	 * @var string[]
	 */
	private const RSVP_CARD_DECIDES = [ 'event_start', 'event_end' ];

	/**
	 * Privacy settings, as attribute => [ meta suffix, block.json default ],
	 * whose default is written on every save when the card leaves the
	 * attribute out. The editor drops an attribute that equals its default
	 * from the block comment, so a card switched back to private would
	 * otherwise keep an older 'public' in meta. Each is read from the first
	 * card of its own type, even when a card of another kind comes first.
	 * These cards stay out of ATTR_META_MAP, so a card that only holds a
	 * privacy setting never stops a later card's fields from syncing.
	 *
	 * @var array<string, array<string, array{0: string, 1: string}>>
	 */
	public const ATTR_PRIVATE_DEFAULTS = [
		'post-kinds-indieweb/rsvp-card' => [
			'locationVisibility' => [ 'rsvp_location_privacy', 'private' ],
		],
	];

	/**
	 * Card privacy settings whose stored row a second control writes too:
	 * REST meta, the update-post-meta and create-post abilities,
	 * wp_insert_post() meta_input, WP-CLI or another plugin (issue 358).
	 * Every write keeps the stricter of the card's value and the row, so a
	 * card can't loosen a stricter stored value and loosening needs both.
	 * In the block editor the card's control sets the row too, so a save
	 * after a change there sends both and loosens both.
	 * 'values' runs loosest to strictest. 'default' is the block.json
	 * default, the card's value when its comment leaves the attribute out,
	 * and how any value outside 'values' reads, as Meta_Fields reads it.
	 * The check-in setting follows the post's first check-in card wherever
	 * it sits (issue 369); the RSVP setting follows the first RSVP card. Cost visibility
	 * isn't here: Meta_Fields::COST_PUBLIC_KEY has no writer but the card.
	 *
	 * @var array<string, array{attr: string, suffix: string, default: string, values: string[]}>
	 */
	public const STRICTER_PRIVACY = [
		'post-kinds-indieweb/checkin-card' => [
			'attr'    => 'locationPrivacy',
			'suffix'  => 'geo_privacy',
			'default' => 'approximate',
			'values'  => [ 'public', 'approximate', 'private' ],
		],
		'post-kinds-indieweb/rsvp-card'    => [
			'attr'    => 'locationVisibility',
			'suffix'  => 'rsvp_location_privacy',
			'default' => 'private',
			'values'  => [ 'public', 'private' ],
		],
	];

	/**
	 * Meta suffixes whose values are multi-line prose.
	 *
	 * @var string[]
	 */
	private const TEXTAREA_SUFFIXES = [ 'eat_notes', 'drink_notes', 'comic_review' ];

	/**
	 * Meta suffixes whose values are URLs.
	 *
	 * @var string[]
	 */
	private const URL_SUFFIXES = [ 'cite_url', 'cite_photo', 'wish_url', 'wish_photo' ];

	/**
	 * Backfill cron hook, completion option and the version it records.
	 * Bump BACKFILL_VERSION when sync_content() writes meta existing posts
	 * need, and every site re-runs the batched backfill once. One bump per
	 * release covers every change in it, unless an earlier bump already
	 * reached main: a site that finished that version never runs the same
	 * number again. Version 3 (PR 340) re-syncs a card behind an RSVP card,
	 * which version 2 skipped while the RSVP card sat in ATTR_META_MAP.
	 * Version 4 fills the read-card status default and clears the play-card
	 * provider IDs of the group a card switched away from. Version 5 (issue 358)
	 * runs the same pass with the stricter-wins privacy hold, which version
	 * 4 on main ran without. Version 6 (issue 252) replays every map with
	 * the reply and like maps and the review star-rating fill. Version 7
	 * (issue 255) replays every map with the repost map. Version 8
	 * (issues 245, 247 and 249) replays every map with CARD_DECIDES_MAP, the
	 * exercise, sleep and craft maps; the exercise and sleep toggles in
	 * ATTR_TOGGLES join it. Version 9 (issue 236, issue 238 and issue 256)
	 * replays every map with the listen-card media type map and the wish map,
	 * and adds the card-less question hooks. Issues 235, 242 and 243 add no map.
	 * Version 10 (issues 251 and 331) replays every map with the RSVP map and
	 * the comic card's Metron ID and ISBN; issues 262, 244 and 231 add no map.
	 * Version 11 fills the watched date from existing Watch cards.
	 */
	public const BACKFILL_HOOK    = 'pkiw_card_meta_backfill';
	public const BACKFILL_OPTION  = 'pkiw_card_meta_backfill';
	public const BACKFILL_CURSOR  = 'pkiw_card_meta_backfill_cursor';
	public const BACKFILL_VERSION = '11';
	public const BACKFILL_BATCH   = 50;

	/**
	 * Constructor.
	 *
	 * Hooked at save_post priority 25, after Taxonomy's kind sync (which
	 * runs on wp_after_insert_post, fired later in the request than
	 * save_post regardless of priority — so this always reads the same
	 * saved post_content the kind sync sees).
	 *
	 * The REST controller writes request meta after save_post and fires
	 * wp_after_insert_post once it has. resync_after_insert() runs there, at
	 * 5, and writes back only AFTER_INSERT_ATTRS before the priority-10
	 * callbacks read the post.
	 */
	public function __construct() {
		add_action( 'save_post', [ $this, 'sync' ], 25, 2 );
		add_action( 'wp_after_insert_post', [ $this, 'resync_after_insert' ], 5, 2 );
		add_action( 'wp_after_insert_post', [ $this, 'fill_review_after_insert' ], 30, 2 );
		add_action( self::BACKFILL_HOOK, [ self::class, 'run_backfill_event' ] );
		add_action( 'init', [ self::class, 'maybe_schedule_backfill' ], 20 );
		foreach ( [ 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ] as $hook ) {
			add_action( $hook, [ self::class, 'keep_stricter_privacy' ], 5, 3 );
		}
		add_action( 'before_delete_post', [ self::class, 'mark_deleting' ] );
		add_action( 'deleted_post', [ self::class, 'unmark_deleting' ] );
	}

	/**
	 * Mirror the first matching card block's attrs into post meta.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public function sync( int $post_id, \WP_Post $post ): void {
		if ( ! self::syncs( $post_id, $post ) ) {
			return;
		}

		self::sync_content( $post_id, $post->post_content, true );
	}

	/**
	 * Write the first mapped card's AFTER_INSERT_ATTRS again, after the REST
	 * controller has written the request's meta.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public function resync_after_insert( int $post_id, \WP_Post $post ): void {
		if ( ! self::syncs( $post_id, $post ) ) {
			return;
		}

		$blocks = parse_blocks( $post->post_content );

		// First: a craft-card-only post has no ATTR_META_MAP card, and the
		// lookup below returns for it. The REST controller wrote the
		// request's craft meta after save_post, so the card decides again.
		self::sync_card_decides( $post_id, $blocks );
		self::sync_rsvp( $post_id, $blocks, true );

		$block = self::find_first_mapped_block( $blocks );
		if ( null === $block ) {
			return;
		}

		foreach ( self::AFTER_INSERT_ATTRS[ $block['blockName'] ] ?? [] as $attr ) {
			self::sync_attr( $post_id, $block, $attr, self::ATTR_META_MAP[ $block['blockName'] ][ $attr ], true );
		}
	}

	/**
	 * Fill review meta from the first star-rating block after insert.
	 *
	 * @since 1.9.0
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public function fill_review_after_insert( int $post_id, \WP_Post $post ): void {
		if ( ! self::syncs( $post_id, $post ) ) {
			return;
		}

		self::fill_review( $post_id, $post->post_content );
	}

	/**
	 * Whether a save of this post syncs card meta: a post, not a revision or
	 * an autosave.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return bool
	 */
	private static function syncs( int $post_id, \WP_Post $post ): bool {
		return 'post' === $post->post_type && ! wp_is_post_revision( $post_id ) && ! wp_is_post_autosave( $post_id );
	}

	/**
	 * Schedule the one-time batched backfill until it has completed for
	 * the current BACKFILL_VERSION. The cursor lives in an option, so a
	 * lost cron event is simply rescheduled from where it stopped.
	 *
	 * @return void
	 */
	public static function maybe_schedule_backfill(): void {
		if ( self::BACKFILL_VERSION === get_option( self::BACKFILL_OPTION ) ) {
			return;
		}
		if ( false === wp_next_scheduled( self::BACKFILL_HOOK ) ) {
			wp_schedule_single_event( time() + 60, self::BACKFILL_HOOK );
		}
	}

	/**
	 * Cron handler: run one batch from the stored cursor, then either
	 * schedule the next batch or record completion.
	 *
	 * @return void
	 */
	public static function run_backfill_event(): void {
		$result = self::backfill_batch( (int) get_option( self::BACKFILL_CURSOR, 0 ), self::BACKFILL_BATCH );

		if ( $result['done'] ) {
			delete_option( self::BACKFILL_CURSOR );
			update_option( self::BACKFILL_OPTION, self::BACKFILL_VERSION, false );
			return;
		}

		update_option( self::BACKFILL_CURSOR, $result['last_id'], false );
		wp_schedule_single_event( time() + 30, self::BACKFILL_HOOK );
	}

	/**
	 * Re-sync card meta for one batch of posts that carry a Post Kinds
	 * block or a filtered kind, in ID order after a cursor. Reads
	 * post_content only; never writes it, and never fires save_post, so
	 * modified dates stay put. Idempotent: the same content always produces
	 * the same meta.
	 *
	 * @param int $after_id Process posts with an ID greater than this.
	 * @param int $limit    Batch size.
	 * @return array{processed:int,last_id:int,done:bool}
	 */
	public static function backfill_batch( int $after_id = 0, int $limit = self::BACKFILL_BATCH ): array {
		$ids = self::backfill_ids( $after_id, $limit );

		$last_id = $after_id;
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post instanceof \WP_Post ) {
				self::sync_content( $id, $post->post_content );
				self::fill_review( $id, $post->post_content );

				/**
				 * Fires after one selected post completes the card-meta backfill pass.
				 *
				 * @since 1.9.0
				 *
				 * @param int      $post_id Post ID.
				 * @param \WP_Post $post    Post object.
				 */
				do_action( 'pkiw_card_meta_backfill_post', $id, $post );
			}
			$last_id = $id;
		}

		return [
			'processed' => count( $ids ),
			'last_id'   => $last_id,
			'done'      => count( $ids ) < max( 1, $limit ),
		];
	}

	/**
	 * Select one card-meta backfill batch without changing any post data.
	 *
	 * @param int $after_id Process posts with an ID greater than this.
	 * @param int $limit    Batch size.
	 * @return int[] Post IDs in ascending order.
	 */
	public static function backfill_ids( int $after_id, int $limit ): array {
		global $wpdb;

		$limit = max( 1, $limit );

		/**
		 * Add card-less post kinds to the card-meta backfill selection.
		 *
		 * @since 1.9.0
		 *
		 * @param string[] $kinds Kind slugs to select alongside card posts.
		 */
		$filtered_kinds = apply_filters( 'pkiw_card_meta_backfill_kinds', [] );
		$kinds          = [];
		if ( is_array( $filtered_kinds ) ) {
			foreach ( $filtered_kinds as $kind ) {
				if ( ! is_string( $kind ) ) {
					continue;
				}
				$kind = sanitize_key( $kind );
				if ( '' !== $kind && ! in_array( $kind, $kinds, true ) ) {
					$kinds[] = $kind;
				}
			}
		}

		if ( [] === $kinds ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off batched maintenance scan.
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND ID > %d AND post_content LIKE %s ORDER BY ID ASC LIMIT %d",
					$after_id,
					'%' . $wpdb->esc_like( '<!-- wp:post-kinds-indieweb/' ) . '%',
					$limit
				)
			);
		} else {
			$placeholders = implode( ', ', array_fill( 0, count( $kinds ), '%s' ) );
			$sql          = "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND ID > %d AND ( post_content LIKE %s OR ID IN ( SELECT tr.object_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'kind' INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE t.slug IN ( {$placeholders} ) ) ) ORDER BY ID ASC LIMIT %d";

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off batched maintenance scan; every value uses a placeholder.
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					$sql, // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The kind list contains placeholders only.
					...array_merge( [ $after_id, '%' . $wpdb->esc_like( '<!-- wp:post-kinds-indieweb/' ) . '%' ], $kinds, [ $limit ] )
				)
			);
		}

		return array_map( 'intval', $ids );
	}

	/**
	 * Mirror the first mapped card block in some post content into meta.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $content Post content.
	 * @param bool   $on_save Whether a save called this, which also writes SAVE_DEFAULTS
	 *                        over stored rows. The backfill leaves it false.
	 * @return void
	 */
	public static function sync_content( int $post_id, string $content, bool $on_save = false ): void {
		$blocks = parse_blocks( $content );
		$stored = self::stored_privacy( $post_id );
		$block  = self::find_first_mapped_block( $blocks );
		if ( null !== $block ) {
			foreach ( self::ATTR_META_MAP[ $block['blockName'] ] as $attr => $suffix ) {
				self::sync_attr( $post_id, $block, $attr, $suffix, $on_save );
			}
		}

		foreach ( self::ATTR_TOGGLES as $name => $toggles ) {
			$card = self::find_first_mapped_block( $blocks, $name );
			foreach ( $toggles as $attr => $suffix ) {
				if ( null !== $card && true === ( $card['attrs'][ $attr ] ?? null ) ) {
					update_post_meta( $post_id, Meta_Fields::PREFIX . $suffix, '1' );
				} else {
					delete_post_meta( $post_id, Meta_Fields::PREFIX . $suffix );
				}
			}
		}

		self::sync_card_decides( $post_id, $blocks );

		// A read card ahead of an RSVP card must not leave the RSVP's
		// location public after its toggle goes off (issue 251).
		foreach ( self::ATTR_PRIVATE_DEFAULTS as $name => $privacy ) {
			$card = self::find_first_mapped_block( $blocks, $name );
			if ( null === $card ) {
				continue;
			}

			foreach ( $privacy as $attr => [ $suffix, $default ] ) {
				$value = (string) ( $card['attrs'][ $attr ] ?? '' );
				update_post_meta( $post_id, Meta_Fields::PREFIX . $suffix, sanitize_text_field( '' === $value ? $default : $value ) );
			}
		}

		self::sync_rsvp( $post_id, $blocks, $on_save );
		Tag_Archive::sync_labels( $post_id, $blocks, $on_save );

		// The writes above never leave a privacy row looser than it was (issue 358).
		self::apply_stricter_privacy( $post_id, $blocks, $stored );

		// An unchanged cover fires no meta hook, so a post stored before
		// the cover map existed gets its map here, on save or backfill.
		refresh_cover_attachments( $post_id );
	}

	/**
	 * Mirror the first RSVP card without participating in ATTR_META_MAP.
	 *
	 * @param int                              $post_id Post ID.
	 * @param array<int, array<string, mixed>> $blocks  Parsed blocks.
	 * @param bool                             $on_save Whether a save called this.
	 * @return void
	 */
	private static function sync_rsvp( int $post_id, array $blocks, bool $on_save ): void {
		$card_name = (string) array_key_first( self::RSVP_MAP );
		$map       = self::RSVP_MAP[ $card_name ];
		$block     = self::find_first_mapped_block( $blocks, $card_name );
		if ( null === $block ) {
			return;
		}

		if ( ! $on_save ) {
			if ( ! class_exists( __NAMESPACE__ . '\\Rsvp_Archive' ) ) {
				return;
			}
			$keys = array_map( static fn( string $suffix ): string => Meta_Fields::PREFIX . $suffix, $map );
			foreach ( Rsvp_Archive::backfill_plan( $post_id ) as $op ) {
				if ( in_array( $op['key'], $keys, true ) ) {
					add_post_meta( $post_id, $op['key'], $op['value'], true );
				}
			}
			return;
		}

		foreach ( $map as $attr => $suffix ) {
			if ( in_array( $suffix, self::RSVP_CARD_DECIDES, true ) ) {
				$value = sanitize_text_field( (string) ( $block['attrs'][ $attr ] ?? '' ) );
				if ( '' !== $value && '' !== card_wall_clock( $value )[0] ) {
					update_post_meta( $post_id, Meta_Fields::PREFIX . $suffix, $value );
				} else {
					delete_post_meta( $post_id, Meta_Fields::PREFIX . $suffix );
				}
				continue;
			}
			if ( 'rsvpStatus' === $attr && ! array_key_exists( $attr, $block['attrs'] ?? [] ) ) {
				$block['attrs'][ $attr ] = 'yes';
			}
			self::sync_attr( $post_id, $block, $attr, $suffix, true );
		}
	}

	/**
	 * Write the rows of each card in CARD_DECIDES_MAP from the post's first
	 * card of that type, deleting every row the card leaves empty or invalid
	 * and every row of a type the post holds no card of.
	 *
	 * @param int                              $post_id Post ID.
	 * @param array<int, array<string, mixed>> $blocks  Parsed post content.
	 * @return void
	 */
	private static function sync_card_decides( int $post_id, array $blocks ): void {
		$stored = get_post_meta( $post_id );
		$stored = is_array( $stored ) ? $stored : [];

		foreach ( self::CARD_DECIDES_MAP as $name => $map ) {
			$card = self::find_first_mapped_block( $blocks, $name );
			foreach ( $map as $attr => $suffix ) {
				$key   = Meta_Fields::PREFIX . $suffix;
				$value = null === $card ? '' : self::card_decided_value( $suffix, $card['attrs'][ $attr ] ?? null );
				if ( '' !== $value ) {
					update_post_meta( $post_id, $key, $value );
				} elseif ( array_key_exists( $key, $stored ) ) {
					delete_post_meta( $post_id, $key );
				}
			}
		}
	}

	/**
	 * A CARD_DECIDES_MAP attribute as its meta row stores it.
	 *
	 * @param string $suffix Meta suffix the attribute maps to.
	 * @param mixed  $value  The attribute from the block comment, null when absent.
	 * @return string The row's value, or '' when the row goes.
	 */
	private static function card_decided_value( string $suffix, $value ): string {
		switch ( $suffix ) {
			case 'exercise_activity':
			case 'exercise_pb_category':
			case 'craft_type':
				return is_scalar( $value ) ? sanitize_text_field( trim( (string) $value ) ) : '';
			case 'exercise_origin':
			case 'sleep_origin':
				return is_scalar( $value ) ? sanitize_key( (string) $value ) : '';
			case 'exercise_distance':
				return is_numeric( $value ) && (float) $value > 0 && (float) $value < 100000 ? (string) ( 0 + $value ) : '';
			case 'exercise_distance_unit':
				$unit = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
				if ( '' === $unit ) {
					return 'km';
				}
				return in_array( $unit, [ 'km', 'mi' ], true ) ? $unit : '';
			case 'exercise_duration':
				return self::valid_duration( $value );
			case 'exercise_splits':
				return self::clean_splits( $value );
			case 'sleep_duration':
				return self::whole_number( $value, 1, 1440 );
			case 'sleep_bedtime':
			case 'sleep_wake':
				return self::local_wall_time( $value );
			case 'craft_minutes':
				return self::whole_number( $value, 1, PHP_INT_MAX );
		}

		return '';
	}

	/**
	 * A whole number inside a range, as the string a meta row stores.
	 *
	 * @param mixed $value Attribute value.
	 * @param int   $min   Lowest valid value.
	 * @param int   $max   Highest valid value.
	 * @return string The number, or '' for anything else.
	 */
	private static function whole_number( $value, int $min, int $max ): string {
		if ( is_string( $value ) && 1 !== preg_match( '/^\d{1,9}$/', trim( $value ) ) ) {
			return '';
		}
		if ( ! is_int( $value ) && ! is_string( $value ) ) {
			return '';
		}

		$number = (int) $value;
		return $number >= $min && $number <= $max ? (string) $number : '';
	}

	/**
	 * An ISO 8601 duration above 0 seconds, upper-cased.
	 *
	 * @param mixed $value Attribute value.
	 * @return string The duration, or '' for anything else.
	 */
	private static function valid_duration( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$duration = strtoupper( trim( $value ) );
		if ( 1 !== preg_match( '/^P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', $duration, $parts ) ) {
			return '';
		}

		$seconds = (int) ( $parts[1] ?? 0 ) * 86400 + (int) ( $parts[2] ?? 0 ) * 3600 + (int) ( $parts[3] ?? 0 ) * 60 + (int) ( $parts[4] ?? 0 );
		return $seconds > 0 ? $duration : '';
	}

	/**
	 * An exercise card's splits as the JSON a meta row stores: the entries
	 * with a whole i above 0 and an ISO 8601 t above 0 seconds, in order.
	 *
	 * @param mixed $value Attribute value.
	 * @return string JSON list of { i, t }, or '' when no entry is valid.
	 */
	private static function clean_splits( $value ): string {
		if ( ! is_array( $value ) ) {
			return '';
		}

		$clean = [];
		foreach ( $value as $split ) {
			if ( ! is_array( $split ) ) {
				continue;
			}

			$index = self::whole_number( $split['i'] ?? null, 1, 9999 );
			$time  = self::valid_duration( $split['t'] ?? null );
			if ( '' !== $index && '' !== $time ) {
				$clean[] = [
					'i' => (int) $index,
					't' => $time,
				];
			}
		}

		return [] === $clean ? '' : (string) wp_json_encode( $clean );
	}

	/**
	 * A card's site-local wall time, `YYYY-MM-DDTHH:MM`.
	 *
	 * @param mixed $value Attribute value.
	 * @return string The value, or '' when it isn't a real date and time.
	 */
	private static function local_wall_time( $value ): string {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value ) ) {
			return '';
		}

		$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, new \DateTimeZone( 'UTC' ) );
		return $parsed instanceof \DateTimeImmutable && $parsed->format( 'Y-m-d\TH:i' ) === $value ? $value : '';
	}

	/**
	 * Mirror one card attribute into its meta key. Card attrs win when
	 * non-empty; an empty attr never erases meta, except a provider ID of
	 * the group the card switched away from.
	 *
	 * @param int                  $post_id Post ID.
	 * @param array<string, mixed> $block   Parsed card block.
	 * @param string               $attr    Attribute name.
	 * @param string               $suffix  Meta suffix the attribute maps to.
	 * @param bool                 $on_save Whether a save is syncing.
	 * @return void
	 */
	private static function sync_attr( int $post_id, array $block, string $attr, string $suffix, bool $on_save ): void {
		$value = self::attr_value( $post_id, $block, $attr, $suffix, $on_save );

		if ( null === $value || '' === $value ) {
			if ( $on_save && 'watch_watched_at' === $suffix ) {
				delete_post_meta( $post_id, Meta_Fields::PREFIX . $suffix );
				return;
			}
			self::clear_provider_id( $post_id, $block, $attr, $suffix );
			return;
		}

		$value   = (string) $value;
		$cleaned = self::clean_value( $suffix, $value );

		// A URL esc_url_raw() empties (a javascript: scheme) is no value, so it can't blank a stored one.
		if ( '' === $cleaned && in_array( $suffix, self::URL_SUFFIXES, true ) ) {
			return;
		}

		// A changed ISBN invalidates any previously-derived ASIN —
		// clear it before writing the new ISBN so
		// Book_Completion_Controller::complete_on_save() (which
		// runs after this, at save_post:30) sees a blank read_asin
		// and re-derives it from the new ISBN instead of leaving
		// the stale one (which would render the wrong book's Kindle
		// preview). Scoped to isbn/asin only: cover and publisher
		// are user-visible and directly editable, so there's no
		// invisible-staleness risk to guard against there.
		if ( 'read_isbn' === $suffix ) {
			$current_isbn = get_post_meta( $post_id, Meta_Fields::PREFIX . 'read_isbn', true );
			if ( $current_isbn !== $value ) {
				delete_post_meta( $post_id, Meta_Fields::PREFIX . 'read_asin' );
			}
		}

		update_post_meta( $post_id, Meta_Fields::PREFIX . $suffix, $cleaned );
	}

	/**
	 * A card attribute's value as its meta row stores it.
	 *
	 * @param string $suffix Meta suffix the attribute maps to.
	 * @param string $value  Attribute value.
	 * @return string
	 */
	private static function clean_value( string $suffix, string $value ): string {
		if ( in_array( $suffix, self::URL_SUFFIXES, true ) ) {
			return esc_url_raw( $value );
		}

		return in_array( $suffix, self::TEXTAREA_SUFFIXES, true ) ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}

	/**
	 * A card attribute's value, with its block's defaults applied when the
	 * card leaves it out or blank: a SAVE_DEFAULTS value on the save path,
	 * else an ATTR_DEFAULTS value when no non-empty row is stored. A
	 * provider ID goes through provider_id().
	 *
	 * @param int                  $post_id Post ID.
	 * @param array<string, mixed> $block   Parsed card block.
	 * @param string               $attr    Attribute name.
	 * @param string               $suffix  Meta suffix the attribute maps to.
	 * @param bool                 $on_save Whether a save is syncing.
	 * @return mixed The value, or null or '' when there's none.
	 */
	private static function attr_value( int $post_id, array $block, string $attr, string $suffix, bool $on_save ) {
		if ( isset( self::PROVIDER_ATTRS[ $block['blockName'] ][ $attr ] ) ) {
			return self::provider_id( $post_id, $block, $attr );
		}

		$value = $block['attrs'][ $attr ] ?? null;
		if ( null !== $value && '' !== $value ) {
			if ( 'cite_name' === $suffix && is_string( $value ) && card_name_is_url( $value, (string) ( $block['attrs']['url'] ?? '' ) ) ) {
				return null;
			}
			return $value;
		}

		if ( $on_save && isset( self::SAVE_DEFAULTS[ $block['blockName'] ][ $attr ] ) ) {
			return self::SAVE_DEFAULTS[ $block['blockName'] ][ $attr ];
		}

		// get_metadata_raw(): a key registered with a default reads as
		// that default through get_post_meta() when no row exists.
		if ( isset( self::ATTR_DEFAULTS[ $block['blockName'] ][ $attr ] )
			&& '' === (string) get_metadata_raw( 'post', $post_id, Meta_Fields::PREFIX . $suffix, true ) ) {
			return self::ATTR_DEFAULTS[ $block['blockName'] ][ $attr ];
		}

		return $value;
	}

	/**
	 * Facts from the first star-rating block in content.
	 *
	 * @since 1.9.0
	 *
	 * @param string $content Post content.
	 * @return array{rating: float, best: int, item_name: string, item_url: string}|null
	 */
	public static function star_rating_facts( string $content ): ?array {
		$blocks = parse_blocks( $content );
		$stack  = array_reverse( $blocks );

		while ( [] !== $stack ) {
			$block = array_pop( $stack );
			if ( ! is_array( $block ) ) {
				continue;
			}
			if ( 'post-kinds-indieweb/star-rating' === ( $block['blockName'] ?? '' ) ) {
				$attrs      = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : [];
				$rating     = is_scalar( $attrs['rating'] ?? null ) ? (float) $attrs['rating'] : 0.0;
				$max_rating = is_scalar( $attrs['maxRating'] ?? null ) ? (int) $attrs['maxRating'] : 0;
				return [
					'rating'    => $rating,
					'best'      => $max_rating > 0 ? $max_rating : 5,
					'item_name' => sanitize_text_field( is_scalar( $attrs['itemName'] ?? null ) ? (string) $attrs['itemName'] : '' ),
					'item_url'  => esc_url_raw( is_scalar( $attrs['itemUrl'] ?? null ) ? (string) $attrs['itemUrl'] : '' ),
				];
			}
			foreach ( array_reverse( is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : [] ) as $inner ) {
				$stack[] = $inner;
			}
		}

		return null;
	}

	/**
	 * Fill review meta from a review post's first star-rating block.
	 *
	 * @since 1.9.0
	 *
	 * @param int    $post_id Post ID.
	 * @param string $content Post content.
	 * @return void
	 */
	public static function fill_review( int $post_id, string $content ): void {
		$taxonomy = class_exists( Taxonomy::class ) ? Taxonomy::TAXONOMY : 'kind';
		if ( ! has_term( 'review', $taxonomy, $post_id ) ) {
			return;
		}

		$facts = self::star_rating_facts( $content );
		if ( null === $facts ) {
			return;
		}

		$rating_key = Meta_Fields::PREFIX . 'review_rating';
		$best_key   = Meta_Fields::PREFIX . 'review_best';
		$name_key   = Meta_Fields::PREFIX . 'review_item_name';
		$url_key    = Meta_Fields::PREFIX . 'review_item_url';

		$raw_rating = get_metadata_raw( 'post', $post_id, $rating_key, true );
		if ( $facts['rating'] > 0 && ( null === $raw_rating || '' === $raw_rating || ( is_scalar( $raw_rating ) && 0.0 === (float) $raw_rating ) ) ) {
			update_post_meta( $post_id, $rating_key, $facts['rating'] );
			update_post_meta( $post_id, $best_key, $facts['best'] );
		}

		if ( '' !== $facts['item_name'] && '' === trim( (string) get_metadata_raw( 'post', $post_id, $name_key, true ) ) ) {
			update_post_meta( $post_id, $name_key, $facts['item_name'] );
		}

		if ( '' !== $facts['item_url'] && '' === trim( (string) get_metadata_raw( 'post', $post_id, $url_key, true ) ) ) {
			update_post_meta( $post_id, $url_key, $facts['item_url'] );
		}
	}

	/**
	 * Delete a provider ID the card left out or blank when the card names an
	 * ID from the other group and none from this ID's own, so a play
	 * switched from RAWG to BGG leaves the video group while a RAWG card
	 * keeps a stored Steam ID. A card that names no provider ID leaves
	 * every stored one alone: Quick Post and the sidebar store them with no
	 * card. Any other attribute is left alone.
	 *
	 * @param int                  $post_id Post ID.
	 * @param array<string, mixed> $block   Parsed card block.
	 * @param string               $attr    Attribute name.
	 * @param string               $suffix  Meta suffix the attribute maps to.
	 * @return void
	 */
	private static function clear_provider_id( int $post_id, array $block, string $attr, string $suffix ): void {
		$groups = self::PROVIDER_ATTRS[ $block['blockName'] ] ?? [];
		if ( ! isset( $groups[ $attr ] ) ) {
			return;
		}

		$named = [];
		foreach ( $groups as $provider => $group ) {
			if ( '' !== self::provider_id( $post_id, $block, $provider ) ) {
				$named[ $group ] = true;
			}
		}
		if ( [] === $named || isset( $named[ $groups[ $attr ] ] ) ) {
			return;
		}

		if ( '' !== trim( (string) get_metadata_raw( 'post', $post_id, Meta_Fields::PREFIX . $suffix, true ) ) ) {
			delete_post_meta( $post_id, Meta_Fields::PREFIX . $suffix );
		}
	}

	/**
	 * A card's provider ID as sync_attr() passes it to update_post_meta(),
	 * or '' when the card leaves it out, holds a non-string, or holds a
	 * string whose stored row would be empty. A key sanitizer that returns
	 * a number still stores a row, so it still names the provider. block.json types the IDs as
	 * strings, so "   ", "<b></b>", "\", "<b>\</b>", 0, true and false count
	 * as left out: they write nothing over a stored ID and name no provider.
	 *
	 * @param int                  $post_id  Post ID.
	 * @param array<string, mixed> $block    Parsed card block.
	 * @param string               $provider Provider ID attribute.
	 * @return string
	 */
	private static function provider_id( int $post_id, array $block, string $provider ): string {
		$value = $block['attrs'][ $provider ] ?? '';
		if ( ! is_string( $value ) ) {
			return '';
		}

		$suffix = self::ATTR_META_MAP[ $block['blockName'] ][ $provider ] ?? '';
		$value  = self::clean_value( $suffix, $value );

		// The row sync_attr() would store: it cleans the value again, and
		// update_metadata() unslashes it and runs the key's registered
		// sanitizer, so "\" stores as ''.
		$stored = sanitize_meta(
			Meta_Fields::PREFIX . $suffix,
			wp_unslash( self::clean_value( $suffix, $value ) ),
			'post',
			get_object_subtype( 'post', $post_id )
		);

		return is_scalar( $stored ) && '' !== trim( (string) $stored ) ? $value : '';
	}

	/**
	 * Depth-first search for the first card block present in
	 * ATTR_META_MAP. Recursion matters: Micropub-generated content
	 * wraps its card inside an h-entry core/group, and editors can
	 * nest cards in groups/columns too — a top-level-only walk never
	 * sees those cards at all. First match in document order wins,
	 * mirroring the kind-sync semantics.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @param string                           $name   Only match this block name; empty matches any mapped block.
	 * @return array<string, mixed>|null The first mapped block, or null.
	 */
	private static function find_first_mapped_block( array $blocks, string $name = '' ): ?array {
		foreach ( $blocks as $block ) {
			$block_name = $block['blockName'] ?? '';
			if ( '' === $name ? isset( self::ATTR_META_MAP[ $block_name ] ) : $name === $block_name ) {
				return $block;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$found = self::find_first_mapped_block( $block['innerBlocks'], $name );
				if ( null !== $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * True while keep_stricter() writes a row, so the meta hooks that write
	 * fires leave it alone.
	 *
	 * @var bool
	 */
	private static bool $writing = false;

	/**
	 * Posts wp_delete_post() is deleting, keyed by ID. Their rows go with them.
	 *
	 * @var array<int, true>
	 */
	private static array $deleting = [];

	/**
	 * Hold a STRICTER_PRIVACY row at least as strict as the post's card
	 * after a write or delete the card sync didn't make: REST meta,
	 * meta_input, an ability, WP-CLI or another plugin's update_post_meta()
	 * (issue 358). On added_, updated_ and deleted_post_meta at 5, so the
	 * row is held as each write lands, and a REST request that fails after
	 * writing it is held too. A missing row reads as the setting's default,
	 * so a deleted row gets the card's value back only when the card is
	 * stricter than that default: a Private check-in card.
	 * Posts only, as sync() is. Reads the card from the posts table, so
	 * meta_input saved with new content is held to the new card.
	 *
	 * @param int|int[] $meta_id   Meta ID, or IDs on delete. Unused.
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 * @return void
	 */
	public static function keep_stricter_privacy( $meta_id, $object_id, $meta_key ): void {
		global $wpdb;

		$post_id = (int) $object_id;
		if ( self::$writing || $post_id <= 0 || isset( self::$deleting[ $post_id ] ) ) {
			return;
		}

		foreach ( self::STRICTER_PRIVACY as $name => $setting ) {
			$key = Meta_Fields::PREFIX . $setting['suffix'];
			if ( $key !== $meta_key ) {
				continue;
			}

			// wp_insert_post() writes meta_input before it clears the post
			// cache, so get_post() can still hold the content it replaced.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The cached post can be stale here.
			$post = $wpdb->get_row( $wpdb->prepare( "SELECT post_type, post_content FROM {$wpdb->posts} WHERE ID = %d", $post_id ) );
			if ( ! is_object( $post ) || 'post' !== $post->post_type ) {
				return;
			}

			$card = self::privacy_card( parse_blocks( (string) $post->post_content ), $name );
			if ( null !== $card ) {
				self::keep_stricter( $post_id, $setting, $card, get_metadata_raw( 'post', $post_id, $key, true ) );
			}
		}
	}

	/**
	 * Note a post wp_delete_post() is about to delete, so deleting its rows
	 * doesn't write the card's setting back.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function mark_deleting( int $post_id ): void {
		self::$deleting[ $post_id ] = true;
	}

	/**
	 * Forget a post once wp_delete_post() has deleted it.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function unmark_deleting( int $post_id ): void {
		unset( self::$deleting[ $post_id ] );
	}

	/**
	 * Each STRICTER_PRIVACY row as stored now. get_metadata_raw() gives
	 * null for a missing row, where get_post_meta() gives the registered
	 * default.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed> Rows keyed by meta suffix.
	 */
	private static function stored_privacy( int $post_id ): array {
		$stored = [];
		foreach ( self::STRICTER_PRIVACY as $setting ) {
			$stored[ $setting['suffix'] ] = get_metadata_raw( 'post', $post_id, Meta_Fields::PREFIX . $setting['suffix'], true );
		}

		return $stored;
	}

	/**
	 * Write the stricter of a card's privacy setting and the row stored
	 * before, for each setting whose card the post has. Where no row was
	 * stored, the card's own write stands, so a new card decides alone.
	 *
	 * @param int                              $post_id Post ID.
	 * @param array<int, array<string, mixed>> $blocks  Parsed blocks.
	 * @param array<string, mixed>             $stored  Rows from stored_privacy().
	 * @return void
	 */
	private static function apply_stricter_privacy( int $post_id, array $blocks, array $stored ): void {
		foreach ( self::STRICTER_PRIVACY as $name => $setting ) {
			$row  = $stored[ $setting['suffix'] ] ?? null;
			$card = self::privacy_card( $blocks, $name );
			if ( null === $card ) {
				continue;
			}
			if ( null !== $row ) {
				self::keep_stricter( $post_id, $setting, $card, $row );
			} elseif ( ! self::card_synced_privacy( $blocks, $name, $card ) ) {
				// No sync wrote this card's setting: a check-in card behind
				// another mapped card (issue 369). Hold the row to it.
				self::keep_stricter( $post_id, $setting, $card, get_metadata_raw( 'post', $post_id, Meta_Fields::PREFIX . $setting['suffix'], true ) );
			}
		}
	}

	/**
	 * Whether sync_content() wrote a card's privacy setting itself: an
	 * ATTR_META_MAP card only when it's the post's first mapped card.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @param string                           $name   A STRICTER_PRIVACY block name.
	 * @param array<string, mixed>             $card   The card privacy_card() found.
	 * @return bool
	 */
	private static function card_synced_privacy( array $blocks, string $name, array $card ): bool {
		if ( ! isset( self::ATTR_META_MAP[ $name ] ) ) {
			return true;
		}

		return self::find_first_mapped_block( $blocks ) === $card;
	}

	/**
	 * The card a STRICTER_PRIVACY setting follows: the post's first card of
	 * that type, wherever it sits. Until issue 369 the check-in setting
	 * followed only a check-in card that was the first mapped card, so a
	 * Private check-in card behind a read card was never held.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @param string                           $name   A STRICTER_PRIVACY block name.
	 * @return array<string, mixed>|null The card, or null when the post has none.
	 */
	private static function privacy_card( array $blocks, string $name ): ?array {
		$card = self::find_first_mapped_block( $blocks, $name );

		return null !== $card && $name === $card['blockName'] ? $card : null;
	}

	/**
	 * Store the stricter of a card's setting and a row, when the row
	 * doesn't hold it already. A missing row that reads as strict as the
	 * card stays missing: writing back a looser card's value would loosen it.
	 *
	 * @param int                                                                    $post_id Post ID.
	 * @param array{attr: string, suffix: string, default: string, values: string[]} $setting A STRICTER_PRIVACY entry.
	 * @param array<string, mixed>                                                   $card    The card block.
	 * @param mixed                                                                  $row     The row to compare, null for none.
	 * @return void
	 */
	private static function keep_stricter( int $post_id, array $setting, array $card, $row ): void {
		$keep = self::stricter( $setting, $card['attrs'][ $setting['attr'] ] ?? null, $row );
		$key  = Meta_Fields::PREFIX . $setting['suffix'];
		if ( ( null === $row && $setting['default'] === $keep ) || get_metadata_raw( 'post', $post_id, $key, true ) === $keep ) {
			return;
		}

		self::$writing = true;
		try {
			update_post_meta( $post_id, $key, $keep );
		} finally {
			self::$writing = false;
		}
	}

	/**
	 * The stricter of two values of one setting. A value outside the
	 * setting's list, an absent attribute included, counts as its default.
	 *
	 * @param array{attr: string, suffix: string, default: string, values: string[]} $setting A STRICTER_PRIVACY entry.
	 * @param mixed                                                                  $card    The card's attribute value.
	 * @param mixed                                                                  $row     The stored row.
	 * @return string
	 */
	private static function stricter( array $setting, $card, $row ): string {
		$rank = static fn( $value ): int => (int) array_search(
			in_array( $value, $setting['values'], true ) ? $value : $setting['default'],
			$setting['values'],
			true
		);

		return $setting['values'][ max( $rank( $card ), $rank( $row ) ) ];
	}
}
