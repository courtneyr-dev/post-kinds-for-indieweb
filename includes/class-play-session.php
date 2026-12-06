<?php
/**
 * A play's players and scores: private session meta.
 *
 * The Outpost play composer records who played and their scores. Names and
 * scores reach only people who can edit the post. The key stays out of
 * Meta_Fields' field list on purpose: is_valid_field() is false for it, so
 * the post-kinds abilities, the block bindings source and get_all_meta()
 * never read it. REST carries it for editors only, and nothing renders it.
 *
 * @package PKIW
 * @since 1.11.0
 */

declare(strict_types=1);

namespace PKIW;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the `_pkiw_play_players` meta.
 *
 * @since 1.11.0
 */
final class Play_Session {

	/**
	 * Post meta holding a play's players: a list of `{name, score}`.
	 *
	 * @var string
	 */
	public const PLAYERS_KEY = '_pkiw_play_players';

	/**
	 * Register the players meta on a post type, and the REST filter that
	 * keeps it from anyone who can't edit the post.
	 *
	 * Meta_Fields calls this for every post type it registers its own
	 * fields on, so players follow the same storage mode.
	 *
	 * @since 1.11.0
	 *
	 * @param string   $post_type     Post type.
	 * @param callable $auth_callback Meta auth callback.
	 * @return void
	 */
	public static function register_meta( string $post_type, callable $auth_callback ): void {
		register_post_meta(
			$post_type,
			self::PLAYERS_KEY,
			[
				'type'              => 'array',
				'description'       => __( 'Who played and their scores. Private: only people who can edit the post see it.', 'post-kinds-for-indieweb-in-block-themes' ),
				'single'            => true,
				'default'           => [],
				'sanitize_callback' => [ self::class, 'sanitize_players' ],
				'auth_callback'     => $auth_callback,
				'show_in_rest'      => [ 'schema' => self::schema() ],
			]
		);

		add_filter( 'rest_prepare_' . $post_type, [ self::class, 'redact_rest' ], 20, 3 );
	}

	/**
	 * The players REST schema.
	 *
	 * A score may arrive as a number; it's stored as text, so a result like
	 * "won" or "3rd" fits too.
	 *
	 * @since 1.11.0
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		return [
			'type'    => 'array',
			'default' => [],
			'items'   => [
				'type'                 => 'object',
				'properties'           => [
					'name'  => [ 'type' => 'string' ],
					'score' => [ 'type' => [ 'string', 'number' ] ],
				],
				'additionalProperties' => false,
			],
		];
	}

	/**
	 * Sanitize a players list.
	 *
	 * Keeps rows that are arrays with a name or a score, each as plain text.
	 * Drops every other key and every other row. A value that isn't a list
	 * stores as an empty list.
	 *
	 * @since 1.11.0
	 *
	 * @param mixed $value Raw players.
	 * @return array<int, array{name: string, score: string}>
	 */
	public static function sanitize_players( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return [];
		}

		$players = [];
		foreach ( $value as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name  = is_scalar( $row['name'] ?? null ) ? sanitize_text_field( (string) $row['name'] ) : '';
			$score = is_scalar( $row['score'] ?? null ) && ! is_bool( $row['score'] ) ? sanitize_text_field( (string) $row['score'] ) : '';
			if ( '' === $name && '' === $score ) {
				continue;
			}
			$players[] = [
				'name'  => $name,
				'score' => $score,
			];
		}

		return $players;
	}

	/**
	 * Remove players from a REST response unless the requester can edit the
	 * post. Stored data is untouched.
	 *
	 * @since 1.11.0
	 *
	 * @param \WP_REST_Response|mixed $response Response.
	 * @param \WP_Post|mixed          $post     Post.
	 * @param \WP_REST_Request|mixed  $request  Request.
	 * @return \WP_REST_Response|mixed
	 */
	public static function redact_rest( $response, $post, $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Hook signature.
		if ( ! $response instanceof \WP_REST_Response || ! $post instanceof \WP_Post ) {
			return $response;
		}
		if ( current_user_can( 'edit_post', (int) $post->ID ) ) {
			return $response;
		}

		$data = $response->get_data();
		if ( ! is_array( $data ) || ! is_array( $data['meta'] ?? null ) || ! array_key_exists( self::PLAYERS_KEY, $data['meta'] ) ) {
			return $response;
		}

		unset( $data['meta'][ self::PLAYERS_KEY ] );
		$response->set_data( $data );

		return $response;
	}
}
