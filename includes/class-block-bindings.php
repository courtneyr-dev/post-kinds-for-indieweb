<?php
/**
 * Block Bindings Source Registration
 *
 * Registers the custom Block Bindings source for connecting core blocks to post kind metadata.
 *
 * @package PKIW
 * @since   1.0.0
 */

declare(strict_types=1);

namespace PKIW;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block Bindings registration class.
 *
 * Registers the 'post-kinds-indieweb/kind-meta' binding source that allows
 * core blocks to display dynamic content from post kind metadata.
 *
 * @since 1.0.0
 */
class Block_Bindings {

	/**
	 * Binding source name.
	 *
	 * @var string
	 */
	public const SOURCE_NAME = 'post-kinds-indieweb/kind-meta';

	/**
	 * Script handle of the editor half of the source.
	 *
	 * @var string
	 */
	public const EDITOR_HANDLE = 'post-kinds-indieweb-bindings';

	/**
	 * REST field listing summary and legacy-compatible Watch fields a post has stored.
	 *
	 * @var string
	 */
	public const STORED_FIELDS = 'pkiw_stored_kind_fields';

	/**
	 * REST request field naming the meta keys the editor left
	 * untouched, so a save drops only those defaults.
	 *
	 * @var string
	 */
	public const UNTOUCHED_STATUS_KEYS = 'pkiw_untouched_status_keys';

	/**
	 * Current Watch fields with values stored under an older key.
	 *
	 * @var array<string, string>
	 */
	private const LEGACY_WATCH_FIELDS = [
		'watch_media_type' => 'watch_type',
		'watch_show_title' => 'watch_show',
		'watch_imdb_id'    => 'watch_imdb',
		'watch_tmdb_id'    => 'watch_tmdb',
	];

	/**
	 * Fields the editor's field picker offers, in picker order.
	 *
	 * Key => the kind the field belongs to and the status format whose
	 * labels the editor needs ('' for a plain value). Only public Read and
	 * Watch facts: no location field, nothing the location tiers govern.
	 * A List Item bound to kind meta resolves only these keys, only on a
	 * post of the field's kind (or with no kind), and only from a stored
	 * value: a registered meta default (read_status 'reading', watch_status
	 * 'to-watch') would otherwise print on every post in a Query Loop.
	 * Other block types keep the full registry and its older behavior.
	 *
	 * @var array<string, array{kind: string, format: string}>
	 */
	public const LIST_FIELDS = [
		'read_title'   => [
			'kind'   => 'read',
			'format' => '',
		],
		'read_author'  => [
			'kind'   => 'read',
			'format' => '',
		],
		'read_status'  => [
			'kind'   => 'read',
			'format' => 'read_status',
		],
		'watch_title'  => [
			'kind'   => 'watch',
			'format' => '',
		],
		'watch_year'   => [
			'kind'   => 'watch',
			'format' => '',
		],
		'watch_status' => [
			'kind'   => 'watch',
			'format' => 'watch_status',
		],
	];

	/**
	 * Meta fields instance.
	 *
	 * @var Meta_Fields|null
	 */
	private ?Meta_Fields $meta_fields = null;

	/**
	 * Binding key to meta key mapping.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $bindings = [];

	/**
	 * Constructor.
	 *
	 * Sets up binding definitions and hooks.
	 */
	public function __construct() {
		$this->define_bindings();
		$this->register_hooks();
	}

	/**
	 * Define all available bindings.
	 *
	 * Maps human-readable binding keys to meta keys and labels.
	 *
	 * @return void
	 */
	private function define_bindings(): void {
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Array keys named 'meta_key' for config, not query args.
		$this->bindings = [
			// Citation bindings.
			'cite_name'              => [
				'label'    => __( 'Citation Title', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'cite_name',
				'type'     => 'string',
			],
			'cite_url'               => [
				'label'    => __( 'Citation URL', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'cite_url',
				'type'     => 'url',
			],
			'cite_author'            => [
				'label'    => __( 'Citation Author', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'cite_author',
				'type'     => 'string',
			],
			'cite_author_url'        => [
				'label'    => __( 'Citation Author URL', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'cite_author_url',
				'type'     => 'url',
			],
			'cite_photo'             => [
				'label'    => __( 'Citation Image', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'cite_photo',
				'type'     => 'url',
			],
			'cite_summary'           => [
				'label'    => __( 'Citation Summary', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'cite_summary',
				'type'     => 'string',
			],
			'cite_published'         => [
				'label'    => __( 'Citation Date', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'cite_published',
				'type'     => 'date',
			],

			// RSVP bindings.
			'rsvp_status'            => [
				'label'    => __( 'RSVP Status', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'rsvp_status',
				'type'     => 'string',
				'format'   => 'rsvp',
			],

			// Check-in bindings.
			'checkin_name'           => [
				'label'    => __( 'Venue Name', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'checkin_name',
				'type'     => 'string',
			],
			'checkin_url'            => [
				'label'    => __( 'Venue URL', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'checkin_url',
				'type'     => 'url',
			],
			'checkin_address'        => [
				'label'    => __( 'Venue Address', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'checkin_address',
				'type'     => 'string',
			],
			'checkin_full_address'   => [
				'label'    => __( 'Full Address', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'full_address',
			],
			'geo_coordinates'        => [
				'label'    => __( 'Coordinates', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'coordinates',
			],

			// Listen bindings.
			'listen_track'           => [
				'label'    => __( 'Track Name', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'listen_track',
				'type'     => 'string',
			],
			'listen_artist'          => [
				'label'    => __( 'Artist', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'listen_artist',
				'type'     => 'string',
			],
			'listen_album'           => [
				'label'    => __( 'Album', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'listen_album',
				'type'     => 'string',
			],
			'listen_cover'           => [
				'label'    => __( 'Album Art', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'listen_cover',
				'type'     => 'url',
			],
			'listen_display'         => [
				'label'    => __( 'Track by Artist', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'listen_display',
			],

			// Watch bindings.
			'watch_title'            => [
				'label'    => __( 'Title', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'watch_title',
				'type'     => 'string',
			],
			'watch_year'             => [
				'label'    => __( 'Year', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'watch_year',
				'type'     => 'string',
			],
			'watch_poster'           => [
				'label'    => __( 'Poster', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'watch_poster',
				'type'     => 'url',
			],
			'watch_status'           => [
				'label'    => __( 'Watch Status', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'watch_status',
				'type'     => 'string',
				'format'   => 'watch_status',
			],
			'watch_display'          => [
				'label'    => __( 'Title (Year)', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'watch_display',
			],
			'watch_director'         => [
				'label'    => __( 'Director', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'watch_director',
				'type'     => 'string',
			],
			'watch_media_type'       => [
				'label'    => __( 'Media Type', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'watch_media_type',
				'type'     => 'string',
				'format'   => 'watch_media_type',
			],
			'watch_show_title'       => [
				'label'    => __( 'Show Title', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'watch_show_title',
				'type'     => 'string',
			],
			'watch_season'           => [
				'label'    => __( 'Season', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'watch_season',
				'type'     => 'string',
			],
			'watch_episode'          => [
				'label'    => __( 'Episode', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'watch_episode',
				'type'     => 'string',
			],
			'watch_episode_title'    => [
				'label'    => __( 'Episode Title', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'watch_episode_title',
				'type'     => 'string',
			],
			'watch_is_rewatch'       => [
				'label'    => __( 'Rewatch', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'watch_is_rewatch',
			],
			'watch_watched_at'       => [
				'label'    => __( 'Watched At', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'watch_watched_at',
			],
			'watch_service_label'    => [
				'label'    => __( 'Watch Service', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'watch_service_label',
			],
			'watch_imdb_id'          => [
				'label'    => __( 'IMDb ID', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'watch_imdb_id',
				'type'     => 'string',
			],
			'watch_tmdb_id'          => [
				'label'    => __( 'TMDB ID', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'watch_tmdb_id',
				'type'     => 'string',
			],
			'watch_imdb_url'         => [
				'label'    => __( 'IMDb Link', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'watch_imdb_url',
			],
			'watch_tmdb_url'         => [
				'label'    => __( 'TMDB Link', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'watch_tmdb_url',
			],
			'watch_facts'            => [
				'label'    => __( 'Year, Type and Director', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'watch_facts',
			],
			'watch_stars'            => [
				'label'    => __( 'Watch Stars', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'watch_stars',
			],

			// Read bindings.
			'read_title'             => [
				'label'    => __( 'Book Title', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'read_title',
				'type'     => 'string',
			],
			'read_author'            => [
				'label'    => __( 'Book Author', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'read_author',
				'type'     => 'string',
			],
			'read_cover'             => [
				'label'    => __( 'Book Cover', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'read_cover',
				'type'     => 'url',
			],
			'read_isbn'              => [
				'label'    => __( 'ISBN', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'read_isbn',
				'type'     => 'string',
			],
			'read_status'            => [
				'label'    => __( 'Reading Status', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'read_status',
				'type'     => 'string',
				'format'   => 'read_status',
			],
			'read_progress_display'  => [
				'label'    => __( 'Reading Progress', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'read_progress',
			],

			// Event bindings.
			'event_start'            => [
				'label'    => __( 'Start Date/Time', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'event_start',
				'type'     => 'date',
			],
			'event_end'              => [
				'label'    => __( 'End Date/Time', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'event_end',
				'type'     => 'date',
			],
			'event_location'         => [
				'label'    => __( 'Event Location', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'event_location',
				'type'     => 'string',
			],
			'event_datetime_display' => [
				'label'    => __( 'Event Date/Time', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'event_datetime',
			],

			// Review bindings.
			'review_rating'          => [
				'label'    => __( 'Rating', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'review_rating',
				'type'     => 'number',
			],
			'review_rating_display'  => [
				'label'    => __( 'Rating Display', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'rating_display',
			],
			'review_stars'           => [
				'label'    => __( 'Star Rating', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'star_rating',
			],
			'review_item_name'       => [
				'label'    => __( 'Reviewed Item', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'review_item_name',
				'type'     => 'string',
			],
			'review_item_url'        => [
				'label'    => __( 'Reviewed Item URL', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => 'review_item_url',
				'type'     => 'url',
			],

			// Weather bindings: read-only, computed from the observation
			// Simple Location stored on the post (Integrations\Simple_Location_Weather).
			'weather_summary'        => [
				'label'    => __( 'Weather Summary', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'weather_summary',
			],
			'weather_condition'      => [
				'label'    => __( 'Weather Condition', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'weather_condition',
			],
			'weather_code'           => [
				'label'    => __( 'Weather Condition Code', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'weather_code',
			],
			'weather_temperature'    => [
				'label'    => __( 'Temperature', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'weather_temperature',
			],
			'weather_humidity'       => [
				'label'    => __( 'Humidity', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'weather_humidity',
			],
			'weather_pressure'       => [
				'label'    => __( 'Atmospheric Pressure', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'weather_pressure',
			],
			'weather_windspeed'      => [
				'label'    => __( 'Wind Speed', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'weather_windspeed',
			],
			'weather_winddegree'     => [
				'label'    => __( 'Wind Direction', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'weather_winddegree',
			],
			'weather_cloudiness'     => [
				'label'    => __( 'Cloudiness', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'weather_cloudiness',
			],
			'weather_rain'           => [
				'label'    => __( 'Rainfall', 'post-kinds-for-indieweb-in-block-themes' ),
				'meta_key' => null, // Computed field.
				'type'     => 'computed',
				'compute'  => 'weather_rain',
			],
		];
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key

		/**
		 * Filters the block binding definitions.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, array<string, string>> $bindings Binding definitions.
		 */
		$this->bindings = apply_filters( 'pkiw_block_bindings', $this->bindings );
	}

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	private function register_hooks(): void {
		add_action( 'init', [ $this, 'register_block_bindings_source' ] );
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_source' ] );
		add_action( 'rest_api_init', [ $this, 'register_stored_fields' ] );
		add_action( 'init', [ $this, 'register_status_save_filters' ], 20 );
		add_filter( 'render_block_core/list-item', [ $this, 'drop_empty_list_item' ], 10, 3 );
		add_filter( 'render_block_core/list', [ $this, 'drop_emptied_list' ], 10, 2 );
	}

	/**
	 * Whether this core lets a List Item bind its content (WordPress 7.1+).
	 *
	 * @return bool
	 */
	public static function list_items_bindable(): bool {
		return function_exists( 'get_block_bindings_supported_attributes' )
			&& in_array( 'content', get_block_bindings_supported_attributes( 'core/list-item' ), true );
	}

	/**
	 * The fields the editor's field picker offers.
	 *
	 * @return array<int, array{key: string, label: string, kind: string, metaKey: string, labels: array<string, string>}>
	 */
	public static function get_editor_fields(): array {
		$labels = [
			'read_title'   => __( 'Book Title', 'post-kinds-for-indieweb-in-block-themes' ),
			'read_author'  => __( 'Book Author', 'post-kinds-for-indieweb-in-block-themes' ),
			'read_status'  => __( 'Reading Status', 'post-kinds-for-indieweb-in-block-themes' ),
			'watch_title'  => __( 'Watch Title', 'post-kinds-for-indieweb-in-block-themes' ),
			'watch_year'   => __( 'Watch Year', 'post-kinds-for-indieweb-in-block-themes' ),
			'watch_status' => __( 'Watch Status', 'post-kinds-for-indieweb-in-block-themes' ),
		];

		$fields = [];
		foreach ( self::LIST_FIELDS as $key => $field ) {
			$fields[] = [
				'key'     => $key,
				'label'   => $labels[ $key ],
				'kind'    => $field['kind'],
				'metaKey' => Meta_Fields::PREFIX . $key,
				'labels'  => '' === $field['format'] ? [] : self::format_labels( $field['format'] ),
			];
		}
		return $fields;
	}

	/**
	 * Load the editor half of the bindings source on every block editor.
	 *
	 * Its own small bundle, separate from the post-only panels, so the
	 * field picker and previews work in the Site Editor too.
	 *
	 * @return void
	 */
	public function enqueue_editor_source(): void {
		$asset_file = \PKIW_PATH . 'build/bindings.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;

		wp_enqueue_script( self::EDITOR_HANDLE, \PKIW_URL . 'build/bindings.js', $asset['dependencies'], $asset['version'], true );
		wp_add_inline_script(
			self::EDITOR_HANDLE,
			'window.pkiwKindMetaFields = ' . wp_json_encode( self::get_editor_fields(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';' .
			'window.pkiwLegacyWatchFields = ' . wp_json_encode( array_keys( self::LEGACY_WATCH_FIELDS ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}

	/**
	 * Tell the editor which summary fields a post has stored.
	 *
	 * REST fills an unset registered meta key with its default, so the
	 * editor can't otherwise tell a stored status from a default one.
	 *
	 * @return void
	 */
	public function register_stored_fields(): void {
		$taxonomy = get_taxonomy( Taxonomy::TAXONOMY );
		if ( ! $taxonomy ) {
			return;
		}
		register_rest_field(
			$taxonomy->object_type,
			self::STORED_FIELDS,
			[
				// Core prepares a delete response in edit context after
				// checking only delete_post, so the meta read checks edit_post.
				'get_callback' => static fn( array $post ): array => current_user_can( 'edit_post', (int) $post['id'] )
					? self::stored_list_fields( (int) $post['id'] )
					: [],
				'schema'       => [
					'description' => __( 'Kind fields with a stored value.', 'post-kinds-for-indieweb-in-block-themes' ),
					'type'        => 'array',
					'items'       => [ 'type' => 'string' ],
					'context'     => [ 'edit' ],
					'readonly'    => true,
				],
			]
		);
		// Write-only: core validates it against this schema on save, and
		// drop_untouched_default_statuses() reads it from the request.
		register_rest_field(
			$taxonomy->object_type,
			self::UNTOUCHED_STATUS_KEYS,
			[
				'schema' => [
					'description' => __( 'Meta keys the editor left untouched; a save can drop their defaults.', 'post-kinds-for-indieweb-in-block-themes' ),
					'type'        => 'array',
					'items'       => [
						'type' => 'string',
						'enum' => array_merge( self::status_meta_keys(), array_keys( self::legacy_watch_meta_keys() ) ),
					],
					'context'     => [ 'edit' ],
				],
			]
		);
	}

	/**
	 * Meta keys of the summary fields that hold a status.
	 *
	 * @return array<int, string>
	 */
	public static function status_meta_keys(): array {
		$keys = [];
		foreach ( self::LIST_FIELDS as $key => $field ) {
			if ( '' !== $field['format'] ) {
				$keys[] = Meta_Fields::PREFIX . $key;
			}
		}
		return $keys;
	}

	/**
	 * Map the prefixed Watch meta keys sent by REST to their legacy keys.
	 *
	 * @return array<string, string>
	 */
	private static function legacy_watch_meta_keys(): array {
		$keys = [];
		foreach ( self::LEGACY_WATCH_FIELDS as $current => $legacy ) {
			$keys[ Meta_Fields::PREFIX . $current ] = Meta_Fields::PREFIX . $legacy;
		}
		return $keys;
	}

	/**
	 * Filter REST saves of every kind post type for untouched meta defaults.
	 *
	 * Runs on init, after the kind taxonomy registers, so the filters exist
	 * before any REST route runs.
	 *
	 * @return void
	 */
	public function register_status_save_filters(): void {
		$taxonomy = get_taxonomy( Taxonomy::TAXONOMY );
		if ( ! $taxonomy ) {
			return;
		}
		foreach ( (array) $taxonomy->object_type as $post_type ) {
			add_filter(
				"rest_pre_insert_{$post_type}",
				fn( $prepared_post, \WP_REST_Request $request ) => $this->drop_untouched_default_statuses( $prepared_post, $request, $post_type ),
				10,
				2
			);
		}
	}

	/**
	 * Keep untouched defaults from hiding legacy Watch values or filling summary rows.
	 *
	 * Any meta edit makes the block editor send the whole meta object, and
	 * core stores a value equal to the registered default when no row
	 * exists. The editor names the fields the author neither stored nor
	 * chose in UNTOUCHED_STATUS_KEYS; a listed field still at its default
	 * on a post with no stored row is dropped before core writes meta. A
	 * request without the field, such as another REST client's explicit
	 * write, is stored as sent.
	 *
	 * @param \stdClass|\WP_Error $prepared_post Post about to be saved.
	 * @param \WP_REST_Request    $request       Save request.
	 * @param string              $post_type     Post type the route serves.
	 * @return \stdClass|\WP_Error
	 */
	public function drop_untouched_default_statuses( $prepared_post, \WP_REST_Request $request, string $post_type ) {
		$meta      = $request->get_param( 'meta' );
		$untouched = $request->get_param( self::UNTOUCHED_STATUS_KEYS );
		if ( ! is_array( $meta ) || ! is_array( $untouched ) || ! $prepared_post instanceof \stdClass ) {
			return $prepared_post;
		}

		$post_id      = (int) ( $prepared_post->ID ?? 0 );
		$registered   = get_registered_meta_keys( 'post', $post_type );
		$legacy_watch = self::legacy_watch_meta_keys();
		$guarded      = array_merge( self::status_meta_keys(), array_keys( $legacy_watch ) );
		foreach ( array_intersect( $guarded, $untouched ) as $meta_key ) {
			if ( ! array_key_exists( $meta_key, $meta ) || ! isset( $registered[ $meta_key ]['default'] ) ) {
				continue;
			}
			if ( isset( $legacy_watch[ $meta_key ] ) && ( ! $post_id || '' === (string) get_post_meta( $post_id, $legacy_watch[ $meta_key ], true ) ) ) {
				continue;
			}
			if ( $meta[ $meta_key ] === $registered[ $meta_key ]['default'] && ( ! $post_id || ! metadata_exists( 'post', $post_id, $meta_key ) ) ) {
				unset( $meta[ $meta_key ] );
			}
		}
		$request->set_param( 'meta', $meta );

		return $prepared_post;
	}

	/**
	 * Tracked field keys the post has a stored value for.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int, string>
	 */
	public static function stored_list_fields( int $post_id ): array {
		return array_values(
			array_filter(
				array_keys( self::LIST_FIELDS + self::LEGACY_WATCH_FIELDS ),
				static fn( string $key ): bool => metadata_exists( 'post', $post_id, Meta_Fields::PREFIX . $key )
			)
		);
	}

	/**
	 * Drop a List Item bound to kind meta when it has nothing to show.
	 *
	 * Reads the value core resolved for the row (after any
	 * block_bindings_source_value filter) and keeps a row that has a
	 * nested list, so only a row with neither text nor child output goes.
	 *
	 * @param string               $content  Rendered List Item.
	 * @param array<string, mixed> $block    Parsed block.
	 * @param \WP_Block|null       $instance Block instance.
	 * @return string
	 */
	public function drop_empty_list_item( string $content, array $block, $instance = null ): string {
		$binding = $block['attrs']['metadata']['bindings']['content'] ?? null;
		if ( ! is_array( $binding ) || self::SOURCE_NAME !== ( $binding['source'] ?? '' ) || ! $instance instanceof \WP_Block ) {
			return $content;
		}

		$value = $instance->attributes['content'] ?? null;
		if ( is_string( $value ) && '' !== trim( wp_strip_all_tags( $value ) ) ) {
			return $content;
		}

		return preg_match( '/<(?:ul|ol)[\s>]/i', $content ) ? $content : '';
	}

	/**
	 * Drop a list whose kind-meta rows all rendered empty.
	 *
	 * @param string               $content Rendered list.
	 * @param array<string, mixed> $block   Parsed block.
	 * @return string
	 */
	public function drop_emptied_list( string $content, array $block ): string {
		$bound = false;
		foreach ( $block['innerBlocks'] ?? [] as $inner ) {
			if ( self::SOURCE_NAME === ( $inner['attrs']['metadata']['bindings']['content']['source'] ?? '' ) ) {
				$bound = true;
				break;
			}
		}

		return $bound && ! preg_match( '/<li[\s>]/i', $content ) ? '' : $content;
	}

	/**
	 * Register the block bindings source.
	 *
	 * @return void
	 */
	public function register_block_bindings_source(): void {
		// Block Bindings API requires WordPress 6.5+.
		if ( ! function_exists( 'register_block_bindings_source' ) ) {
			return;
		}

		register_block_bindings_source(
			self::SOURCE_NAME,
			[
				'label'              => __( 'Post Kinds for IndieWeb in Block Themes', 'post-kinds-for-indieweb-in-block-themes' ),
				'get_value_callback' => [ $this, 'get_binding_value' ],
				'uses_context'       => [ 'postId', 'postType' ],
			]
		);
	}

	/**
	 * Get the value for a block binding.
	 *
	 * @param array<string, mixed> $source_args    Binding source arguments.
	 * @param \WP_Block            $block_instance Block instance.
	 * @param string               $attribute_name Block attribute name being bound.
	 * @return string|null The binding value or null if not found.
	 */
	public function get_binding_value( array $source_args, \WP_Block $block_instance, string $attribute_name ): ?string {
		$summary = 'core/list-item' === $block_instance->name && 'content' === $attribute_name;
		if ( $summary && ! isset( self::LIST_FIELDS[ (string) ( $source_args['key'] ?? '' ) ] ) ) {
			return '';
		}

		$value = $this->resolve_value( $source_args, $block_instance, $summary );

		// A summary row with no value resolves to empty, not null: core keeps
		// a block's saved HTML for null, and that is the pattern's label.
		if ( $summary && null === $value ) {
			$value = '';
		}

		// Every kind-meta value is plain text. Core only runs bound rich text
		// through kses, which keeps tags such as <img>, so text bound to a
		// block's content is escaped here.
		return null !== $value && 'content' === $attribute_name ? esc_html( $value ) : $value;
	}

	/**
	 * Resolve a binding's raw value.
	 *
	 * @param array<string, mixed> $source_args    Binding source arguments.
	 * @param \WP_Block            $block_instance Block instance.
	 * @param bool                 $summary        Whether a List Item summary row asks.
	 * @return string|null The value, '' when the post hides it, or null when unset.
	 */
	private function resolve_value( array $source_args, \WP_Block $block_instance, bool $summary = false ): ?string {
		// Get the binding key from source args.
		$key = $source_args['key'] ?? '';

		if ( empty( $key ) || ! isset( $this->bindings[ $key ] ) ) {
			return null;
		}

		// Get the post ID from block context.
		$post_id = $block_instance->context['postId'] ?? get_the_ID();

		if ( ! $post_id ) {
			return null;
		}
		if ( Public_Eligibility::hides( (int) $post_id ) ) {
			return '';
		}

		if ( post_password_required( (int) $post_id ) ) {
			return '';
		}

		// A post the viewer can't read (a private post in someone's Query
		// Loop) prints nothing, the same door Kind_Facts uses.
		$post = get_post( (int) $post_id );
		if ( ! $post instanceof \WP_Post || ! Kind_Facts::can_show( $post ) ) {
			return '';
		}

		// A summary row shows a field only on a post of the field's kind (or
		// one with no kind) and only from a stored value, never a default.
		if ( $summary ) {
			if ( '' !== Kind_Facts::kind_of( $post ) && ! has_term( self::LIST_FIELDS[ $key ]['kind'], Taxonomy::TAXONOMY, $post ) ) {
				return '';
			}
			if ( ! metadata_exists( 'post', $post->ID, Meta_Fields::PREFIX . $key ) ) {
				return '';
			}
		}

		$binding = $this->bindings[ $key ];

		// R-03: location fields are gated per field-visibility tier from
		// Meta_Fields::get_visible_location_fields() — the single source of
		// truth cards, REST redaction and the theme also call — instead of
		// an all-or-nothing check, so 'private' fully redacts (name/city/
		// region/country included) while 'approximate' keeps those and
		// only drops street/coordinates/url.
		$visible               = Meta_Fields::get_visible_location_fields( (int) $post_id );
		$location_field_tiers  = [
			'checkin_name'    => 'name',
			'checkin_url'     => 'url',
			'checkin_address' => 'street',
		];
		$binding_meta_key_tier = $location_field_tiers[ $key ] ?? null;
		if ( null !== $binding_meta_key_tier && empty( $visible[ $binding_meta_key_tier ] ) ) {
			return null;
		}

		// An RSVP's event location prints only when it's public, whatever the
		// post's kind (issue 251). Empty, not null: core keeps a block's saved
		// HTML for a null value, and that text can be the location typed in
		// before it was bound.
		if ( 'event_location' === $key && ! Meta_Fields::event_location_visible( (int) $post_id ) ) {
			return '';
		}

		// Handle computed fields.
		if ( 'computed' === $binding['type'] ) {
			return $this->compute_value( $binding['compute'], $post_id, $visible );
		}

		// Get the meta value.
		$meta_key = Meta_Fields::PREFIX . $binding['meta_key'];
		$value    = match ( $key ) {
			'watch_media_type', 'watch_show_title', 'watch_imdb_id', 'watch_tmdb_id' => self::watch_meta( $post_id, $key ),
			default => get_post_meta( $post_id, $meta_key, true ),
		};
		if ( 'watch_poster' === $key ) {
			return is_string( $value ) && '' !== $value
				? watch_poster_display( (int) $post_id, $value )['url']
				: null;
		}

		if ( empty( $value ) ) {
			return null;
		}

		// Format the value if needed.
		if ( isset( $binding['format'] ) ) {
			$value = $this->format_value( $value, $binding['format'] );
		}

		return (string) $value;
	}

	/**
	 * Compute a dynamic value from multiple meta fields.
	 *
	 * @param string              $compute_type     The type of computation.
	 * @param int                 $post_id          Post ID.
	 * @param array<string, bool> $visible_location_fields Result of Meta_Fields::get_visible_location_fields()
	 *                                                      for this post; only 'full_address' and 'coordinates'
	 *                                                      consult it.
	 * @return string|null The computed value.
	 */
	private function compute_value( string $compute_type, int $post_id, array $visible_location_fields = [] ): ?string {
		$prefix = Meta_Fields::PREFIX;

		switch ( $compute_type ) {
			case 'full_address':
				$parts = [
					! empty( $visible_location_fields['street'] ) ? get_post_meta( $post_id, $prefix . 'checkin_address', true ) : '',
					! empty( $visible_location_fields['locality'] ) ? get_post_meta( $post_id, $prefix . 'checkin_locality', true ) : '',
					! empty( $visible_location_fields['region'] ) ? get_post_meta( $post_id, $prefix . 'checkin_region', true ) : '',
					! empty( $visible_location_fields['country'] ) ? get_post_meta( $post_id, $prefix . 'checkin_country', true ) : '',
				];
				$parts = array_filter( $parts );
				return ! empty( $parts ) ? implode( ', ', $parts ) : null;

			case 'coordinates':
				if ( empty( $visible_location_fields['coordinates'] ) ) {
					return null;
				}
				$lat = get_post_meta( $post_id, $prefix . 'geo_latitude', true );
				$lng = get_post_meta( $post_id, $prefix . 'geo_longitude', true );
				if ( $lat && $lng ) {
					return sprintf( '%s, %s', $lat, $lng );
				}
				return null;

			case 'listen_display':
				$track  = get_post_meta( $post_id, $prefix . 'listen_track', true );
				$artist = get_post_meta( $post_id, $prefix . 'listen_artist', true );
				if ( $track && $artist ) {
					/* translators: 1: Track name, 2: Artist name */
					return sprintf( __( '%1$s by %2$s', 'post-kinds-for-indieweb-in-block-themes' ), $track, $artist );
				}
				return $track ?: null;

			case 'watch_display':
				$title = get_post_meta( $post_id, $prefix . 'watch_title', true );
				$year  = get_post_meta( $post_id, $prefix . 'watch_year', true );
				if ( $title && $year ) {
					return sprintf( '%s (%s)', $title, $year );
				}
				return $title ?: null;

			case 'watch_is_rewatch':
				return get_post_meta( $post_id, $prefix . 'watch_is_rewatch', true )
					? __( 'Rewatch', 'post-kinds-for-indieweb-in-block-themes' )
					: null;

			case 'watch_watched_at':
				$display = card_wall_clock( (string) get_post_meta( $post_id, $prefix . 'watch_watched_at', true ) )[1];
				return '' !== $display ? $display : null;

			case 'watch_service_label':
				$url = (string) get_post_meta( $post_id, $prefix . 'watch_url', true );
				return '' !== $url ? self::watch_service_label( $url ) : null;

			case 'watch_imdb_url':
				$imdb = self::watch_meta( $post_id, 'watch_imdb_id' );
				return '' !== $imdb ? 'https://www.imdb.com/title/' . rawurlencode( $imdb ) : null;

			case 'watch_tmdb_url':
				$media_type = self::watch_meta( $post_id, 'watch_media_type' );
				$tmdb       = self::watch_meta( $post_id, 'watch_tmdb_id' );
				if ( ! ctype_digit( $tmdb ) || ! in_array( $media_type, [ 'movie', 'tv', 'episode' ], true ) ) {
					return null;
				}
				if ( 'episode' === get_post_meta( $post_id, $prefix . 'watch_type', true ) ) {
					$legacy_id = (string) get_post_meta( $post_id, $prefix . 'watch_tmdb', true );
					if ( 'movie' === $media_type ) {
						// Older editor saves could store a default movie type on imported episodes.
						if ( ! self::watch_card_confirms_movie( $post_id, $tmdb ) ) {
							return null;
						}
					} elseif ( $tmdb === $legacy_id ) {
						// Old episode imports copied the episode ID into both TMDB fields.
						return null;
					}
				}
				$type = 'movie' === $media_type ? 'movie' : 'tv';
				return 'https://www.themoviedb.org/' . $type . '/' . $tmdb;

			case 'watch_facts':
				$parts = [];
				$year  = (int) get_post_meta( $post_id, $prefix . 'watch_year', true );
				if ( $year > 0 ) {
					$parts[] = (string) $year;
				}
				if ( 'movie' === self::watch_meta( $post_id, 'watch_media_type' ) ) {
					$parts[] = __( 'Film', 'post-kinds-for-indieweb-in-block-themes' );
				} else {
					$season  = (int) get_post_meta( $post_id, $prefix . 'watch_season', true );
					$episode = (int) get_post_meta( $post_id, $prefix . 'watch_episode', true );
					if ( $season > 0 && $episode > 0 ) {
						$parts[] = sprintf( 'S%dE%d', $season, $episode );
					} elseif ( $season > 0 ) {
						/* translators: %d: season number */
						$parts[] = sprintf( __( 'Season %d', 'post-kinds-for-indieweb-in-block-themes' ), $season );
					} elseif ( $episode > 0 ) {
						/* translators: %d: episode number */
						$parts[] = sprintf( __( 'Episode %d', 'post-kinds-for-indieweb-in-block-themes' ), $episode );
					} else {
						$parts[] = __( 'TV', 'post-kinds-for-indieweb-in-block-themes' );
					}
				}
				$director = trim( (string) get_post_meta( $post_id, $prefix . 'watch_director', true ) );
				if ( '' !== $director ) {
					$parts[] = $director;
				}
				return implode( ' · ', $parts );

			case 'watch_stars':
				$rating = min( 5, (float) get_post_meta( $post_id, $prefix . 'watch_rating', true ) );
				$stars  = $this->generate_star_rating( $rating, 5 );
				return '' !== $stars ? $stars : null;

			case 'read_progress':
				$progress = (int) get_post_meta( $post_id, $prefix . 'read_progress', true );
				$pages    = (int) get_post_meta( $post_id, $prefix . 'read_pages', true );
				$status   = get_post_meta( $post_id, $prefix . 'read_status', true );

				if ( 'finished' === $status ) {
					return __( 'Completed', 'post-kinds-for-indieweb-in-block-themes' );
				}

				if ( $progress && $pages ) {
					/* translators: 1: Current page, 2: Total pages */
					return sprintf( __( 'Page %1$d of %2$d', 'post-kinds-for-indieweb-in-block-themes' ), $progress, $pages );
				}

				if ( $progress ) {
					/* translators: %d: Progress percentage */
					return sprintf( __( '%d%% complete', 'post-kinds-for-indieweb-in-block-themes' ), $progress );
				}

				return null;

			case 'event_datetime':
				$start = get_post_meta( $post_id, $prefix . 'event_start', true );
				$end   = get_post_meta( $post_id, $prefix . 'event_end', true );

				if ( ! $start ) {
					return null;
				}

				$start_date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $start ) );

				if ( $end ) {
					$end_date = wp_date( get_option( 'time_format' ), strtotime( $end ) );
					/* translators: 1: Start date/time, 2: End time */
					return sprintf( __( '%1$s – %2$s', 'post-kinds-for-indieweb-in-block-themes' ), $start_date, $end_date );
				}

				return $start_date;

			case 'rating_display':
				$rating = (float) get_post_meta( $post_id, $prefix . 'review_rating', true );
				$best   = (int) get_post_meta( $post_id, $prefix . 'review_best', true ) ?: 5;
				if ( $rating ) {
					/* translators: 1: Rating value, 2: Maximum rating */
					return sprintf( __( '%1$s out of %2$s', 'post-kinds-for-indieweb-in-block-themes' ), $rating, $best );
				}
				return null;

			case 'star_rating':
				$rating = (float) get_post_meta( $post_id, $prefix . 'review_rating', true );
				$best   = (int) get_post_meta( $post_id, $prefix . 'review_best', true ) ?: 5;
				return $this->generate_star_rating( $rating, $best );

			default:
				// Weather keys: Simple_Location_Weather applies its own
				// location-privacy gate and returns null when hidden.
				if ( str_starts_with( $compute_type, 'weather_' ) ) {
					return Integrations\Simple_Location_Weather::format( substr( $compute_type, 8 ), $post_id );
				}
				return null;
		}
	}

	/**
	 * Format a value based on its type.
	 *
	 * @param mixed  $value  The value to format.
	 * @param string $format The format type.
	 * @return string Formatted value.
	 */
	private function format_value( mixed $value, string $format ): string {
		$labels = self::format_labels( $format );
		return $labels[ $value ] ?? (string) $value;
	}

	/**
	 * Display labels for a status format.
	 *
	 * @param string $format Format name: rsvp, watch_status or read_status.
	 * @return array<string, string> Stored value => label.
	 */
	private static function format_labels( string $format ): array {
		switch ( $format ) {
			case 'rsvp':
				return [
					'yes'        => __( 'Yes, attending', 'post-kinds-for-indieweb-in-block-themes' ),
					'no'         => __( 'Not attending', 'post-kinds-for-indieweb-in-block-themes' ),
					'maybe'      => __( 'Maybe attending', 'post-kinds-for-indieweb-in-block-themes' ),
					'interested' => __( 'Interested', 'post-kinds-for-indieweb-in-block-themes' ),
					'remote'     => __( 'Attending Remotely', 'post-kinds-for-indieweb-in-block-themes' ),
				];

			case 'watch_status':
				return [
					'to-watch'   => __( 'To Watch', 'post-kinds-for-indieweb-in-block-themes' ),
					'watching'   => __( 'Currently Watching', 'post-kinds-for-indieweb-in-block-themes' ),
					'watched'    => __( 'Watched', 'post-kinds-for-indieweb-in-block-themes' ),
					'rewatching' => __( 'Rewatching', 'post-kinds-for-indieweb-in-block-themes' ),
					'abandoned'  => __( 'Abandoned', 'post-kinds-for-indieweb-in-block-themes' ),
				];

			case 'watch_media_type':
				return [
					'movie'   => __( 'Movie', 'post-kinds-for-indieweb-in-block-themes' ),
					'tv'      => __( 'TV Show', 'post-kinds-for-indieweb-in-block-themes' ),
					'episode' => __( 'TV Episode', 'post-kinds-for-indieweb-in-block-themes' ),
				];

			case 'read_status':
				return read_status_labels();

			default:
				return [];
		}
	}

	/**
	 * Confirm a movie destination against the first saved Watch card.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $tmdb    TMDB ID from Watch metadata.
	 * @return bool Whether the card records the same movie destination.
	 */
	private static function watch_card_confirms_movie( int $post_id, string $tmdb ): bool {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}
		foreach ( flatten_blocks( parse_blocks( $post->post_content ) ) as $block ) {
			if ( 'post-kinds-indieweb/watch-card' === ( $block['blockName'] ?? '' ) ) {
				$attrs     = $block['attrs'] ?? [];
				$card_tmdb = (string) ( $attrs['tmdbId'] ?? '' );
				return 'movie' === ( $attrs['mediaType'] ?? 'movie' ) && $tmdb === $card_tmdb;
			}
		}
		return false;
	}

	/**
	 * Read a Watch binding field with the legacy import field as a fallback.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Current Watch meta suffix.
	 * @return string
	 */
	private static function watch_meta( int $post_id, string $key ): string {
		$prefix = Meta_Fields::PREFIX;
		// A registered default reads like stored meta, so check whether the row exists first.
		if ( ! metadata_exists( 'post', $post_id, $prefix . $key ) ) {
			$value = (string) get_post_meta( $post_id, $prefix . self::LEGACY_WATCH_FIELDS[ $key ], true );
			if ( '' !== $value ) {
				return $value;
			}
		}

		return (string) get_post_meta( $post_id, $prefix . $key, true );
	}

	/**
	 * The service a watch URL points at, by host. An unknown host reads "Watch".
	 *
	 * @param string $url Watch URL.
	 * @return string
	 */
	public static function watch_service_label( string $url ): string {
		$services = [
			'netflix.com'          => 'Netflix',
			'hulu.com'             => 'Hulu',
			'disneyplus.com'       => 'Disney+',
			'max.com'              => 'Max',
			'hbomax.com'           => 'Max',
			'primevideo.com'       => 'Prime Video',
			'amazon.com'           => 'Prime Video',
			'tv.apple.com'         => 'Apple TV',
			'peacocktv.com'        => 'Peacock',
			'paramountplus.com'    => 'Paramount+',
			'crunchyroll.com'      => 'Crunchyroll',
			'kanopy.com'           => 'Kanopy',
			'criterionchannel.com' => 'Criterion Channel',
			'youtube.com'          => 'YouTube',
			'youtu.be'             => 'YouTube',
			'vimeo.com'            => 'Vimeo',
			'imdb.com'             => 'IMDb',
			'themoviedb.org'       => 'TMDB',
			'letterboxd.com'       => 'Letterboxd',
		];
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		foreach ( $services as $needle => $label ) {
			if ( $host === $needle || str_ends_with( $host, '.' . $needle ) ) {
				return $label;
			}
		}
		return __( 'Watch', 'post-kinds-for-indieweb-in-block-themes' );
	}

	/**
	 * Generate star rating HTML.
	 *
	 * @param float $rating Current rating.
	 * @param int   $best   Maximum rating.
	 * @return string Star rating string.
	 */
	private function generate_star_rating( float $rating, int $best ): string {
		if ( $rating <= 0 ) {
			return '';
		}

		$full_stars  = (int) floor( $rating );
		$half_star   = ( $rating - $full_stars ) >= 0.5;
		$empty_stars = $best - $full_stars - ( $half_star ? 1 : 0 );

		$stars = str_repeat( '★', $full_stars );

		if ( $half_star ) {
			$stars .= '½';
		}

		$stars .= str_repeat( '☆', max( 0, $empty_stars ) );

		return $stars;
	}

	/**
	 * Get all available bindings.
	 *
	 * @return array<string, array<string, string>> Binding definitions.
	 */
	public function get_bindings(): array {
		return $this->bindings;
	}

	/**
	 * Get bindings formatted for the editor.
	 *
	 * @return array<string, string> Binding key => label pairs.
	 */
	public function get_bindings_for_editor(): array {
		$editor_bindings = [];

		foreach ( $this->bindings as $key => $binding ) {
			$editor_bindings[ $key ] = $binding['label'];
		}

		return $editor_bindings;
	}

	/**
	 * Check if a binding key is valid.
	 *
	 * @param string $key Binding key to check.
	 * @return bool True if valid, false otherwise.
	 */
	public function is_valid_binding( string $key ): bool {
		return isset( $this->bindings[ $key ] );
	}
}
