<?php
/**
 * REST API Controller
 *
 * Registers and handles all custom REST API endpoints for the plugin.
 *
 * @package PKIW
 * @since   1.0.0
 */

declare(strict_types=1);

namespace PKIW;

use PKIW\APIs\MusicBrainz;
use PKIW\APIs\ListenBrainz;
use PKIW\APIs\LastFM;
use PKIW\APIs\TMDB;
use PKIW\APIs\Trakt;
use PKIW\APIs\Simkl;
use PKIW\APIs\TVmaze;
use PKIW\APIs\OpenLibrary;
use PKIW\APIs\Hardcover;
use PKIW\APIs\GoogleBooks;
use PKIW\APIs\PodcastIndex;
use PKIW\APIs\Foursquare;
use PKIW\APIs\Nominatim;
use PKIW\APIs\BoardGameGeek;
use PKIW\APIs\RAWG;
use PKIW\APIs\Metron;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API controller class.
 *
 * Handles registration of REST API endpoints for lookups, imports,
 * and webhook receivers.
 *
 * @since 1.0.0
 */
class REST_API {

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	public const REST_NAMESPACE = 'post-kinds-indieweb/v1';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register all REST API routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$this->register_lookup_routes();
		$this->register_location_routes();
		$this->register_import_routes();
		$this->register_webhook_routes();
		$this->register_oauth_routes();
		$this->register_settings_routes();
		$this->register_checkin_routes();
		$this->register_embed_routes();
	}

	/**
	 * Register lookup/search routes.
	 *
	 * @return void
	 */
	private function register_lookup_routes(): void {
		// Music URL parsing (Spotify, Apple Music, etc.).
		register_rest_route(
			self::REST_NAMESPACE,
			'/lookup/music-url',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'lookup_music_url' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'url' => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'esc_url_raw',
						'description'       => __( 'Music service URL (Spotify, Apple Music, YouTube, etc.)', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);

		// Standard.site document lookup for a cited URL.
		register_rest_route(
			self::REST_NAMESPACE,
			'/resolve/standard-site',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'resolve_standard_site' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'url' => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'esc_url_raw',
						'description'       => __( 'URL to check for a standard.site document record', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);

		// Music lookup.
		register_rest_route(
			self::REST_NAMESPACE,
			'/lookup/music',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'lookup_music' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'q'      => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Search query (track name, artist, or both)', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'artist' => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Artist name to narrow search', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'source' => [
						'required'    => false,
						'type'        => 'string',
						'default'     => 'musicbrainz',
						'enum'        => [ 'musicbrainz', 'lastfm', 'listenbrainz' ],
						'description' => __( 'API source to use', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);

		// Watch URL parsing (IMDB, TMDB, Trakt, Letterboxd).
		register_rest_route(
			self::REST_NAMESPACE,
			'/lookup/watch-url',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'lookup_watch_url' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'url' => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'esc_url_raw',
						'description'       => __( 'Movie/TV service URL (IMDB, TMDB, Trakt, Letterboxd)', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);

		// Movie/TV lookup.
		register_rest_route(
			self::REST_NAMESPACE,
			'/lookup/video',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'lookup_video' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'q'      => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Search query (title)', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'type'   => [
						'required'    => false,
						'type'        => 'string',
						'default'     => 'multi',
						'enum'        => [ 'movie', 'tv', 'multi' ],
						'description' => __( 'Content type to search', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'year'   => [
						'required'          => false,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
						'description'       => __( 'Release year to narrow search', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'source' => [
						'required'    => false,
						'type'        => 'string',
						'default'     => 'tmdb',
						'enum'        => [ 'tmdb', 'trakt', 'tvmaze', 'simkl' ],
						'description' => __( 'API source to use', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);

		// Book lookup.
		register_rest_route(
			self::REST_NAMESPACE,
			'/lookup/book',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'lookup_book' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'q'      => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Search query (title, author, or ISBN)', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'isbn'   => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'ISBN for direct lookup', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'author' => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Author name to narrow search', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'source' => [
						'required'    => false,
						'type'        => 'string',
						'default'     => 'openlibrary',
						'enum'        => [ 'openlibrary', 'hardcover', 'googlebooks' ],
						'description' => __( 'API source to use', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);

		// Podcast lookup.
		register_rest_route(
			self::REST_NAMESPACE,
			'/lookup/podcast',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'lookup_podcast' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'q'    => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Search query (podcast name)', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'feed' => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'esc_url_raw',
						'description'       => __( 'RSS feed URL for direct lookup', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);

		// Venue/location lookup.
		register_rest_route(
			self::REST_NAMESPACE,
			'/lookup/venue',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'lookup_venue' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'q'      => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Search query (venue name or address)', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'lat'    => [
						'required'    => false,
						'type'        => 'number',
						'description' => __( 'Latitude for nearby search', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'lng'    => [
						'required'    => false,
						'type'        => 'number',
						'description' => __( 'Longitude for nearby search', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'source' => [
						'required'    => false,
						'type'        => 'string',
						'default'     => 'foursquare',
						'enum'        => [ 'foursquare', 'nominatim' ],
						'description' => __( 'API source to use', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);

		// Game lookup.
		register_rest_route(
			self::REST_NAMESPACE,
			'/lookup/game',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'lookup_game' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'q'      => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Search query (game name) - required unless id is provided', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'source' => [
						'required'    => false,
						'type'        => 'string',
						'default'     => 'bgg',
						'enum'        => self::game_sources(),
						'description' => __( 'API source (bgg for BoardGameGeek, rawg for RAWG.io)', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'type'   => [
						'required'    => false,
						'type'        => 'string',
						'default'     => 'boardgame',
						'enum'        => [ 'boardgame', 'videogame' ],
						'description' => __( 'Game type for BGG (boardgame or videogame)', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'id'     => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Game ID for direct lookup', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);

		// Comic lookup.
		register_rest_route(
			self::REST_NAMESPACE,
			'/lookup/comic',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'lookup_comic' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'q'      => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Comic series name.', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'number' => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Issue number used with a series search.', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'upc'    => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'UPC for direct issue lookup.', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'id'     => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Metron issue ID for direct lookup.', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);

		// Geocoding.
		register_rest_route(
			self::REST_NAMESPACE,
			'/geocode',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'geocode' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'address' => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Address to geocode', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'lat'     => [
						'required'    => false,
						'type'        => 'number',
						'description' => __( 'Latitude for reverse geocoding', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'lng'     => [
						'required'    => false,
						'type'        => 'number',
						'description' => __( 'Longitude for reverse geocoding', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);

		// Get details by ID (for all types).
		register_rest_route(
			self::REST_NAMESPACE,
			'/details/(?P<type>[a-z]+)/(?P<id>[a-zA-Z0-9-]+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_details' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'type'   => [
						'required' => true,
						'type'     => 'string',
						'enum'     => [ 'music', 'movie', 'tv', 'book', 'podcast', 'venue' ],
					],
					'id'     => [
						'required' => true,
						'type'     => 'string',
					],
					'source' => [
						'required' => false,
						'type'     => 'string',
					],
				],
			]
		);
	}

	/**
	 * Register location-specific routes with caching and throttling.
	 *
	 * These endpoints proxy Nominatim requests to comply with usage policy.
	 *
	 * @return void
	 */
	private function register_location_routes(): void {
		// Location search (geocoding).
		register_rest_route(
			self::REST_NAMESPACE,
			'/location/search',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'location_search' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'query' => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Search query for location', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);

		// Reverse geocoding.
		register_rest_route(
			self::REST_NAMESPACE,
			'/location/reverse',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'location_reverse' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'lat' => [
						'required'    => true,
						'type'        => 'number',
						'description' => __( 'Latitude', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'lon' => [
						'required'    => true,
						'type'        => 'number',
						'description' => __( 'Longitude', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);

		// Foursquare venue search.
		register_rest_route(
			self::REST_NAMESPACE,
			'/location/venues',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'location_venues' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'query' => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Search query', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'lat'   => [
						'required'    => false,
						'type'        => 'number',
						'description' => __( 'Latitude for nearby search', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'lon'   => [
						'required'    => false,
						'type'        => 'number',
						'description' => __( 'Longitude for nearby search', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);
	}

	/**
	 * Register import routes.
	 *
	 * @return void
	 */
	private function register_import_routes(): void {
		// Import from external service.
		register_rest_route(
			self::REST_NAMESPACE,
			'/import/(?P<service>[a-z]+)',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'import_from_service' ],
				'permission_callback' => [ $this, 'can_manage_options' ],
				'args'                => [
					'service'     => [
						'required' => true,
						'type'     => 'string',
						'enum'     => [
							'listenbrainz',
							'lastfm',
							'trakt',
							'simkl',
							'hardcover',
							'foursquare',
						],
					],
					'date_from'   => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'Start date (ISO 8601)', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'date_to'     => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => __( 'End date (ISO 8601)', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'limit'       => [
						'required'          => false,
						'type'              => 'integer',
						'default'           => 50,
						'sanitize_callback' => 'absint',
						'description'       => __( 'Maximum items to import', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'dry_run'     => [
						'required' => false,
						'type'     => 'boolean',
						'default'  => false,
					],
					'post_status' => [
						'required' => false,
						'type'     => 'string',
						'default'  => 'draft',
						'enum'     => [ 'draft', 'publish', 'private' ],
					],
				],
			]
		);

		// Get import status/progress.
		register_rest_route(
			self::REST_NAMESPACE,
			'/import/status/(?P<job_id>[a-zA-Z0-9-]+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_import_status' ],
				'permission_callback' => [ $this, 'can_manage_options' ],
				'args'                => [
					'job_id' => [
						'required' => true,
						'type'     => 'string',
					],
				],
			]
		);

		// Cancel import.
		register_rest_route(
			self::REST_NAMESPACE,
			'/import/cancel/(?P<job_id>[a-zA-Z0-9-]+)',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'cancel_import' ],
				'permission_callback' => [ $this, 'can_manage_options' ],
				'args'                => [
					'job_id' => [
						'required' => true,
						'type'     => 'string',
					],
				],
			]
		);
	}

	/**
	 * Register webhook routes.
	 *
	 * @return void
	 */
	private function register_webhook_routes(): void {
		// ListenBrainz webhook.
		register_rest_route(
			self::REST_NAMESPACE,
			'/webhook/listenbrainz',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'webhook_listenbrainz' ],
				'permission_callback' => [ $this, 'verify_webhook_signature' ],
			]
		);

		// Trakt webhook (scrobble).
		register_rest_route(
			self::REST_NAMESPACE,
			'/webhook/trakt',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'webhook_trakt' ],
				'permission_callback' => [ $this, 'verify_webhook_signature' ],
			]
		);

		// Plex webhook.
		register_rest_route(
			self::REST_NAMESPACE,
			'/webhook/plex',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'webhook_plex' ],
				'permission_callback' => [ $this, 'verify_plex_webhook_token' ],
			]
		);

		// Jellyfin webhook.
		register_rest_route(
			self::REST_NAMESPACE,
			'/webhook/jellyfin',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'webhook_jellyfin' ],
				'permission_callback' => [ $this, 'verify_jellyfin_webhook_token' ],
			]
		);

		// Generic webhook (for custom integrations).
		register_rest_route(
			self::REST_NAMESPACE,
			'/webhook/generic',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'webhook_generic' ],
				'permission_callback' => [ $this, 'verify_webhook_token' ],
			]
		);
	}

	/**
	 * Register OAuth routes.
	 *
	 * @return void
	 */
	private function register_oauth_routes(): void {
		// OAuth callback handler.
		register_rest_route(
			self::REST_NAMESPACE,
			'/oauth/callback/(?P<service>[a-z]+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'oauth_callback' ],
				'permission_callback' => '__return_true', // OAuth callbacks need to be public.
				'args'                => [
					'service' => [
						'required' => true,
						'type'     => 'string',
						'enum'     => [ 'trakt', 'foursquare', 'lastfm' ],
					],
					'code'    => [
						'required' => true,
						'type'     => 'string',
					],
					'state'   => [
						'required' => true,
						'type'     => 'string',
					],
				],
			]
		);

		// Get OAuth authorization URL.
		register_rest_route(
			self::REST_NAMESPACE,
			'/oauth/authorize/(?P<service>[a-z]+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_oauth_url' ],
				'permission_callback' => [ $this, 'can_manage_options' ],
				'args'                => [
					'service' => [
						'required' => true,
						'type'     => 'string',
						'enum'     => [ 'trakt', 'foursquare', 'lastfm' ],
					],
				],
			]
		);

		// Revoke OAuth token.
		register_rest_route(
			self::REST_NAMESPACE,
			'/oauth/revoke/(?P<service>[a-z]+)',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'revoke_oauth' ],
				'permission_callback' => [ $this, 'can_manage_options' ],
				'args'                => [
					'service' => [
						'required' => true,
						'type'     => 'string',
						'enum'     => [ 'trakt', 'foursquare', 'lastfm' ],
					],
				],
			]
		);

		// Check connection status.
		register_rest_route(
			self::REST_NAMESPACE,
			'/oauth/status/(?P<service>[a-z]+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_oauth_status' ],
				'permission_callback' => [ $this, 'can_manage_options' ],
				'args'                => [
					'service' => [
						'required' => true,
						'type'     => 'string',
						'enum'     => [ 'trakt', 'foursquare', 'lastfm', 'listenbrainz', 'simkl', 'hardcover' ],
					],
				],
			]
		);
	}

	/**
	 * Register settings routes.
	 *
	 * @return void
	 */
	private function register_settings_routes(): void {
		// Get API settings.
		register_rest_route(
			self::REST_NAMESPACE,
			'/settings/apis',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_api_settings' ],
				'permission_callback' => [ $this, 'can_manage_options' ],
			]
		);

		// Update API settings.
		register_rest_route(
			self::REST_NAMESPACE,
			'/settings/apis',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'update_api_settings' ],
				'permission_callback' => [ $this, 'can_manage_options' ],
			]
		);

		// Test API connection.
		register_rest_route(
			self::REST_NAMESPACE,
			'/settings/test/(?P<service>[a-z]+)',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'test_api_connection' ],
				'permission_callback' => [ $this, 'can_manage_options' ],
				'args'                => [
					'service' => [
						'required' => true,
						'type'     => 'string',
					],
				],
			]
		);

		// Get webhook URLs.
		register_rest_route(
			self::REST_NAMESPACE,
			'/settings/webhooks',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_webhook_urls' ],
				'permission_callback' => [ $this, 'can_manage_options' ],
			]
		);

		// Regenerate webhook secret.
		register_rest_route(
			self::REST_NAMESPACE,
			'/settings/webhooks/regenerate',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'regenerate_webhook_secret' ],
				'permission_callback' => [ $this, 'can_manage_options' ],
			]
		);
	}

	/**
	 * Register check-in dashboard routes.
	 *
	 * @return void
	 */
	private function register_checkin_routes(): void {
		// Get check-ins with filters.
		register_rest_route(
			self::REST_NAMESPACE,
			'/checkins',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_checkins' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'page'       => [
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
					],
					'per_page'   => [
						'type'    => 'integer',
						'default' => 50,
						'minimum' => 1,
						'maximum' => 100,
					],
					'year'       => [
						'type' => 'integer',
					],
					'venue_type' => [
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'search'     => [
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);

		// Get check-in statistics.
		register_rest_route(
			self::REST_NAMESPACE,
			'/checkins/stats',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_checkin_stats' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'year' => [
						'type' => 'integer',
					],
				],
			]
		);
	}

	/**
	 * Register embed-related routes.
	 *
	 * @return void
	 */
	private function register_embed_routes(): void {
		// Check oEmbed support for a URL.
		register_rest_route(
			self::REST_NAMESPACE,
			'/check-oembed',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'check_oembed_support' ],
				'permission_callback' => [ $this, 'can_edit_posts' ],
				'args'                => [
					'url' => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'esc_url_raw',
						'description'       => __( 'URL to check for oEmbed support', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			]
		);
	}

	// =========================================================================
	// Permission Callbacks
	// =========================================================================

	/**
	 * Check if current user can edit posts.
	 *
	 * @return bool
	 */
	public function can_edit_posts(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Sources `/lookup/game` accepts.
	 *
	 * @since 1.11.0
	 *
	 * @return string[]
	 */
	public static function game_sources(): array {
		$defaults = [ 'bgg', 'rawg' ];

		/**
		 * Filters the sources `/lookup/game` accepts.
		 *
		 * The Games Collector integration adds `local` while Games
		 * Collector is active. Every source but `bgg` and `rawg` needs a
		 * `pkiw_lookup_game_pre` callback to answer it.
		 *
		 * @since 1.11.0
		 *
		 * @param string[] $sources Default `bgg`, `rawg`.
		 */
		$sources = apply_filters( 'pkiw_lookup_game_sources', $defaults );
		if ( ! is_array( $sources ) ) {
			return $defaults;
		}

		$sources = array_values( array_unique( array_diff( array_map( 'strval', $sources ), [ '' ] ) ) );

		return [] === $sources ? $defaults : $sources;
	}

	/**
	 * Look up the standard.site document record behind a URL.
	 *
	 * Fetches a URL the editor supplied, so it is rate limited per user on
	 * top of the capability check. Standard_Site itself uses
	 * wp_safe_remote_get, which keeps the request off the host's own network.
	 *
	 * @since 1.3.0
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response|\WP_Error The lookup result.
	 */
	public function resolve_standard_site( \WP_REST_Request $request ) {
		$url = (string) $request->get_param( 'url' );

		if ( '' === $url ) {
			return new \WP_Error(
				'pkiw_invalid_url',
				__( 'A URL is required.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 400 ]
			);
		}

		$limit_key = 'pkiw_ss_rl_' . get_current_user_id();
		$used      = (int) get_transient( $limit_key );

		if ( $used >= 30 ) {
			return new \WP_Error(
				'pkiw_rate_limited',
				__( 'Too many lookups. Try again in a few minutes.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 429 ]
			);
		}

		set_transient( $limit_key, $used + 1, 5 * MINUTE_IN_SECONDS );

		$result = Standard_Site::resolve_url( $url );

		if ( null === $result ) {
			return rest_ensure_response( [ 'found' => false ] );
		}

		$record = $result['record'];

		return rest_ensure_response(
			[
				'found'       => true,
				'uri'         => $result['uri'],
				'did'         => $result['did'],
				'verified'    => (bool) $result['verified'],
				'title'       => $record['title'] ?? '',
				'description' => $record['description'] ?? '',
				'publishedAt' => $record['publishedAt'] ?? '',
				'tags'        => array_values( (array) ( $record['tags'] ?? [] ) ),
				'publication' => [
					'name' => $result['publication']['record']['name'] ?? '',
					'uri'  => $result['publication']['uri'] ?? '',
				],
			]
		);
	}

	/**
	 * Check if current user can manage options.
	 *
	 * @return bool
	 */
	public function can_manage_options(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Verify webhook signature.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return bool
	 */
	public function verify_webhook_signature( \WP_REST_Request $request ): bool {
		$signature = $request->get_header( 'X-Webhook-Signature' );
		$secret    = get_option( 'pkiw_webhook_secret' );

		if ( empty( $signature ) || empty( $secret ) ) {
			return false;
		}

		$payload  = $request->get_body();
		$expected = hash_hmac( 'sha256', $payload, $secret );

		return hash_equals( $expected, $signature );
	}

	/**
	 * Verify the /webhook/generic route's token (simpler auth).
	 *
	 * Reads the secret from the X-Webhook-Token request header only; a
	 * ?token= query string is not accepted, since query strings can show up
	 * in CDN and access logs.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return bool
	 */
	public function verify_webhook_token( \WP_REST_Request $request ): bool {
		$token  = (string) $request->get_header( 'X-Webhook-Token' );
		$secret = get_option( 'pkiw_webhook_secret' );

		if ( empty( $token ) || empty( $secret ) ) {
			return false;
		}

		return hash_equals( $secret, $token );
	}

	/**
	 * Authorize a Plex webhook delivery with the Plex token.
	 *
	 * Plex Media Server posts multipart/form-data to the URL the owner pastes
	 * into Plex and cannot add request headers or sign the body, so the token
	 * travels in the URL's `token` query parameter. Only the query string is
	 * read, and the site-wide HMAC secret does not authorize this route.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return bool
	 */
	public function verify_plex_webhook_token( \WP_REST_Request $request ): bool {
		$query = $request->get_query_params();

		return $this->webhook_token_matches( 'plex', $query['token'] ?? null );
	}

	/**
	 * Authorize a Jellyfin webhook delivery with the Jellyfin token.
	 *
	 * The Jellyfin Webhook plugin's Generic destination can send custom request
	 * headers but cannot sign the body. The token is read from X-Webhook-Token,
	 * or from an Authorization: Bearer header when X-Webhook-Token is absent.
	 * The query string is not read, so the token stays out of access logs.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return bool
	 */
	public function verify_jellyfin_webhook_token( \WP_REST_Request $request ): bool {
		$token = $request->get_header( 'X-Webhook-Token' );

		if ( null === $token || '' === $token ) {
			$authorization = (string) $request->get_header( 'Authorization' );
			$token         = 0 === stripos( $authorization, 'Bearer ' ) ? trim( substr( $authorization, 7 ) ) : null;
		}

		return $this->webhook_token_matches( 'jellyfin', $token );
	}

	/**
	 * Compare a presented token with a service's stored webhook token.
	 *
	 * An unset or empty stored token authorizes nothing; this never creates one.
	 *
	 * @param string $service  Service slug.
	 * @param mixed  $provided Token presented by the request.
	 * @return bool
	 */
	private function webhook_token_matches( string $service, $provided ): bool {
		$expected = get_option( "pkiw_webhook_token_{$service}" );

		if ( ! is_string( $expected ) || '' === $expected || ! is_string( $provided ) || '' === $provided ) {
			return false;
		}

		return hash_equals( $expected, $provided );
	}

	// =========================================================================
	// Lookup Callbacks
	// =========================================================================

	/**
	 * Lookup music from URL (Spotify, Apple Music, YouTube, etc.).
	 *
	 * Uses oEmbed to extract metadata from music service URLs.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function lookup_music_url( \WP_REST_Request $request ) {
		$url = $request->get_param( 'url' );

		if ( empty( $url ) ) {
			return new \WP_Error(
				'missing_url',
				__( 'URL is required.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 400 ]
			);
		}

		try {
			$result = $this->parse_music_url( $url );

			if ( ! $result ) {
				return new \WP_Error(
					'parse_failed',
					__( 'Could not extract music info from this URL. Try a direct track or album URL.', 'post-kinds-for-indieweb-in-block-themes' ),
					[ 'status' => 400 ]
				);
			}

			return rest_ensure_response( $result );
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'lookup_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Parse a music service URL to extract track metadata.
	 *
	 * @param string $url Music service URL.
	 * @return array|null Track metadata or null on failure.
	 */
	private function parse_music_url( string $url ): ?array {
		// Try WordPress oEmbed first.
		$oembed = _wp_oembed_get_object();
		$data   = $oembed->get_data( $url );

		if ( $data && ! empty( $data->title ) ) {
			$result = [
				'url'      => $url,
				'provider' => $data->provider_name ?? '',
				'embed'    => $data->html ?? '',
				'track'    => '',
				'artist'   => '',
				'album'    => '',
			];

			// Get album art from thumbnail.
			if ( ! empty( $data->thumbnail_url ) ) {
				$result['cover'] = $data->thumbnail_url;
			}

			// Check for author_name first (some providers use this).
			if ( ! empty( $data->author_name ) ) {
				$result['artist'] = $data->author_name;
				$result['track']  = $this->clean_oembed_title( $data->title, $data->author_name );
			}

			// For Spotify, try to extract artist from the embed HTML.
			// Spotify embeds contain aria-label or title with artist info.
			if ( 'Spotify' === ( $data->provider_name ?? '' ) && ! empty( $data->html ) ) {
				$spotify_data = $this->parse_spotify_embed( $data->html, $data->title );
				if ( ! empty( $spotify_data['artist'] ) ) {
					$result['artist'] = $spotify_data['artist'];
				}
				if ( ! empty( $spotify_data['track'] ) ) {
					$result['track'] = $spotify_data['track'];
				}
				if ( ! empty( $spotify_data['album'] ) ) {
					$result['album'] = $spotify_data['album'];
				}
			}

			// If we still don't have track/artist, try parsing the title.
			if ( empty( $result['track'] ) || empty( $result['artist'] ) ) {
				$parsed = $this->parse_track_title( $data->title );
				if ( empty( $result['track'] ) ) {
					$result['track'] = $parsed['track'];
				}
				if ( empty( $result['artist'] ) ) {
					$result['artist'] = $parsed['artist'];
				}
			}

			// Final fallback: title is the track name.
			if ( empty( $result['track'] ) ) {
				$result['track'] = $data->title;
			}

			// If we have a track name but no artist, try looking up via MusicBrainz.
			if ( ! empty( $result['track'] ) && empty( $result['artist'] ) ) {
				$lookup = $this->lookup_track_metadata( $result['track'] );
				if ( $lookup ) {
					if ( ! empty( $lookup['artist'] ) ) {
						$result['artist'] = $lookup['artist'];
					}
					if ( ! empty( $lookup['album'] ) && empty( $result['album'] ) ) {
						$result['album'] = $lookup['album'];
					}
					if ( ! empty( $lookup['cover'] ) && empty( $result['cover'] ) ) {
						$result['cover'] = $lookup['cover'];
					}
				}
			}

			return $result;
		}

		// Fallback: Try to parse URL directly for known services.
		return $this->parse_url_directly( $url );
	}

	/**
	 * Look up track metadata from MusicBrainz/LastFM when only track name is known.
	 *
	 * @param string $track Track name to search for.
	 * @return array|null Metadata array or null if not found.
	 */
	private function lookup_track_metadata( string $track ): ?array {
		// Try LastFM first as it's faster and has good track data.
		// The LastFM class loads credentials from options automatically.
		try {
			$lastfm = new LastFM();

			// Only search if we have an API key configured.
			if ( $lastfm->test_connection() ) {
				$result = $lastfm->search( $track );

				if ( ! empty( $result ) ) {
					$first = $result[0] ?? null;
					if ( $first ) {
						return [
							'track'  => $first['track'] ?? $track,
							'artist' => $first['artist'] ?? '',
							'album'  => $first['album'] ?? '',
							'cover'  => $first['cover'] ?? '',
						];
					}
				}
			}
		} catch ( \Exception $e ) {
			// Fall through to MusicBrainz - exception is expected.
			unset( $e );
		}

		// Try MusicBrainz as fallback (no API key required).
		try {
			$musicbrainz = new MusicBrainz();
			$result      = $musicbrainz->search( $track );

			if ( ! empty( $result ) ) {
				$first = $result[0] ?? null;
				if ( $first ) {
					return [
						'track'  => $first['track'] ?? $track,
						'artist' => $first['artist'] ?? '',
						'album'  => $first['album'] ?? '',
						'cover'  => $first['cover'] ?? '',
					];
				}
			}
		} catch ( \Exception $e ) {
			// Lookup failed, return null - exception is expected.
			unset( $e );
		}

		return null;
	}

	/**
	 * Parse Spotify embed HTML to extract track and artist.
	 *
	 * @param string $html  Embed HTML.
	 * @param string $title oEmbed title.
	 * @return array Array with track, artist, album keys.
	 */
	private function parse_spotify_embed( string $html, string $title ): array {
		$result = [
			'track'  => '',
			'artist' => '',
			'album'  => '',
		];

		// Spotify oEmbed title format is usually just the track name.
		// The artist appears in the iframe title attribute like:
		// title="Spotify Embed: Track Name"
		// But artist info is in the page, not directly accessible via oEmbed.

		// Try to parse from the title if it contains " by " or " - ".
		if ( preg_match( '/^(.+?)\s+by\s+(.+)$/i', $title, $matches ) ) {
			$result['track']  = trim( $matches[1] );
			$result['artist'] = trim( $matches[2] );
		} elseif ( preg_match( '/^(.+?)\s*[-–]\s*(.+)$/', $title, $matches ) ) {
			// Could be "Artist - Track" or "Track - Artist", hard to know.
			// Assume "Track - Additional Info" format for Spotify.
			$result['track'] = trim( $matches[1] );
		}

		// If title is clean (no separators), it's just the track name.
		if ( empty( $result['track'] ) ) {
			$result['track'] = $title;
		}

		return $result;
	}

	/**
	 * Clean oEmbed title by removing artist suffix.
	 *
	 * @param string $title       Full title.
	 * @param string $author_name Author/artist name.
	 * @return string Clean track title.
	 */
	private function clean_oembed_title( string $title, string $author_name ): string {
		// Remove " - song and lyrics by Artist" suffix (Spotify).
		$title = preg_replace( '/\s*[-–]\s*song and lyrics by\s*.+$/i', '', $title );

		// Remove " by Artist" suffix.
		$title = preg_replace( '/\s+by\s+' . preg_quote( $author_name, '/' ) . '$/i', '', $title );

		return trim( $title );
	}

	/**
	 * Parse track title in "Artist - Track" or "Track by Artist" format.
	 *
	 * @param string $title Full title string.
	 * @return array Array with 'track' and 'artist' keys.
	 */
	private function parse_track_title( string $title ): array {
		$result = [
			'track'  => $title,
			'artist' => '',
		];

		// Try "Artist - Track" format.
		if ( preg_match( '/^(.+?)\s*[-–]\s*(.+)$/', $title, $matches ) ) {
			$result['artist'] = trim( $matches[1] );
			$result['track']  = trim( $matches[2] );
		} elseif ( preg_match( '/^(.+?)\s+by\s+(.+)$/i', $title, $matches ) ) {
			// Try "Track by Artist" format.
			$result['track']  = trim( $matches[1] );
			$result['artist'] = trim( $matches[2] );
		}

		return $result;
	}

	/**
	 * Parse URL directly when oEmbed fails.
	 *
	 * @param string $url Music service URL.
	 * @return array|null Parsed data or null.
	 */
	private function parse_url_directly( string $url ): ?array {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		// Spotify: open.spotify.com/track/ID.
		if ( strpos( $host, 'spotify.com' ) !== false ) {
			if ( preg_match( '/\/(track|album|artist)\/([a-zA-Z0-9]+)/', $url, $matches ) ) {
				return [
					'url'      => $url,
					'provider' => 'Spotify',
					'type'     => $matches[1],
					'id'       => $matches[2],
					// We'd need Spotify API to get actual metadata.
					'track'    => '',
					'artist'   => '',
					'note'     => __( 'Paste a Spotify track URL to auto-fill metadata.', 'post-kinds-for-indieweb-in-block-themes' ),
				];
			}
		}

		// Apple Music.
		if ( strpos( $host, 'music.apple.com' ) !== false ) {
			return [
				'url'      => $url,
				'provider' => 'Apple Music',
			];
		}

		// YouTube / YouTube Music.
		if ( strpos( $host, 'youtube.com' ) !== false || strpos( $host, 'youtu.be' ) !== false ) {
			return [
				'url'      => $url,
				'provider' => 'YouTube',
			];
		}

		return null;
	}

	/**
	 * Lookup music.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function lookup_music( \WP_REST_Request $request ) {
		$query  = $request->get_param( 'q' );
		$artist = $request->get_param( 'artist' );
		$source = $request->get_param( 'source' );

		try {
			switch ( $source ) {
				case 'lastfm':
					$api = new LastFM();
					break;
				case 'listenbrainz':
					$api = new ListenBrainz();
					break;
				case 'musicbrainz':
				default:
					$api = new MusicBrainz();
					break;
			}

			$results = $api->search( $query, $artist );

			return rest_ensure_response( $results );
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'lookup_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Lookup watch URL (IMDB, TMDB, Trakt, Letterboxd).
	 *
	 * Parses a URL from movie/TV services and extracts metadata.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function lookup_watch_url( \WP_REST_Request $request ) {
		$url = $request->get_param( 'url' );

		if ( empty( $url ) ) {
			return new \WP_Error(
				'missing_url',
				__( 'URL is required.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 400 ]
			);
		}

		try {
			$result = $this->parse_watch_url( $url );

			if ( ! $result ) {
				return new \WP_Error(
					'parse_failed',
					__( 'Could not extract movie/TV info from this URL. Try IMDB, TMDB, or Trakt URLs.', 'post-kinds-for-indieweb-in-block-themes' ),
					[ 'status' => 400 ]
				);
			}

			return rest_ensure_response( $result );
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'lookup_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Parse a watch service URL to extract movie/TV metadata.
	 *
	 * Supports:
	 * - IMDB: imdb.com/title/tt1234567
	 * - TMDB: themoviedb.org/movie/123 or /tv/456
	 * - Trakt: trakt.tv/movies/slug or /shows/slug
	 * - Letterboxd: letterboxd.com/film/slug
	 *
	 * @param string $url Watch service URL.
	 * @return array|null Movie/TV metadata or null on failure.
	 */
	private function parse_watch_url( string $url ): ?array {
		$parsed = wp_parse_url( $url );
		$host   = normalize_host( (string) ( $parsed['host'] ?? '' ) );
		$path   = $parsed['path'] ?? '';

		// IMDB: imdb.com/title/tt1234567.
		if ( 'imdb.com' === $host || 'm.imdb.com' === $host ) {
			return $this->parse_imdb_url( $path );
		}

		// TMDB: themoviedb.org/movie/123 or /tv/456.
		if ( 'themoviedb.org' === $host ) {
			return $this->parse_tmdb_url( $path );
		}

		// Trakt: trakt.tv/movies/slug or /shows/slug.
		if ( 'trakt.tv' === $host ) {
			return $this->parse_trakt_url( $path );
		}

		// Letterboxd: letterboxd.com/film/slug.
		if ( 'letterboxd.com' === $host ) {
			return $this->parse_letterboxd_url( $path, $url );
		}

		return null;
	}

	/**
	 * Parse IMDB URL and fetch metadata via TMDB.
	 *
	 * @param string $path URL path.
	 * @return array|null Movie/TV metadata.
	 * @throws \Exception If credentials are missing or API request fails.
	 */
	private function parse_imdb_url( string $path ): ?array {
		// Extract IMDB ID (tt followed by digits).
		if ( ! preg_match( '/\/title\/(tt\d+)/', $path, $matches ) ) {
			return null;
		}

		$imdb_id = $matches[1];

		// Get TMDB credentials.
		$credentials  = get_option( 'pkiw_api_credentials', [] );
		$tmdb_creds   = $credentials['tmdb'] ?? [];
		$access_token = $tmdb_creds['access_token'] ?? '';
		$api_key      = $tmdb_creds['api_key'] ?? '';
		$is_enabled   = ! empty( $tmdb_creds['enabled'] );

		// Check if TMDB is enabled.
		if ( ! $is_enabled ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not output directly.
			throw new \Exception( __( 'IMDB lookup requires TMDB to be enabled. Enable TMDB in Settings > API Connections.', 'post-kinds-for-indieweb-in-block-themes' ) );
		}

		// IMDB lookup requires TMDB credentials.
		if ( ! $access_token && ! $api_key ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not output directly.
			throw new \Exception( __( 'IMDB lookup requires TMDB API credentials. Add your TMDB API Read Access Token in Settings > API Connections.', 'post-kinds-for-indieweb-in-block-themes' ) );
		}

		// Build URL - use API key as query param if no access token.
		$url = 'https://api.themoviedb.org/3/find/' . $imdb_id . '?external_source=imdb_id';
		if ( ! $access_token && $api_key ) {
			$url .= '&api_key=' . $api_key;
		}

		// Build headers.
		$headers = [ 'Accept' => 'application/json' ];
		if ( $access_token ) {
			$headers['Authorization'] = 'Bearer ' . $access_token;
		}

		// TMDB find endpoint searches by external ID.
		$response = wp_remote_get(
			$url,
			[
				'timeout' => 30,
				'headers' => $headers,
			]
		);

		if ( is_wp_error( $response ) ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not output directly.
			throw new \Exception(
				sprintf(
					/* translators: %s: Error message */
					__( 'TMDB API request failed: %s', 'post-kinds-for-indieweb-in-block-themes' ),
					esc_html( $response->get_error_message() )
				)
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );
		$data        = json_decode( $body, true );

		// Check for HTTP errors.
		if ( $status_code >= 400 ) {
			$error_message = $data['status_message'] ?? __( 'Unknown API error', 'post-kinds-for-indieweb-in-block-themes' );
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not output directly.
			throw new \Exception(
				sprintf(
					/* translators: 1: HTTP status code, 2: Error message */
					__( 'TMDB API error (%1$d): %2$s', 'post-kinds-for-indieweb-in-block-themes' ),
					$status_code,
					esc_html( $error_message )
				)
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		// Check for API errors in response body.
		if ( isset( $data['success'] ) && false === $data['success'] ) {
			$error_message = $data['status_message'] ?? __( 'API returned an error', 'post-kinds-for-indieweb-in-block-themes' );
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not output directly.
			throw new \Exception(
				sprintf(
					/* translators: %s: Error message */
					__( 'TMDB error: %s', 'post-kinds-for-indieweb-in-block-themes' ),
					esc_html( $error_message )
				)
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		// Check movie results first.
		if ( ! empty( $data['movie_results'][0] ) ) {
			$movie = $data['movie_results'][0];
			return $this->normalize_tmdb_result( $movie, 'movie', $imdb_id );
		}

		// Check TV results.
		if ( ! empty( $data['tv_results'][0] ) ) {
			$tv = $data['tv_results'][0];
			return $this->normalize_tmdb_result( $tv, 'tv', $imdb_id );
		}

		// No results found for this IMDB ID.
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not output directly.
		throw new \Exception(
			sprintf(
				/* translators: %s: IMDB ID */
				__( 'No movie or TV show found for IMDB ID: %s', 'post-kinds-for-indieweb-in-block-themes' ),
				esc_html( $imdb_id )
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}

	/**
	 * Parse TMDB URL and fetch metadata.
	 *
	 * @param string $path URL path.
	 * @return array|null Movie/TV metadata.
	 */
	private function parse_tmdb_url( string $path ): ?array {
		$tmdb = new TMDB();

		// Movie: /movie/123 or /movie/123-title-slug.
		if ( preg_match( '/\/movie\/(\d+)/', $path, $matches ) ) {
			$result = $tmdb->get_movie( (int) $matches[1] );
			if ( $result ) {
				return $this->normalize_watch_result( $result, 'tmdb' );
			}
		}

		// TV: /tv/456 or /tv/456-title-slug.
		if ( preg_match( '/\/tv\/(\d+)/', $path, $matches ) ) {
			$result = $tmdb->get_tv( (int) $matches[1] );
			if ( $result ) {
				return $this->normalize_watch_result( $result, 'tmdb' );
			}
		}

		return null;
	}

	/**
	 * Parse Trakt URL and fetch metadata.
	 *
	 * @param string $path URL path.
	 * @return array|null Movie/TV metadata.
	 */
	private function parse_trakt_url( string $path ): ?array {
		$trakt = new Trakt();

		// Movie: /movies/slug-name or /movies/slug-name-2010.
		if ( preg_match( '/\/movies\/([^\/]+)/', $path, $matches ) ) {
			$result = $trakt->get_movie( $matches[1] );
			if ( $result ) {
				return $this->normalize_watch_result( $result, 'trakt' );
			}
		}

		// TV Show: /shows/slug-name.
		if ( preg_match( '/\/shows\/([^\/]+)/', $path, $matches ) ) {
			$result = $trakt->get_show( $matches[1] );
			if ( $result ) {
				return $this->normalize_watch_result( $result, 'trakt' );
			}
		}

		return null;
	}

	/**
	 * Parse Letterboxd URL and fetch metadata via TMDB.
	 *
	 * Letterboxd doesn't have a public API, so we scrape the page for TMDB ID.
	 *
	 * @param string $path URL path.
	 * @param string $url  Full URL.
	 * @return array|null Movie/TV metadata.
	 */
	private function parse_letterboxd_url( string $path, string $url ): ?array {
		// Film: /film/slug or /film/slug/.
		if ( preg_match( '/\/film\/([^\/]+)/', $path, $matches ) ) {
			// Fetch the Letterboxd page and look for TMDB link.
			$response = wp_safe_remote_get(
				$url,
				[
					'timeout'            => 15,
					'user-agent'         => 'Mozilla/5.0 (compatible; WordPress/' . get_bloginfo( 'version' ) . ')',
					'reject_unsafe_urls' => true,
				]
			);

			if ( is_wp_error( $response ) ) {
				return null;
			}

			$body = wp_remote_retrieve_body( $response );

			// Letterboxd pages contain data-tmdb-id attribute or link to TMDB.
			if ( preg_match( '/data-tmdb-id="(\d+)"/', $body, $tmdb_match ) ) {
				$tmdb   = new TMDB();
				$result = $tmdb->get_movie( (int) $tmdb_match[1] );
				if ( $result ) {
					$normalized                   = $this->normalize_watch_result( $result, 'tmdb' );
					$normalized['letterboxd_url'] = $url;
					return $normalized;
				}
			}

			// Alternative: look for themoviedb.org link on the page.
			if ( preg_match( '/href="https?:\/\/(?:www\.)?themoviedb\.org\/movie\/(\d+)"/', $body, $tmdb_match ) ) {
				$tmdb   = new TMDB();
				$result = $tmdb->get_movie( (int) $tmdb_match[1] );
				if ( $result ) {
					$normalized                   = $this->normalize_watch_result( $result, 'tmdb' );
					$normalized['letterboxd_url'] = $url;
					return $normalized;
				}
			}

			// Fallback: Try to extract title from page and search TMDB.
			if ( preg_match( '/<meta property="og:title" content="([^"]+)"/', $body, $title_match ) ) {
				$title = html_entity_decode( $title_match[1], ENT_QUOTES, 'UTF-8' );
				// Remove year if present: "Movie Title (2023)".
				$title = preg_replace( '/\s*\(\d{4}\)\s*$/', '', $title );

				$tmdb    = new TMDB();
				$results = $tmdb->search_movies( $title );
				if ( ! empty( $results[0] ) ) {
					$normalized                   = $this->normalize_watch_result( $results[0], 'tmdb' );
					$normalized['letterboxd_url'] = $url;
					return $normalized;
				}
			}
		}

		return null;
	}

	/**
	 * Normalize TMDB find result.
	 *
	 * @param array  $item    Raw TMDB item.
	 * @param string $type    Content type (movie or tv).
	 * @param string $imdb_id IMDB ID.
	 * @return array Normalized result.
	 */
	private function normalize_tmdb_result( array $item, string $type, string $imdb_id ): array {
		$image_base = 'https://image.tmdb.org/t/p/w342';

		return [
			'title'    => $item['title'] ?? $item['name'] ?? '',
			'year'     => substr( $item['release_date'] ?? $item['first_air_date'] ?? '', 0, 4 ),
			'poster'   => ! empty( $item['poster_path'] ) ? $image_base . $item['poster_path'] : '',
			'overview' => $item['overview'] ?? '',
			'type'     => $type,
			'tmdb_id'  => $item['id'] ?? 0,
			'imdb_id'  => $imdb_id,
			'provider' => 'tmdb',
		];
	}

	/**
	 * Normalize watch result from various APIs.
	 *
	 * @param array  $result   API result.
	 * @param string $provider Provider name.
	 * @return array Normalized result.
	 */
	private function normalize_watch_result( array $result, string $provider ): array {
		return [
			'title'    => $result['title'] ?? '',
			'year'     => $result['year'] ?? '',
			'poster'   => $result['poster'] ?? '',
			'overview' => $result['overview'] ?? '',
			'type'     => $result['type'] ?? 'movie',
			'tmdb_id'  => $result['tmdb_id'] ?? 0,
			'imdb_id'  => $result['imdb_id'] ?? '',
			'trakt_id' => $result['trakt_id'] ?? 0,
			'provider' => $provider,
		];
	}

	/**
	 * Lookup video (movie/TV).
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function lookup_video( \WP_REST_Request $request ) {
		$query  = $request->get_param( 'q' );
		$type   = $request->get_param( 'type' );
		$year   = $request->get_param( 'year' );
		$source = $request->get_param( 'source' );

		try {
			switch ( $source ) {
				case 'trakt':
					$api = new Trakt();
					break;
				case 'tvmaze':
					$api = new TVmaze();
					break;
				case 'simkl':
					$api = new Simkl();
					break;
				case 'tmdb':
				default:
					$api = new TMDB();
					break;
			}

			$results = $api->search( $query, $type, $year );

			return rest_ensure_response( $results );
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'lookup_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Lookup book.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function lookup_book( \WP_REST_Request $request ) {
		$query  = $request->get_param( 'q' );
		$isbn   = $request->get_param( 'isbn' );
		$author = $request->get_param( 'author' );
		$source = $request->get_param( 'source' );

		try {
			switch ( $source ) {
				case 'hardcover':
					$api = new Hardcover();
					break;
				case 'googlebooks':
					$api = new GoogleBooks();
					break;
				case 'openlibrary':
				default:
					$api = new OpenLibrary();
					break;
			}

			if ( $isbn ) {
				$results = $api->get_by_isbn( $isbn );
			} else {
				$results = $api->search( $query, $author );
			}

			return rest_ensure_response( $results );
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'lookup_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Lookup podcast.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function lookup_podcast( \WP_REST_Request $request ) {
		$query = $request->get_param( 'q' );
		$feed  = $request->get_param( 'feed' );

		try {
			$api = new PodcastIndex();

			if ( $feed ) {
				$podcast = $api->get_by_feed_url( $feed );
				$results = null === $podcast ? [] : [ $podcast ];
			} else {
				$results = $api->search( $query );
			}

			return rest_ensure_response( $results );
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'lookup_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Lookup venue.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function lookup_venue( \WP_REST_Request $request ) {
		$query  = $request->get_param( 'q' );
		$lat    = $request->get_param( 'lat' );
		$lng    = $request->get_param( 'lng' );
		$source = $request->get_param( 'source' );

		try {
			switch ( $source ) {
				case 'nominatim':
					$api = new Nominatim();
					break;
				case 'foursquare':
				default:
					$api = new Foursquare();
					break;
			}

			// Foursquare takes a place name before the point. Nominatim reads the phrase only.
			$results = $api->search( $query, null, $lat, $lng );

			return rest_ensure_response( $results );
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'lookup_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Look up game by name or ID.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function lookup_game( \WP_REST_Request $request ) { // phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded -- Complex multi-source lookup.
		$query  = $request->get_param( 'q' );
		$source = $request->get_param( 'source' ) ?? 'bgg';
		$type   = $request->get_param( 'type' ) ?? 'boardgame';
		$id     = $request->get_param( 'id' );

		// Validate that either q or id is provided.
		if ( empty( $query ) && empty( $id ) ) {
			return new \WP_Error(
				'missing_params',
				__( 'Either search query (q) or game ID (id) is required.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 400 ]
			);
		}

		/**
		 * Filters a game lookup before the built-in sources run.
		 *
		 * Return a response or WP_Error to answer the request, or null to
		 * let BoardGameGeek or RAWG answer it. The Games Collector
		 * integration answers `source=local` here.
		 *
		 * @since 1.11.0
		 *
		 * @param mixed            $pre     Default null.
		 * @param \WP_REST_Request $request Lookup request.
		 */
		$pre = apply_filters( 'pkiw_lookup_game_pre', null, $request );
		if ( null !== $pre ) {
			return rest_ensure_response( $pre );
		}

		try {
			// Handle direct ID lookup.
			if ( ! empty( $id ) ) {
				if ( 'rawg' === $source ) {
					$api = new RAWG();
					if ( ! $api->is_configured() ) {
						return new \WP_Error(
							'api_not_configured',
							__( 'RAWG API is not configured. Add your API key in Settings > API Connections.', 'post-kinds-for-indieweb-in-block-themes' ),
							[ 'status' => 400 ]
						);
					}
					$result = $api->get_by_id( $id );
				} else {
					$api = new BoardGameGeek();
					if ( ! $api->is_configured() ) {
						return new \WP_Error(
							'api_not_configured',
							__( 'BoardGameGeek API is not configured. Add your API token in Settings > Reactions > API Connections.', 'post-kinds-for-indieweb-in-block-themes' ),
							[ 'status' => 400 ]
						);
					}
					$result = $api->get_by_id( $id );
					if ( $result ) {
						$result = $api->normalize_result( $result );
					}
				}

				if ( ! $result ) {
					return new \WP_Error(
						'game_not_found',
						__( 'Game not found.', 'post-kinds-for-indieweb-in-block-themes' ),
						[ 'status' => 404 ]
					);
				}

				return rest_ensure_response( $result );
			}

			// Search for games.
			if ( 'rawg' === $source ) {
				$api = new RAWG();
				if ( ! $api->is_configured() ) {
					return new \WP_Error(
						'api_not_configured',
						__( 'RAWG API is not configured. Add your API key in Settings > API Connections.', 'post-kinds-for-indieweb-in-block-themes' ),
						[ 'status' => 400 ]
					);
				}
				$results = $api->search( $query );
			} else {
				$api = new BoardGameGeek();
				if ( ! $api->is_configured() ) {
					return new \WP_Error(
						'api_not_configured',
						__( 'BoardGameGeek API is not configured. Add your API token in Settings > Reactions > API Connections.', 'post-kinds-for-indieweb-in-block-themes' ),
						[ 'status' => 400 ]
					);
				}
				$results = $api->search( $query, $type );

				// Enrich results with cover images (fetch details for top 5 results).
				$enriched_results = [];
				$count            = 0;

				foreach ( $results as $item ) {
					$result = [
						'id'     => $item['id'],
						'title'  => $item['name'],
						'year'   => $item['year'],
						'type'   => $item['type'],
						'source' => 'bgg',
						// The ID lookup's citation URL, built from the row alone.
						'url'    => esc_url_raw( $api->get_game_url( (string) $item['id'], (string) $item['type'] ) ),
					];

					// Fetch full details for first 5 results to get cover images and real thing types.
					if ( $count < 5 ) {
						$details = $api->get_by_id( $item['id'] );
						if ( $details ) {
							$result['cover']      = $details['image'] ?? $details['thumbnail'] ?? '';
							$result['thumbnail']  = $details['thumbnail'] ?? '';
							$result['designers']  = $details['designers'] ?? [];
							$result['publishers'] = $details['publishers'] ?? [];
							if ( ! empty( $details['type'] ) ) {
								$result['type'] = (string) $details['type'];
								$result['url']  = esc_url_raw( $api->get_game_url( (string) $item['id'], $result['type'] ) );
							}
						}
					}

					$enriched_results[] = $result;
					++$count;
				}

				$results = $enriched_results;
			}

			return rest_ensure_response( $results );
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'lookup_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Look up a comic issue in Metron.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function lookup_comic( \WP_REST_Request $request ) {
		$query  = (string) $request->get_param( 'q' );
		$number = (string) $request->get_param( 'number' );
		$upc    = (string) $request->get_param( 'upc' );
		$id     = (string) $request->get_param( 'id' );

		if ( '' === $id && '' === $upc && '' === $query ) {
			return new \WP_Error(
				'pkiw_metron_missing_query',
				__( 'Provide a Metron ID, UPC, or comic series name.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 400 ]
			);
		}

		$api = new Metron();
		if ( ! $api->is_configured() ) {
			return new \WP_Error(
				'pkiw_metron_not_configured',
				__( 'Add a Metron API token in Settings → APIs.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 400 ]
			);
		}

		try {
			if ( '' !== $id ) {
				$result  = $api->get_by_id( $id );
				$results = null === $result ? [] : [ $result ];
			} elseif ( '' !== $upc ) {
				$results = $api->get_by_upc( $upc );
			} else {
				$results = $api->search( $query, $number );
			}

			return rest_ensure_response( $results );
		} catch ( \Exception $error ) {
			return new \WP_Error(
				'lookup_failed',
				__( 'Comic lookup failed.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 502 ]
			);
		}
	}

	/**
	 * Geocode address or reverse geocode coordinates.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function geocode( \WP_REST_Request $request ) {
		$address = $request->get_param( 'address' );
		$lat     = $request->get_param( 'lat' );
		$lng     = $request->get_param( 'lng' );

		try {
			$api = new Nominatim();

			if ( $address ) {
				$result = $api->geocode( $address );
			} elseif ( $lat && $lng ) {
				$result = $api->reverse( (float) $lat, (float) $lng );
			} else {
				return new \WP_Error(
					'missing_params',
					__( 'Provide either address or lat/lng coordinates.', 'post-kinds-for-indieweb-in-block-themes' ),
					[ 'status' => 400 ]
				);
			}

			return rest_ensure_response( $result );
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'geocode_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Search for locations via Nominatim proxy with throttling.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function location_search( \WP_REST_Request $request ) {
		$query = $request->get_param( 'query' );

		// Check throttle - use separate key for Nominatim to allow fallback from Foursquare.
		$throttle_key = 'pkiw_nominatim_throttle_' . get_current_user_id();
		$last_request = get_transient( $throttle_key );

		if ( $last_request && ( time() - $last_request ) < 1 ) {
			return new \WP_Error(
				'rate_limited',
				__( 'Please wait a moment before searching again.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 429 ]
			);
		}

		set_transient( $throttle_key, time(), 60 );

		try {
			$api     = new Nominatim();
			$results = $api->search( $query );

			return rest_ensure_response( $results );
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'search_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Reverse geocode coordinates via Nominatim proxy with throttling.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function location_reverse( \WP_REST_Request $request ) {
		$lat = (float) $request->get_param( 'lat' );
		$lon = (float) $request->get_param( 'lon' );

		// Validate coordinates.
		if ( $lat < -90 || $lat > 90 || $lon < -180 || $lon > 180 ) {
			return new \WP_Error(
				'invalid_coordinates',
				__( 'Invalid coordinates provided.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 400 ]
			);
		}

		// Check throttle.
		$throttle_key = 'pkiw_location_throttle_' . get_current_user_id();
		$last_request = get_transient( $throttle_key );

		if ( $last_request && ( time() - $last_request ) < 1 ) {
			return new \WP_Error(
				'rate_limited',
				__( 'Please wait a moment before searching again.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 429 ]
			);
		}

		set_transient( $throttle_key, time(), 60 );

		try {
			$api    = new Nominatim();
			$result = $api->reverse( $lat, $lon );

			if ( ! $result ) {
				return new \WP_Error(
					'not_found',
					__( 'No location found for these coordinates.', 'post-kinds-for-indieweb-in-block-themes' ),
					[ 'status' => 404 ]
				);
			}

			return rest_ensure_response( $result );
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'reverse_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Search for venues via Foursquare API.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function location_venues( \WP_REST_Request $request ) {
		$query = $request->get_param( 'query' );
		$lat   = $request->get_param( 'lat' );
		$lon   = $request->get_param( 'lon' );

		// Check throttle - use separate key for Foursquare.
		$throttle_key = 'pkiw_foursquare_throttle_' . get_current_user_id();
		$last_request = get_transient( $throttle_key );

		if ( $last_request && ( time() - $last_request ) < 1 ) {
			return new \WP_Error(
				'rate_limited',
				__( 'Please wait a moment before searching again.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 429 ]
			);
		}

		set_transient( $throttle_key, time(), 60 );

		try {
			$api = new Foursquare();

			// Check if Foursquare is configured.
			if ( ! $api->test_connection() ) {
				return new \WP_Error(
					'foursquare_not_configured',
					__( 'Foursquare API is not configured. Please add your API key in Settings > APIs.', 'post-kinds-for-indieweb-in-block-themes' ),
					[ 'status' => 400 ]
				);
			}

			if ( $lat && $lon && ! $query ) {
				// Nearby search.
				$results = $api->search_nearby( (float) $lat, (float) $lon );
			} elseif ( $query ) {
				// Query search, optionally with location bias.
				$results = $api->search( $query, null, $lat ? (float) $lat : null, $lon ? (float) $lon : null );
			} else {
				return new \WP_Error(
					'missing_params',
					__( 'Provide either a search query or lat/lon coordinates.', 'post-kinds-for-indieweb-in-block-themes' ),
					[ 'status' => 400 ]
				);
			}

			return rest_ensure_response( $results );
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'venue_search_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Get details by ID.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_details( \WP_REST_Request $request ) {
		$type   = $request->get_param( 'type' );
		$id     = $request->get_param( 'id' );
		$source = $request->get_param( 'source' );

		try {
			$api = $this->get_api_for_type( $type, $source );

			if ( ! $api ) {
				return new \WP_Error(
					'invalid_type',
					__( 'Invalid content type.', 'post-kinds-for-indieweb-in-block-themes' ),
					[ 'status' => 400 ]
				);
			}

			$result = $api->get_by_id( $id );

			return rest_ensure_response( $result );
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'details_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Get API instance for content type.
	 *
	 * @param string      $type   Content type.
	 * @param string|null $source Preferred source.
	 * @return object|null API instance or null.
	 */
	private function get_api_for_type( string $type, ?string $source = null ): ?object {
		switch ( $type ) {
			case 'music':
				return 'lastfm' === $source ? new LastFM() : new MusicBrainz();
			case 'movie':
			case 'tv':
				return 'trakt' === $source ? new Trakt() : new TMDB();
			case 'book':
				return 'hardcover' === $source ? new Hardcover() : new OpenLibrary();
			case 'podcast':
				return new PodcastIndex();
			case 'venue':
				return 'nominatim' === $source ? new Nominatim() : new Foursquare();
			default:
				return null;
		}
	}

	// =========================================================================
	// Import Callbacks
	// =========================================================================

	/**
	 * Import from external service.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function import_from_service( \WP_REST_Request $request ) {
		$service     = $request->get_param( 'service' );
		$date_from   = $request->get_param( 'date_from' );
		$date_to     = $request->get_param( 'date_to' );
		$limit       = $request->get_param( 'limit' );
		$dry_run     = $request->get_param( 'dry_run' );
		$post_status = $request->get_param( 'post_status' );

		try {
			$import_manager = new Import_Manager();

			$result = $import_manager->start_import(
				$service,
				[
					'date_from'   => $date_from,
					'date_to'     => $date_to,
					'limit'       => $limit,
					'dry_run'     => $dry_run,
					'post_status' => $post_status,
				]
			);

			if ( empty( $result['success'] ) ) {
				return new \WP_Error(
					'import_failed',
					$result['error'] ?? __( 'Import failed to start.', 'post-kinds-for-indieweb-in-block-themes' ),
					[ 'status' => 400 ]
				);
			}

			return rest_ensure_response(
				[
					'job_id'  => $result['job_id'],
					'message' => __( 'Import started.', 'post-kinds-for-indieweb-in-block-themes' ),
					'status'  => 'processing',
				]
			);
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'import_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Get import status.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_import_status( \WP_REST_Request $request ) {
		// get_param() would let the body or query string name another job.
		$job_id = $request->get_url_params()['job_id'];

		$import_manager = new Import_Manager();
		$status         = $import_manager->get_status( $job_id );

		if ( ! $status ) {
			return new \WP_Error(
				'job_not_found',
				__( 'Import job not found.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 404 ]
			);
		}

		return rest_ensure_response( $status );
	}

	/**
	 * Cancel import.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function cancel_import( \WP_REST_Request $request ) {
		// get_param() would let the body or query string name another job.
		$job_id = $request->get_url_params()['job_id'];

		$import_manager = new Import_Manager();
		$result         = $import_manager->cancel_import( $job_id );

		if ( ! $result ) {
			return new \WP_Error(
				'cancel_failed',
				__( 'Could not cancel import.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 409 ]
			);
		}

		return rest_ensure_response(
			[
				'message' => __( 'Import cancelled.', 'post-kinds-for-indieweb-in-block-themes' ),
			]
		);
	}

	// =========================================================================
	// Webhook Callbacks
	// =========================================================================

	/**
	 * Handle ListenBrainz webhook.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function webhook_listenbrainz( \WP_REST_Request $request ) {
		$handler = new Webhook_Handler();
		return $handler->handle_request( $request, 'listenbrainz', true );
	}

	/**
	 * Handle Trakt webhook.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function webhook_trakt( \WP_REST_Request $request ) {
		$handler = new Webhook_Handler();
		return $handler->handle_request( $request, 'trakt', true );
	}

	/**
	 * Handle Plex webhook.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function webhook_plex( \WP_REST_Request $request ) {
		$handler = new Webhook_Handler();
		return $handler->handle_request( $request, 'plex', true );
	}

	/**
	 * Handle Jellyfin webhook.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function webhook_jellyfin( \WP_REST_Request $request ) {
		$handler = new Webhook_Handler();
		return $handler->handle_request( $request, 'jellyfin', true );
	}

	/**
	 * Handle generic webhook.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function webhook_generic( \WP_REST_Request $request ) {
		$handler = new Webhook_Handler();
		return $handler->handle_request( $request, 'generic', true );
	}

	// =========================================================================
	// OAuth Callbacks
	// =========================================================================

	/**
	 * Handle OAuth callback.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If token exchange fails.
	 */
	public function oauth_callback( \WP_REST_Request $request ) {
		$service = $request->get_param( 'service' );
		$code    = $request->get_param( 'code' );
		$state   = $request->get_param( 'state' );

		// hash_equals() fatals on non-strings (PHP 8) — a callback hit
		// without state or with a mangled param must 400, not 500.
		if ( ! is_string( $state ) || '' === $state || ! is_string( $code ) || '' === $code ) {
			return new \WP_Error(
				'invalid_request',
				__( 'Missing OAuth code or state. Please try connecting again.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 400 ]
			);
		}

		// Verify state.
		$saved_state = get_transient( 'pkiw_oauth_state_' . $service );

		if ( ! is_string( $saved_state ) || '' === $saved_state || ! hash_equals( $saved_state, $state ) ) {
			return new \WP_Error(
				'invalid_state',
				__( 'Invalid OAuth state. Please try again.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 400 ]
			);
		}

		delete_transient( 'pkiw_oauth_state_' . $service );

		try {
			$api = $this->get_oauth_api( $service );

			if ( ! $api ) {
				throw new \Exception( __( 'Unknown service.', 'post-kinds-for-indieweb-in-block-themes' ) );
			}

			$tokens = $api->exchange_code( $code );

			// Store tokens securely.
			update_option( 'pkiw_' . $service . '_access_token', $tokens['access_token'] );

			if ( isset( $tokens['refresh_token'] ) ) {
				update_option( 'pkiw_' . $service . '_refresh_token', $tokens['refresh_token'] );
			}

			if ( isset( $tokens['expires_in'] ) ) {
				update_option(
					'pkiw_' . $service . '_token_expires',
					time() + $tokens['expires_in']
				);
			}

			// Redirect back to settings page.
			wp_safe_redirect(
				admin_url( 'options-general.php?page=post-kinds-indieweb&tab=apis&connected=' . $service )
			);
			exit;
		} catch ( \Exception $e ) {
			wp_safe_redirect(
				admin_url( 'options-general.php?page=post-kinds-indieweb&tab=apis&error=' . rawurlencode( $e->getMessage() ) )
			);
			exit;
		}
	}

	/**
	 * Get OAuth authorization URL.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If service is unknown.
	 */
	public function get_oauth_url( \WP_REST_Request $request ) {
		$service = $request->get_param( 'service' );

		try {
			$api = $this->get_oauth_api( $service );

			if ( ! $api ) {
				throw new \Exception( __( 'Unknown service.', 'post-kinds-for-indieweb-in-block-themes' ) );
			}

			// Generate state token.
			$state = wp_generate_password( 32, false );
			set_transient( 'pkiw_oauth_state_' . $service, $state, HOUR_IN_SECONDS );

			$url = $api->get_authorization_url( $state );

			return rest_ensure_response( [ 'url' => $url ] );
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'oauth_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Revoke OAuth token.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function revoke_oauth( \WP_REST_Request $request ) {
		$service = $request->get_param( 'service' );

		try {
			$api = $this->get_oauth_api( $service );

			if ( $api && method_exists( $api, 'revoke_token' ) ) {
				$access_token = get_option( 'pkiw_' . $service . '_access_token' );
				if ( $access_token ) {
					$api->revoke_token( $access_token );
				}
			}

			// Delete stored tokens.
			delete_option( 'pkiw_' . $service . '_access_token' );
			delete_option( 'pkiw_' . $service . '_refresh_token' );
			delete_option( 'pkiw_' . $service . '_token_expires' );

			return rest_ensure_response(
				[
					'message' => __( 'Connection revoked.', 'post-kinds-for-indieweb-in-block-themes' ),
				]
			);
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'revoke_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Get OAuth connection status.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function get_oauth_status( \WP_REST_Request $request ) {
		$service = $request->get_param( 'service' );

		$access_token = get_option( 'pkiw_' . $service . '_access_token' );
		$expires      = get_option( 'pkiw_' . $service . '_token_expires' );

		$connected = ! empty( $access_token );
		$expired   = $expires && $expires < time();

		$response = [
			'connected' => $connected && ! $expired,
			'expired'   => $expired,
		];

		// Try to get user info if connected.
		if ( $connected && ! $expired ) {
			try {
				$api = $this->get_oauth_api( $service );
				if ( $api && method_exists( $api, 'get_user' ) ) {
					$user             = $api->get_user();
					$response['user'] = $user;
				}
			} catch ( \Exception $e ) {
				$response['error'] = esc_html( $e->getMessage() );
			}
		}

		return rest_ensure_response( $response );
	}

	/**
	 * Get OAuth API instance.
	 *
	 * @param string $service Service name.
	 * @return object|null API instance or null.
	 */
	private function get_oauth_api( string $service ): ?object {
		switch ( $service ) {
			case 'trakt':
				return new Trakt();
			case 'foursquare':
				return new Foursquare();
			case 'lastfm':
				return new LastFM();
			default:
				return null;
		}
	}

	// =========================================================================
	// Settings Callbacks
	// =========================================================================

	/**
	 * Get API settings.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_api_settings() {
		$settings = [
			'tmdb_api_key'             => get_option( 'pkiw_tmdb_api_key', '' ),
			'trakt_client_id'          => get_option( 'pkiw_trakt_client_id', '' ),
			'trakt_client_secret'      => get_option( 'pkiw_trakt_client_secret', '' ) ? '••••••••' : '',
			'lastfm_api_key'           => get_option( 'pkiw_lastfm_api_key', '' ),
			'lastfm_api_secret'        => get_option( 'pkiw_lastfm_api_secret', '' ) ? '••••••••' : '',
			'listenbrainz_token'       => get_option( 'pkiw_listenbrainz_token', '' ) ? '••••••••' : '',
			'simkl_client_id'          => get_option( 'pkiw_simkl_client_id', '' ),
			'foursquare_client_id'     => get_option( 'pkiw_foursquare_client_id', '' ),
			'foursquare_client_secret' => get_option( 'pkiw_foursquare_client_secret', '' ) ? '••••••••' : '',
			'hardcover_api_key'        => get_option( 'pkiw_hardcover_api_key', '' ) ? '••••••••' : '',
			'podcastindex_api_key'     => get_option( 'pkiw_podcastindex_api_key', '' ),
			'podcastindex_api_secret'  => get_option( 'pkiw_podcastindex_api_secret', '' ) ? '••••••••' : '',
			'google_books_api_key'     => get_option( 'pkiw_google_books_api_key', '' ),
		];

		return rest_ensure_response( $settings );
	}

	/**
	 * Update API settings.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function update_api_settings( \WP_REST_Request $request ) {
		$settings = $request->get_json_params();

		$allowed_keys = [
			'tmdb_api_key',
			'trakt_client_id',
			'trakt_client_secret',
			'lastfm_api_key',
			'lastfm_api_secret',
			'listenbrainz_token',
			'simkl_client_id',
			'foursquare_client_id',
			'foursquare_client_secret',
			'hardcover_api_key',
			'podcastindex_api_key',
			'podcastindex_api_secret',
			'google_books_api_key',
		];

		foreach ( $settings as $key => $value ) {
			if ( in_array( $key, $allowed_keys, true ) ) {
				// Don't overwrite with masked values.
				if ( '••••••••' !== $value ) {
					update_option( 'pkiw_' . $key, sanitize_text_field( $value ) );
				}
			}
		}

		return rest_ensure_response(
			[
				'message' => __( 'Settings saved.', 'post-kinds-for-indieweb-in-block-themes' ),
			]
		);
	}

	/**
	 * Test API connection.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If service is unknown.
	 */
	public function test_api_connection( \WP_REST_Request $request ) {
		$service = $request->get_param( 'service' );

		try {
			$api = $this->get_api_for_service( $service );

			if ( ! $api ) {
				throw new \Exception( __( 'Unknown service.', 'post-kinds-for-indieweb-in-block-themes' ) );
			}

			$result = $api->test_connection();

			return rest_ensure_response(
				[
					'success' => $result,
					'message' => $result
						? __( 'Connection successful!', 'post-kinds-for-indieweb-in-block-themes' )
						: __( 'Connection failed.', 'post-kinds-for-indieweb-in-block-themes' ),
				]
			);
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'test_failed',
				esc_html( $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Get API instance for service.
	 *
	 * @param string $service Service name.
	 * @return object|null API instance or null.
	 */
	private function get_api_for_service( string $service ): ?object {
		$map = [
			'musicbrainz'  => MusicBrainz::class,
			'listenbrainz' => ListenBrainz::class,
			'lastfm'       => LastFM::class,
			'tmdb'         => TMDB::class,
			'trakt'        => Trakt::class,
			'simkl'        => Simkl::class,
			'tvmaze'       => TVmaze::class,
			'openlibrary'  => OpenLibrary::class,
			'hardcover'    => Hardcover::class,
			'googlebooks'  => GoogleBooks::class,
			'podcastindex' => PodcastIndex::class,
			'foursquare'   => Foursquare::class,
			'nominatim'    => Nominatim::class,
		];

		if ( isset( $map[ $service ] ) ) {
			return new $map[ $service ]();
		}

		return null;
	}

	/**
	 * Get webhook URLs.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_webhook_urls() {
		$secret = get_option( 'pkiw_webhook_secret' );

		if ( ! $secret ) {
			$secret = wp_generate_password( 32, false );
			update_option( 'pkiw_webhook_secret', $secret );
		}

		$base_url   = rest_url( self::REST_NAMESPACE . '/webhook/' );
		$plex_url   = $base_url . 'plex';
		$plex_token = get_option( 'pkiw_webhook_token_plex' );

		if ( is_string( $plex_token ) && '' !== $plex_token ) {
			$plex_url = add_query_arg( 'token', rawurlencode( $plex_token ), $plex_url );
		}

		return rest_ensure_response(
			[
				'listenbrainz' => $base_url . 'listenbrainz',
				'trakt'        => $base_url . 'trakt',
				'plex'         => $plex_url,
				'jellyfin'     => $base_url . 'jellyfin',
				'generic'      => $base_url . 'generic',
				'secret'       => $secret,
			]
		);
	}

	/**
	 * Regenerate webhook secret.
	 *
	 * @return \WP_REST_Response
	 */
	public function regenerate_webhook_secret() {
		$secret = wp_generate_password( 32, false );
		update_option( 'pkiw_webhook_secret', $secret );

		return rest_ensure_response(
			[
				'secret'  => $secret,
				'message' => __( 'Webhook secret regenerated.', 'post-kinds-for-indieweb-in-block-themes' ),
			]
		);
	}

	// =========================================================================
	// Check-in Dashboard Callbacks
	// =========================================================================

	/**
	 * Get check-ins with filters.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function get_checkins( \WP_REST_Request $request ) {
		$page       = $request->get_param( 'page' ) ?? 1;
		$per_page   = $request->get_param( 'per_page' ) ?? 50;
		$year       = $request->get_param( 'year' );
		$venue_type = $request->get_param( 'venue_type' );
		$search     = $request->get_param( 'search' );

		$args = [
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'tax_query'      => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				[
					'taxonomy' => 'kind',
					'field'    => 'slug',
					'terms'    => 'checkin',
				],
			],
			'meta_query'     => [], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		];

		// Filter by year.
		if ( $year ) {
			$args['date_query'] = [
				[
					'year' => $year,
				],
			];
		}

		// Filter by venue type.
		// Applied after protected posts are removed below, so a venue-type
		// query cannot confirm a protected check-in's hidden type.

		// Search by venue name.
		if ( $search ) {
			$args['meta_query'][] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'key'     => '_pkiw_checkin_name',
				'value'   => $search,
				'compare' => 'LIKE',
			];
		}

		// The per-post protected-meta rule depends on edit_post, so filter
		// candidates in PHP before counting, paginating and applying
		// venue_type.
		$args['posts_per_page'] = -1;
		$args['no_found_rows']  = true;
		$posts                  = array_values(
			array_filter(
				( new \WP_Query( $args ) )->posts,
				static fn( \WP_Post $post ): bool => ! Meta_Fields::hides_kind_meta( $post )
			)
		);

		if ( $venue_type ) {
			$posts = array_values(
				array_filter(
					$posts,
					static fn( \WP_Post $post ): bool => (string) get_post_meta( $post->ID, '_pkiw_checkin_type', true ) === (string) $venue_type
				)
			);
		}

		if ( $search ) {
			// A match on a venue name the viewer can't see would confirm that
			// name even with the field blanked, so drop those before counting
			// and paginating.
			$posts = array_values(
				array_filter(
					$posts,
					static fn( \WP_Post $post ): bool => Meta_Fields::get_visible_location_fields( $post->ID )['name']
				)
			);
		}

		$total       = count( $posts );
		$total_pages = (int) ceil( $total / $per_page );
		$posts       = array_slice( $posts, ( $page - 1 ) * $per_page, $per_page );

		$checkins = [];
		foreach ( $posts as $post ) {
			$checkins[] = $this->format_checkin_for_response( $post );
		}

		return rest_ensure_response(
			[
				'checkins'    => $checkins,
				'total'       => $total,
				'total_pages' => $total_pages,
				'page'        => $page,
				'per_page'    => $per_page,
			]
		);
	}

	/**
	 * Get check-in statistics.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function get_checkin_stats( \WP_REST_Request $request ) {
		$year = $request->get_param( 'year' );

		$args = [
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'tax_query'      => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				[
					'taxonomy' => 'kind',
					'field'    => 'slug',
					'terms'    => 'checkin',
				],
			],
		];

		if ( $year ) {
			$args['date_query'] = [
				[
					'year' => $year,
				],
			];
		}

		$query = new \WP_Query( $args );

		$venues       = [];
		$countries    = [];
		$cities       = [];
		$most_visited = [];

		$visible_posts = array_values(
			array_filter(
				$query->posts,
				static fn( \WP_Post $post ): bool => ! Meta_Fields::hides_kind_meta( $post )
			)
		);

		foreach ( $visible_posts as $post ) {
			// Count only the names and places this viewer may see on each post.
			$visible    = Meta_Fields::get_visible_location_fields( $post->ID );
			$venue_name = $visible['name'] ? get_post_meta( $post->ID, '_pkiw_checkin_name', true ) : '';
			$locality   = $visible['locality'] ? get_post_meta( $post->ID, '_pkiw_checkin_locality', true ) : '';
			$country    = $visible['country'] ? get_post_meta( $post->ID, '_pkiw_checkin_country', true ) : '';

			if ( $venue_name ) {
				$venues[ $venue_name ] = true;
				if ( ! isset( $most_visited[ $venue_name ] ) ) {
					$most_visited[ $venue_name ] = [
						'name'     => $venue_name,
						'count'    => 0,
						'locality' => $locality,
					];
				}
				++$most_visited[ $venue_name ]['count'];
			}

			if ( $locality ) {
				$cities[ $locality ] = true;
			}

			if ( $country ) {
				$countries[ $country ] = true;
			}
		}

		// Sort most visited by count.
		usort(
			$most_visited,
			function ( $a, $b ) {
				return $b['count'] - $a['count'];
			}
		);

		return rest_ensure_response(
			[
				'total_checkins' => count( $visible_posts ),
				'unique_venues'  => count( $venues ),
				'countries'      => count( $countries ),
				'cities'         => count( $cities ),
				'most_visited'   => array_slice( $most_visited, 0, 10 ),
				'countries_list' => array_keys( $countries ),
				'cities_list'    => array_keys( $cities ),
			]
		);
	}

	/**
	 * Check if a URL has oEmbed support in WordPress.
	 *
	 * Uses WordPress's built-in oEmbed discovery to check if the URL
	 * can be embedded natively.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error Response or error.
	 */
	public function check_oembed_support( \WP_REST_Request $request ) {
		$url = $request->get_param( 'url' );

		if ( empty( $url ) ) {
			return new \WP_Error(
				'invalid_url',
				__( 'URL is required.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 400 ]
			);
		}

		// Use WordPress's oEmbed discovery.
		$oembed = _wp_oembed_get_object();

		// Try to get provider for this URL.
		$provider = $oembed->get_provider( $url );

		if ( $provider ) {
			// Extract provider name from URL for display.
			$provider_name = '';
			$parsed        = wp_parse_url( $provider );
			if ( isset( $parsed['host'] ) ) {
				$provider_name = normalize_host( $parsed['host'] );
				$provider_name = ucfirst( str_replace( '.com', '', $provider_name ) );
			}

			// Map common providers to friendly names.
			$provider_names = [
				'youtube'     => 'YouTube',
				'vimeo'       => 'Vimeo',
				'twitter'     => 'Twitter/X',
				'x'           => 'Twitter/X',
				'instagram'   => 'Instagram',
				'facebook'    => 'Facebook',
				'spotify'     => 'Spotify',
				'soundcloud'  => 'SoundCloud',
				'flickr'      => 'Flickr',
				'tiktok'      => 'TikTok',
				'reddit'      => 'Reddit',
				'tumblr'      => 'Tumblr',
				'wordpress'   => 'WordPress',
				'ted'         => 'TED',
				'slideshare'  => 'SlideShare',
				'mixcloud'    => 'Mixcloud',
				'dailymotion' => 'Dailymotion',
				'crowdsignal' => 'Crowdsignal',
				'imgur'       => 'Imgur',
			];

			$normalized = strtolower( $provider_name );
			if ( isset( $provider_names[ $normalized ] ) ) {
				$provider_name = $provider_names[ $normalized ];
			}

			return rest_ensure_response(
				[
					'supported' => true,
					'provider'  => $provider_name,
					'url'       => $url,
				]
			);
		}

		// No native provider found.
		return rest_ensure_response(
			[
				'supported' => false,
				'provider'  => null,
				'url'       => $url,
			]
		);
	}

	/**
	 * Format a check-in post for REST response.
	 *
	 * @param \WP_Post $post Post object.
	 * @return array Formatted check-in data.
	 */
	private function format_checkin_for_response( \WP_Post $post ): array {
		$privacy_value = get_post_meta( $post->ID, '_pkiw_geo_privacy', true );
		$privacy       = ! empty( $privacy_value ) ? $privacy_value : 'approximate';

		// Contributors reach this route, so every location field follows the
		// viewer's tier for this post; hidden text is '' and hidden coordinates null.
		$visible = Meta_Fields::get_visible_location_fields( $post->ID );
		$field   = static fn( string $tier, string $key ): string => $visible[ $tier ] ? (string) get_post_meta( $post->ID, $key, true ) : '';

		return [
			'id'         => $post->ID,
			'title'      => get_the_title( $post ),
			'date'       => get_the_date( 'c', $post ),
			'permalink'  => get_permalink( $post ),
			'edit_link'  => get_edit_post_link( $post->ID, 'raw' ),
			'venue_name' => $field( 'name', '_pkiw_checkin_name' ),
			'venue_type' => get_post_meta( $post->ID, '_pkiw_checkin_type', true ),
			'address'    => $field( 'street', '_pkiw_checkin_address' ),
			'locality'   => $field( 'locality', '_pkiw_checkin_locality' ),
			'region'     => $field( 'region', '_pkiw_checkin_region' ),
			'country'    => $field( 'country', '_pkiw_checkin_country' ),
			'privacy'    => $privacy,
			'thumbnail'  => get_the_post_thumbnail_url( $post, 'thumbnail' ),
			'latitude'   => $visible['coordinates'] ? (float) get_post_meta( $post->ID, '_pkiw_geo_latitude', true ) : null,
			'longitude'  => $visible['coordinates'] ? (float) get_post_meta( $post->ID, '_pkiw_geo_longitude', true ) : null,
		];
	}
}
