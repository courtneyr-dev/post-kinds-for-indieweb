<?php
/**
 * Foursquare Checkin Sync
 *
 * Bidirectional checkin synchronization with Foursquare/Swarm.
 * Supports both POSSE (site → Foursquare) and PESOS (Foursquare → site).
 *
 * Note: Foursquare's v3 Places API is read-only. For checkins, we use the
 * older v2 API which requires OAuth2 user authentication.
 *
 * @package PKIW
 * @since   1.0.0
 */

declare(strict_types=1);

namespace PKIW\Sync;

use PKIW\Meta_Fields;
use PKIW\Taxonomy;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Foursquare Checkin Sync class.
 *
 * @since 1.0.0
 */
class Foursquare_Checkin_Sync extends Checkin_Sync_Base {

	/**
	 * Service identifier.
	 *
	 * @var string
	 */
	protected string $service_id = 'foursquare';

	/**
	 * Service display name.
	 *
	 * @var string
	 */
	protected string $service_name = 'Foursquare';

	/**
	 * OAuth base URL (v2 API for checkins).
	 *
	 * @var string
	 */
	private const OAUTH_URL = 'https://foursquare.com/oauth2/';

	/**
	 * API base URL (v2 for checkins).
	 *
	 * @var string
	 */
	private const API_URL = 'https://api.foursquare.com/v2/';

	/**
	 * API version date.
	 *
	 * @var string
	 */
	private const API_VERSION = '20231001';

	/**
	 * Client ID.
	 *
	 * @var string|null
	 */
	private ?string $client_id = null;

	/**
	 * Client secret.
	 *
	 * @var string|null
	 */
	private ?string $client_secret = null;

	/**
	 * Access token.
	 *
	 * @var string|null
	 */
	private ?string $access_token = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct();

		$credentials         = get_option( 'pkiw_api_credentials', [] );
		$fs_creds            = $credentials['foursquare'] ?? [];
		$this->client_id     = $fs_creds['client_id'] ?? '';
		$this->client_secret = $fs_creds['client_secret'] ?? '';
		// Check both keys for backwards compatibility (API settings uses 'access_token', sync class used 'user_access_token').
		$this->access_token = $fs_creds['access_token'] ?? $fs_creds['user_access_token'] ?? '';
	}

	/**
	 * Register REST API routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// OAuth callback.
		register_rest_route(
			'post-kinds-indieweb/v1',
			'/foursquare/oauth/callback',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_oauth_callback_request' ],
				'permission_callback' => '__return_true',
			]
		);

		// Manual import trigger.
		register_rest_route(
			'post-kinds-indieweb/v1',
			'/foursquare/import',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_import_request' ],
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			]
		);

		// Disconnect.
		register_rest_route(
			'post-kinds-indieweb/v1',
			'/foursquare/disconnect',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_disconnect_request' ],
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			]
		);
	}

	/**
	 * Check if the service is connected.
	 *
	 * @return bool
	 */
	public function is_connected(): bool {
		return ! empty( $this->access_token );
	}

	/**
	 * Get OAuth authorization URL.
	 *
	 * @return string
	 */
	public function get_auth_url(): string {
		if ( empty( $this->client_id ) ) {
			return '';
		}

		$redirect_uri = rest_url( 'post-kinds-indieweb/v1/foursquare/oauth/callback' );

		// Store state for CSRF protection.
		$state = wp_create_nonce( 'foursquare_oauth' );
		set_transient( 'pkiw_foursquare_oauth_state', $state, HOUR_IN_SECONDS );

		return add_query_arg(
			[
				'client_id'     => $this->client_id,
				'response_type' => 'code',
				'redirect_uri'  => $redirect_uri,
				'state'         => $state,
			],
			self::OAUTH_URL . 'authenticate'
		);
	}

	/**
	 * Handle OAuth callback REST request.
	 *
	 * Every path redirects back to the settings screen and ends the request.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return never
	 */
	public function handle_oauth_callback_request( \WP_REST_Request $request ): never {
		$code  = $request->get_param( 'code' );
		$error = $request->get_param( 'error' );
		$state = $request->get_param( 'state' );

		if ( $error ) {
			$this->oauth_redirect_with_error( $error );
		}

		if ( empty( $code ) ) {
			$this->oauth_redirect_with_error( 'missing_code' );
		}

		// Verify the CSRF state issued in get_auth_url(). The transient is
		// single-use: deleted whether the comparison succeeds or fails.
		$expected_state = get_transient( 'pkiw_foursquare_oauth_state' );
		delete_transient( 'pkiw_foursquare_oauth_state' );
		if ( ! is_string( $state ) || '' === $state || ! is_string( $expected_state ) || '' === $expected_state || ! hash_equals( $expected_state, $state ) ) {
			$this->oauth_redirect_with_error( 'invalid_state' );
		}

		$success = $this->handle_oauth_callback( $code );

		if ( $success ) {
			$this->oauth_redirect_with_success();
		}

		$this->oauth_redirect_with_error( 'token_exchange_failed' );
	}

	/**
	 * Handle OAuth callback and store tokens.
	 *
	 * @param string $code Authorization code.
	 * @return bool True on success.
	 */
	public function handle_oauth_callback( string $code ): bool {
		$redirect_uri = rest_url( 'post-kinds-indieweb/v1/foursquare/oauth/callback' );

		$response = wp_remote_post(
			self::OAUTH_URL . 'access_token',
			[
				'body' => [
					'client_id'     => $this->client_id,
					'client_secret' => $this->client_secret,
					'grant_type'    => 'authorization_code',
					'redirect_uri'  => $redirect_uri,
					'code'          => $code,
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			$this->log( 'OAuth token exchange failed', [ 'error' => $response->get_error_message() ] );
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $body['access_token'] ) ) {
			$this->log( 'OAuth response missing access_token', [ 'body' => $body ] );
			return false;
		}

		// Store the user access token.
		$credentials                                    = get_option( 'pkiw_api_credentials', [] );
		$credentials['foursquare']['user_access_token'] = $body['access_token'];
		update_option( 'pkiw_api_credentials', $credentials );

		$this->access_token = $body['access_token'];

		// Fetch and store user info.
		$this->fetch_and_store_user_info();

		$this->log( 'OAuth connection successful' );
		return true;
	}

	/**
	 * Fetch and store Foursquare user info.
	 *
	 * @return void
	 */
	private function fetch_and_store_user_info(): void {
		try {
			$user = $this->api_get( 'users/self' );

			if ( ! empty( $user['response']['user'] ) ) {
				$credentials                            = get_option( 'pkiw_api_credentials', [] );
				$credentials['foursquare']['user_id']   = $user['response']['user']['id'] ?? '';
				$credentials['foursquare']['user_name'] = $user['response']['user']['firstName'] ?? '';
				update_option( 'pkiw_api_credentials', $credentials );
			}
		} catch ( \Exception $e ) {
			$this->log( 'Failed to fetch user info', [ 'error' => $e->getMessage() ] );
		}
	}

	/**
	 * Handle import REST request.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle_import_request( \WP_REST_Request $request ) {
		if ( ! $this->is_connected() ) {
			return new \WP_Error(
				'not_connected',
				__( 'Foursquare is not connected. Please authorize first.', 'post-kinds-for-indieweb-in-block-themes' ),
				[ 'status' => 400 ]
			);
		}

		$limit  = $request->get_param( 'limit' ) ?: 50;
		$result = $this->import_checkins( (int) $limit );

		return rest_ensure_response( $result );
	}

	/**
	 * Handle disconnect REST request.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function handle_disconnect_request( \WP_REST_Request $request ) {
		$credentials = get_option( 'pkiw_api_credentials', [] );

		unset( $credentials['foursquare']['user_access_token'] );
		unset( $credentials['foursquare']['user_id'] );
		unset( $credentials['foursquare']['user_name'] );

		update_option( 'pkiw_api_credentials', $credentials );

		$this->access_token = null;

		return rest_ensure_response(
			[
				'success' => true,
				'message' => __( 'Foursquare disconnected.', 'post-kinds-for-indieweb-in-block-themes' ),
			]
		);
	}

	/**
	 * Syndicate a checkin to Foursquare (POSSE).
	 *
	 * @param int   $post_id Post ID.
	 * @param array $checkin_data Checkin data.
	 * @return array|false External checkin data or false on failure.
	 */
	protected function syndicate_checkin( int $post_id, array $checkin_data ) {
		if ( ! $this->is_connected() ) {
			return false;
		}

		// Build checkin parameters.
		$params = [];

		// If we have a Foursquare venue ID, use it.
		if ( ! empty( $checkin_data['foursquare_id'] ) ) {
			$params['venueId'] = $checkin_data['foursquare_id'];
		} elseif ( self::is_coordinate_pair( $checkin_data['latitude'] ?? null, $checkin_data['longitude'] ?? null ) ) {
			// Otherwise try to match venue by location.
			$venue = $this->find_venue_for_checkin( $checkin_data );

			if ( $venue ) {
				$params['venueId'] = $venue['id'];
			} else {
				// Can't checkin without a venue.
				$this->log( 'No venue found for checkin', [ 'data' => $checkin_data ] );
				return false;
			}
		} else {
			$this->log( 'Missing location data for checkin', [ 'post_id' => $post_id ] );
			return false;
		}

		// Add shout (note).
		if ( ! empty( $checkin_data['note'] ) ) {
			$params['shout'] = wp_strip_all_tags( $checkin_data['note'] );
		}

		// Add coordinates.
		if ( self::is_coordinate_pair( $checkin_data['latitude'] ?? null, $checkin_data['longitude'] ?? null ) ) {
			$params['ll'] = $checkin_data['latitude'] . ',' . $checkin_data['longitude'];
		}

		// Broadcast settings (checkin visibility on Foursquare).
		$params['broadcast'] = 'public';

		try {
			$response = $this->api_post( 'checkins/add', $params );

			if ( ! empty( $response['response']['checkin'] ) ) {
				$checkin = $response['response']['checkin'];

				return [
					'id'  => $checkin['id'],
					'url' => 'https://foursquare.com/user/' . ( $checkin['user']['id'] ?? 'self' ) . '/checkin/' . $checkin['id'],
				];
			}
		} catch ( \Exception $e ) {
			$this->log(
				'Failed to syndicate checkin',
				[
					'post_id' => $post_id,
					'error'   => $e->getMessage(),
				]
			);
		}

		return false;
	}

	/**
	 * Find a Foursquare venue for a checkin.
	 *
	 * @param array $checkin_data Checkin data.
	 * @return array|null Venue data or null.
	 */
	private function find_venue_for_checkin( array $checkin_data ): ?array {
		$params = [
			'll'    => $checkin_data['latitude'] . ',' . $checkin_data['longitude'],
			'limit' => 10,
		];

		if ( ! empty( $checkin_data['venue_name'] ) ) {
			$params['query'] = $checkin_data['venue_name'];
		}

		try {
			$response = $this->api_get( 'venues/search', $params );

			if ( ! empty( $response['response']['venues'] ) ) {
				$venues = $response['response']['venues'];

				// If we have a venue name, try to find exact match.
				if ( ! empty( $checkin_data['venue_name'] ) ) {
					foreach ( $venues as $venue ) {
						if ( strcasecmp( $venue['name'], $checkin_data['venue_name'] ) === 0 ) {
							return $venue;
						}
					}
				}

				// Return closest venue.
				return $venues[0];
			}
		} catch ( \Exception $e ) {
			$this->log( 'Venue search failed', [ 'error' => $e->getMessage() ] );
		}

		return null;
	}

	/**
	 * Import a checkin from Foursquare (PESOS).
	 *
	 * The check-in ID goes to `_pkiw_checkin_foursquare_id`, written by
	 * Checkin_Sync_Base::import_checkins(), and the venue ID to
	 * `_pkiw_checkin_venue_id`. Before issue 284 this method wrote the venue ID to
	 * the check-in ID key and the base class overwrote it in the same
	 * request, so the key has held a check-in ID at rest on every post
	 * since 1662ff8 and needs no upgrade step. Imports from before 3da920d
	 * sit under `_reactions_` and `_postkind_` keys, which
	 * find_existing_post() never reads. The overwritten venue IDs can't be
	 * recovered without a GET checkins/{id} per post.
	 *
	 * @param array $external_checkin Check-in from fetch_recent_checkins(), normalized.
	 * @return int|false Post ID or false on failure.
	 */
	protected function import_checkin( array $external_checkin ) {
		$venue_name = (string) ( $external_checkin['venue_name'] ?? '' );
		$venue_id   = (string) ( $external_checkin['venue_id'] ?? '' );

		if ( '' === $venue_name && '' === $venue_id ) {
			return false;
		}

		[ $author_id ] = \PKIW\Import_Manager::resolve_author_for_post_type( 'post' );
		if ( 0 === $author_id ) {
			$this->log( 'No user can author imported posts', [ 'checkin' => $external_checkin['id'] ?? '' ] );
			return false;
		}

		// Prepare post data.
		$post_data = [
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'post_author'  => $author_id,
			'post_content' => (string) ( $external_checkin['shout'] ?? '' ),
			'post_title'   => sprintf(
				/* translators: %s: venue name */
				__( 'Checked in at %s', 'post-kinds-for-indieweb-in-block-themes' ),
				'' !== $venue_name ? $venue_name : __( 'Unknown venue', 'post-kinds-for-indieweb-in-block-themes' )
			),
		];

		if ( isset( $external_checkin['timestamp'] ) ) {
			$post_data['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', (int) $external_checkin['timestamp'] );
			$post_data['post_date']     = get_date_from_gmt( $post_data['post_date_gmt'] );
		}

		// Create post.
		$post_id = wp_insert_post( $post_data, true );

		if ( is_wp_error( $post_id ) ) {
			$this->log( 'Failed to create checkin post', [ 'error' => $post_id->get_error_message() ] );
			return false;
		}

		// Set kind taxonomy.
		wp_set_object_terms( $post_id, 'checkin', Taxonomy::TAXONOMY );

		// The title names the venue, so it follows the location's privacy.
		\PKIW\Title_Privacy::mark_location_title( (int) $post_id );

		// Set meta fields.
		$prefix = Meta_Fields::PREFIX;

		update_post_meta( $post_id, $prefix . 'checkin_name', $venue_name );
		update_post_meta( $post_id, $prefix . 'checkin_address', $external_checkin['address'] ?? '' );
		update_post_meta( $post_id, $prefix . 'checkin_locality', $external_checkin['locality'] ?? '' );
		update_post_meta( $post_id, $prefix . 'checkin_region', $external_checkin['region'] ?? '' );
		update_post_meta( $post_id, $prefix . 'checkin_country', $external_checkin['country'] ?? '' );
		update_post_meta( $post_id, $prefix . 'checkin_postal_code', $external_checkin['postal_code'] ?? '' );

		if ( self::is_coordinate_pair( $external_checkin['latitude'] ?? null, $external_checkin['longitude'] ?? null ) ) {
			update_post_meta( $post_id, $prefix . 'geo_latitude', $external_checkin['latitude'] );
			update_post_meta( $post_id, $prefix . 'geo_longitude', $external_checkin['longitude'] );
		}

		// Store the Foursquare venue ID for future POSSE matching.
		update_post_meta( $post_id, $prefix . 'checkin_venue_id', $venue_id );

		// Apply default privacy setting.
		$settings        = get_option( 'pkiw_settings', [] );
		$default_privacy = $settings['checkin_default_privacy'] ?? 'approximate';
		update_post_meta( $post_id, $prefix . 'geo_privacy', $default_privacy );

		return $post_id;
	}

	/**
	 * Flatten a users/self/checkins item into the keys every importer reads.
	 *
	 * Import_Manager::build_checkin_payload(), the Import page preview and
	 * import_checkin() all read these keys, so the paths can't drift.
	 *
	 * @param array<string, mixed> $checkin Raw Foursquare v2 check-in.
	 * @return array{id: string, timestamp: int|null, shout: string, url: string, venue_id: string, venue_name: string, address: string, locality: string, region: string, country: string, postal_code: string, latitude: float|null, longitude: float|null}
	 */
	public static function normalize_checkin( array $checkin ): array {
		$venue    = is_array( $checkin['venue'] ?? null ) ? $checkin['venue'] : [];
		$location = is_array( $venue['location'] ?? null ) ? $venue['location'] : [];

		return [
			'id'          => self::text_at( $checkin, 'id' ),
			'timestamp'   => is_numeric( $checkin['createdAt'] ?? null ) ? (int) $checkin['createdAt'] : null,
			'shout'       => self::text_at( $checkin, 'shout' ),
			'url'         => self::text_at( $checkin, 'url' ),
			'venue_id'    => self::text_at( $venue, 'id' ),
			'venue_name'  => self::text_at( $venue, 'name' ),
			'address'     => self::text_at( $location, 'address' ),
			'locality'    => self::text_at( $location, 'city' ),
			'region'      => self::text_at( $location, 'state' ),
			'country'     => self::text_at( $location, 'country' ),
			'postal_code' => self::text_at( $location, 'postalCode' ),
			'latitude'    => is_numeric( $location['lat'] ?? null ) ? (float) $location['lat'] : null,
			'longitude'   => is_numeric( $location['lng'] ?? null ) ? (float) $location['lng'] : null,
		];
	}

	/**
	 * A text value from an API array, or '' when it's missing or not scalar.
	 *
	 * @param array<string, mixed> $from Array.
	 * @param string               $key  Key.
	 * @return string
	 */
	private static function text_at( array $from, string $key ): string {
		return is_scalar( $from[ $key ] ?? null ) ? (string) $from[ $key ] : '';
	}

	/**
	 * Fetch recent checkins from Foursquare.
	 *
	 * @param int $limit Max checkins to fetch.
	 * @return array<int, array<string, mixed>> Check-ins, each through normalize_checkin().
	 */
	public function fetch_recent_checkins( int $limit = 50 ): array {
		if ( ! $this->is_connected() ) {
			return [];
		}

		try {
			$response = $this->api_get(
				'users/self/checkins',
				[
					'limit' => min( $limit, 250 ),
					'sort'  => 'newestfirst',
				]
			);

			if ( ! empty( $response['response']['checkins']['items'] ) && is_array( $response['response']['checkins']['items'] ) ) {
				$items = array_filter( $response['response']['checkins']['items'], 'is_array' );

				return array_values( array_map( [ self::class, 'normalize_checkin' ], $items ) );
			}
		} catch ( \Exception $e ) {
			$this->log( 'Failed to fetch checkins', [ 'error' => $e->getMessage() ] );
		}

		return [];
	}

	/**
	 * Make a GET request to the Foursquare API (v2).
	 *
	 * @param string $endpoint Endpoint.
	 * @param array  $params   Query parameters.
	 * @return array Response data.
	 * @throws \Exception On error.
	 */
	private function api_get( string $endpoint, array $params = [] ): array {
		$params['oauth_token'] = $this->access_token;
		$params['v']           = self::API_VERSION;

		$url = self::API_URL . ltrim( $endpoint, '/' ) . '?' . http_build_query( $params );

		$response = wp_remote_get(
			$url,
			[
				'timeout' => 30,
			]
		);

		return $this->handle_response( $response );
	}

	/**
	 * Make a POST request to the Foursquare API (v2).
	 *
	 * @param string $endpoint Endpoint.
	 * @param array  $params   Body parameters.
	 * @return array Response data.
	 * @throws \Exception On error.
	 */
	private function api_post( string $endpoint, array $params = [] ): array {
		$params['oauth_token'] = $this->access_token;
		$params['v']           = self::API_VERSION;

		$url = self::API_URL . ltrim( $endpoint, '/' );

		$response = wp_remote_post(
			$url,
			[
				'timeout' => 30,
				'body'    => $params,
			]
		);

		return $this->handle_response( $response );
	}

	/**
	 * Handle API response.
	 *
	 * @param array|\WP_Error $response Response.
	 * @return array Response data.
	 * @throws \Exception On error.
	 */
	private function handle_response( $response ): array {
		if ( is_wp_error( $response ) ) {
			throw new \Exception( esc_html( $response->get_error_message() ) );
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 400 ) {
			$error_msg = $body['meta']['errorDetail'] ?? $body['meta']['errorType'] ?? 'API error';
			throw new \Exception( esc_html( $error_msg ), (int) $code );
		}

		return $body ?? [];
	}

	/**
	 * Redirect to settings with error.
	 *
	 * @param string $error Error code.
	 * @return never
	 */
	private function oauth_redirect_with_error( string $error ): never {
		$redirect_url = add_query_arg(
			[
				'page'            => 'post-kinds-indieweb-apis',
				'foursquare_auth' => 'error',
				'error'           => $error,
			],
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Redirect to settings with success.
	 *
	 * @return never
	 */
	private function oauth_redirect_with_success(): never {
		$redirect_url = add_query_arg(
			[
				'page'            => 'post-kinds-indieweb-apis',
				'foursquare_auth' => 'success',
			],
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}
}
