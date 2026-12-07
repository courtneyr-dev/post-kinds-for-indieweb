<?php
/**
 * Wishes and acquisitions of a game.
 *
 * @package PKIW
 * @since   1.11.0
 */

namespace PKIW;

use WP_Error;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps a wish's game_ref free of any catalog record, and converts a wish
 * into one acquisition.
 *
 * Both kinds store the game in `_pkiw_game_ref` (Game_Ref). A catalog
 * record marks a game as owned, so a wish never keeps one: saving a ref
 * with `catalog` on a wish, or making a post with such a ref a wish,
 * clears it. Converting a wish creates one acquisition draft with the
 * wish's game and writes no catalog record (CONTRACT §1 rule 4); a repeat
 * returns that acquisition. The price stays private: the card's "Show
 * cost publicly" toggle stays off (issue 239).
 *
 * @since 1.11.0
 */
final class Game_Activity {

	/**
	 * Wish kind slug.
	 *
	 * @since 1.11.0
	 * @var string
	 */
	public const WISH = 'wish';

	/**
	 * Acquisition kind slug.
	 *
	 * @since 1.11.0
	 * @var string
	 */
	public const ACQUISITION = 'acquisition';

	/**
	 * Whether register() has run.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Hook the wish rule.
	 *
	 * @since 1.11.0
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( self::$registered && has_action( 'added_post_meta', [ self::class, 'on_meta_saved' ] ) ) {
			return;
		}
		self::$registered = true;

		add_action( 'added_post_meta', [ self::class, 'on_meta_saved' ], 20, 4 );
		add_action( 'updated_post_meta', [ self::class, 'on_meta_saved' ], 20, 4 );
		add_action( 'set_object_terms', [ self::class, 'on_terms_set' ], 10, 4 );
	}

	/**
	 * Clear the catalog record from a wish's saved game_ref.
	 *
	 * @since 1.11.0
	 *
	 * @param int    $meta_id    Meta ID.
	 * @param int    $post_id    Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Saved value.
	 * @return void
	 */
	public static function on_meta_saved( $meta_id, $post_id, $meta_key, $meta_value ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Hook signature.
		if ( Game_Ref::META_KEY === $meta_key ) {
			self::strip_catalog( (int) $post_id, $meta_value );
		}
	}

	/**
	 * Clear the catalog record when a post becomes a wish.
	 *
	 * @since 1.11.0
	 *
	 * @param int    $object_id Object ID.
	 * @param array  $terms     Terms.
	 * @param array  $tt_ids    Term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy.
	 * @return void
	 */
	public static function on_terms_set( $object_id, $terms, $tt_ids, $taxonomy ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Hook signature.
		if ( Taxonomy::TAXONOMY === $taxonomy ) {
			self::strip_catalog( (int) $object_id, get_post_meta( (int) $object_id, Game_Ref::META_KEY, true ) );
		}
	}

	/**
	 * Save a wish's game_ref again without its catalog record.
	 *
	 * @param int   $post_id Post ID.
	 * @param mixed $ref     Stored game_ref.
	 * @return void
	 */
	private static function strip_catalog( int $post_id, $ref ): void {
		if ( ! is_array( $ref ) || empty( $ref['catalog'] ) || ! has_term( self::WISH, Taxonomy::TAXONOMY, $post_id ) ) {
			return;
		}

		$ref['catalog'] = null;
		update_post_meta( $post_id, Game_Ref::META_KEY, wp_slash( $ref ) );
	}

	/**
	 * The write-once key for a wish's conversion.
	 *
	 * @since 1.11.0
	 *
	 * @param int $wish_id Wish post ID.
	 * @return string
	 */
	public static function conversion_key( int $wish_id ): string {
		return 'wish-acquisition|' . $wish_id;
	}

	/**
	 * Convert a wish into one acquisition draft.
	 *
	 * @since 1.11.0
	 *
	 * @param int                  $wish_id Wish post ID.
	 * @param array<string, mixed> $fields  Optional. `cost` and `acquisition_type` for the new card.
	 * @return array{status: string, post_id: int}|WP_Error `created` or `existing`, or why nothing was written.
	 */
	public static function convert_wish( int $wish_id, array $fields = [] ) {
		$wish = get_post( $wish_id );
		if ( ! $wish instanceof \WP_Post || in_array( $wish->post_status, [ 'trash', 'auto-draft', 'inherit' ], true ) || ! has_term( self::WISH, Taxonomy::TAXONOMY, $wish ) ) {
			return new WP_Error( 'pkiw_conversion_not_a_wish', __( 'Only a wish can be converted to an acquisition.', 'post-kinds-for-indieweb-in-block-themes' ), [ 'status' => 404 ] );
		}

		$type = get_post_type_object( $wish->post_type );
		if ( ! $type instanceof \WP_Post_Type || ! current_user_can( 'edit_post', $wish->ID ) || ! current_user_can( $type->cap->create_posts ) ) {
			return new WP_Error( 'pkiw_conversion_forbidden', __( 'You can\'t convert this wish.', 'post-kinds-for-indieweb-in-block-themes' ), [ 'status' => 403 ] );
		}

		$key   = self::conversion_key( $wish->ID );
		$token = Write_Once::claim( $key, static fn( int $id ): bool => get_post( $id ) instanceof \WP_Post );
		if ( is_int( $token ) ) {
			return [
				'status'  => 'existing',
				'post_id' => $token,
			];
		}
		if ( null === $token ) {
			return new WP_Error( 'pkiw_conversion_busy', __( 'This wish is being converted. Try again in a moment.', 'post-kinds-for-indieweb-in-block-themes' ), [ 'status' => 409 ] );
		}

		$title = (string) get_post_meta( $wish->ID, '_pkiw_wish_name', true );
		if ( '' === $title ) {
			$title = $wish->post_title;
		}

		$attrs = [
			'title'           => $title,
			'acquisitionType' => sanitize_key( (string) ( $fields['acquisition_type'] ?? 'purchase' ) ),
		];
		$photo = esc_url_raw( (string) get_post_meta( $wish->ID, '_pkiw_wish_photo', true ) );
		if ( '' !== $photo ) {
			$attrs['photo'] = $photo;
		}
		$cost = sanitize_text_field( (string) ( $fields['cost'] ?? '' ) );
		if ( '' !== $cost ) {
			$attrs['cost'] = $cost;
		}

		$post_id = wp_insert_post(
			wp_slash(
				[
					'post_type'    => $wish->post_type,
					'post_status'  => 'draft',
					'post_author'  => get_current_user_id(),
					'post_title'   => $title,
					'post_content' => '<!-- wp:post-kinds-indieweb/acquisition-card ' . serialize_block_attributes( $attrs ) . ' /-->',
				]
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			Write_Once::release( $key, $token );

			return $post_id;
		}

		wp_set_object_terms( $post_id, self::ACQUISITION, Taxonomy::TAXONOMY );

		$ref = get_post_meta( $wish->ID, Game_Ref::META_KEY, true );
		if ( is_array( $ref ) ) {
			$ref            = Game_Ref::sanitize( $ref );
			$ref['catalog'] = null;
			update_post_meta( $post_id, Game_Ref::META_KEY, wp_slash( $ref ) );
		}
		if ( '' !== $cost ) {
			update_post_meta( $post_id, '_pkiw_acquisition_price', wp_slash( $cost ) );
		}

		Write_Once::settle( $key, $token, $post_id );

		return [
			'status'  => 'created',
			'post_id' => $post_id,
		];
	}
}
