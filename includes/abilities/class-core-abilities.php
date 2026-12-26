<?php
/**
 * Core Abilities Provider for Post Kinds for IndieWeb in Block Themes
 *
 * Registers 7 abilities for managing post kinds via the Abilities API.
 *
 * @package PKIW
 * @since   1.1.0
 */

declare(strict_types=1);

namespace PKIW\Abilities;

use PKIW\Abilities_Manager;
use PKIW\Meta_Fields;
use PKIW\Taxonomy;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core Abilities provider.
 *
 * Provides abilities for listing kinds, listing kind fields,
 * creating posts, setting/getting kinds, and managing post meta.
 *
 * @since 1.1.0
 */
final class Core_Abilities {

	/**
	 * Singleton instance.
	 *
	 * @var Core_Abilities|null
	 */
	private static ?Core_Abilities $instance = null;

	/**
	 * Taxonomy instance.
	 *
	 * @var Taxonomy
	 */
	private Taxonomy $taxonomy;

	/**
	 * Meta Fields instance.
	 *
	 * @var Meta_Fields
	 */
	private Meta_Fields $meta_fields;

	/**
	 * Kind-to-field-prefix mapping.
	 *
	 * @var array<string, array<string>>
	 */
	private const KIND_FIELD_MAP = [
		'note'         => [],
		'article'      => [],
		'photo'        => [],
		'video'        => [],
		'reply'        => [ 'cite_' ],
		'like'         => [ 'cite_' ],
		'repost'       => [ 'cite_' ],
		'bookmark'     => [ 'cite_', 'bookmark_' ],
		'rsvp'         => [ 'cite_', 'rsvp_' ],
		'tag'          => [ 'cite_' ],
		'presentation' => [ 'presentation_' ],
		'checkin'      => [ 'checkin_', 'geo_' ],
		'listen'       => [ 'listen_' ],
		'watch'        => [ 'watch_' ],
		'read'         => [ 'read_' ],
		'event'        => [ 'event_' ],
		'review'       => [ 'review_', 'cite_' ],
		'favorite'     => [ 'favorite_' ],
		'issue'        => [ 'cite_', 'issue_' ],
		'jam'          => [ 'jam_' ],
		'wish'         => [ 'wish_' ],
		'mood'         => [ 'mood_' ],
		'acquisition'  => [ 'acquisition_' ],
		'drink'        => [ 'drink_' ],
		'eat'          => [ 'eat_' ],
		'recipe'       => [ 'recipe_' ],
		'play'         => [ 'play_' ],
	];

	/**
	 * Get singleton instance.
	 *
	 * @since 1.1.0
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Reset singleton for testing.
	 *
	 * @internal Only for use in tests.
	 */
	public static function reset(): void {
		self::$instance = null;
	}

	/**
	 * Constructor.
	 *
	 * @since 1.1.0
	 */
	private function __construct() {
		$this->taxonomy    = new Taxonomy();
		$this->meta_fields = new Meta_Fields();
	}

	/**
	 * Register all 7 core abilities.
	 *
	 * @since 1.1.0
	 */
	public function register(): void {
		$this->register_list_kinds();
		$this->register_list_kind_fields();
		$this->register_create_post();
		$this->register_set_kind();
		$this->register_get_kind();
		$this->register_update_post_meta();
		$this->register_get_post_meta();
	}

	/**
	 * Register the list_kinds ability.
	 */
	private function register_list_kinds(): void {
		wp_register_ability(
			'post-kinds/list-kinds',
			[
				'label'               => __( 'List Kinds', 'post-kinds-for-indieweb-in-block-themes' ),
				'description'         => __( 'Lists all available post kinds with slugs, labels, and descriptions.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'            => Abilities_Manager::CATEGORY_SLUG,
				'input_schema'        => [
					'type'       => 'object',
					'properties' => new \stdClass(),
					'default'    => [],
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'kinds' => [
							'type'  => 'array',
							'items' => [
								'type'       => 'object',
								'properties' => [
									'slug'        => [ 'type' => 'string' ],
									'label'       => [ 'type' => 'string' ],
									'description' => [ 'type' => 'string' ],
								],
							],
						],
						'total' => [ 'type' => 'integer' ],
					],
				],
				'execute_callback'    => [ $this, 'execute_list_kinds' ],
				'permission_callback' => function () {
					return current_user_can( 'read' );
				},
				'meta'                => [
					'show_in_rest' => true,
					'annotations'  => [
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
						'open_world'  => false,
					],
				],
			]
		);
	}

	/**
	 * Register the list_kind_fields ability.
	 */
	private function register_list_kind_fields(): void {
		wp_register_ability(
			'post-kinds/list-kind-fields',
			[
				'label'               => __( 'List Kind Fields', 'post-kinds-for-indieweb-in-block-themes' ),
				'description'         => __( 'Lists meta fields available for a specific kind.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'            => Abilities_Manager::CATEGORY_SLUG,
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'kind' => [
							'type'        => 'string',
							'description' => __( 'Kind slug to get fields for.', 'post-kinds-for-indieweb-in-block-themes' ),
						],
					],
					'required'   => [ 'kind' ],
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'fields' => [
							'type'  => 'array',
							'items' => [
								'type'       => 'object',
								'properties' => [
									'key'         => [ 'type' => 'string' ],
									'type'        => [ 'type' => 'string' ],
									'description' => [ 'type' => 'string' ],
								],
							],
						],
					],
				],
				'execute_callback'    => [ $this, 'execute_list_kind_fields' ],
				'permission_callback' => function () {
					return current_user_can( 'read' );
				},
				'meta'                => [
					'show_in_rest' => true,
					'annotations'  => [
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
						'open_world'  => false,
					],
				],
			]
		);
	}

	/**
	 * Register the create_post ability.
	 */
	private function register_create_post(): void {
		wp_register_ability(
			'post-kinds/create-post',
			[
				'label'               => __( 'Create Post', 'post-kinds-for-indieweb-in-block-themes' ),
				'description'         => __( 'Creates a post with a kind and optional meta fields.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'            => Abilities_Manager::CATEGORY_SLUG,
				'input_schema'        => [
					'type'                 => 'object',
					'properties'           => [
						'kind'    => [
							'type'        => 'string',
							'description' => __( 'Kind slug for the post.', 'post-kinds-for-indieweb-in-block-themes' ),
						],
						'title'   => [
							'type'        => 'string',
							'description' => __( 'Post title.', 'post-kinds-for-indieweb-in-block-themes' ),
						],
						'content' => [
							'type'        => 'string',
							'description' => __( 'Post content.', 'post-kinds-for-indieweb-in-block-themes' ),
						],
						'status'  => [
							'type'        => 'string',
							'description' => __( 'Post status: draft, publish, or private.', 'post-kinds-for-indieweb-in-block-themes' ),
							'default'     => 'draft',
							'enum'        => [ 'draft', 'publish', 'private' ],
						],
					],
					'required'             => [ 'kind' ],
					// Kind-specific fields (e.g. listen_track) arrive as
					// additional properties; each one must still be a
					// scalar so a caller cannot smuggle an array/object
					// into post meta.
					'additionalProperties' => [
						'type' => [ 'string', 'number', 'integer', 'boolean' ],
					],
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'post_id'  => [ 'type' => 'integer' ],
						'edit_url' => [ 'type' => 'string' ],
						'view_url' => [ 'type' => 'string' ],
					],
				],
				'execute_callback'    => [ $this, 'execute_create_post' ],
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'meta'                => [
					'show_in_rest' => true,
					// Saving a post can fetch artwork and book details, and publishing
					// can send Webmentions and ATmosphere records.
					'annotations'  => [ 'open_world' => true ],
				],
			]
		);
	}

	/**
	 * Register the set_kind ability.
	 */
	private function register_set_kind(): void {
		wp_register_ability(
			'post-kinds/set-kind',
			[
				'label'               => __( 'Set Kind', 'post-kinds-for-indieweb-in-block-themes' ),
				'description'         => __( 'Sets the kind on an existing post.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'            => Abilities_Manager::CATEGORY_SLUG,
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'post_id' => [
							'type'        => 'integer',
							'description' => __( 'Post ID.', 'post-kinds-for-indieweb-in-block-themes' ),
						],
						'kind'    => [
							'type'        => 'string',
							'description' => __( 'Kind slug to assign.', 'post-kinds-for-indieweb-in-block-themes' ),
						],
					],
					'required'   => [ 'post_id', 'kind' ],
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'success' => [ 'type' => 'boolean' ],
						'post_id' => [ 'type' => 'integer' ],
						'kind'    => [ 'type' => 'string' ],
					],
				],
				'execute_callback'    => [ $this, 'execute_set_kind' ],
				'permission_callback' => function ( $input ) {
					return current_user_can( 'edit_post', (int) ( $input['post_id'] ?? 0 ) );
				},
				'meta'                => [
					'show_in_rest' => true,
					// Changing a kind can clear this site's own page cache on Pantheon.
					// That cache serves the same pages, so it isn't the outside world.
					'annotations'  => [ 'open_world' => false ],
				],
			]
		);
	}

	/**
	 * Register the get_kind ability.
	 */
	private function register_get_kind(): void {
		wp_register_ability(
			'post-kinds/get-kind',
			[
				'label'               => __( 'Get Kind', 'post-kinds-for-indieweb-in-block-themes' ),
				'description'         => __( 'Gets the kind assigned to a post.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'            => Abilities_Manager::CATEGORY_SLUG,
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'post_id' => [
							'type'        => 'integer',
							'description' => __( 'Post ID.', 'post-kinds-for-indieweb-in-block-themes' ),
						],
					],
					'required'   => [ 'post_id' ],
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'kind_slug'        => [ 'type' => 'string' ],
						'kind_label'       => [ 'type' => 'string' ],
						'kind_description' => [ 'type' => 'string' ],
					],
				],
				'execute_callback'    => [ $this, 'execute_get_kind' ],
				'permission_callback' => function ( $input ) {
					$post_id = (int) ( $input['post_id'] ?? 0 );
					return $post_id > 0 && ! \PKIW\Public_Eligibility::hides( $post_id ) && current_user_can( 'read_post', $post_id );
				},
				'meta'                => [
					'show_in_rest' => true,
					'annotations'  => [
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
						'open_world'  => false,
					],
				],
			]
		);
	}

	/**
	 * Register the update_post_meta ability.
	 */
	private function register_update_post_meta(): void {
		wp_register_ability(
			'post-kinds/update-post-meta',
			[
				'label'               => __( 'Update Post Meta', 'post-kinds-for-indieweb-in-block-themes' ),
				'description'         => __( 'Updates a single meta field on a post.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'            => Abilities_Manager::CATEGORY_SLUG,
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'post_id'    => [
							'type'        => 'integer',
							'description' => __( 'Post ID.', 'post-kinds-for-indieweb-in-block-themes' ),
						],
						'meta_key'   => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
							'type'        => 'string',
							'description' => __( 'Meta field key without the _pkiw_ prefix.', 'post-kinds-for-indieweb-in-block-themes' ),
						],
						'meta_value' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
							'type'        => [ 'string', 'number', 'integer', 'boolean' ],
							'description' => __( 'Value to set.', 'post-kinds-for-indieweb-in-block-themes' ),
						],
					],
					'required'   => [ 'post_id', 'meta_key', 'meta_value' ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'success'  => [ 'type' => 'boolean' ],
						'post_id'  => [ 'type' => 'integer' ],
						'meta_key' => [ 'type' => 'string' ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					],
				],
				'execute_callback'    => [ $this, 'execute_update_post_meta' ],
				'permission_callback' => function ( $input ) {
					return current_user_can( 'edit_post', (int) ( $input['post_id'] ?? 0 ) );
				},
				'meta'                => [
					'show_in_rest' => true,
					// A location or health privacy change on a post shared through
					// ATmosphere queues an update to its remote record.
					'annotations'  => [ 'open_world' => true ],
				],
			]
		);
	}

	/**
	 * Register the get_post_meta ability.
	 */
	private function register_get_post_meta(): void {
		wp_register_ability(
			'post-kinds/get-post-meta',
			[
				'label'               => __( 'Get Post Meta', 'post-kinds-for-indieweb-in-block-themes' ),
				'description'         => __( 'Gets meta fields from a post.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'            => Abilities_Manager::CATEGORY_SLUG,
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'post_id'   => [
							'type'        => 'integer',
							'description' => __( 'Post ID.', 'post-kinds-for-indieweb-in-block-themes' ),
						],
						'meta_keys' => [
							'type'        => 'array',
							'items'       => [ 'type' => 'string' ],
							'description' => __( 'Meta field keys without the _pkiw_ prefix. If omitted, returns all postkind meta.', 'post-kinds-for-indieweb-in-block-themes' ),
						],
					],
					'required'   => [ 'post_id' ],
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'post_id' => [ 'type' => 'integer' ],
						'meta'    => [ 'type' => 'object' ],
					],
				],
				'execute_callback'    => [ $this, 'execute_get_post_meta' ],
				'permission_callback' => function ( $input ) {
					$post_id = (int) ( $input['post_id'] ?? 0 );
					return $post_id > 0 && ! \PKIW\Public_Eligibility::hides( $post_id ) && current_user_can( 'read_post', $post_id );
				},
				'meta'                => [
					'show_in_rest' => true,
					'annotations'  => [
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
						'open_world'  => false,
					],
				],
			]
		);
	}

	/**
	 * Execute: list all kinds.
	 *
	 * @param array $args Input arguments (unused).
	 * @return array Result with 'kinds' array.
	 */
	public function execute_list_kinds( array $args ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$default_kinds = $this->taxonomy->get_default_kinds();
		$kinds         = [];

		foreach ( $default_kinds as $slug => $kind_data ) {
			$kinds[] = [
				'slug'        => $slug,
				'label'       => $kind_data['name'],
				'description' => $kind_data['description'],
			];
		}

		return [
			'kinds' => $kinds,
			'total' => count( $kinds ),
		];
	}

	/**
	 * Execute: list fields for a kind.
	 *
	 * @param array $args Input arguments with 'kind' key.
	 * @return array|\WP_Error Result with 'fields' array or error.
	 */
	public function execute_list_kind_fields( array $args ): array|\WP_Error {
		$kind = $args['kind'] ?? '';

		if ( ! isset( self::KIND_FIELD_MAP[ $kind ] ) ) {
			return new \WP_Error(
				'invalid_kind',
				sprintf(
					/* translators: %s: kind slug */
					__( 'Unknown kind: %s', 'post-kinds-for-indieweb-in-block-themes' ),
					$kind
				)
			);
		}

		$prefixes   = self::KIND_FIELD_MAP[ $kind ];
		$all_fields = $this->meta_fields->get_fields();
		$fields     = [];

		foreach ( $all_fields as $key => $field ) {
			foreach ( $prefixes as $prefix ) {
				if ( str_starts_with( $key, $prefix ) ) {
					$fields[] = [
						'key'         => $key,
						'type'        => $field['type'],
						'description' => $field['description'],
					];
					break;
				}
			}
		}

		return [ 'fields' => $fields ];
	}

	/**
	 * Execute: create a post with kind and meta.
	 *
	 * @param array $args Input arguments.
	 * @return array|\WP_Error Result with post_id, edit_url, view_url or error.
	 */
	public function execute_create_post( array $args ): array|\WP_Error {
		$kind    = $args['kind'] ?? '';
		$title   = $args['title'] ?? '';
		$content = $args['content'] ?? '';
		$status  = $args['status'] ?? 'draft';

		if ( ! isset( self::KIND_FIELD_MAP[ $kind ] ) ) {
			return new \WP_Error(
				'invalid_kind',
				sprintf( 'Unknown kind: %s', $kind )
			);
		}

		if ( ! in_array( $status, [ 'draft', 'publish', 'private' ], true ) ) {
			$status = 'draft';
		}

		// Publishing (or creating private posts) requires more than edit_posts.
		if ( 'draft' !== $status && ! current_user_can( 'publish_posts' ) ) {
			$status = 'draft';
		}

		$post_id = wp_insert_post(
			[
				'post_title'   => sanitize_text_field( $title ),
				'post_content' => wp_kses_post( $content ),
				'post_status'  => $status,
				'post_type'    => 'post',
			],
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// Set the kind taxonomy term.
		wp_set_post_terms( $post_id, [ $kind ], Taxonomy::TAXONOMY );

		// Set meta fields from remaining args, restricted to this plugin's
		// own registered field keys. sanitize_key() first so a caller
		// can't dodge is_valid_field() with an unnormalized key, then
		// require the value to be scalar — this keeps a caller from
		// writing an internal bookkeeping key the sync classes trust
		// (e.g. `imported_from`, read by was_imported_from_service()) or
		// an array/object value into a _pkiw_* field other code expects
		// to be a plain string.
		$reserved_keys = [ 'kind', 'title', 'content', 'status' ];
		foreach ( $args as $key => $value ) {
			if ( in_array( $key, $reserved_keys, true ) ) {
				continue;
			}
			$key = sanitize_key( (string) $key );
			if ( '' === $key || ! $this->meta_fields->is_valid_field( $key ) || ! is_scalar( $value ) ) {
				continue;
			}
			update_post_meta( $post_id, Meta_Fields::PREFIX . $key, $value );
		}

		$edit_url = get_edit_post_link( $post_id, 'raw' );
		$view_url = get_permalink( $post_id );

		return [
			'post_id'  => $post_id,
			'edit_url' => $edit_url ? $edit_url : '',
			'view_url' => $view_url ? $view_url : '',
		];
	}

	/**
	 * Execute: set kind on an existing post.
	 *
	 * @param array $args Input arguments with 'post_id' and 'kind'.
	 * @return array|\WP_Error Result or error.
	 */
	public function execute_set_kind( array $args ): array|\WP_Error {
		$post_id = (int) ( $args['post_id'] ?? 0 );
		$kind    = $args['kind'] ?? '';

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error(
				'invalid_post',
				__( 'Post not found.', 'post-kinds-for-indieweb-in-block-themes' )
			);
		}

		$result = wp_set_post_terms( $post_id, [ $kind ], Taxonomy::TAXONOMY );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return [
			'success' => true,
			'post_id' => $post_id,
			'kind'    => $kind,
		];
	}

	/**
	 * Execute: get kind from a post.
	 *
	 * @param array $args Input arguments with 'post_id'.
	 * @return array|\WP_Error Result with kind info or error.
	 */
	public function execute_get_kind( array $args ): array|\WP_Error {
		$post_id = (int) ( $args['post_id'] ?? 0 );

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error(
				'invalid_post',
				__( 'Post not found.', 'post-kinds-for-indieweb-in-block-themes' )
			);
		}
		if ( \PKIW\Public_Eligibility::hides( $post ) ) {
			return new \WP_Error( 'invalid_post', __( 'Post not found.', 'post-kinds-for-indieweb-in-block-themes' ) );
		}

		$terms = wp_get_post_terms( $post_id, Taxonomy::TAXONOMY );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			// Default to 'note'.
			$default_kinds = $this->taxonomy->get_default_kinds();
			return [
				'kind_slug'        => 'note',
				'kind_label'       => $default_kinds['note']['name'] ?? 'Note',
				'kind_description' => $default_kinds['note']['description'] ?? '',
			];
		}

		$term = $terms[0];
		return [
			'kind_slug'        => $term->slug,
			'kind_label'       => $term->name,
			'kind_description' => $term->description,
		];
	}

	/**
	 * Execute: update a single meta field.
	 *
	 * @param array $args Input arguments with 'post_id', 'meta_key', 'meta_value'.
	 * @return array|\WP_Error Result or error.
	 */
	public function execute_update_post_meta( array $args ): array|\WP_Error {
		$post_id    = (int) ( $args['post_id'] ?? 0 );
		$meta_key   = $args['meta_key'] ?? '';
		$meta_value = $args['meta_value'] ?? '';

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error(
				'invalid_post',
				__( 'Post not found.', 'post-kinds-for-indieweb-in-block-themes' )
			);
		}

		// The ability's own permission_callback already checks this for a
		// request routed through the Abilities API; re-check here so a
		// direct call to this method (as a future caller might make) can't
		// skip it.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error(
				'forbidden',
				__( 'You do not have permission to edit this post.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 403 ]
			);
		}

		if ( ! is_scalar( $meta_value ) ) {
			return new \WP_Error(
				'invalid_meta_value',
				__( 'Meta value must be a string, number, or boolean.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 400 ]
			);
		}

		// Same allowlist create-post's meta loop uses: only this plugin's
		// own registered field keys may be written, so a caller can't set
		// an internal bookkeeping key (_pkiw_imported_from, read by
		// was_imported_from_service()/Query_Filter::is_imported_post()
		// to mean "this post came from an external import") or any other
		// unregistered key through this ability.
		$meta_key = sanitize_key( (string) $meta_key );
		if ( '' === $meta_key || ! $this->meta_fields->is_valid_field( $meta_key ) ) {
			return new \WP_Error(
				'invalid_meta_key',
				__( 'This is not a registered Post Kinds meta field.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 400 ]
			);
		}

		$full_key = Meta_Fields::PREFIX . $meta_key;
		update_post_meta( $post_id, $full_key, $meta_value );

		return [
			'success'  => true,
			'post_id'  => $post_id,
			'meta_key' => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		];
	}

	/**
	 * Execute: get meta fields from a post.
	 *
	 * @param array $args Input arguments with 'post_id' and optional 'meta_keys'.
	 * @return array|\WP_Error Result with meta values or error.
	 */
	public function execute_get_post_meta( array $args ): array|\WP_Error {
		$post_id   = (int) ( $args['post_id'] ?? 0 );
		$meta_keys = $args['meta_keys'] ?? [];

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error(
				'invalid_post',
				__( 'Post not found.', 'post-kinds-for-indieweb-in-block-themes' )
			);
		}
		if ( \PKIW\Public_Eligibility::hides( $post ) ) {
			return new \WP_Error( 'invalid_post', __( 'Post not found.', 'post-kinds-for-indieweb-in-block-themes' ) );
		}

		if ( Meta_Fields::hides_kind_meta( $post ) ) {
			return [
				'post_id' => $post_id,
				'meta'    => [],
			];
		}

		$meta = [];

		// Only this plugin's own registered fields are ever returned, in
		// both branches below — matching what REST exposes (registered
		// meta only) and closing the gap a bookkeeping key (imported_from)
		// or a legacy importer/sync key outside the registered field list
		// (e.g. the Swarm import's checkin_latitude/checkin_venue_id,
		// class-import-manager.php:1300-1304) would otherwise leak
		// through, keyed by name or via the full-meta scan.
		if ( ! empty( $meta_keys ) ) {
			// Return specific keys.
			foreach ( $meta_keys as $key ) {
				$key = sanitize_key( (string) $key );
				if ( '' === $key || ! $this->meta_fields->is_valid_field( $key ) ) {
					continue;
				}
				$meta[ $key ] = get_post_meta( $post_id, Meta_Fields::PREFIX . $key, true );
			}
		} else {
			// Return all _pkiw_ prefixed meta.
			$all_meta = get_post_meta( $post_id );
			foreach ( $all_meta as $full_key => $values ) {
				if ( ! str_starts_with( $full_key, Meta_Fields::PREFIX ) ) {
					continue;
				}
				$short_key = substr( $full_key, strlen( Meta_Fields::PREFIX ) );
				if ( ! $this->meta_fields->is_valid_field( $short_key ) ) {
					continue;
				}
				$meta[ $short_key ] = $values[0] ?? '';
			}
		}

		// R-03 parity: apply the same per-post location-visibility tiers
		// REST responses apply (Meta_Fields::redact_location_meta), so a
		// requester who cannot edit the post never receives precise
		// location fields the post's privacy setting hides. A user with
		// edit_post keeps the full set only in an editing context (an
		// admin screen, or a REST request with context=edit), because
		// get_visible_location_fields() decides that. The abilities run
		// route has no context=edit, so an MCP or REST caller gets the
		// visitor's answer.
		$prefixed = [];
		foreach ( $meta as $short_key => $value ) {
			$prefixed[ Meta_Fields::PREFIX . $short_key ] = $value;
		}
		$prefixed = Meta_Fields::redact_location_array( $prefixed, $post_id );
		$prefixed = Meta_Fields::redact_cost_array( $prefixed, $post_id );
		foreach ( $prefixed as $full_key => $value ) {
			$meta[ substr( $full_key, strlen( Meta_Fields::PREFIX ) ) ] = $value;
		}

		return [
			'post_id' => $post_id,
			'meta'    => $meta,
		];
	}
}
