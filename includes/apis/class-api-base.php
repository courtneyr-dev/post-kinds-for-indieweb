<?php
/**
 * Abstract API Base Class
 *
 * Provides common functionality for all external API integrations including
 * caching, rate limiting, error handling, and HTTP requests.
 *
 * @package PKIW
 * @since   1.0.0
 */

declare(strict_types=1);

namespace PKIW\APIs;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abstract base class for API integrations.
 *
 * @since 1.0.0
 */
abstract class API_Base {

	/**
	 * API name for identification.
	 *
	 * @var string
	 */
	protected string $api_name = '';

	/**
	 * Base URL for the API.
	 *
	 * @var string
	 */
	protected string $base_url = '';

	/**
	 * Default cache duration in seconds.
	 *
	 * @var int
	 */
	protected int $cache_duration = DAY_IN_SECONDS;

	/**
	 * Rate limit (requests per second).
	 *
	 * @var float
	 */
	protected float $rate_limit = 1.0;

	/**
	 * Minimum time between requests in microseconds.
	 *
	 * @var int
	 */
	protected int $min_request_interval = 1000000;

	/**
	 * Request timeout in seconds.
	 *
	 * @var int
	 */
	protected int $timeout = 15;

	/**
	 * Maximum retry attempts.
	 *
	 * @var int
	 */
	protected int $max_retries = 3;

	/**
	 * User agent string.
	 *
	 * @var string
	 */
	protected string $user_agent = '';

	/**
	 * Last request timestamp for each API.
	 *
	 * @var array<string, float>
	 */
	private static array $last_request_times = [];

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->user_agent = sprintf(
			'PKIW/%s (WordPress/%s; +%s)',
			\PKIW_VERSION,
			get_bloginfo( 'version' ),
			home_url()
		);

		// Calculate minimum interval from rate limit.
		if ( $this->rate_limit > 0 ) {
			$this->min_request_interval = (int) ( 1000000 / $this->rate_limit );
		}
	}

	/**
	 * Make an HTTP GET request.
	 *
	 * @param string               $endpoint API endpoint.
	 * @param array<string, mixed> $params   Query parameters.
	 * @param array<string, mixed> $headers  Additional headers.
	 * @return array<mixed> Decoded JSON: a map or a list, depending on the endpoint.
	 * @throws \Exception On request failure.
	 */
	protected function get( string $endpoint, array $params = [], array $headers = [] ) {
		return $this->request( 'GET', $endpoint, $params, [], $headers );
	}

	/**
	 * Make an HTTP POST request.
	 *
	 * @param string               $endpoint API endpoint.
	 * @param array<string, mixed> $body     Request body.
	 * @param array<string, mixed> $headers  Additional headers.
	 * @return array<mixed> Decoded JSON: a map or a list, depending on the endpoint.
	 * @throws \Exception On request failure.
	 */
	protected function post( string $endpoint, array $body = [], array $headers = [] ): array {
		return $this->request( 'POST', $endpoint, [], $body, $headers );
	}

	/**
	 * Make an HTTP request.
	 *
	 * @param string               $method   HTTP method.
	 * @param string               $endpoint API endpoint.
	 * @param array<string, mixed> $params   Query parameters.
	 * @param array<string, mixed> $body     Request body.
	 * @param array<string, mixed> $headers  Additional headers.
	 * @return array<mixed> Decoded JSON: a map or a list, depending on the endpoint.
	 * @throws \Exception On request failure.
	 */
	protected function request(
		string $method,
		string $endpoint,
		array $params = [],
		array $body = [],
		array $headers = []
	): array {
		// Respect rate limiting.
		$this->respect_rate_limit();

		// Build URL.
		$url = $this->build_url( $endpoint, $params );

		// Allow SSL verification bypass for local development.
		$sslverify = ! ( defined( 'WP_LOCAL_DEV' ) && WP_LOCAL_DEV );

		// Build request args.
		$args = [
			'method'     => $method,
			'timeout'    => $this->timeout,
			'user-agent' => $this->user_agent,
			'sslverify'  => $sslverify,
			'headers'    => array_merge(
				[
					'Accept' => 'application/json',
				],
				$this->get_default_headers(),
				$headers
			),
		];

		if ( ! empty( $body ) && in_array( $method, [ 'POST', 'PUT', 'PATCH' ], true ) ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		// Make request with retry logic.
		$response = $this->make_request_with_retry( $url, $args );

		// Record request time.
		self::$last_request_times[ $this->api_name ] = microtime( true );

		// Parse response.
		return $this->parse_response( $response );
	}

	/**
	 * Make request with retry logic.
	 *
	 * @param string               $url  Request URL.
	 * @param array<string, mixed> $args Request arguments.
	 * @return array<string, mixed> HTTP response.
	 * @throws \Exception On failure after retries.
	 */
	private function make_request_with_retry( string $url, array $args ) {
		$last_error = null;

		for ( $attempt = 1; $attempt <= $this->max_retries; $attempt++ ) {
			$response = wp_safe_remote_request( $url, $args );

			if ( is_wp_error( $response ) ) {
				$last_error = $response;

				// Log the error.
				$this->log_error(
					'Request failed',
					[
						'url'     => $url,
						'attempt' => $attempt,
						'error'   => $response->get_error_message(),
					]
				);

				// Exponential backoff.
				if ( $attempt < $this->max_retries ) {
					usleep( (int) pow( 2, $attempt ) * 100000 ); // 200ms, 400ms, 800ms...
				}

				continue;
			}

			$code = wp_remote_retrieve_response_code( $response );

			// Success.
			if ( $code >= 200 && $code < 300 ) {
				return $response;
			}

			// Rate limited - wait and retry.
			if ( 429 === $code ) {
				$retry_after = wp_remote_retrieve_header( $response, 'retry-after' );
				$wait_time   = $retry_after ? (int) $retry_after : pow( 2, $attempt );

				$this->log_error(
					'Rate limited',
					[
						'url'         => $url,
						'attempt'     => $attempt,
						'retry_after' => $wait_time,
					]
				);

				if ( $attempt < $this->max_retries ) {
					sleep( min( $wait_time, 30 ) ); // Cap at 30 seconds.
				}

				continue;
			}

			// Server error - retry.
			if ( $code >= 500 ) {
				$this->log_error(
					'Server error',
					[
						'url'     => $url,
						'attempt' => $attempt,
						'code'    => $code,
					]
				);

				if ( $attempt < $this->max_retries ) {
					usleep( (int) pow( 2, $attempt ) * 100000 );
				}

				continue;
			}

			// Client error - don't retry.
			return $response;
		}

		if ( $last_error ) {
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not output directly.
			throw new \Exception(
				sprintf(
					/* translators: 1: API name, 2: Error message */
					__( '%1$s API error: %2$s', 'post-kinds-for-indieweb-in-block-themes' ),
					esc_html( $this->api_name ),
					esc_html( $last_error->get_error_message() )
				)
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not output directly.
		throw new \Exception(
			sprintf(
				/* translators: %s: API name */
				__( '%s API request failed after multiple attempts.', 'post-kinds-for-indieweb-in-block-themes' ),
				esc_html( $this->api_name )
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}

	/**
	 * Parse API response.
	 *
	 * @param array|\WP_Error $response HTTP response.
	 * @return array<mixed> Decoded JSON: a map or a list, depending on the endpoint.
	 * @throws \Exception On error response.
	 */
	protected function parse_response( $response ): array {
		if ( is_wp_error( $response ) ) {
			throw new \Exception( esc_html( $response->get_error_message() ) );
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		// Try to decode JSON.
		$data = json_decode( $body, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			// Not JSON, return raw body.
			$data = [ 'raw' => $body ];
		}

		// Handle error responses.
		if ( $code >= 400 ) {
			$error_message = $this->extract_error_message( $data, $code );

			throw new \Exception( esc_html( $error_message ) );
		}

		return $data ?? [];
	}

	/**
	 * Extract error message from response.
	 *
	 * @param array<string, mixed>|null $data Response data.
	 * @param int                       $code HTTP status code.
	 * @return string Error message.
	 */
	protected function extract_error_message( ?array $data, int $code ): string {
		// Common error message fields.
		$error_fields = [ 'error', 'message', 'error_message', 'error_description', 'status_message' ];

		if ( $data ) {
			foreach ( $error_fields as $field ) {
				if ( isset( $data[ $field ] ) && is_string( $data[ $field ] ) ) {
					return $data[ $field ];
				}
			}

			// Nested error object.
			if ( isset( $data['error'] ) && is_array( $data['error'] ) ) {
				foreach ( $error_fields as $field ) {
					if ( isset( $data['error'][ $field ] ) ) {
						return $data['error'][ $field ];
					}
				}
			}
		}

		// Default error message.
		return sprintf(
			/* translators: 1: API name, 2: HTTP status code */
			__( '%1$s API returned error code %2$d', 'post-kinds-for-indieweb-in-block-themes' ),
			$this->api_name,
			$code
		);
	}

	/**
	 * Build full URL with query parameters.
	 *
	 * @param string               $endpoint API endpoint.
	 * @param array<string, mixed> $params   Query parameters.
	 * @return string Full URL.
	 */
	protected function build_url( string $endpoint, array $params = [] ): string {
		$url = $this->base_url . ltrim( $endpoint, '/' );

		if ( ! empty( $params ) ) {
			$url = add_query_arg( $params, $url );
		}

		return $url;
	}

	/**
	 * Get default headers for requests.
	 *
	 * @return array<string, string> Headers.
	 */
	protected function get_default_headers(): array {
		return [];
	}

	/**
	 * Respect rate limiting.
	 *
	 * @return void
	 */
	protected function respect_rate_limit(): void {
		if ( ! isset( self::$last_request_times[ $this->api_name ] ) ) {
			return;
		}

		$elapsed = ( microtime( true ) - self::$last_request_times[ $this->api_name ] ) * 1000000;

		if ( $elapsed < $this->min_request_interval ) {
			usleep( (int) ( $this->min_request_interval - $elapsed ) );
		}
	}

	/**
	 * Get cached data.
	 *
	 * @param string $key Cache key.
	 * @return mixed|null Cached data or null.
	 */
	protected function get_cache( string $key ) {
		$cache_key = $this->get_cache_key( $key );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return $cached;
		}

		return null;
	}

	/**
	 * How long an empty result is remembered, in seconds.
	 *
	 * Short on purpose — see set_cache().
	 */
	protected const EMPTY_CACHE_DURATION = 300;

	/**
	 * Set cached data.
	 *
	 * An empty result is cached for EMPTY_CACHE_DURATION rather than the
	 * full duration. A lookup can come back empty for reasons that have
	 * nothing to do with the query — a rate limit, a transient upstream
	 * failure, a service returning 200 with no rows — and at the normal
	 * duration that answer is then repeated for a day, so the same search
	 * keeps reporting "no results found" long after the service recovered
	 * and no request is ever made to notice. Keeping a short window still
	 * protects the service from a user retrying in frustration.
	 *
	 * @param string $key      Cache key.
	 * @param mixed  $data     Data to cache.
	 * @param int    $duration Cache duration in seconds.
	 * @return bool True on success.
	 */
	protected function set_cache( string $key, $data, ?int $duration = null ): bool {
		$cache_key = $this->get_cache_key( $key );
		$duration  = $duration ?? $this->cache_duration;

		if ( empty( $data ) ) {
			$duration = min( $duration, static::EMPTY_CACHE_DURATION );
		}

		return set_transient( $cache_key, $data, $duration );
	}

	/**
	 * Delete cached data.
	 *
	 * @param string $key Cache key.
	 * @return bool True on success.
	 */
	protected function delete_cache( string $key ): bool {
		$cache_key = $this->get_cache_key( $key );

		return delete_transient( $cache_key );
	}

	/**
	 * Option that counts how often the saved answers were cleared.
	 */
	private const CACHE_VERSION_OPTION = 'pkiw_api_cache_version';

	/**
	 * Forget every saved answer from every service.
	 *
	 * The count is part of each cache key, so raising it leaves the old
	 * answers unread until they expire. Deleting them isn't possible with a
	 * persistent object cache, which can't list or match its keys.
	 *
	 * @return void
	 */
	public static function clear_all_caches(): void {
		update_option( self::CACHE_VERSION_OPTION, (int) get_option( self::CACHE_VERSION_OPTION, 0 ) + 1 );
	}

	/**
	 * Get full cache key.
	 *
	 * @param string $key Partial key.
	 * @return string Full cache key.
	 */
	protected function get_cache_key( string $key ): string {
		$version = (int) get_option( self::CACHE_VERSION_OPTION, 0 );

		return 'pkiw_' . $this->api_name . '_' . md5( $version ? $version . ':' . $key : $key );
	}

	/**
	 * Make a cached GET request.
	 *
	 * @param string               $endpoint API endpoint.
	 * @param array<string, mixed> $params   Query parameters.
	 * @param int|null             $duration Cache duration.
	 * @return array<mixed> Decoded JSON: a map or a list, depending on the endpoint.
	 * @throws \Exception On request failure.
	 */
	protected function cached_get( string $endpoint, array $params = [], ?int $duration = null ): array {
		$cache_key = $endpoint . '_' . wp_json_encode( $params );
		$cached    = $this->get_cache( $cache_key );

		if ( null !== $cached ) {
			return $cached;
		}

		$data = $this->get( $endpoint, $params );

		$this->set_cache( $cache_key, $data, $duration );

		return $data;
	}

	/**
	 * Log an error.
	 *
	 * @param string               $message Error message.
	 * @param array<string, mixed> $context Additional context.
	 * @return void
	 */
	protected function log_error( string $message, array $context = [] ): void {
		/**
		 * Fires when an API error occurs.
		 *
		 * @since 1.0.0
		 *
		 * @param string               $api_name API name.
		 * @param string               $message  Error message.
		 * @param array<string, mixed> $context  Additional context.
		 */
		do_action( 'pkiw_api_error', $this->api_name, $message, $context );
	}

	/**
	 * Log a debug message.
	 *
	 * @param string               $message Debug message.
	 * @param array<string, mixed> $context Additional context.
	 * @return void
	 */
	protected function log_debug( string $message, array $context = [] ): void {
		/**
		 * Fires when an API debug message is logged.
		 *
		 * @since 1.0.0
		 *
		 * @param string               $api_name API name.
		 * @param string               $message  Debug message.
		 * @param array<string, mixed> $context  Additional context.
		 */
		do_action( 'pkiw_api_debug', $this->api_name, $message, $context );
	}

	/**
	 * Test API connection.
	 *
	 * @return bool True if connection is successful.
	 */
	abstract public function test_connection(): bool;

	/**
	 * Search the API.
	 *
	 * @param string $query  Search query.
	 * @param mixed  ...$args Additional arguments.
	 * @return array<int, array<string, mixed>> Search results.
	 */
	abstract public function search( string $query, ...$args ): array;

	/**
	 * Get item by ID.
	 *
	 * @param string $id Item ID.
	 * @return array<string, mixed>|null Item data or null.
	 */
	abstract public function get_by_id( string $id ): ?array;

	/**
	 * Normalize result to standard format.
	 *
	 * Each API should implement this to return consistent data structure.
	 *
	 * @param array<string, mixed> $raw_result Raw API result.
	 * @return array<string, mixed> Normalized result.
	 */
	abstract protected function normalize_result( array $raw_result ): array;

	/**
	 * Recursively sanitize a value: strip HTML tags from every string,
	 * except the value under a key named in $url_keys, which is run
	 * through esc_url_raw() instead so it can't carry a disallowed
	 * protocol (e.g. `javascript:`).
	 *
	 * $url_keys is matched at every depth, not just the top level
	 * (review round 2, minor 3): RAWG's `stores[].url`, Foursquare's
	 * nested category icons, and similar nested URL fields share their
	 * key name with a top-level field the caller already lists, so
	 * matching by key name regardless of nesting depth catches them too
	 * without every caller having to enumerate every nested path.
	 *
	 * A provider's title, name, artist, author, year or description field
	 * reaches the admin lookup/search UI and the import preview; without
	 * this, a value like `<img src=x onerror=...>` from an external API
	 * response could be rendered as markup by a caller that isn't careful
	 * to treat it as plain text (finding K2). Arrays are walked
	 * recursively so nested sub-results (authors, genres, cast, etc.) are
	 * covered too; non-string scalars and null pass through unchanged.
	 *
	 * @param mixed    $value    Value to sanitize.
	 * @param string[] $url_keys Key names, at any depth, whose value is a URL.
	 * @return mixed Sanitized value, same shape as the input.
	 */
	protected function strip_tags_deep( $value, array $url_keys = [] ) {
		if ( is_array( $value ) ) {
			$sanitized = [];
			foreach ( $value as $key => $item ) {
				if ( is_string( $key ) && in_array( $key, $url_keys, true ) && is_string( $item ) ) {
					$sanitized[ $key ] = '' !== $item ? esc_url_raw( $item ) : $item;
					continue;
				}
				$sanitized[ $key ] = $this->strip_tags_deep( $item, $url_keys );
			}
			return $sanitized;
		}

		if ( is_string( $value ) ) {
			return wp_strip_all_tags( $value );
		}

		return $value;
	}

	/**
	 * Sanitize a normalize_result() return value before it leaves the API
	 * client (finding K2): every string field, at every depth, is passed
	 * through strip_tags_deep(), except a value under a key named in
	 * $url_keys, which is run through esc_url_raw() instead so an
	 * image/cover URL — top-level or nested — can't carry a disallowed
	 * protocol.
	 *
	 * Accepts either a single normalized result (an associative array) or
	 * a list of them (e.g. a cast/crew list) — strip_tags_deep() recurses
	 * generically over array keys regardless of shape, and several
	 * callers (TMDB/TVmaze's normalize_cast()/normalize_crew(), etc.)
	 * sanitize a list of items directly rather than a single object.
	 *
	 * @param array<array-key, mixed> $result   Normalized result, or a list of them.
	 * @param string[]                $url_keys Key names, at any depth, to esc_url_raw() instead of stripping.
	 * @return array<array-key, mixed> Sanitized result, same shape as the input.
	 */
	protected function sanitize_normalized_result( array $result, array $url_keys = [] ): array {
		return $this->strip_tags_deep( $result, $url_keys );
	}

	/**
	 * Get option value.
	 *
	 * @param string $key           Option key (without prefix).
	 * @param mixed  $default_value Default value.
	 * @return mixed Option value.
	 */
	protected function get_option( string $key, $default_value = '' ) {
		return get_option( 'pkiw_' . $key, $default_value );
	}

	/**
	 * Check if API is configured.
	 *
	 * @return bool True if API has required configuration.
	 */
	public function is_configured(): bool {
		return true; // Override in subclasses that require API keys.
	}

	/**
	 * Get API documentation URL.
	 *
	 * @return string Documentation URL.
	 */
	public function get_docs_url(): string {
		return '';
	}

	/**
	 * Get required configuration fields.
	 *
	 * @return array<string, array<string, mixed>> Configuration fields.
	 */
	public function get_config_fields(): array {
		return [];
	}
}
