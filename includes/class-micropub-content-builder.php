<?php
/**
 * Micropub content builder — converts h-entry properties into block markup.
 *
 * The upstream Micropub plugin (`wordpress-micropub`) creates a wp_posts row whose
 * `post_content` is the literal `content` property string. Front-end render
 * is then "whatever the user typed" — no card, no map, no venue detail.
 *
 * This bridge listens on the `after_micropub` action and rewrites
 * `post_content` to use this plugin's registered card blocks (Checkin Card,
 * Eat Card, Drink Card, Listen Card, Watch Card, Read Card, Mood Card,
 * etc.) when the incoming h-entry shape matches a known post kind.
 *
 * Photo / gallery posts (Micropub `photo` property without one of the
 * specific of-kinds) emit a `core/image` (single) or `core/gallery`
 * (multi) wrapper with the photos resolved back to their attached media
 * IDs. The user's typed body content is preserved as an `e-content`
 * paragraph inside the same h-entry group so microformats2 + block
 * rendering both work.
 *
 * Idempotent — once a post has been auto-generated, the
 * `_pkiw_block_content_generated` post meta marker is set and subsequent
 * Micropub updates leave the (potentially user-edited) post_content alone.
 *
 * @package PKIW
 * @since   1.1.0
 */

declare(strict_types=1);

namespace PKIW;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds block-editor post_content from incoming Micropub h-entry properties.
 *
 * Hook order: this class registers at `after_micropub` priority 30, deliberately
 * AFTER any Micropub bridge that writes post meta (Outpost's bridges run at
 * priority 20). That way card-block attributes can read post meta written
 * earlier in the same request — though for the initial implementation
 * everything is read directly from the `$input` properties array.
 */
final class Micropub_Content_Builder {

	/**
	 * Post meta key indicating the bridge already generated content for this post.
	 *
	 * Public so other components (e.g. Book_Completion_Controller) can tell
	 * whether a save was Micropub-originated and apply the
	 * `pkiw_micropub_book_completion` opt-out gate.
	 *
	 * @var string
	 */
	public const GENERATED_META_KEY = '_pkiw_block_content_generated';

	/**
	 * Hook the bridge into Micropub's post-creation flow.
	 */
	public static function register(): void {
		add_action( 'after_micropub', [ self::class, 'apply' ], 30, 2 );
		add_filter( 'micropub_post_content', [ self::class, 'fill_empty_content' ], 20, 2 );
		add_filter( 'micropub_post_content', [ self::class, 'record_sleep_night' ], 21, 2 );
	}

	/**
	 * Supply card-block content BEFORE insert when the request has none.
	 *
	 * Kind posts without a `content` property (Outpost's eat/drink/follow/
	 * weather flows) previously died inside wp_insert_post() with
	 * empty_content — while the Micropub endpoint still answered 2xx with
	 * no Location ("phantom posts"). Building the card markup on the
	 * `micropub_post_content` filter makes the post non-empty at insert
	 * time; the after_micropub pass then finds content already generated.
	 *
	 * @param string               $post_content Content Micropub derived from the request.
	 * @param array<string, mixed> $input        Original parsed Micropub request body.
	 * @return string Original content, or card-block markup when it was empty.
	 */
	public static function fill_empty_content( $post_content, $input ): string {
		$post_content = (string) $post_content;
		if ( '' !== trim( $post_content ) || ! is_array( $input ) ) {
			return $post_content;
		}

		$properties = self::extract_properties( $input );
		if ( empty( $properties ) ) {
			return $post_content;
		}

		$block_content = self::build_block_content( $properties );

		return null === $block_content ? $post_content : $block_content;
	}

	/**
	 * Tell Sleep_Night which night a sleep request files under, before the
	 * insert (issue 247).
	 *
	 * A sleep post publishes at noon of its night, never at the time it was
	 * posted. A request carrying plain `content` gets its sleep card only in
	 * the after_micropub pass, so at insert time the post has no card and no
	 * kind term for Sleep_Night to read. This hands it the night: the night
	 * of `start`, else `published`, else now. The next insert consumes it.
	 *
	 * @param string               $post_content Content Micropub derived from the request, returned untouched.
	 * @param array<string, mixed> $input        Original parsed Micropub request body.
	 * @return string
	 */
	public static function record_sleep_night( $post_content, $input ): string {
		$post_content = (string) $post_content;
		if ( ! is_array( $input ) || ! class_exists( Sleep_Night::class ) ) {
			return $post_content;
		}

		$properties = self::extract_properties( $input );
		if ( 'sleep' !== self::card_kind( $properties ) ) {
			return $post_content;
		}

		$when = card_datetime( self::flatten_scalar( $properties, 'start' ) )
			?? card_datetime( self::flatten_scalar( $properties, 'published' ) )
			?? new \DateTimeImmutable( 'now', wp_timezone() );
		Sleep_Night::set_pending_night( Sleep_Night::night_of( $when ) );

		return $post_content;
	}

	/**
	 * Map the Micropub `pkiw-promote` property to the pkiw_promote meta.
	 *
	 * Lets a Micropub client (Outpost) promote a post to the main surface at
	 * creation, the same override the editor toggle writes.
	 *
	 * @param int   $post_id    Post ID.
	 * @param array $properties Micropub properties, keyed by property name.
	 * @return void
	 */
	public static function apply_promote( int $post_id, array $properties ): void {
		if ( empty( $properties['pkiw-promote'] ) ) {
			return;
		}
		$raw = $properties['pkiw-promote'];
		$val = is_array( $raw ) ? reset( $raw ) : $raw;
		if ( in_array( strtolower( (string) $val ), [ '1', 'true', 'yes', 'on' ], true ) ) {
			update_post_meta( $post_id, 'pkiw_promote', 1 );
		}
	}

	/**
	 * Replace post_content with card-block markup when the incoming Micropub
	 * request matches a known post kind. Skipped when:
	 *   - the post ID is missing (request shape malformed)
	 *   - the post already has a generated marker (re-edits don't clobber)
	 *   - the h-entry doesn't match any of the recognized kinds.
	 *
	 * @param array<string, mixed> $input Original parsed Micropub request body.
	 * @param array<string, mixed> $args  wp_insert_post args including 'ID'.
	 */
	public static function apply( $input, $args ): void {
		if ( ! is_array( $input ) || ! is_array( $args ) || empty( $args['ID'] ) ) {
			return;
		}

		$post_id = (int) $args['ID'];
		self::strip_remote_photos( $post_id, 'tag-of' );
		self::strip_remote_photos( $post_id, 'follow-of' );

		// An update never rebuilds content; it changes the kind only when it
		// names a property that decides one.
		if ( 'update' === ( $input['action'] ?? 'create' ) ) {
			self::assign_kind_after_update( $post_id, $input );
			return;
		}

		// Idempotency — once we've written block content for this post, leave it alone.
		// Users who manually edit the post in Gutenberg afterwards keep their changes.
		if ( '' !== (string) get_post_meta( $post_id, self::GENERATED_META_KEY, true ) ) {
			return;
		}

		$properties = self::extract_properties( $input );
		if ( empty( $properties ) ) {
			return;
		}

		// Honor a surface-promote flag from the client (e.g. Outpost) before
		// any content early-return, so it lands for every recognized post.
		self::apply_promote( $post_id, $properties );

		// Assign the kind taxonomy term before touching content — the term
		// must land even when the content path below returns early (builder
		// yields empty markup or the kind is unrecognized).
		self::assign_kind_term( $post_id, $properties );
		self::fill_follow_cite( $post_id, $properties );

		$block_content = self::build_block_content( $properties );
		if ( null === $block_content ) {
			// Post kind didn't match any of the recognized shapes — leave the
			// Micropub plugin's plain-text post_content alone.
			return;
		}

		// Replace post_content with the block markup.
		// `wp_update_post` triggers `save_post` which can recursively fire
		// `after_micropub` filters in some edge cases; mark the post as
		// generated FIRST so the recursion short-circuits at the idempotency
		// check above. This same save_post also fires Book_Completion_Controller
		// (registered at priority 30), which fills blank read-card meta via
		// the injectable completion service — see
		// Book_Completion_Controller::complete_on_save() for the
		// `pkiw_micropub_book_completion` opt-out gate applied when this post
		// was generated by this Micropub bridge.
		update_post_meta( $post_id, self::GENERATED_META_KEY, '1' );
		wp_update_post(
			[
				'ID'           => $post_id,
				// wp_update_post() unslashes its input; without wp_slash() it eats
				// the backslash of every JSON escape in a card attribute.
				'post_content' => wp_slash( $block_content ),
			]
		);
	}

	/**
	 * Set the kind after an update that names a property that decides one.
	 *
	 * The Micropub plugin writes an update's `replace`, `add` and `delete` to
	 * the post before it fires `after_micropub`, so the post's own properties
	 * are the state after the update. Only what the update names is evidence:
	 * a `pkiw-kind` hint stored at create is read back only when the update
	 * names the hint, because every Outpost post carries one and it would
	 * outrank the property the update changes.
	 *
	 * - Naming the hint sets the kind as a create does, from the post as it
	 *   stands.
	 * - Adding or replacing kind properties sets the kind of the one that
	 *   comes first in PROPERTY_KINDS, when it outranks the kind the post has.
	 *   A photo added to a check-in leaves it a check-in, as it would on a
	 *   create.
	 * - Removing the property the post's kind came from, with or without a
	 *   replacement in the same request, sets the kind the post's properties
	 *   and post type discovery give. Removing anything else leaves the kind
	 *   alone, since the post's kind may not come from stored properties at
	 *   all (an editor pick, a venue name the Micropub plugin never stores).
	 *
	 * @param int                  $post_id Post ID.
	 * @param array<string, mixed> $input   Micropub update request body.
	 * @return void
	 */
	private static function assign_kind_after_update( int $post_id, array $input ): void {
		$named = self::properties_named_by( $input );
		if ( [] === array_intersect( $named, array_merge( array_keys( self::PROPERTY_KINDS ), [ 'pkiw-kind', 'mp-place-name' ] ) ) ) {
			return;
		}

		$properties = self::stored_properties( $post_id );

		// A Daymark Mark the site keeps without a kind takes only a kind the
		// update names in `pkiw-kind`, never one inferred from properties.
		if ( Integrations\Daymark_Marks::keeps_kindless( $post_id ) ) {
			$explicit = in_array( 'pkiw-kind', $named, true ) ? self::explicit_kind( $properties ) : null;
			$taxonomy = Plugin::get_instance()->get_taxonomy();
			if ( null !== $explicit && null !== $taxonomy && $taxonomy->is_valid_kind( $explicit ) ) {
				$taxonomy->set_post_kind( $post_id, $explicit );
			}
			return;
		}

		if ( in_array( 'pkiw-kind', $named, true ) ) {
			self::assign_kind_term( $post_id, $properties );
			return;
		}

		$taxonomy = Plugin::get_instance()->get_taxonomy();
		if ( null === $taxonomy ) {
			return;
		}

		$current = $taxonomy->get_post_kind( $post_id )?->slug;
		$present = [];
		$removed = [];
		foreach ( $named as $name ) {
			$key = isset( self::PROPERTY_KINDS[ $name ] ) ? $name : ( 'mp-place-name' === $name ? 'checkin' : null );
			if ( null === $key ) {
				continue;
			}
			if ( self::names_kind( $properties, $name ) ) {
				$present[] = $key;
			} elseif ( ! self::has_property( $properties, $name ) ) {
				$removed[] = self::PROPERTY_KINDS[ $key ];
			}
		}

		if ( null !== $current && in_array( $current, $removed, true ) ) {
			unset( $properties['pkiw-kind'] );
			self::assign_kind_term( $post_id, $properties );
			return;
		}

		if ( [] === $present ) {
			return;
		}

		usort( $present, static fn( string $a, string $b ): int => self::property_rank( $a ) <=> self::property_rank( $b ) );
		$kind = self::PROPERTY_KINDS[ $present[0] ];
		if ( self::kind_rank( $kind ) < self::kind_rank( $current ) && $taxonomy->is_valid_kind( $kind ) ) {
			$taxonomy->set_post_kind( $post_id, $kind );
		}
	}

	/**
	 * The property names an update's `replace`, `add` and `delete` carry.
	 * `replace` and `add` are objects keyed by property name; `delete` is
	 * either an object or a list of property names. A list sent as `replace`
	 * or `add` names nothing.
	 *
	 * @param array<string, mixed> $input Micropub update request body.
	 * @return string[]
	 */
	private static function properties_named_by( array $input ): array {
		$named = [];
		foreach ( [ 'replace', 'add', 'delete' ] as $operation ) {
			$body = $input[ $operation ] ?? null;
			if ( is_array( $body ) ) {
				$named = array_merge( $named, 'delete' === $operation && array_is_list( $body ) ? $body : array_keys( $body ) );
			}
		}
		return array_values( array_filter( $named, 'is_string' ) );
	}

	/**
	 * Whether a named property makes a kind on the post as it stands: a
	 * kind property with a value, or a venue name on a location that no
	 * registered `pkiw-kind` hint overrides. A `location` alone never does
	 * (detect_kind()).
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @param string               $name       Property name the update names.
	 * @return bool
	 */
	private static function names_kind( array $properties, string $name ): bool {
		if ( 'mp-place-name' === $name ) {
			return self::has_property( $properties, 'location' )
				&& self::has_property( $properties, 'mp-place-name' )
				&& ! self::names_a_registered_kind( $properties );
		}
		return isset( self::PROPERTY_KINDS[ $name ] ) && self::has_property( $properties, $name );
	}

	/**
	 * Where a kind sits in PROPERTY_KINDS, which is its precedence: lower
	 * wins. A kind a hint narrows another to (comics, for read) ranks as the
	 * kind it narrows. A kind with no property (note, article) ranks last.
	 *
	 * @param string|null $kind Kind slug.
	 * @return int
	 */
	private static function kind_rank( ?string $kind ): int {
		$kinds = array_values( self::PROPERTY_KINDS );
		$rank  = array_search( $kind, $kinds, true );
		if ( false === $rank ) {
			foreach ( self::HINT_REFINEMENTS as $base => $refined ) {
				if ( in_array( $kind, $refined, true ) ) {
					$rank = array_search( $base, $kinds, true );
				}
			}
		}
		return false === $rank ? PHP_INT_MAX : $rank;
	}

	/**
	 * Where a property sits in PROPERTY_KINDS: the order detect_kind() reads.
	 *
	 * @param string $property Property name, a PROPERTY_KINDS key.
	 * @return int
	 */
	private static function property_rank( string $property ): int {
		$rank = array_search( $property, array_keys( self::PROPERTY_KINDS ), true );
		return false === $rank ? PHP_INT_MAX : $rank;
	}

	/**
	 * The post's microformats2 properties as they stand: the `mf2_` post meta
	 * the Micropub plugin keeps, each a list of values, plus the post's title
	 * and its content as text for post type discovery.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed> h-entry properties bag.
	 */
	private static function stored_properties( int $post_id ): array {
		$properties = [];
		foreach ( get_post_meta( $post_id ) as $key => $rows ) {
			if ( str_starts_with( (string) $key, 'mf2_' ) ) {
				$properties[ substr( (string) $key, 4 ) ] = maybe_unserialize( $rows[0] );
			}
		}

		// The Micropub plugin writes `content` with htmlspecialchars().
		$properties['name']    = [ (string) get_post_field( 'post_title', $post_id ) ];
		$properties['content'] = [ wp_specialchars_decode( wp_strip_all_tags( (string) get_post_field( 'post_content', $post_id ) ), ENT_QUOTES ) ];
		return $properties;
	}

	/**
	 * Assign the detected kind's taxonomy term to the post.
	 *
	 * The `kind` taxonomy registers `note` as its default_term, so WP core
	 * gives every Micropub-created post kind=note — the bridge knows the
	 * real kind but never wrote it, leaving posts with the wrong badge and
	 * in the wrong kind archives. `wp_set_post_terms` (via set_post_kind)
	 * replaces the default cleanly.
	 *
	 * Kinds without a registered term are skipped and keep the core
	 * default; if a site later creates those terms the assignment picks
	 * them up automatically (as happened when follow and weather became
	 * default terms).
	 *
	 * @param int                  $post_id    Post ID created by Micropub.
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return void
	 */
	private static function assign_kind_term( int $post_id, array $properties ): void {
		$taxonomy = Plugin::get_instance()->get_taxonomy();
		if ( null === $taxonomy ) {
			return;
		}

		// An explicit `pkiw-kind` hint from the client (e.g. Outpost) wins
		// over property inference — it's the only way to reach kinds whose
		// property shape is ambiguous (issue reuses in-reply-to; quote posts
		// may carry content only). Invalid hints fall through to inference
		// rather than dropping the post's kind entirely.
		$explicit = self::explicit_kind( $properties );
		if ( null !== $explicit && $taxonomy->is_valid_kind( $explicit ) ) {
			$taxonomy->set_post_kind( $post_id, $explicit );
			return;
		}

		$kind = self::detect_kind( $properties ) ?? self::detect_term_only_kind( $properties ) ?? self::note_or_article( $properties );
		if ( ! $taxonomy->is_valid_kind( $kind ) ) {
			return;
		}

		$taxonomy->set_post_kind( $post_id, $kind );
	}

	/**
	 * Read the explicit `pkiw-kind` vendor property from the request.
	 *
	 * Mirrors the `pkiw-promote` vendor-property pattern: a Micropub client
	 * that knows exactly which kind it's posting (Outpost's composer
	 * variants) names it directly instead of relying on inference. The
	 * value is sanitized to a slug; validation against registered terms
	 * happens in assign_kind_term().
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return string|null Sanitized kind slug, or null when absent.
	 */
	private static function explicit_kind( array $properties ): ?string {
		$raw = self::flatten_scalar( $properties, 'pkiw-kind' );
		if ( '' === $raw ) {
			return null;
		}
		$slug = sanitize_key( $raw );
		return '' === $slug ? null : $slug;
	}

	/**
	 * Whether the request's `pkiw-kind` hint names a registered kind. A hint
	 * that doesn't falls through to inference (assign_kind_term()), so it must
	 * not suppress the venue rule either.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return bool
	 */
	private static function names_a_registered_kind( array $properties ): bool {
		$hint     = self::explicit_kind( $properties );
		$taxonomy = Plugin::get_instance()->get_taxonomy();
		return null !== $hint && null !== $taxonomy && $taxonomy->is_valid_kind( $hint );
	}

	/**
	 * Detect kinds that have taxonomy terms but no card builder.
	 *
	 * Historical fallback: like/reply/repost/bookmark now have card
	 * builders, so detect_kind() recognizes them first and this pass is
	 * dead code for those kinds — kept as a safety net should a kind ever
	 * lose its builder. Inferring `reply` from `in-reply-to` is safe here
	 * because detect_kind() has already returned null, so no `rsvp`
	 * property is present.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return string|null Kind slug or null when nothing matches.
	 */
	private static function detect_term_only_kind( array $properties ): ?string {
		if ( self::has_property( $properties, 'like-of' ) ) {
			return 'like';
		}
		if ( self::has_property( $properties, 'repost-of' ) ) {
			return 'repost';
		}
		if ( self::has_property( $properties, 'bookmark-of' ) ) {
			return 'bookmark';
		}
		if ( self::has_property( $properties, 'in-reply-to' ) ) {
			return 'reply';
		}
		return null;
	}

	/**
	 * The last step of post type discovery for an entry with no kind
	 * property: a name that isn't a prefix of the content makes an article,
	 * anything else is a note (https://indieweb.org/post-type-discovery).
	 *
	 * Written explicitly rather than left to the taxonomy's default term,
	 * because a kind another plugin guessed during the insert would stand.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return string 'article' or 'note'.
	 */
	private static function note_or_article( array $properties ): string {
		$collapse = static fn( string $text ): string => trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		$name     = $collapse( self::flatten_scalar( $properties, 'name' ) );
		if ( '' === $name ) {
			return 'note';
		}

		$content = self::first_value( $properties, 'content' );
		if ( is_array( $content ) ) {
			$content = $content['value'] ?? wp_strip_all_tags( (string) ( $content['html'] ?? '' ) );
		}

		return str_starts_with( $collapse( is_string( $content ) ? $content : '' ), $name ) ? 'note' : 'article';
	}

	/**
	 * Extract the `properties` array from the Micropub request shape.
	 *
	 * Form-encoded Micropub puts properties at the top level of $input.
	 * JSON Micropub nests them under `properties`. Try both.
	 *
	 * Only a create carries properties. The Micropub plugin fires
	 * `after_micropub` and `micropub_post_content` for update, delete and
	 * undelete too, and treats a missing `action` as create; an update body
	 * holds operations (`replace`, `add`, `delete`) on a post that already
	 * has its kind.
	 *
	 * @param array<string, mixed> $input Raw Micropub request body parsed to an array.
	 * @return array<string, mixed> The h-entry properties bag, empty for any action but create.
	 */
	private static function extract_properties( array $input ): array {
		if ( 'create' !== ( $input['action'] ?? 'create' ) ) {
			return [];
		}
		if ( isset( $input['properties'] ) && is_array( $input['properties'] ) ) {
			return $input['properties'];
		}
		// Form-encoded shape — properties live at the top level. Strip the
		// non-property keys (`h`, `action`, etc.).
		$out = $input;
		unset( $out['h'], $out['action'], $out['url'], $out['type'], $out['mp-syndicate-to'] );
		return $out;
	}

	/**
	 * Map the h-entry properties to a card block + content paragraph.
	 * Returns null when no recognized post kind is detected.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return string|null Block markup ready for post_content, or null to skip.
	 */
	private static function build_block_content( array $properties ): ?string {
		$kind = self::card_kind( $properties );
		if ( null === $kind ) {
			return null;
		}

		$card_markup = self::card_for_kind( $kind, $properties );
		if ( null === $card_markup || '' === $card_markup ) {
			return null;
		}

		// Kinds other than pure photo posts can still carry attached photos
		// (issue #38: a Checkin with a photo dropped the image entirely).
		// Append the image/gallery markup after the kind's card. A comic's
		// cover already sits on the card, and photo_card() skips empty
		// values, so a comic needs no has_property() check on photo[0].
		// An acquisition's local photo sits on its card the same way, and a
		// photo on another host is dropped, never hotlinked.
		// A sleep answer's own words print as written, between the card and
		// the photos (Courtney's answer on the Outpost free-text question).
		// Only the duration parsed from it reaches the card.
		if ( 'sleep' === $kind ) {
			$sleep_note = self::sleep_note( $properties );
			if ( '' !== $sleep_note ) {
				$card_markup .= "\n\n\t" . $sleep_note;
			}
		}

		$photo_markup = '';
		if ( 'comics' === $kind ) {
			$photo_markup = self::photo_card( self::without_comic_cover( $properties ) );
		} elseif ( 'acquisition' === $kind && self::has_property( $properties, 'photo' ) ) {
			$photo_markup = self::photo_card( self::without_acquisition_photo( $properties ) );
		} elseif ( 'photo' !== $kind && self::has_property( $properties, 'photo' ) ) {
			$photo_markup = self::photo_card( $properties );
		}
		if ( '' !== $photo_markup ) {
			$card_markup .= "\n\n\t" . $photo_markup;
		}

		$body = self::flatten_scalar( $properties, 'content' );

		return self::wrap_h_entry( $card_markup, $body );
	}

	/**
	 * Kinds a `pkiw-kind` hint may narrow the inferred kind to, keyed by the
	 * inferred kind. Only shapes that are property-identical belong here: a
	 * comic read is a `read-of` entry, so `comics` may refine `read`. A hint
	 * outside this map sets the kind term (assign_kind_term()) but never
	 * changes the card, so `jam` on a `listen-of` entry still builds a
	 * listen card. A photo-only entry hinted `acquisition` is an
	 * acquisition whose one property is its picture (issue 239). Sleep and
	 * checkin are the exceptions, handled in card_kind() because neither has
	 * a shape the request must carry: a sleep card reads only `sleep`,
	 * `start` and `end`, so a hint narrowing an event shape to sleep drops
	 * nothing the card would print, and a hint with `content` alone must
	 * still build the card. Outpost's check-in sends `location` and a name
	 * with no `checkin` property (issue 574), so its hint builds the card.
	 *
	 * @var array<string, string[]>
	 */
	private const HINT_REFINEMENTS = [
		'read'  => [ 'comics' ],
		'photo' => [ 'acquisition' ],
	];

	/**
	 * The kind whose card the builder writes: a valid `sleep` or `checkin`
	 * hint, else detect_kind() narrowed by a valid `pkiw-kind` hint listed
	 * in HINT_REFINEMENTS.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return string|null Kind slug, or null when no kind matches.
	 */
	private static function card_kind( array $properties ): ?string {
		$hint = self::explicit_kind( $properties );
		if ( 'sleep' === $hint || 'checkin' === $hint ) {
			$taxonomy = Plugin::get_instance()->get_taxonomy();
			if ( null !== $taxonomy && $taxonomy->is_valid_kind( $hint ) ) {
				return $hint;
			}
		}

		$kind = self::detect_kind( $properties );
		if ( null === $kind ) {
			return null;
		}
		if ( null === $hint || ! in_array( $hint, self::HINT_REFINEMENTS[ $kind ] ?? [], true ) ) {
			return $kind;
		}
		$taxonomy = Plugin::get_instance()->get_taxonomy();
		return ( null !== $taxonomy && $taxonomy->is_valid_kind( $hint ) ) ? $hint : $kind;
	}

	/**
	 * Ordered property → kind map; the first present property wins, so array
	 * order IS the precedence order. Notable orderings:
	 *   - eat-of/drink-of before checkin (those posts carry a venue);
	 *     ate/drank are the same kinds as Quill and the p-ate/p-drank
	 *     markup this plugin renders spell them.
	 *   - jam-of before listen-of (a jam is a deliberate highlight).
	 *   - rsvp, issue-of, quotation-of, tag-of before in-reply-to
	 *     (all of those shapes may also carry a reply target).
	 *   - wishlist-of is a compat alias for wish-of (older senders).
	 *   - start (h-event) and exercise before checkin — an event or
	 *     workout with a venue must not read as a checkin.
	 *   - item = flattened h-review; ingredient = h-recipe signature.
	 *   - video/audio before photo — a poster image must not demote
	 *     a video/audio post to a photo post.
	 *
	 * The keys are also the properties an update may name to change a kind
	 * (assign_kind_after_update()).
	 *
	 * @var array<string, string>
	 */
	private const PROPERTY_KINDS = [
		'eat-of'         => 'eat',
		'drink-of'       => 'drink',
		'ate'            => 'eat',
		'drank'          => 'drink',
		'jam-of'         => 'jam',
		'listen-of'      => 'listen',
		'watch-of'       => 'watch',
		'read-of'        => 'read',
		'play-of'        => 'play',
		'rsvp'           => 'rsvp',
		'favorite-of'    => 'favorite',
		'like-of'        => 'like',
		'repost-of'      => 'repost',
		'wish-of'        => 'wish',
		'wishlist-of'    => 'wish',
		'bookmark-of'    => 'bookmark',
		'quotation-of'   => 'quote',
		'tag-of'         => 'tag',
		'issue-of'       => 'issue',
		'in-reply-to'    => 'reply',
		'follow-of'      => 'follow',
		'craft-of'       => 'craft',
		'acquisition-of' => 'acquisition',
		'exercise'       => 'exercise',
		'sleep'          => 'sleep',
		'trip'           => 'trip',
		'itinerary'      => 'itinerary',
		'question'       => 'question',
		'mood'           => 'mood',
		'weather'        => 'weather',
		'start'          => 'event',
		'item'           => 'review',
		'ingredient'     => 'recipe',
		'checkin'        => 'checkin',
		'video'          => 'video',
		'audio'          => 'audio',
		'photo'          => 'photo',
	];

	/**
	 * Identify which post kind a property bag represents.
	 *
	 * Detection order matters — eat-of/drink-of takes precedence over
	 * `checkin` because Eat/Drink posts may include both. The first match
	 * wins. A `location` alone names where any post was made, so it never
	 * implies a check-in; post type discovery reads `checkin` for that. A
	 * `location` with an `mp-place-name` venue is a check-in (issue 38)
	 * unless the client named another registered kind through `pkiw-kind`,
	 * as Outpost's note and photo composers do when they carry a venue.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return string|null Kind slug ('eat'|'drink'|'listen'|...) or null when no kind matches.
	 */
	private static function detect_kind( array $properties ): ?string {
		$names_a_venue = ! self::names_a_registered_kind( $properties )
			&& self::has_property( $properties, 'location' )
			&& self::has_property( $properties, 'mp-place-name' );

		foreach ( self::PROPERTY_KINDS as $property => $kind ) {
			if ( self::has_property( $properties, $property ) || ( 'checkin' === $property && $names_a_venue ) ) {
				return $kind;
			}
		}
		return null;
	}

	// phpcs:disable Generic.Metrics.CyclomaticComplexity.TooHigh -- One case per kind that has a card builder.
	/**
	 * Build the card block for a given post kind. Returns null if the
	 * kind doesn't have a corresponding card block.
	 *
	 * @param string               $kind       Post-kind slug as returned by detect_kind().
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return string|null Block-comment markup for the card, or null when the kind has no card.
	 */
	private static function card_for_kind( string $kind, array $properties ): ?string {
		switch ( $kind ) {
			case 'checkin':
				return self::checkin_card( $properties );
			case 'eat':
				return self::eat_card( $properties );
			case 'drink':
				return self::drink_card( $properties );
			case 'listen':
				return self::listen_card( $properties );
			case 'watch':
				return self::watch_card( $properties );
			case 'read':
				return self::read_card( $properties );
			case 'comics':
				return self::comic_card( $properties );
			case 'play':
				return self::play_card( $properties );
			case 'rsvp':
				return self::rsvp_card( $properties );
			case 'tag':
				return self::tag_card( $properties );
			case 'like':
				return self::like_card( $properties );
			case 'repost':
				return self::repost_card( $properties );
			case 'bookmark':
				return self::bookmark_card( $properties );
			case 'acquisition':
				return self::acquisition_card( $properties );
			case 'exercise':
				return self::exercise_card( $properties );
			case 'sleep':
				return self::sleep_card( $properties );
			case 'reply':
				return self::reply_card( $properties );
			case 'mood':
				return self::mood_card( $properties );
			case 'follow':
				return self::follow_paragraph( $properties );
			case 'weather':
				return self::weather_paragraph( $properties );
			case 'photo':
				return self::photo_card( $properties );
		}
		return self::paragraph_for_kind( $kind, $properties );
	}
	// phpcs:enable Generic.Metrics.CyclomaticComplexity.TooHigh

	/**
	 * Build a typed paragraph for kinds without a dedicated card block.
	 *
	 * These kinds emit a one-line paragraph carrying the canonical
	 * microformats2 property (the follow/weather pattern) so the property
	 * still lands in content AND the post is never empty. Without this, a
	 * title-less/content-less post of these kinds dies in wp_insert_post()
	 * with empty_content (the "phantom post" failure fill_empty_content()
	 * exists to prevent).
	 *
	 * @param string               $kind       Post-kind slug as returned by detect_kind().
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return string|null Block-comment markup, or null when the kind has no paragraph shape.
	 */
	private static function paragraph_for_kind( string $kind, array $properties ): ?string {
		switch ( $kind ) {
			case 'jam':
				return self::typed_paragraph( $properties, 'jam-of', 'u-jam-of', __( 'Jamming to', 'post-kinds-for-indieweb-in-block-themes' ) );
			case 'favorite':
				return self::typed_paragraph( $properties, 'favorite-of', 'u-favorite-of', __( 'Favorited', 'post-kinds-for-indieweb-in-block-themes' ) );
			case 'wish':
				return self::typed_paragraph(
					$properties,
					self::has_property( $properties, 'wish-of' ) ? 'wish-of' : 'wishlist-of',
					'u-wish-of',
					__( 'Wishing for', 'post-kinds-for-indieweb-in-block-themes' )
				);
			case 'issue':
				// Legacy issue-of senders; canonical class stays u-in-reply-to
				// (an issue is a reply to a repository — see class-microformats.php).
				return self::typed_paragraph( $properties, 'issue-of', 'u-in-reply-to', __( 'Issue for', 'post-kinds-for-indieweb-in-block-themes' ) );
			case 'craft':
				return self::typed_paragraph( $properties, 'craft-of', 'u-craft-of', __( 'Crafted', 'post-kinds-for-indieweb-in-block-themes' ) );
			case 'trip':
				return self::typed_paragraph( $properties, 'trip', 'p-trip', '' );
			case 'itinerary':
				return self::typed_paragraph( $properties, 'itinerary', 'p-itinerary', '' );
			case 'question':
				return self::typed_paragraph( $properties, 'question', 'p-question', '' );
			case 'video':
				return self::typed_paragraph( $properties, 'video', 'u-video', '' );
			case 'audio':
				return self::typed_paragraph( $properties, 'audio', 'u-audio', '' );
		}
		return null;
	}

	// --- Per-kind block builders -------------------------------------------

	/**
	 * Build a tag card from the first tag-of value and ordered categories.
	 *
	 * @param array<string, mixed> $properties Micropub properties.
	 */
	private static function tag_card( array $properties ): string {
		$target = self::first_value( $properties, 'tag-of' );
		$attrs  = [ 'targetType' => 'content' ];
		if ( is_array( $target ) ) {
			$types = array_map( 'strval', (array) ( $target['type'] ?? [] ) );
			$props = is_array( $target['properties'] ?? null ) ? $target['properties'] : [];
			if ( in_array( 'h-card', $types, true ) ) {
				$attrs['targetType'] = 'person';
				$attrs['title']      = sanitize_text_field( (string) self::first_value( $props, 'name' ) );
				$attrs['url']        = web_url( (string) self::first_value( $props, 'url' ) );
				$photo               = web_url( (string) self::photo_value( self::first_value( $props, 'photo' ) ) );
				if ( '' !== $photo && is_upload_url( $photo ) ) {
					$image_id = (int) attachment_url_to_postid( $photo );
					if ( $image_id > 0 ) {
						$attrs['imageId'] = $image_id;
					}
				}
			} elseif ( in_array( 'h-cite', $types, true ) ) {
				$attrs['title'] = sanitize_text_field( (string) self::first_value( $props, 'name' ) );
				$attrs['url']   = web_url( (string) self::first_value( $props, 'url' ) );
			}
		} elseif ( is_scalar( $target ) ) {
			$value = trim( (string) $target );
			if ( str_starts_with( $value, 'http://' ) || str_starts_with( $value, 'https://' ) ) {
				$attrs['url'] = web_url( $value );
			} else {
				$attrs['title'] = sanitize_text_field( $value );
			}
		}
		$labels = self::category_labels( $properties );
		if ( [] !== $labels ) {
			$attrs['labels'] = $labels;
		}
		$attrs = self::filter_empty( $attrs );
		return empty( $attrs['url'] ) && empty( $attrs['title'] ) ? '' : self::self_closing_block( 'post-kinds-indieweb/tag-card', $attrs );
	}

	/**
	 * Remove remote photos from Micropub's retained mf2 property row.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $property Stored Micropub property.
	 */
	public static function strip_remote_photos( int $post_id, string $property ): void {
		$key   = 'mf2_' . sanitize_key( $property );
		$value = get_post_meta( $post_id, $key, true );
		if ( ! is_array( $value ) ) {
			return;
		}
		$original = $value;
		$walk     = static function ( &$node ) use ( &$walk ): void {
			if ( ! is_array( $node ) ) {
				return;
			}
			$types = array_map( 'strval', (array) ( $node['type'] ?? [] ) );
			if ( in_array( 'h-card', $types, true ) && is_array( $node['properties']['photo'] ?? null ) ) {
				$node['properties']['photo'] = array_values(
					array_filter(
						$node['properties']['photo'],
						static function ( $photo ): bool {
							$url = is_array( $photo ) ? (string) ( $photo['value'] ?? '' ) : ( is_scalar( $photo ) ? (string) $photo : '' );
							return '' !== $url && is_upload_url( $url );
						}
					)
				);
				if ( [] === $node['properties']['photo'] ) {
					unset( $node['properties']['photo'] );
				}
			}
			foreach ( $node as &$child ) {
				$walk( $child );
			}
			unset( $child );
		};
		$walk( $value );
		if ( $value !== $original ) {
			update_post_meta( $post_id, $key, $value );
		}
	}

	/**
	 * First raw value of a Micropub property.
	 *
	 * @param array<string, mixed> $properties Micropub properties.
	 * @param string               $key        Property name.
	 */
	private static function first_value( array $properties, string $key ): mixed {
		if ( ! array_key_exists( $key, $properties ) ) {
			return null;
		}
		$value = $properties[ $key ];
		return is_array( $value ) && array_is_list( $value ) ? ( $value[0] ?? null ) : $value;
	}

	/**
	 * Ordered non-URL category strings.
	 *
	 * @param array<string, mixed> $properties Micropub properties.
	 * @return list<string>
	 */
	private static function category_labels( array $properties ): array {
		$values = $properties['category'] ?? [];
		$values = is_array( $values ) && array_is_list( $values ) ? $values : [ $values ];
		$labels = [];
		foreach ( $values as $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$value = trim( (string) $value );
			if ( str_starts_with( $value, 'http://' ) || str_starts_with( $value, 'https://' ) ) {
				continue;
			}
			$labels[] = $value;
		}
		return Tag_Archive::labels_from_card( [ 'labels' => $labels ] );
	}

	/**
	 * Extract a photo URL from a scalar or mf2 value object.
	 *
	 * @param mixed $value Micropub photo value.
	 */
	private static function photo_value( mixed $value ): string {
		return is_array( $value ) ? (string) ( $value['value'] ?? '' ) : ( is_scalar( $value ) ? (string) $value : '' );
	}

	/**
	 * Build a Checkin Card block from the h-entry property bag.
	 *
	 * Recognizes Outpost's `mp-place-name` extension as the venue name and
	 * parses `geo:lat,lon` URIs from `location` into latitude/longitude
	 * attributes. An `mp-location-privacy` or `location-visibility` property
	 * sets the card's locationPrivacy (issue 370, see
	 * location_privacy_from_request()), so a
	 * public check-in isn't held at the card default by the stricter-wins
	 * privacy sync.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return string Block-comment markup for the checkin-card block.
	 */
	private static function checkin_card( array $properties ): string {
		$attrs = self::filter_empty(
			[
				'venueName'       => self::flatten_scalar( $properties, 'mp-place-name' ),
				'note'            => self::flatten_scalar( $properties, 'content' ),
				'locationPrivacy' => self::location_privacy_from_request( $properties ),
			]
		);
		$geo   = self::parse_geo_from_location( $properties );
		if ( null !== $geo ) {
			$attrs['latitude']  = $geo['lat'];
			$attrs['longitude'] = $geo['lon'];
		}
		return self::self_closing_block( 'post-kinds-indieweb/checkin-card', $attrs );
	}

	/**
	 * The check-in card's locationPrivacy from a request: the
	 * `mp-location-privacy` vendor extension (public, approximate or
	 * private, docs/micropub-field-gaps.md) when it holds one of those,
	 * else Simple Location's `location-visibility` (public, protected or
	 * private). Protected (text, no coordinates) maps to approximate, the
	 * nearest card setting. Anything else, or neither property, gives '' so
	 * the card keeps its default.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return string 'public', 'approximate', 'private' or ''.
	 */
	private static function location_privacy_from_request( array $properties ): string {
		$map = [
			'public'      => 'public',
			'protected'   => 'approximate',
			'approximate' => 'approximate',
			'private'     => 'private',
		];
		foreach ( [ 'mp-location-privacy', 'location-visibility' ] as $key ) {
			$value = strtolower( trim( self::flatten_scalar( $properties, $key ) ) );
			if ( 'mp-location-privacy' === $key && 'protected' === $value ) {
				continue;
			}
			if ( isset( $map[ $value ] ) ) {
				return $map[ $value ];
			}
		}

		return '';
	}

	/**
	 * Build an Eat Card block from the h-entry property bag.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `eat-of` or `ate`, `mp-place-name`, `rating`, `content`, `location`).
	 * @return string Block-comment markup for the eat-card block.
	 */
	private static function eat_card( array $properties ): string {
		$attrs = self::filter_empty(
			[
				'name'         => self::consumed_name( $properties, [ 'eat-of', 'ate' ] ),
				'locationName' => self::flatten_scalar( $properties, 'mp-place-name' ),
				'rating'       => self::flatten_numeric( $properties, 'rating' ),
				'notes'        => self::flatten_scalar( $properties, 'content' ),
			]
		);
		$geo   = self::parse_geo_from_location( $properties );
		if ( null !== $geo ) {
			$attrs['geoLatitude']  = $geo['lat'];
			$attrs['geoLongitude'] = $geo['lon'];
		}
		return self::self_closing_block( 'post-kinds-indieweb/eat-card', $attrs );
	}

	/**
	 * Build a Drink Card block from the h-entry property bag.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `drink-of` or `drank`, `mp-place-name`, `rating`, `content`, `location`).
	 * @return string Block-comment markup for the drink-card block.
	 */
	private static function drink_card( array $properties ): string {
		$attrs = self::filter_empty(
			[
				'name'         => self::consumed_name( $properties, [ 'drink-of', 'drank' ] ),
				'locationName' => self::flatten_scalar( $properties, 'mp-place-name' ),
				'rating'       => self::flatten_numeric( $properties, 'rating' ),
				'notes'        => self::flatten_scalar( $properties, 'content' ),
			]
		);
		$geo   = self::parse_geo_from_location( $properties );
		if ( null !== $geo ) {
			$attrs['geoLatitude']  = $geo['lat'];
			$attrs['geoLongitude'] = $geo['lon'];
		}
		return self::self_closing_block( 'post-kinds-indieweb/drink-card', $attrs );
	}

	/**
	 * The first named food or drink among $keys. Quill sends `ate` and
	 * `drank` as h-food objects, so a value may be a name or an h-food.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @param string[]             $keys       Property names in precedence order.
	 * @return string The name, or '' when none is present.
	 */
	private static function consumed_name( array $properties, array $keys ): string {
		foreach ( $keys as $key ) {
			$value = self::first_value( $properties, $key );
			if ( is_array( $value ) ) {
				$value = $value['properties']['name'][0] ?? '';
			}
			if ( is_string( $value ) && '' !== $value ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * Build a Listen Card block from the h-entry property bag.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `listen-of`, `name`, `author`, `rating`).
	 * @return string Block-comment markup for the listen-card block.
	 */
	private static function listen_card( array $properties ): string {
		$attrs = self::filter_empty(
			[
				'listenUrl'  => self::flatten_scalar( $properties, 'listen-of' ),
				'trackTitle' => self::flatten_scalar( $properties, 'name' ),
				'artistName' => self::flatten_scalar( $properties, 'author' ),
				'rating'     => self::flatten_numeric( $properties, 'rating' ),
			]
		);
		return self::self_closing_block( 'post-kinds-indieweb/listen-card', $attrs );
	}

	/**
	 * Build a Watch Card block from the h-entry property bag.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `watch-of`, `name`, `author`, `rating`, `content`).
	 * @return string Block-comment markup for the watch-card block.
	 */
	private static function watch_card( array $properties ): string {
		$attrs = self::filter_empty(
			[
				'watchUrl'   => self::flatten_scalar( $properties, 'watch-of' ),
				'mediaTitle' => self::flatten_scalar( $properties, 'name' ),
				'director'   => self::flatten_scalar( $properties, 'author' ),
				'rating'     => self::flatten_numeric( $properties, 'rating' ),
				'review'     => self::flatten_scalar( $properties, 'content' ),
			]
		);
		return self::self_closing_block( 'post-kinds-indieweb/watch-card', $attrs );
	}

	/**
	 * Build a Read Card block from the h-entry property bag.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `read-of`, `name`, `author`, `read-status`, `rating`, `content`).
	 * @return string Block-comment markup for the read-card block.
	 */
	private static function read_card( array $properties ): string {
		$attrs = self::filter_empty(
			[
				'bookUrl'    => self::flatten_scalar( $properties, 'read-of' ),
				'bookTitle'  => self::flatten_scalar( $properties, 'name' ),
				'authorName' => self::flatten_scalar( $properties, 'author' ),
				'readStatus' => self::flatten_scalar( $properties, 'read-status' ),
				'rating'     => self::flatten_numeric( $properties, 'rating' ),
				'review'     => self::flatten_scalar( $properties, 'content' ),
			]
		);
		return self::self_closing_block( 'post-kinds-indieweb/read-card', $attrs );
	}

	/**
	 * Build a Comic Card block from the h-entry property bag.
	 *
	 * A comic read is a `read-of` entry with the `pkiw-kind: comics` hint.
	 * The cover comes from comic_cover(). Series, volume, issue number,
	 * publisher and dates arrive as vendor properties
	 * (docs/micropub-field-gaps.md).
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return string Block-comment markup for the comic-card block.
	 */
	private static function comic_card( array $properties ): string {
		$cover = self::comic_cover( $properties );
		$attrs = self::filter_empty(
			[
				'sourceUrl'     => self::flatten_scalar( $properties, 'read-of' ),
				'title'         => self::flatten_scalar( $properties, 'name' ),
				'creators'      => implode( ', ', array_filter( self::flatten_string_array( $properties, 'author' ) ) ),
				'series'        => self::flatten_scalar( $properties, 'mp-series' ),
				'volume'        => self::flatten_scalar( $properties, 'mp-volume' ),
				'issueNumber'   => self::flatten_scalar( $properties, 'mp-issue-number' ),
				'publisher'     => self::flatten_scalar( $properties, 'mp-publisher' ),
				'coverImage'    => $cover['url'],
				'coverImageAlt' => $cover['alt'],
				'readStatus'    => self::flatten_scalar( $properties, 'read-status' ),
				'rating'        => self::flatten_numeric( $properties, 'rating' ),
				'startedAt'     => self::flatten_scalar( $properties, 'mp-started-at' ),
				'finishedAt'    => self::flatten_scalar( $properties, 'mp-finished-at' ),
				'review'        => self::flatten_scalar( $properties, 'content' ),
			]
		);
		return self::self_closing_block( 'post-kinds-indieweb/comic-card', $attrs );
	}

	/**
	 * The comic's cover URL and alt.
	 *
	 * `mp-cover-image` and `mp-cover-image-alt` win, the cover properties
	 * docs/micropub-field-gaps.md proposes for the read card. Without them
	 * the cover is the first `photo` image with a URL, read through
	 * photo_values(), so a photo Micropub sideloaded gives its local copy
	 * instead of the remote original.
	 *
	 * @param array<string, mixed>                                         $properties h-entry properties bag.
	 * @param array<int, array{url: string, alt: string, image: int}>|null $values     photo_values() of the bag, when the caller has them.
	 * @return array{url: string, alt: string} Cover URL and alt, empty when there's no cover.
	 */
	private static function comic_cover( array $properties, ?array $values = null ): array {
		$url = self::flatten_scalar( $properties, 'mp-cover-image' );
		if ( '' !== $url ) {
			return [
				'url' => $url,
				'alt' => self::flatten_scalar( $properties, 'mp-cover-image-alt' ),
			];
		}
		$cover = [
			'url' => '',
			'alt' => '',
		];
		// A sideloaded copy follows its original, so the cover image's
		// last value is its local copy when it has one.
		$image = null;
		foreach ( $values ?? self::photo_values( $properties ) as $value ) {
			if ( '' === $value['url'] || ( null !== $image && $value['image'] !== $image ) ) {
				continue;
			}
			$image = $value['image'];
			$cover = [
				'url' => $value['url'],
				'alt' => $value['alt'],
			];
		}
		return $cover;
	}

	/**
	 * Drop the comic's cover from `photo`, keeping `mp-photo-alt` aligned.
	 *
	 * Every value of an image that holds the cover URL goes, so neither
	 * the remote original nor its sideloaded copy repeats the cover below
	 * the card. The remaining values are written back as URL strings, each
	 * with its image's alt.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return array<string, mixed> The bag without the cover.
	 */
	private static function without_comic_cover( array $properties ): array {
		$values  = self::photo_values( $properties );
		$cover   = self::comic_cover( $properties, $values )['url'];
		$covered = [];
		foreach ( $values as $value ) {
			if ( $value['url'] === $cover ) {
				$covered[ $value['image'] ] = true;
			}
		}
		$photos = [];
		$alts   = [];
		foreach ( $values as $value ) {
			if ( isset( $covered[ $value['image'] ] ) ) {
				continue;
			}
			$photos[] = $value['url'];
			$alts[]   = $value['alt'];
		}
		$properties['photo']        = $photos;
		$properties['mp-photo-alt'] = $alts;
		return $properties;
	}

	/**
	 * Read `photo` as a list of values, each tied to the image it shows.
	 *
	 * A value is a URL string or a JSON photo object (`{value, alt}`). Its
	 * alt is the object's `alt`, else the aligned `mp-photo-alt` entry.
	 *
	 * The Micropub plugin sideloads each photo after insert and appends
	 * the local attachment URLs to `photo`, so N photos arrive as N
	 * originals followed by N local copies. Its sideload reuses the
	 * attachment an original already resolves to, and downloads one that
	 * doesn't. So when `photo` has that shape (an even count, each value
	 * in the second half resolves to an attachment, and its original
	 * resolves to the same attachment or to none), value i and value
	 * i + N are one image and share the original's alt. Otherwise every
	 * value is its own image.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return array<int, array{url: string, alt: string, image: int}> Values in request order.
	 */
	private static function photo_values( array $properties ): array {
		$raw = $properties['photo'] ?? [];
		if ( ! is_array( $raw ) || isset( $raw['value'] ) ) {
			$raw = [ $raw ];
		}
		$alts   = self::flatten_string_array( $properties, 'mp-photo-alt' );
		$values = [];
		foreach ( array_values( $raw ) as $i => $photo ) {
			$url      = is_array( $photo ) ? ( $photo['value'] ?? '' ) : $photo;
			$alt      = is_array( $photo ) ? ( $photo['alt'] ?? '' ) : '';
			$values[] = [
				'url'   => is_string( $url ) ? $url : '',
				'alt'   => is_string( $alt ) && '' !== $alt ? $alt : ( $alts[ $i ] ?? '' ),
				'image' => $i,
			];
		}

		$half = intdiv( count( $values ), 2 );
		if ( 0 === $half || count( $values ) !== 2 * $half ) {
			return $values;
		}
		for ( $i = 0; $i < $half; $i++ ) {
			$copy     = self::attachment_id( $values[ $i + $half ]['url'] );
			$original = self::attachment_id( $values[ $i ]['url'] );
			if ( 0 === $copy || ( 0 !== $original && $original !== $copy ) ) {
				return $values;
			}
		}
		for ( $i = 0; $i < $half; $i++ ) {
			$values[ $i + $half ]['image'] = $i;
			$values[ $i + $half ]['alt']   = $values[ $i ]['alt'];
		}
		return $values;
	}

	/**
	 * The attachment ID a URL resolves to.
	 *
	 * @param string $url Image URL.
	 * @return int Attachment ID, or 0 when the URL isn't a local attachment.
	 */
	private static function attachment_id( string $url ): int {
		if ( '' === $url || ! function_exists( 'attachment_url_to_postid' ) ) {
			return 0;
		}
		return (int) attachment_url_to_postid( $url );
	}

	/**
	 * Build a Play Card block from the h-entry property bag.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `play-of`, `name`, `rating`).
	 * @return string Block-comment markup for the play-card block.
	 */
	private static function play_card( array $properties ): string {
		// Play-card attributes mirror Listen/Watch's URL+name pattern.
		$game_url = self::flatten_scalar( $properties, 'play-of' );
		$attrs    = self::filter_empty(
			[
				'gameUrl' => $game_url,
				'title'   => self::flatten_scalar( $properties, 'name' ),
				'rating'  => self::flatten_numeric( $properties, 'rating' ),
				'bggId'   => self::bgg_id_from_url( $game_url ),
			]
		);
		return self::self_closing_block( 'post-kinds-indieweb/play-card', $attrs );
	}

	/**
	 * The BoardGameGeek ID a board game page URL names, so a Micropub play
	 * of a board game files under board games.
	 *
	 * Only boardgamegeek.com `/boardgame/<id>` and `/boardgameexpansion/<id>`
	 * pages count. A VideoGameGeek page, or a BoardGameGeek video game or
	 * RPG page, names an ID from another catalog, and a BGG ID would file
	 * that play as a board game.
	 *
	 * @param string $url Play-of URL.
	 * @return string The ID, or '' when the URL isn't a BGG board game page.
	 */
	private static function bgg_id_from_url( string $url ): string {
		if ( 'boardgamegeek.com' !== url_host( $url ) || ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		return 1 === preg_match( '#^/(?:boardgame|boardgameexpansion)/(\d+)(?:/|$)#', $path, $matches ) ? $matches[1] : '';
	}

	/**
	 * Build an RSVP Card block from the h-entry property bag.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `in-reply-to`, `rsvp`, `content`).
	 * @return string Block-comment markup for the rsvp-card block.
	 */
	private static function rsvp_card( array $properties ): string {
		$attrs = self::filter_empty(
			[
				'eventUrl'   => self::flatten_scalar( $properties, 'in-reply-to' ),
				'rsvpStatus' => self::flatten_scalar( $properties, 'rsvp' ),
				'rsvpNote'   => self::flatten_scalar( $properties, 'content' ),
			]
		);
		return self::self_closing_block( 'post-kinds-indieweb/rsvp-card', $attrs );
	}

	/**
	 * Build a Like Card block from the h-entry property bag.
	 *
	 * Contentless likes (Outpost sends just `like-of`) fall back to the
	 * liked URL as the card title — the like-card render only links the
	 * title, so without the fallback a URL-only like would render a bare
	 * "Liked" badge with no `u-like-of` link for microformats2 parsers.
	 *
	 * Like the reply card, `content` is not copied to the card's
	 * description: it's the author's note, which wrap_h_entry() already
	 * prints as e-content. The description is for the liked page's own
	 * summary, so a copy would print the note twice (issue 254).
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `like-of`, `name`, `author`).
	 * @return string Block-comment markup for the like-card block.
	 */
	private static function like_card( array $properties ): string {
		$url   = self::flatten_scalar( $properties, 'like-of' );
		$title = self::flatten_scalar( $properties, 'name' );
		$attrs = self::filter_empty(
			[
				'title'  => '' !== $title ? $title : $url,
				'url'    => $url,
				'author' => self::flatten_scalar( $properties, 'author' ),
			]
		);
		return self::self_closing_block( 'post-kinds-indieweb/like-card', $attrs );
	}

	/**
	 * Build a Repost Card block from the h-entry property bag.
	 *
	 * Contentless reposts fall back to the reposted URL as the card
	 * title. `content` is NOT mapped to the card's description — the
	 * card is an h-cite of the post being reposted, and the repost body
	 * is the author's own words, not the cited post's. The body lands in
	 * the e-content paragraph appended by wrap_h_entry().
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `repost-of`, `name`, `author`).
	 * @return string Block-comment markup for the repost-card block.
	 */
	private static function repost_card( array $properties ): string {
		$url   = self::flatten_scalar( $properties, 'repost-of' );
		$title = self::flatten_scalar( $properties, 'name' );
		$attrs = self::filter_empty(
			[
				'title'  => '' !== $title ? $title : $url,
				'url'    => $url,
				'author' => self::flatten_scalar( $properties, 'author' ),
			]
		);
		return self::self_closing_block( 'post-kinds-indieweb/repost-card', $attrs );
	}

	/**
	 * Build a Bookmark Card block from the h-entry property bag.
	 *
	 * The `name` property, when present, becomes the card title;
	 * contentless bookmarks fall back to the bookmarked URL as the
	 * title so the `u-bookmark-of` link always renders.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `bookmark-of`, `name`, `author`, `content`).
	 * @return string Block-comment markup for the bookmark-card block.
	 */
	private static function bookmark_card( array $properties ): string {
		$url   = self::flatten_scalar( $properties, 'bookmark-of' );
		$title = self::flatten_scalar( $properties, 'name' );
		$attrs = self::filter_empty(
			[
				'title'       => '' !== $title ? $title : $url,
				'url'         => $url,
				'author'      => self::flatten_scalar( $properties, 'author' ),
				'description' => self::flatten_scalar( $properties, 'content' ),
			]
		);
		return self::self_closing_block( 'post-kinds-indieweb/bookmark-card', $attrs );
	}

	/**
	 * Build an Acquisition Card block from the h-entry property bag.
	 *
	 * The card is the item's h-cite, so like the repost card it leaves
	 * `content` out: the body is the author's own words and prints once, as
	 * the e-content paragraph wrap_h_entry() appends. A URL-only entry
	 * titles the card with the `acquisition-of` URL and links it; a text
	 * `acquisition-of` is the item's name.
	 *
	 * `mp-cost` is stored as the card's cost with `showCostPublicly` left at
	 * its block default, off (issue 239: cost is private until the author
	 * turns the toggle on in the editor). Nothing here prints the cost.
	 *
	 * The photo is the first `photo` value that resolves to a local
	 * attachment. A URL on another host is never put on the card, so a
	 * visitor's browser never asks a third-party host for it.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `acquisition-of`, `name`, `photo`, `mp-photo-alt`, `mp-acquisition-type`, `mp-cost`, `mp-where`, `mp-where-url`, `mp-acquired-at`).
	 * @return string Block-comment markup for the acquisition-card block.
	 */
	private static function acquisition_card( array $properties ): string {
		$item     = trim( self::flatten_scalar( $properties, 'acquisition-of' ) );
		$item_url = 0 === strpos( $item, 'http://' ) || 0 === strpos( $item, 'https://' );
		$name     = trim( self::flatten_scalar( $properties, 'name' ) );
		$where    = trim( self::flatten_scalar( $properties, 'mp-where-url' ) );
		$type     = sanitize_key( self::flatten_scalar( $properties, 'mp-acquisition-type' ) );
		$photo    = self::acquisition_photo( $properties );
		$attrs    = self::filter_empty(
			[
				'title'           => sanitize_text_field( '' !== $name ? $name : $item ),
				'acquisitionType' => isset( Acquisition_Archive::type_labels()[ $type ] ) ? $type : '',
				'cost'            => sanitize_text_field( self::flatten_scalar( $properties, 'mp-cost' ) ),
				'where'           => sanitize_text_field( self::flatten_scalar( $properties, 'mp-where' ) ),
				'whereUrl'        => web_url( '' !== $where ? $where : ( $item_url ? $item : '' ) ),
				'photo'           => $photo['url'],
				'photoAlt'        => $photo['alt'],
				'acquiredAt'      => card_calendar_date( self::flatten_scalar( $properties, 'mp-acquired-at' ) )[0],
			]
		);
		// Core's serializer escapes `--`, `<`, `>` and `&`, so a name or cost
		// holding `-->` can't close the block comment early and leak the cost
		// to readers that strip tags from raw post_content.
		return [] === $attrs
			? '<!-- wp:post-kinds-indieweb/acquisition-card /-->'
			: '<!-- wp:post-kinds-indieweb/acquisition-card ' . serialize_block_attributes( $attrs ) . ' /-->';
	}

	/**
	 * The acquisition's card photo: the first `photo` image that resolves to
	 * a local attachment.
	 *
	 * Read through photo_values(), so a sideloaded copy follows its remote
	 * original and carries the original's alt. A request alt wins; without
	 * one the attachment's stored alt is used.
	 *
	 * @param array<string, mixed>                                         $properties h-entry properties bag.
	 * @param array<int, array{url: string, alt: string, image: int}>|null $values     photo_values() of the bag, when the caller has them.
	 * @return array{url: string, alt: string, image: int} Photo URL, alt and image index; `image` is -1 when no photo is local.
	 */
	private static function acquisition_photo( array $properties, ?array $values = null ): array {
		foreach ( $values ?? self::photo_values( $properties ) as $value ) {
			$attachment_id = self::attachment_id( $value['url'] );
			if ( 0 === $attachment_id ) {
				continue;
			}
			return [
				'url'   => $value['url'],
				'alt'   => '' !== $value['alt'] ? $value['alt'] : attachment_alt( $attachment_id ),
				'image' => $value['image'],
			];
		}
		return [
			'url'   => '',
			'alt'   => '',
			'image' => -1,
		];
	}

	/**
	 * Drop the acquisition's card photo from `photo`, keeping `mp-photo-alt` aligned.
	 *
	 * Every value of the image that holds the card photo goes, so neither
	 * the remote original nor its sideloaded copy repeats the photo below
	 * the card. A value that isn't a local attachment goes too, so no photo
	 * is hotlinked from another host. Local photos the card doesn't take
	 * stay as they were sent.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return array<string, mixed> The bag without the card photo.
	 */
	private static function without_acquisition_photo( array $properties ): array {
		$values = self::photo_values( $properties );
		$photo  = self::acquisition_photo( $properties, $values );
		$photos = [];
		$alts   = [];
		foreach ( $values as $value ) {
			if ( $value['image'] === $photo['image'] || $value['url'] === $photo['url'] || 0 === self::attachment_id( $value['url'] ) ) {
				continue;
			}
			$photos[] = $value['url'];
			$alts[]   = $value['alt'];
		}
		$properties['photo']        = $photos;
		$properties['mp-photo-alt'] = $alts;
		return $properties;
	}

	/**
	 * Build a Reply Card block from the h-entry property bag.
	 *
	 * Unlike like/repost/bookmark, `content` is NOT mapped to the card's
	 * description — the card is an h-cite of the post being replied to,
	 * and the reply body is the author's own words, not the cited
	 * post's. The body lands in the e-content paragraph appended by
	 * wrap_h_entry().
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `in-reply-to`, `name`, `author`).
	 * @return string Block-comment markup for the reply-card block.
	 */
	private static function reply_card( array $properties ): string {
		$url   = self::flatten_scalar( $properties, 'in-reply-to' );
		$title = self::flatten_scalar( $properties, 'name' );
		$attrs = self::filter_empty(
			[
				'title'  => '' !== $title ? $title : $url,
				'url'    => $url,
				'author' => self::flatten_scalar( $properties, 'author' ),
			]
		);
		return self::self_closing_block( 'post-kinds-indieweb/reply-card', $attrs );
	}

	/**
	 * Build a Gallery block (or single Image block) from the photo + alt
	 * arrays in the Micropub property bag.
	 *
	 * Single-photo posts emit one `core/image` block. Multi-photo posts
	 * emit a `core/gallery` containing per-photo `core/image` children.
	 * The Micropub plugin has already sideloaded each photo URL and
	 * attached the resulting media to the post; `attachment_url_to_postid()`
	 * resolves each URL back to the attachment ID so the block carries
	 * the canonical reference (and `class="wp-image-{id}"` lets the
	 * front-end pick the right responsive srcset).
	 *
	 * Alt text comes from the parallel `mp-photo-alt[]` array sent by
	 * Outpost (and any other Micropub client that opts into the
	 * convention). Outpost's F3 bridge has already written the same
	 * values to `_wp_attachment_image_alt` post meta on each attachment;
	 * we use the request-side array directly so the bridge works even
	 * when F3 isn't installed.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `photo`, `mp-photo-alt`).
	 * @return string Block-comment markup for one image or a gallery wrapper.
	 */
	private static function photo_card( array $properties ): string {
		// One image per photo, shown as its local copy when Micropub made
		// one. The Micropub plugin (`wordpress-micropub`) downloads every
		// `photo` URL before PKIW runs and appends the local attachment
		// URLs to `photo`, so a gallery of 3 arrives as 6 values: the 3
		// originals, then the 3 copies. photo_values() ties each copy to
		// its original and carries the original's alt, so the last value of
		// an image is the one to show (issue 339: the remote URL and its
		// copy both rendered). A JSON photo object (`{value, alt}`) reads
		// the same way.
		//
		// When Micropub can't pair the values, the same URL can still
		// repeat (originals and copies that resolve to one local URL, with
		// `mp-photo-alt[]` holding only the first alts), so dedupe by URL
		// too: first occurrence wins, along with its aligned alt.
		$images = [];
		foreach ( self::photo_values( $properties ) as $value ) {
			if ( '' !== $value['url'] ) {
				$images[ $value['image'] ] = $value;
			}
		}
		$seen         = [];
		$unique_urls  = [];
		$aligned_alts = [];
		foreach ( $images as $image ) {
			if ( isset( $seen[ $image['url'] ] ) ) {
				continue;
			}
			$seen[ $image['url'] ] = true;
			$unique_urls[]         = $image['url'];
			$aligned_alts[]        = $image['alt'];
		}
		if ( empty( $unique_urls ) ) {
			return '';
		}

		$image_blocks = [];
		foreach ( $unique_urls as $i => $url ) {
			$attachment_id  = function_exists( 'attachment_url_to_postid' )
				? (int) attachment_url_to_postid( $url )
				: 0;
			$alt            = $aligned_alts[ $i ];
			$image_blocks[] = self::image_block( $attachment_id, $url, $alt );
		}

		// Single-photo posts skip the gallery wrapper for a cleaner shape.
		if ( 1 === count( $image_blocks ) ) {
			return $image_blocks[0];
		}

		return self::gallery_block_wrapper( $image_blocks );
	}

	/**
	 * Render a single `core/image` block with the canonical Gutenberg shape.
	 *
	 * @param int    $attachment_id Resolved attachment ID, or 0 when the URL didn't resolve.
	 * @param string $url           Image src URL.
	 * @param string $alt           Alt text; rendered as `alt="..."` on the img tag.
	 * @return string Block-comment markup for the image.
	 */
	private static function image_block( int $attachment_id, string $url, string $alt ): string {
		$attrs = [
			'sizeSlug'        => 'full',
			'linkDestination' => 'none',
		];
		if ( $attachment_id > 0 ) {
			$attrs['id'] = $attachment_id;
		}
		$attrs_json = wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES );
		if ( false === $attrs_json ) {
			$attrs_json = '{}';
		}
		$img_class = $attachment_id > 0
			? ' class="wp-image-' . (int) $attachment_id . '"'
			: '';
		return '<!-- wp:image ' . $attrs_json . ' -->' . "\n"
			. '<figure class="wp-block-image size-full">'
			. '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '"' . $img_class . '/>'
			. '</figure>' . "\n"
			. '<!-- /wp:image -->';
	}

	/**
	 * Wrap multiple `core/image` blocks in a `core/gallery`.
	 *
	 * Uses `linkTo: none` so clicking a gallery image doesn't open a
	 * file URL — for blog posts the post body is the destination, not
	 * the bare media file.
	 *
	 * @param string[] $image_blocks Pre-rendered `core/image` block markup strings.
	 * @return string Block-comment markup for the gallery wrapper.
	 */
	private static function gallery_block_wrapper( array $image_blocks ): string {
		$children = implode( "\n\n", $image_blocks );
		return '<!-- wp:gallery {"linkTo":"none"} -->' . "\n"
			. '<figure class="wp-block-gallery has-nested-images columns-default is-cropped">' . "\n"
			. $children . "\n"
			. '</figure>' . "\n"
			. '<!-- /wp:gallery -->';
	}

	/**
	 * Build an Exercise Card block from the h-entry property bag.
	 *
	 * Reads the `exercise` activity and nothing else. Start, end, duration,
	 * distance, calories, heart rate and location never reach the card,
	 * whatever a client sends: Courtney's answer on the health data question
	 * keeps heart rate, calories and clock times out of everything. The
	 * Micropub plugin keeps every other property in its own `mf2_*` rows,
	 * which no Post Kinds surface reads. `origin` records where the card came
	 * from; no surface prints it.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `exercise`).
	 * @return string Block-comment markup for the exercise-card block.
	 */
	private static function exercise_card( array $properties ): string {
		return self::self_closing_block(
			'post-kinds-indieweb/exercise-card',
			self::filter_empty(
				[
					'activity' => trim( self::flatten_scalar( $properties, 'exercise' ) ),
					'origin'   => 'micropub',
				]
			)
		);
	}

	/**
	 * Build a Sleep Card block from the h-entry property bag.
	 *
	 * The card gets a duration in minutes and an origin, never a bedtime,
	 * wake time, publish time or place. The duration comes from the `sleep`
	 * property when it opens with one, else from `end` minus `start` when
	 * both parse and the span is 1 to 1440 minutes. A request with neither
	 * gets a card with no duration.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `sleep`, `start`, `end`).
	 * @return string Block-comment markup for the sleep-card block.
	 */
	private static function sleep_card( array $properties ): string {
		$minutes = self::sleep_answer( self::flatten_scalar( $properties, 'sleep' ) )['minutes'];
		if ( null === $minutes ) {
			$start = card_datetime( self::flatten_scalar( $properties, 'start' ) );
			$end   = card_datetime( self::flatten_scalar( $properties, 'end' ) );
			if ( null !== $start && null !== $end ) {
				$span    = intdiv( $end->getTimestamp() - $start->getTimestamp(), 60 );
				$minutes = $span >= 1 && $span <= 1440 ? $span : null;
			}
		}

		return self::self_closing_block(
			'post-kinds-indieweb/sleep-card',
			self::filter_empty(
				[
					'durationMinutes' => $minutes,
					'origin'          => 'micropub',
				]
			)
		);
	}

	/**
	 * The author's own words from a sleep answer, as a plain paragraph.
	 *
	 * The answer prints as written (Courtney's answer on the Outpost free-text
	 * question), unless it is only a duration, which the card already prints.
	 * Nothing parsed from it is printed here: the duration lives in the card,
	 * and no heart rate, calories, other biometrics or clock times are read
	 * out of the text.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `sleep`).
	 * @return string Block-comment markup, or '' when the answer is empty or only a duration.
	 */
	private static function sleep_note( array $properties ): string {
		$answer = self::sleep_answer( self::flatten_scalar( $properties, 'sleep' ) );
		if ( '' === $answer['text'] || $answer['only_duration'] ) {
			return '';
		}

		return '<!-- wp:paragraph -->' . "\n"
			. '<p>' . esc_html( $answer['text'] ) . '</p>' . "\n"
			. '<!-- /wp:paragraph -->';
	}

	/**
	 * Read a sleep answer: the duration it opens with, in minutes, and
	 * whether the answer is only that duration.
	 *
	 * Forms: an ISO 8601 duration (`PT7H42M`), `7h 05m`, `7 hr 42 min`,
	 * `45m`, `7:42` and decimal hours (`7.5`, `7.5 hours`). Anything after the
	 * duration is the author's note. A reading above 16 hours (`23:10`) or
	 * followed by am or pm is a time of day, not a length, and a bare number
	 * without a unit counts only when it is the whole answer, so `1am` and
	 * `3 beers` read as no duration. A duration outside 1 to 1440 minutes
	 * reads as none.
	 *
	 * @param string $answer The `sleep` property.
	 * @return array{text: string, minutes: int|null, only_duration: bool}
	 */
	private static function sleep_answer( string $answer ): array {
		$text    = trim( $answer );
		$minutes = null;
		$whole   = false;

		if ( '' === $text ) {
			return [
				'text'          => '',
				'minutes'       => null,
				'only_duration' => false,
			];
		}

		if ( card_duration_seconds( $text ) > 0 ) {
			$minutes = intdiv( card_duration_seconds( $text ), 60 );
			$whole   = true;
		} elseif ( 1 === preg_match( '/^(?:(\d{1,2})\s*(?:h|hr|hrs|hour|hours)\b)?\s*(?:(\d{1,2})\s*(?:m|min|mins|minute|minutes)\b)?/i', $text, $parts ) && ( '' !== ( $parts[1] ?? '' ) || '' !== ( $parts[2] ?? '' ) ) ) {
			$minutes = (int) ( $parts[1] ?? 0 ) * 60 + (int) ( $parts[2] ?? 0 );
			$whole   = strlen( $parts[0] ) === strlen( $text );
		} elseif ( 1 === preg_match( '/^(\d{1,2}):([0-5]\d)(?![\d:])(?!\s*[ap]\.?m)/i', $text, $parts ) && (int) $parts[1] <= 16 ) {
			$minutes = (int) $parts[1] * 60 + (int) $parts[2];
			$whole   = strlen( $parts[0] ) === strlen( $text );
		} elseif ( 1 === preg_match( '/^(\d{1,2}(?:\.\d+)?)(?:\s*(?:h|hr|hrs|hour|hours)\b|$)/i', $text, $parts ) ) {
			$minutes = (int) round( (float) $parts[1] * 60 );
			$whole   = strlen( $parts[0] ) === strlen( $text );
		}

		if ( null !== $minutes && ( $minutes < 1 || $minutes > 1440 ) ) {
			$minutes = null;
			$whole   = false;
		}

		return [
			'text'          => $text,
			'minutes'       => $minutes,
			'only_duration' => null !== $minutes && $whole,
		];
	}

	/**
	 * Build a Mood Card block from the h-entry property bag.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `mood`, `content`).
	 * @return string Block-comment markup for the mood-card block.
	 */
	private static function mood_card( array $properties ): string {
		$attrs = self::filter_empty(
			[
				'mood' => self::flatten_scalar( $properties, 'mood' ),
				'note' => self::flatten_scalar( $properties, 'content' ),
			]
		);
		return self::self_closing_block( 'post-kinds-indieweb/mood-card', $attrs );
	}

	/**
	 * Build a follow paragraph from the h-entry property bag.
	 *
	 * No dedicated card block exists for follows; emit a paragraph whose
	 * link carries the `u-follow-of` microformats2 class so parsers see
	 * the follow target.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `follow-of`).
	 * @return string Block-comment markup for the follow paragraph.
	 */
	private static function follow_paragraph( array $properties ): string {
		$url = self::follow_target( $properties )['url'];
		if ( '' === $url ) {
			return '';
		}
		return '<!-- wp:paragraph -->' . "\n"
			. '<p>' . esc_html__( 'Followed', 'post-kinds-for-indieweb-in-block-themes' )
			. ' <a class="u-follow-of" href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a></p>' . "\n"
			. '<!-- /wp:paragraph -->';
	}

	/**
	 * Read a scalar or h-card follow target.
	 *
	 * @param array<string, mixed> $properties Micropub properties.
	 * @return array{url:string, name:string}
	 */
	private static function follow_target( array $properties ): array {
		$target = self::first_value( $properties, 'follow-of' );
		$url    = '';
		$name   = '';
		if ( is_scalar( $target ) ) {
			$url = (string) $target;
		} elseif ( is_array( $target ) && in_array( 'h-card', array_map( 'strval', (array) ( $target['type'] ?? [] ) ), true ) ) {
			$card = is_array( $target['properties'] ?? null ) ? $target['properties'] : [];
			$url  = (string) self::first_value( $card, 'url' );
			if ( '' === $url && is_scalar( $target['value'] ?? null ) ) {
				$url = (string) $target['value'];
			}
			$name = sanitize_text_field( (string) self::first_value( $card, 'name' ) );
		}
		return [
			'url'  => web_url( $url ),
			'name' => $name,
		];
	}

	/**
	 * Fill absent citation rows after assigning the follow term.
	 *
	 * @param int                  $post_id    Post ID.
	 * @param array<string, mixed> $properties Micropub properties.
	 */
	private static function fill_follow_cite( int $post_id, array $properties ): void {
		if ( ! has_term( 'follow', Taxonomy::TAXONOMY, $post_id ) ) {
			return;
		}
		$target = self::follow_target( $properties );
		if ( '' === $target['url'] ) {
			return;
		}
		$values = [ '_pkiw_cite_url' => $target['url'] ];
		if ( '' !== $target['name'] && ! card_name_is_url( $target['name'], $target['url'] ) ) {
			$values['_pkiw_cite_name'] = $target['name'];
		}
		foreach ( $values as $key => $value ) {
			if ( ! metadata_exists( 'post', $post_id, $key ) ) {
				add_post_meta( $post_id, $key, $value, true );
			}
		}
	}

	/**
	 * Build a weather paragraph from the h-entry property bag.
	 *
	 * No dedicated card block exists for weather; emit a paragraph whose
	 * reading carries the `p-weather` microformats2 class.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag (uses `weather`).
	 * @return string Block-comment markup for the weather paragraph.
	 */
	private static function weather_paragraph( array $properties ): string {
		$reading = self::flatten_scalar( $properties, 'weather' );
		if ( '' === $reading ) {
			return '';
		}
		return '<!-- wp:paragraph -->' . "\n"
			. '<p><span class="p-weather">' . esc_html( $reading ) . '</span></p>' . "\n"
			. '<!-- /wp:paragraph -->';
	}

	/**
	 * Build a one-line typed paragraph carrying a microformats2 class.
	 *
	 * Generalizes the follow/weather paragraph pattern for kinds without a
	 * dedicated card block. URL values render as a link (so u-* classes
	 * resolve for parsers); plain-text values render as a span (p-* kinds
	 * like exercise/sleep, and name-shaped u-* values like a crafted item).
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @param string               $key        Property to read the value from.
	 * @param string               $mf2_class  Microformats2 class for the value element.
	 * @param string               $prefix     Translated lead-in text ('' for none).
	 * @return string Block-comment markup, or '' when the property is empty.
	 */
	private static function typed_paragraph( array $properties, string $key, string $mf2_class, string $prefix ): string {
		$value = self::flatten_scalar( $properties, $key );
		if ( '' === $value ) {
			return '';
		}
		$is_url = 0 === strpos( $value, 'http://' ) || 0 === strpos( $value, 'https://' );
		if ( $is_url ) {
			$inner = '<a class="' . esc_attr( $mf2_class ) . '" href="' . esc_url( $value ) . '">' . esc_html( $value ) . '</a>';
		} else {
			$inner = '<span class="' . esc_attr( $mf2_class ) . '">' . esc_html( $value ) . '</span>';
		}
		$lead = '' === $prefix ? '' : esc_html( $prefix ) . ' ';
		return '<!-- wp:paragraph -->' . "\n"
			. '<p>' . $lead . $inner . '</p>' . "\n"
			. '<!-- /wp:paragraph -->';
	}

	// --- Block markup primitives -------------------------------------------

	/**
	 * Render a self-closing block-comment with JSON attributes.
	 *
	 * Output: `<!-- wp:namespace/name {"attr":"value"} /-->` or
	 * `<!-- wp:namespace/name /-->` when attrs is empty.
	 *
	 * @param string               $name  Block name including namespace, e.g. `post-kinds-indieweb/checkin-card`.
	 * @param array<string, mixed> $attrs Block attributes encoded as JSON in the comment.
	 * @return string Block-comment markup.
	 */
	private static function self_closing_block( string $name, array $attrs ): string {
		if ( empty( $attrs ) ) {
			return '<!-- wp:' . $name . ' /-->';
		}
		$json = wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES );
		if ( false === $json ) {
			return '<!-- wp:' . $name . ' /-->';
		}
		return '<!-- wp:' . $name . ' ' . $json . ' /-->';
	}

	/**
	 * Wrap a card block + optional body content in a container group so the
	 * builder's stored block markup stays structured and the typed body lands
	 * inside `e-content`.
	 *
	 * @param string $card_markup Block-comment markup produced by one of the *_card builders.
	 * @param string $body        User's typed body content; rendered inside an `e-content` paragraph when non-empty.
	 * The front-end stream card, Query Loop item, or singular content wrapper
	 * supplies the h-entry root; duplicating it here created nested entries.
	 *
	 * @return string Composed block markup ready for post_content.
	 */
	private static function wrap_h_entry( string $card_markup, string $body ): string {
		$paragraph = '';
		if ( '' !== trim( $body ) ) {
			$escaped   = wp_kses_post( $body );
			$paragraph = "\n\t<!-- wp:group {\"className\":\"e-content\"} -->\n"
				. "\t<div class=\"wp-block-group e-content\">\n"
				. "\t\t<!-- wp:paragraph -->\n"
				. "\t\t<p>" . $escaped . "</p>\n"
				. "\t\t<!-- /wp:paragraph -->\n"
				. "\t</div>\n"
				. "\t<!-- /wp:group -->";
		}

		// 1.8.1: no h-entry on the wrapper — the Query Loop item, the card or the
		// singular wrapper supplies the entry root; a classed Group made a second one.
		return "<!-- wp:group {\"className\":\"pkiw-entry\",\"layout\":{\"type\":\"constrained\"}} -->\n"
			. "<div class=\"wp-block-group pkiw-entry\">\n"
			. "\t" . $card_markup
			. $paragraph
			. "\n</div>\n"
			. '<!-- /wp:group -->';
	}

	// --- Property helpers --------------------------------------------------

	/**
	 * Form-encoded Micropub repeats single-value properties as
	 * arrays-of-one (`['content' => ['hello']]`); JSON Micropub uses arrays
	 * for everything (`'content' => ['hello']`). Flatten to the first
	 * scalar value, regardless of shape.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @param string               $key        Property name to read.
	 * @return string The first scalar value found, or '' when missing/non-scalar.
	 */
	private static function flatten_scalar( array $properties, string $key ): string {
		if ( ! isset( $properties[ $key ] ) ) {
			return '';
		}
		$value = $properties[ $key ];
		if ( is_array( $value ) ) {
			$value = reset( $value );
		}
		if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
			return '';
		}
		return (string) $value;
	}

	/**
	 * Flatten a property to a list of strings. Used for properties that
	 * naturally repeat (`photo[]`, `mp-photo-alt[]`).
	 *
	 * Form-encoded Micropub repeats values as `['photo' => ['url1','url2']]`;
	 * JSON Micropub uses the same shape. A scalar string is treated as a
	 * single-element list. Non-scalar entries become empty strings so
	 * the index alignment between `photo` and `mp-photo-alt` is preserved.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @param string               $key        Property name to read.
	 * @return string[] List of strings (possibly with empty entries for non-scalars).
	 */
	private static function flatten_string_array( array $properties, string $key ): array {
		if ( ! isset( $properties[ $key ] ) ) {
			return [];
		}
		$value = $properties[ $key ];
		if ( is_string( $value ) ) {
			return [ $value ];
		}
		if ( ! is_array( $value ) ) {
			return [];
		}
		$out = [];
		foreach ( $value as $entry ) {
			$out[] = is_string( $entry ) ? $entry : '';
		}
		return $out;
	}

	/**
	 * Like `flatten_scalar` but returns an int/float when the value parses
	 * as numeric, or null. Used for `rating`, `latitude`, `longitude`.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @param string               $key        Property name to read.
	 * @return int|float|null Integer for whole numbers, float when a decimal point is present, null when missing/non-numeric.
	 */
	private static function flatten_numeric( array $properties, string $key ) {
		$raw = self::flatten_scalar( $properties, $key );
		if ( '' === $raw ) {
			return null;
		}
		if ( ! is_numeric( $raw ) ) {
			return null;
		}
		return false === strpos( $raw, '.' ) ? (int) $raw : (float) $raw;
	}

	/**
	 * Whether the property bag has a non-empty value at $key.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @param string               $key        Property name to test.
	 * @return bool True when the property exists and the first value is non-empty.
	 */
	private static function has_property( array $properties, string $key ): bool {
		if ( ! isset( $properties[ $key ] ) || [] === $properties[ $key ] ) {
			return false;
		}
		$value = $properties[ $key ];
		if ( is_array( $value ) ) {
			$value = reset( $value );
		}
		return null !== $value && '' !== $value;
	}

	/**
	 * Parse `geo:lat,lon[,alt]` per RFC 5870 from the `location` property.
	 * Returns ['lat' => float, 'lon' => float] or null when not parseable.
	 *
	 * @param array<string, mixed> $properties h-entry properties bag.
	 * @return array{lat: float, lon: float}|null Parsed coordinates or null when location is missing or not a geo URI.
	 */
	private static function parse_geo_from_location( array $properties ): ?array {
		$location = self::flatten_scalar( $properties, 'location' );
		if ( '' === $location ) {
			return null;
		}
		// Match `geo:lat,lon` and `geo:lat,lon,alt`. Reject anything else
		// (URLs, h-card-shaped object dumps, etc. — not coordinates).
		if ( 1 !== preg_match( '/^geo:(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/', $location, $matches ) ) {
			return null;
		}
		return [
			'lat' => (float) $matches[1],
			'lon' => (float) $matches[2],
		];
	}

	/**
	 * Drop empty / null entries from an attributes array. block.json render
	 * works better when only meaningful attributes are present.
	 *
	 * @param array<string, mixed> $attrs Attribute candidates.
	 * @return array<string, mixed> Subset of $attrs whose values are not null, empty string, or false.
	 */
	private static function filter_empty( array $attrs ): array {
		return array_filter(
			$attrs,
			static fn( $value ): bool => null !== $value && '' !== $value && false !== $value
		);
	}
}
