<?php
/**
 * Game abilities over the Games Collector catalog.
 *
 * Four reads (search, resolve, link, preview) show public catalog records
 * only, through Games_Collector::is_readable_record(). One write,
 * create-game-draft, wraps Games_Collector_Writer::create_draft() and
 * inherits its four gates; it stays off the MCP default server.
 *
 * @package PKIW
 */

declare(strict_types=1);

namespace PKIW\Abilities;

use PKIW\Abilities_Manager;
use PKIW\Game_Ref;
use PKIW\Integrations\Games_Collector;
use PKIW\Integrations\Games_Collector_Writer;
use WP_Error;
use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Register the game abilities. */
final class Game_Abilities {

	public const SEARCH  = 'post-kinds/search-games';
	public const RESOLVE = 'post-kinds/resolve-game';
	public const LINK    = 'post-kinds/link-game';
	public const PREVIEW = 'post-kinds/preview-game';
	public const CREATE  = 'post-kinds/create-game-draft';

	/**
	 * Every game ability, reads first.
	 *
	 * @var string[]
	 */
	public const NAMES = [ self::SEARCH, self::RESOLVE, self::LINK, self::PREVIEW, self::CREATE ];

	/**
	 * BGG types whose IDs Games Collector stores in `_gc_bgg_id`.
	 *
	 * @var string[]
	 */
	private const BGG_TYPES = [ 'boardgame', 'boardgameexpansion' ];

	/**
	 * Shared registrar instance.
	 *
	 * @var Game_Abilities|null
	 */
	private static ?Game_Abilities $instance = null;

	/** Return the shared registrar. */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Reset the registrar between tests. */
	public static function reset(): void {
		self::$instance = null;
	}

	/** Prevent external construction. */
	private function __construct() {}

	// Ability callbacks expose typed array inputs; omit duplicate parameter tags.
	// phpcs:disable Squiz.Commenting.FunctionComment.MissingParamTag

	/** Register the game abilities. */
	public function register(): void {
		$read = [
			'category'            => Abilities_Manager::CATEGORY_SLUG,
			'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
			'meta'                => [
				'show_in_rest' => true,
				'annotations'  => [
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
					'open_world'  => false,
				],
			],
		];

		wp_register_ability(
			self::SEARCH,
			[
				'label'            => __( 'Search Games', 'post-kinds-for-indieweb-in-block-themes' ),
				'description'      => __( 'Searches public Games Collector records by title. Each record is its own result.', 'post-kinds-for-indieweb-in-block-themes' ),
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => [
						'query' => [
							'type'      => 'string',
							'minLength' => 1,
						],
					],
					'required'             => [ 'query' ],
					'additionalProperties' => false,
				],
				'output_schema'    => [
					'type'       => 'object',
					'properties' => [
						'results' => [
							'type'  => 'array',
							'items' => self::search_row_schema(),
						],
					],
				],
				'execute_callback' => [ $this, 'execute_search' ],
			] + $read
		);

		wp_register_ability(
			self::RESOLVE,
			[
				'label'            => __( 'Resolve Game', 'post-kinds-for-indieweb-in-block-themes' ),
				'description'      => __( 'Normalizes a game ID or provider URL and lists the public catalog records that hold it.', 'post-kinds-for-indieweb-in-block-themes' ),
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => [
						'ref' => [
							'type'      => 'string',
							'minLength' => 1,
						],
					],
					'required'             => [ 'ref' ],
					'additionalProperties' => false,
				],
				'output_schema'    => [
					'type'       => 'object',
					'properties' => [
						'id'           => self::id_schema(),
						'known'        => [ 'type' => 'boolean' ],
						'citation_url' => [ 'type' => 'string' ],
						'catalog'      => [
							'type'  => 'array',
							'items' => [
								'type'       => 'object',
								'properties' => [
									'plugin'  => [ 'type' => 'string' ],
									'post_id' => [ 'type' => 'integer' ],
									'title'   => [ 'type' => 'string' ],
								],
							],
						],
					],
				],
				'execute_callback' => [ $this, 'execute_resolve' ],
			] + $read
		);

		wp_register_ability(
			self::LINK,
			[
				'label'            => __( 'Link Game', 'post-kinds-for-indieweb-in-block-themes' ),
				'description'      => __( 'Returns a game_ref that links one public catalog record. Writes nothing.', 'post-kinds-for-indieweb-in-block-themes' ),
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => [
						'catalog_post_id' => [
							'type'    => 'integer',
							'minimum' => 1,
						],
						'game_ref'        => Game_Ref::schema(),
					],
					'required'             => [ 'catalog_post_id' ],
					'additionalProperties' => false,
				],
				'output_schema'    => [
					'type'       => 'object',
					'properties' => [
						'game_ref' => Game_Ref::schema(),
					],
				],
				'execute_callback' => [ $this, 'execute_link' ],
			] + $read
		);

		wp_register_ability(
			self::PREVIEW,
			[
				'label'            => __( 'Preview Game', 'post-kinds-for-indieweb-in-block-themes' ),
				'description'      => __( 'Gets the facts of one public catalog record, with no catalog permalink.', 'post-kinds-for-indieweb-in-block-themes' ),
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => [
						'catalog_post_id' => [
							'type'    => 'integer',
							'minimum' => 1,
						],
					],
					'required'             => [ 'catalog_post_id' ],
					'additionalProperties' => false,
				],
				'output_schema'    => [
					'type'       => 'object',
					'properties' => [
						'post_id'     => [ 'type' => 'integer' ],
						'title'       => [ 'type' => 'string' ],
						'provider'    => [ 'type' => 'string' ],
						'provider_id' => [ 'type' => 'string' ],
						'min_players' => [ 'type' => 'integer' ],
						'max_players' => [ 'type' => 'integer' ],
						'age'         => [ 'type' => 'integer' ],
						'time'        => [ 'type' => 'string' ],
					],
				],
				'execute_callback' => [ $this, 'execute_preview' ],
			] + $read
		);

		$fact = [
			'type'    => 'integer',
			'minimum' => 0,
		];

		wp_register_ability(
			self::CREATE,
			[
				'label'               => __( 'Create Game Draft', 'post-kinds-for-indieweb-in-block-themes' ),
				'description'         => __( 'Creates a draft Games Collector record, or returns the record a matching BGG ID already has. Needs the catalog-writes opt-in.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'            => Abilities_Manager::CATEGORY_SLUG,
				'input_schema'        => [
					'type'                 => 'object',
					'properties'           => [
						'source'   => [
							'type'        => [ 'integer', 'string' ],
							'description' => __( 'The source activity post ID, or a client UUID.', 'post-kinds-for-indieweb-in-block-themes' ),
						],
						'game_ref' => Game_Ref::schema(),
						'title'    => [ 'type' => 'string' ],
						'facts'    => [
							'type'                 => 'object',
							'properties'           => [
								'min_players' => $fact,
								'max_players' => $fact,
								'age'         => $fact,
								'min_time'    => $fact,
								'max_time'    => $fact,
							],
							'additionalProperties' => false,
						],
						'new_copy' => [
							'type'        => 'boolean',
							'default'     => false,
							'description' => __( 'True only after the user confirms a second copy of a matched work.', 'post-kinds-for-indieweb-in-block-themes' ),
						],
					],
					'required'             => [ 'source', 'game_ref' ],
					'additionalProperties' => false,
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'status'  => [
							'type' => 'string',
							'enum' => [ 'created', 'existing', 'match' ],
						],
						'post_id' => [
							'type'    => 'integer',
							'minimum' => 1,
						],
						'choices' => [
							'type'  => 'array',
							'items' => [
								'type' => 'string',
								'enum' => [ 'link', 'new_copy' ],
							],
						],
					],
				],
				'execute_callback'    => [ $this, 'execute_create_draft' ],
				// A bool, not the gate's WP_Error: core flags a WP_Error from a permission callback.
				'permission_callback' => static fn(): bool => null === Games_Collector_Writer::gate(),
				'meta'                => [
					'show_in_rest' => true,
					'mcp'          => [ 'public' => false ],
					'annotations'  => [
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
						'open_world'  => false,
					],
				],
			]
		);
	}

	/**
	 * Search public catalog records by title.
	 *
	 * @param array{query: string} $input Input.
	 * @return array{results: array<int, array<string, mixed>>}
	 */
	public function execute_search( array $input ): array {
		return [ 'results' => Games_Collector::search( (string) $input['query'] ) ];
	}

	/**
	 * Normalize a game ID and list the public records that hold it.
	 *
	 * @param array{ref: string} $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_resolve( array $input ) {
		$id = Game_Ref::normalize_id( (string) $input['ref'] );
		if ( null === $id ) {
			return new WP_Error( 'pkiw_game_ref_invalid', __( 'Give a game ID as provider:type:id or a provider URL.', 'post-kinds-for-indieweb-in-block-themes' ), [ 'status' => 400 ] );
		}

		return [
			'id'           => $id,
			'known'        => Game_Ref::is_known( $id ),
			'citation_url' => Game_Ref::citation_url( $id ),
			'catalog'      => self::records_for( $id ),
		];
	}

	/**
	 * A game_ref that links one public catalog record.
	 *
	 * @param array{catalog_post_id: int|string, game_ref?: array<string, mixed>} $input Input.
	 * @return array{game_ref: array<string, mixed>}|WP_Error
	 */
	public function execute_link( array $input ) {
		$post = Games_Collector::readable_record( absint( $input['catalog_post_id'] ) );
		if ( null === $post ) {
			return self::not_found();
		}

		$ref    = Game_Ref::sanitize( $input['game_ref'] ?? [] );
		$held   = self::record_bgg_id( $post );
		$wanted = self::ref_bgg_id( $ref );
		if ( '' !== $held && '' !== $wanted && $held !== $wanted ) {
			return new WP_Error( 'pkiw_game_link_mismatch', __( 'That catalog record holds a different game.', 'post-kinds-for-indieweb-in-block-themes' ), [ 'status' => 409 ] );
		}

		$ref['catalog'] = [
			'plugin'  => Game_Ref::CATALOG_PLUGIN,
			'post_id' => $post->ID,
		];
		$ref['match']   = 'selected';

		if ( '' === $ref['snapshot']['title'] ) {
			$ref['snapshot']['title'] = self::title( $post );
		}
		if ( '' === $ref['snapshot']['url'] && [] !== $ref['ids'] ) {
			$ref['snapshot']['url'] = Game_Ref::citation_url( $ref['ids'][0] );
		}
		if ( '' === $ref['snapshot']['captured_at'] ) {
			$ref['snapshot']['captured_at'] = gmdate( 'Y-m-d\TH:i:s\Z' );
		}

		return [ 'game_ref' => $ref ];
	}

	/**
	 * The facts of one public catalog record.
	 *
	 * @param array{catalog_post_id: int|string} $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_preview( array $input ) {
		$post = Games_Collector::readable_record( absint( $input['catalog_post_id'] ) );
		if ( null === $post ) {
			return self::not_found();
		}

		$bgg_id = self::record_bgg_id( $post );

		return [
			'post_id'     => $post->ID,
			'title'       => self::title( $post ),
			'provider'    => '' === $bgg_id ? '' : 'bgg',
			'provider_id' => $bgg_id,
			'min_players' => (int) get_post_meta( $post->ID, '_gc_min_players', true ),
			'max_players' => (int) get_post_meta( $post->ID, '_gc_max_players', true ),
			'age'         => (int) get_post_meta( $post->ID, '_gc_age', true ),
			'time'        => sanitize_text_field( (string) get_post_meta( $post->ID, '_gc_time', true ) ),
		];
	}

	/**
	 * Create a draft catalog record through the writer.
	 *
	 * On a `match` the writer writes nothing and returns the existing
	 * record; the caller offers "link" first and "new_copy" second (D4).
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array{status: string, post_id: int, choices: string[]}|WP_Error
	 */
	public function execute_create_draft( array $input ) {
		$source = $input['source'] ?? null;
		if ( is_int( $source ) || ( is_string( $source ) && ctype_digit( $source ) ) ) {
			$source_id = (int) $source;
			if ( $source_id < 1 || ! current_user_can( 'edit_post', $source_id ) ) {
				return new WP_Error( 'pkiw_catalog_source_forbidden', __( 'You can\'t edit that source post.', 'post-kinds-for-indieweb-in-block-themes' ), [ 'status' => 403 ] );
			}
		}

		$request = [
			'source'   => $source,
			'game_ref' => $input['game_ref'] ?? [],
			'facts'    => is_array( $input['facts'] ?? null ) ? $input['facts'] : [],
			'new_copy' => true === ( $input['new_copy'] ?? false ),
		];
		if ( isset( $input['title'] ) ) {
			$request['title'] = (string) $input['title'];
		}

		$result = Games_Collector_Writer::create_draft( $request );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return [
			'status'  => $result['status'],
			'post_id' => $result['post_id'],
			'choices' => 'match' === $result['status'] ? [ 'link', 'new_copy' ] : [ 'link' ],
		];
	}

	/**
	 * Public catalog records whose `_gc_bgg_id` is the ID's.
	 *
	 * @param array{provider: string, type: string, id: string} $id Normalized ID.
	 * @return array<int, array{plugin: string, post_id: int, title: string}>
	 */
	private static function records_for( array $id ): array {
		if ( 'bgg' !== $id['provider'] || ! in_array( $id['type'], self::BGG_TYPES, true ) || ! post_type_exists( Games_Collector::POST_TYPE ) ) {
			return [];
		}

		$query = new WP_Query(
			[
				'post_type'           => Games_Collector::POST_TYPE,
				'post_status'         => 'publish',
				'has_password'        => false,
				'perm'                => 'readable',
				'meta_key'            => '_gc_bgg_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Games Collector stores the BGG ID here.
				'meta_value'          => $id['id'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Games Collector stores the BGG ID here.
				'orderby'             => 'ID',
				'order'               => 'ASC',
				'posts_per_page'      => Games_Collector::MAX_RESULTS,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			]
		);

		$rows = [];
		foreach ( array_filter( $query->posts, [ Games_Collector::class, 'is_readable_record' ] ) as $post ) {
			$rows[] = [
				'plugin'  => Game_Ref::CATALOG_PLUGIN,
				'post_id' => $post->ID,
				'title'   => self::title( $post ),
			];
		}

		return $rows;
	}

	/**
	 * A record's `_gc_bgg_id` as digits, or ''.
	 *
	 * @param WP_Post $post Catalog record.
	 * @return string
	 */
	private static function record_bgg_id( WP_Post $post ): string {
		$bgg_id = trim( (string) get_post_meta( $post->ID, '_gc_bgg_id', true ) );

		return ctype_digit( $bgg_id ) && (int) $bgg_id > 0 ? (string) (int) $bgg_id : '';
	}

	/**
	 * The first BGG board game or expansion ID in a sanitized ref, or ''.
	 *
	 * @param array<string, mixed> $ref Sanitized game_ref.
	 * @return string
	 */
	private static function ref_bgg_id( array $ref ): string {
		foreach ( $ref['ids'] as $id ) {
			if ( 'bgg' === $id['provider'] && in_array( $id['type'], self::BGG_TYPES, true ) ) {
				return (string) (int) $id['id'];
			}
		}

		return '';
	}

	/**
	 * A record's plain-text title.
	 *
	 * @param WP_Post $post Catalog record.
	 * @return string
	 */
	private static function title( WP_Post $post ): string {
		return html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
	}

	/** One answer for a missing record and an unreadable one. */
	private static function not_found(): WP_Error {
		return new WP_Error( 'game_not_found', __( 'Game not found.', 'post-kinds-for-indieweb-in-block-themes' ), [ 'status' => 404 ] );
	}

	/**
	 * One normalized game ID.
	 *
	 * @return array<string, mixed>
	 */
	private static function id_schema(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'provider' => [ 'type' => 'string' ],
				'type'     => [ 'type' => 'string' ],
				'id'       => [ 'type' => 'string' ],
			],
		];
	}

	/**
	 * One search result, as Games_Collector::search() returns it.
	 *
	 * @return array<string, mixed>
	 */
	private static function search_row_schema(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'id'          => [ 'type' => 'integer' ],
				'title'       => [ 'type' => 'string' ],
				'year'        => [ 'type' => 'string' ],
				'type'        => [ 'type' => 'string' ],
				'source'      => [ 'type' => 'string' ],
				'provider'    => [ 'type' => 'string' ],
				'provider_id' => [ 'type' => 'string' ],
				'catalog'     => [
					'type'       => 'object',
					'properties' => [
						'plugin'  => [ 'type' => 'string' ],
						'post_id' => [ 'type' => 'integer' ],
					],
				],
			],
		];
	}
}
