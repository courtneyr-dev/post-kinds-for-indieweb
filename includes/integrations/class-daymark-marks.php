<?php
/**
 * Daymark Mark integration.
 *
 * Daymark (https://github.com/jeffpaul/daymark) 0.23.0 files each Mark
 * under the shared `kind` taxonomy after it inserts the post
 * (Daymark_Post_Kinds::set_mark_kind(), gated by `daymark_set_post_kind`).
 * Before that, core stamps this plugin's default Note on the insert, and
 * Daymark sets `_daymark_is_mark` only afterwards. This class lets a site
 * choose, for Marks only:
 *
 * - classification: file Marks under Post Kinds kinds (Daymark's own
 *   mapping, the existing behavior) or leave them without a kind;
 * - archives: list Marks in kind archives and their feeds, or not, without
 *   changing their terms. A post can override the site choice;
 * - semantics: whether this plugin adds its microformats to a Mark, or
 *   leaves them to Daymark.
 *
 * Effective policy follows the Daymark interoperability contract:
 * publication eligibility (core's status and visibility checks), then the
 * per-post choice, then the site choice, then the plugin default.
 *
 * Nothing here registers or acts unless Daymark is active (see active()),
 * so a site without Daymark, or with Mark meta Daymark left behind, keeps
 * this plugin's output as it was.
 *
 * Daymark's data is read only, through describe(). This class never writes
 * Daymark meta, never copies a Mark's location, and never reads Daymark's
 * private subscriptions. It writes only `kind` terms, and only when the site
 * turns classification off.
 *
 * @package PKIW
 * @since   1.11.0
 */

declare(strict_types=1);

namespace PKIW\Integrations;

use PKIW\Taxonomy;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Daymark Mark policy.
 */
final class Daymark_Marks {

	/**
	 * Site option holding the three choices.
	 */
	public const OPTION = 'pkiw_daymark_marks';

	/**
	 * Per-post archive choice: '' (follow the site), 'include' or 'exclude'.
	 */
	public const ARCHIVE_META = '_pkiw_mark_archives';

	/**
	 * Meta key Daymark sets on every Mark.
	 */
	public const MARK_META = '_daymark_is_mark';

	/**
	 * Daymark's post type for Like Marks.
	 */
	public const LIKE_POST_TYPE = 'daymark_like';

	/**
	 * Query var that marks a main kind archive query for filtering.
	 */
	private const QUERY_FLAG = 'pkiw_mark_archive_policy';

	/**
	 * Object cache group (and last_changed key) for the opt-out lookup.
	 */
	private const CACHE_GROUP = 'pkiw_mark_archives';

	/**
	 * Allowed values per choice. The first value is the plugin default.
	 *
	 * @var array<string, string[]>
	 */
	public const CHOICES = [
		'classification' => [ 'post-kinds', 'none' ],
		'archives'       => [ 'include', 'exclude' ],
		'semantics'      => [ 'post-kinds', 'daymark' ],
	];

	/**
	 * Daymark primary Mark type => kind, as Daymark 0.23.0 maps it.
	 *
	 * @var array<string, string>
	 */
	private const TYPE_KINDS = [
		'image'   => 'photo',
		'gallery' => 'photo',
		'mixed'   => 'photo',
		'video'   => 'video',
		'audio'   => 'audio',
		'note'    => 'note',
		'checkin' => 'checkin',
	];

	/**
	 * Daymark target meta => kind and microformats property, in Daymark's
	 * precedence (a repost wins over a reply).
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const TARGETS = [
		'_daymark_repost_of'   => [ 'repost', 'repost-of' ],
		'_daymark_in_reply_to' => [ 'reply', 'in-reply-to' ],
		'_daymark_like_of'     => [ 'like', 'like-of' ],
	];

	/**
	 * Whether Daymark is active, and so whether this integration acts.
	 *
	 * @return bool
	 */
	public static function active(): bool {
		/**
		 * Filters whether the Daymark Mark controls act.
		 *
		 * @since 1.11.0
		 *
		 * @param bool $active Default: whether Daymark is loaded.
		 */
		return (bool) apply_filters( 'pkiw_daymark_marks_active', defined( 'DAYMARK_VERSION' ) );
	}

	/**
	 * Hook up. Plugin registers this only when active().
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', [ self::class, 'register_setting' ] );
		add_action( 'init', [ self::class, 'register_post_meta' ] );
		add_filter( 'daymark_set_post_kind', [ self::class, 'filter_daymark_kind_writer' ] );
		// Priority 1: before other daymark_published listeners read the kind.
		add_action( 'daymark_published', [ self::class, 'clear_mark_kind' ], 1 );
		add_action( 'wp_after_insert_post', [ self::class, 'clear_mark_kind_on_save' ], 1, 2 );
		add_action( 'pre_get_posts', [ self::class, 'flag_kind_archive_query' ] );
		add_filter( 'posts_where', [ self::class, 'filter_kind_archive_where' ], 10, 2 );
		add_filter( 'the_content', [ self::class, 'add_target_markup' ], 99 );
		foreach ( [ 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ] as $hook ) {
			add_action( $hook, [ self::class, 'choice_changed' ], 10, 3 );
		}
	}

	/**
	 * Expire the cached opt-out answer when a per-post choice is written or
	 * removed, including when its post is deleted.
	 *
	 * @param mixed  $meta_id   Meta ID or IDs.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @return void
	 */
	public static function choice_changed( $meta_id, $object_id, $meta_key ): void {
		unset( $meta_id, $object_id );
		if ( self::ARCHIVE_META === $meta_key ) {
			wp_cache_set_last_changed( self::CACHE_GROUP );
		}
	}

	/**
	 * Register the site setting.
	 *
	 * @return void
	 */
	public static function register_setting(): void {
		$properties = [];
		foreach ( self::CHOICES as $choice => $values ) {
			$properties[ $choice ] = [
				'type' => 'string',
				'enum' => $values,
			];
		}

		register_setting(
			'pkiw_settings',
			self::OPTION,
			[
				'type'              => 'object',
				'default'           => self::defaults(),
				'sanitize_callback' => [ self::class, 'sanitize' ],
				'show_in_rest'      => [
					'schema' => [
						'type'       => 'object',
						'properties' => $properties,
					],
				],
				'description'       => __( 'How Post Kinds treats Daymark Marks: classification, kind archive membership and microformats owner.', 'post-kinds-for-indieweb-in-block-themes' ),
			]
		);
	}

	/**
	 * Register the per-post archive choice.
	 *
	 * @return void
	 */
	public static function register_post_meta(): void {
		register_post_meta(
			'post',
			self::ARCHIVE_META,
			[
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => static fn( $value ): string => in_array( $value, self::CHOICES['archives'], true ) ? (string) $value : '',
				'auth_callback'     => static fn( $allowed, $meta_key, $post_id ): bool => current_user_can( 'edit_post', (int) $post_id ),
				'show_in_rest'      => [
					'schema' => [
						'type' => 'string',
						'enum' => array_merge( [ '' ], self::CHOICES['archives'] ),
					],
				],
			]
		);
	}

	/**
	 * Plugin defaults: today's behavior.
	 *
	 * @return array<string, string>
	 */
	public static function defaults(): array {
		return array_map( static fn( array $values ): string => $values[0], self::CHOICES );
	}

	/**
	 * Sanitize a write: the choices it sends with allowed values replace the
	 * stored ones, and every other choice keeps its stored value. A REST
	 * write of `{"archives":"include"}` changes only `archives`.
	 *
	 * @param mixed $value Value being saved.
	 * @return array<string, string>
	 */
	public static function sanitize( $value ): array {
		return self::normalize( $value, self::normalize( get_option( self::OPTION, [] ) ) );
	}

	/**
	 * Keep known choices with allowed values; fill the rest from a base.
	 *
	 * @param mixed                      $value Raw option value.
	 * @param array<string, string>|null $base  Values for missing or unknown
	 *                                          choices; plugin defaults when null.
	 * @return array<string, string>
	 */
	private static function normalize( $value, ?array $base = null ): array {
		$value = is_array( $value ) ? $value : [];
		$clean = $base ?? self::defaults();

		foreach ( self::CHOICES as $choice => $values ) {
			if ( isset( $value[ $choice ] ) && in_array( $value[ $choice ], $values, true ) ) {
				$clean[ $choice ] = $value[ $choice ];
			}
		}

		return $clean;
	}

	/**
	 * The site's choices.
	 *
	 * @return array<string, string>
	 */
	public static function settings(): array {
		return self::normalize( get_option( self::OPTION, [] ) );
	}

	/**
	 * Effective value of one choice for a post: per-post choice (archives
	 * only), then the site choice, then the plugin default. Eligibility is
	 * enforced by the surfaces themselves, so a choice can only remove a Mark
	 * from a listing, never add a post core would hide.
	 *
	 * @param string $choice  'classification', 'archives' or 'semantics'.
	 * @param int    $post_id Post ID, or 0 for the site value.
	 * @return string The value, or '' for an unknown choice.
	 */
	public static function policy( string $choice, int $post_id = 0 ): string {
		if ( ! isset( self::CHOICES[ $choice ] ) ) {
			return '';
		}

		if ( 'archives' === $choice && $post_id > 0 ) {
			$own = (string) get_post_meta( $post_id, self::ARCHIVE_META, true );
			if ( in_array( $own, self::CHOICES['archives'], true ) ) {
				return $own;
			}
		}

		return self::settings()[ $choice ];
	}

	/**
	 * Whether a post is a Daymark Mark. Always false while Daymark is not
	 * active, so Mark meta it left behind changes nothing.
	 *
	 * @param \WP_Post|int|null $post Post or ID.
	 * @return bool
	 */
	public static function is_mark( $post ): bool {
		if ( ! self::active() ) {
			return false;
		}

		$post = get_post( $post );
		if ( ! $post instanceof \WP_Post || 0 === $post->ID ) {
			return false;
		}

		return self::LIKE_POST_TYPE === $post->post_type
			|| '1' === (string) get_post_meta( $post->ID, self::MARK_META, true );
	}

	/**
	 * Read-only origin descriptor for a Mark.
	 *
	 * Carries the post ID, origin, Mark type, the kind Daymark's data
	 * implies, and the sanitized response target. It never carries
	 * location, credentials or subscription data.
	 *
	 * @param \WP_Post|int|null $post Post or ID.
	 * @return array{post_id: int, origin: string, mark_type: string, kind: string, target: string, target_property: string}|null
	 *         Null when the post is not a Mark.
	 */
	public static function describe( $post ): ?array {
		$post = get_post( $post );
		if ( ! $post instanceof \WP_Post || ! self::is_mark( $post ) ) {
			return null;
		}

		$type     = sanitize_key( (string) get_post_meta( $post->ID, '_daymark_primary_type', true ) );
		$kind     = self::TYPE_KINDS[ $type ] ?? '';
		$target   = '';
		$property = '';

		foreach ( self::TARGETS as $meta_key => [ $target_kind, $target_property ] ) {
			$url = self::web_url( (string) get_post_meta( $post->ID, $meta_key, true ) );
			if ( '' !== $url ) {
				$kind     = $target_kind;
				$target   = $url;
				$property = $target_property;
				break;
			}
		}

		return [
			'post_id'         => (int) $post->ID,
			'origin'          => 'daymark',
			'mark_type'       => $type,
			'kind'            => $kind,
			'target'          => $target,
			'target_property' => $property,
		];
	}

	/**
	 * Whether a post is a Mark the archive choice keeps out of kind listings.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	public static function hidden_from_archives( \WP_Post $post ): bool {
		return self::is_mark( $post ) && 'exclude' === self::policy( 'archives', (int) $post->ID );
	}

	/**
	 * Whether Daymark, not this plugin, owns a post's microformats.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function daymark_owns_semantics( int $post_id ): bool {
		return $post_id > 0 && 'daymark' === self::policy( 'semantics', $post_id ) && self::is_mark( $post_id );
	}

	/**
	 * Whether the site keeps this Mark without a kind, so no automatic
	 * writer (the first-block sync, the presentation backfill) may give it
	 * one. Taxonomy::auto_kind_status() reads this before it allows a write,
	 * so the answer holds whatever priority a later save listener runs at.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function keeps_kindless( int $post_id ): bool {
		return self::is_mark( $post_id ) && 'none' === self::policy( 'classification' );
	}

	/**
	 * Turn Daymark's kind writer off when Marks are not classified.
	 *
	 * Daymark's filter carries no post ID, so this choice is site-wide.
	 *
	 * @param mixed $available Whether Daymark files Marks under kinds.
	 * @return bool
	 */
	public static function filter_daymark_kind_writer( $available ): bool {
		return 'none' === self::policy( 'classification' ) ? false : (bool) $available;
	}

	/**
	 * Remove core's default Note stamp from a Mark when Marks are not
	 * classified, on each save.
	 *
	 * Under `none`, Daymark's writer is off, and the first-block sync, the
	 * presentation backfill, WP Recipe Maker's auto-kind and a Micropub
	 * update's inferred kind all check keeps_kindless(). Any other kind on a
	 * Mark came from a request that named it, which is a per-post choice
	 * and outranks the site default, so it stays.
	 *
	 * Core stamps the term the `default_term_kind` option names. The clear
	 * matches that term ID, or the taxonomy's registered default slug.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function clear_mark_kind( $post_id ): void {
		$post_id = (int) $post_id;
		if ( 'none' !== self::policy( 'classification' ) || ! self::is_mark( $post_id ) ) {
			return;
		}

		$post_type = (string) get_post_type( $post_id );
		if ( '' === $post_type || ! is_object_in_taxonomy( $post_type, Taxonomy::TAXONOMY ) ) {
			return;
		}

		$kinds = wp_get_object_terms( $post_id, Taxonomy::TAXONOMY, [ 'fields' => 'id=>slug' ] );
		if ( ! is_array( $kinds ) || 1 !== count( $kinds ) ) {
			return;
		}

		$taxonomy = get_taxonomy( Taxonomy::TAXONOMY );
		$stamp    = $taxonomy instanceof \WP_Taxonomy ? $taxonomy->default_term : null;
		$slug     = is_array( $stamp ) ? (string) ( $stamp['slug'] ?? '' ) : '';
		$stamp_id = (int) get_option( 'default_term_' . Taxonomy::TAXONOMY );
		$kind_id  = (int) array_key_first( $kinds );
		if ( ( $stamp_id > 0 && $stamp_id === $kind_id ) || ( '' !== $slug && $slug === (string) $kinds[ $kind_id ] ) ) {
			wp_set_object_terms( $post_id, [], Taxonomy::TAXONOMY );
		}
	}

	/**
	 * Clear a flagged Mark's kind on later saves, before other listeners.
	 *
	 * The first insert of a Mark carries no flag yet (Daymark sets it after
	 * wp_insert_post()); clear_mark_kind() on `daymark_published` covers it.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @return void
	 */
	public static function clear_mark_kind_on_save( $post_id, $post ): void {
		if ( ! $post instanceof \WP_Post || wp_is_post_revision( (int) $post_id ) ) {
			return;
		}

		self::clear_mark_kind( (int) $post_id );
	}

	/**
	 * Mark the main kind archive query (pages and feeds) for filtering.
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public static function flag_kind_archive_query( $query ): void {
		if ( ! $query instanceof \WP_Query || ! $query->is_main_query() || is_admin() || ! $query->is_tax( Taxonomy::TAXONOMY ) ) {
			return;
		}

		$query->set( self::QUERY_FLAG, true );
	}

	/**
	 * Leave Marks out of a flagged kind archive in SQL, so paging and
	 * found_posts count only listed posts.
	 *
	 * @param string    $where WHERE clause.
	 * @param \WP_Query $query Query.
	 * @return string
	 */
	public static function filter_kind_archive_where( $where, $query ): string {
		if ( ! $query instanceof \WP_Query || ! $query->get( self::QUERY_FLAG ) ) {
			return (string) $where;
		}

		global $wpdb;

		// Site exclude: drop Marks unless the post says include.
		// Site include: drop only Marks whose post says exclude.
		$site_excludes = 'exclude' === self::policy( 'archives' );
		$override      = $site_excludes ? 'include' : 'exclude';
		$test          = $site_excludes ? 'NOT EXISTS' : 'EXISTS';

		// Under the default (include) the query stays as it was unless a post
		// opts out. The answer is cached until a per-post choice changes
		// (see choice_changed()).
		if ( ! $site_excludes ) {
			$found     = false;
			$cache_key = 'mark_archive_opt_outs:' . wp_cache_get_last_changed( self::CACHE_GROUP );
			$opted_out = wp_cache_get( $cache_key, self::CACHE_GROUP, false, $found );
			if ( ! $found ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One indexed meta_key lookup, held in the object cache here.
				$opted_out = null === $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1", self::ARCHIVE_META, 'exclude' ) ) ? 0 : 1;
				wp_cache_set( $cache_key, $opted_out, self::CACHE_GROUP );
			}
			if ( 1 !== (int) $opted_out ) {
				return (string) $where;
			}
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names and a fixed keyword only; values are placeholders.
		$clause = $wpdb->prepare(
			" AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} pkiw_mark WHERE pkiw_mark.post_id = {$wpdb->posts}.ID AND pkiw_mark.meta_key = %s AND pkiw_mark.meta_value = '1' AND {$test} ( SELECT 1 FROM {$wpdb->postmeta} pkiw_mark_choice WHERE pkiw_mark_choice.post_id = {$wpdb->posts}.ID AND pkiw_mark_choice.meta_key = %s AND pkiw_mark_choice.meta_value = %s ) )",
			self::MARK_META,
			self::ARCHIVE_META,
			$override
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return (string) $where . (string) $clause;
	}

	/**
	 * Name a reply, repost or like Mark's Daymark target in this plugin's
	 * singular h-entry, once, when this plugin owns the Mark's semantics and
	 * the content does not already carry the property.
	 *
	 * Runs only in the singular main-query loop, where Daymark prints its own
	 * target link at priority 8, so it adds markup only when that link is
	 * missing (a site unhooked Daymark's content filter) and never where
	 * neither plugin printed one before.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function add_target_markup( $content ): string {
		$content = (string) $content;

		if ( null !== get_query_var( 'atproto', null ) || doing_filter( 'get_the_excerpt' ) ) {
			return $content;
		}

		$post_id = (int) get_the_ID();
		if ( ! $post_id || ! is_singular() || ! in_the_loop() || ! is_main_query() || get_queried_object_id() !== $post_id || post_password_required( $post_id ) ) {
			return $content;
		}

		if ( 'post-kinds' !== self::policy( 'semantics', $post_id ) ) {
			return $content;
		}

		$mark = self::describe( $post_id );
		if ( null === $mark || '' === $mark['target'] || '' === $mark['target_property'] ) {
			return $content;
		}

		$class = 'u-' . $mark['target_property'];
		if ( self::has_class( $content, $class ) ) {
			return $content;
		}

		return $content . sprintf( '<data class="%s" value="%s"></data>', esc_attr( $class ), esc_url( $mark['target'] ) );
	}

	/**
	 * Whether any element in some HTML carries a class token.
	 *
	 * @param string $html  HTML.
	 * @param string $class Class token.
	 * @return bool
	 */
	private static function has_class( string $html, string $class ): bool {
		if ( ! str_contains( $html, $class ) ) {
			return false;
		}

		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			if ( true === $tags->has_class( $class ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * An http(s) URL, or ''.
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	private static function web_url( string $url ): string {
		$url = esc_url_raw( trim( $url ) );
		if ( '' === $url ) {
			return '';
		}

		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );

		return in_array( $scheme, [ 'http', 'https' ], true ) ? $url : '';
	}
}
