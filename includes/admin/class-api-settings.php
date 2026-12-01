<?php
/**
 * API Settings Page
 *
 * Manages API credentials and connection settings.
 *
 * @package PKIW
 * @since 1.0.0
 */

namespace PKIW\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * API settings class.
 */
class API_Settings {

	/**
	 * OAuth providers whose app registration rejects a redirect URI with a
	 * query string (Trakt: "Redirect URIs cannot contain queries or
	 * fragments"). They get bare admin-post.php instead of `?action=`.
	 * Providers already registered with `?action=` URIs stay unchanged so
	 * their existing apps keep working.
	 *
	 * @var string[]
	 */
	private const QUERY_FREE_REDIRECT_APIS = [ 'trakt' ];

	/**
	 * Trakt's sign-in page for the PKCE authorization code flow.
	 *
	 * @var string
	 */
	private const TRAKT_AUTHORIZE_URL = 'https://auth.trakt.tv/oauth/authorize';

	/**
	 * Admin instance.
	 *
	 * @var Admin
	 */
	private Admin $admin;

	/**
	 * API configurations.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $api_configs;

	/**
	 * Constructor.
	 *
	 * @param Admin $admin Admin instance.
	 */
	public function __construct( Admin $admin ) {
		$this->admin       = $admin;
		$this->api_configs = $this->get_api_configs();
	}

	/**
	 * Initialize API settings.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'wp_ajax_pkiw_oauth_callback', [ $this, 'handle_oauth_callback' ] );
		add_action( 'wp_ajax_pkiw_get_oauth_url', [ $this, 'ajax_get_oauth_url' ] );
		add_action( 'wp_ajax_pkiw_refresh_oauth_token', [ $this, 'ajax_refresh_oauth_token' ] );

		// OAuth callbacks via admin-post.php (cleaner URLs for OAuth redirect URIs).
		// The action names MUST match get_oauth_redirect_uri(), which builds
		// `pkiw_{api}_oauth` — the URI users copy into their provider apps.
		// These were registered as `pkiw_*`, so every callback landed on an
		// unregistered action and no token was ever stored (always "Not connected").
		add_action( 'admin_post_pkiw_trakt_oauth', [ $this, 'handle_trakt_oauth_callback' ] );
		add_action( 'admin_post_pkiw_simkl_oauth', [ $this, 'handle_simkl_oauth_callback' ] );
		add_action( 'admin_post_pkiw_foursquare_oauth', [ $this, 'handle_foursquare_oauth_callback' ] );
		add_action( 'admin_post_pkiw_lastfm_oauth', [ $this, 'handle_lastfm_oauth_callback' ] );
		// Note: Untappd OAuth removed - API requires commercial agreement.

		// Providers in QUERY_FREE_REDIRECT_APIS redirect to bare admin-post.php,
		// which fires the generic `admin_post` hook; route those by OAuth state.
		add_action( 'admin_post', [ $this, 'route_query_free_oauth_callback' ] );
	}

	/**
	 * Get API configurations.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function get_api_configs(): array {
		return [
			// Note: MusicBrainz and ListenBrainz removed - complicated setup and credential saving issues.
			'lastfm'       => [
				'name'        => 'Last.fm',
				'description' => __( 'Scrobble service and music database. Requires API account and user authorization for scrobbling.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'    => 'music',
				'docs_url'    => 'https://www.last.fm/api',
				'signup_url'  => 'https://www.last.fm/api/account/create',
				'auth_type'   => 'lastfm_oauth',
				'fields'      => [
					'api_key'    => [
						'label'    => __( 'API Key', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'text',
						'required' => true,
					],
					'api_secret' => [
						'label'    => __( 'Shared Secret', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'password',
						'required' => true,
					],
					'username'   => [
						'label'    => __( 'Username', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'text',
						'required' => false,
						'help'     => __( 'For importing scrobbles. Will be set automatically after authorization.', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			],
			'tmdb'         => [
				'name'        => 'TMDB',
				'description' => __( 'The Movie Database. Comprehensive movie and TV metadata.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'    => 'video',
				'docs_url'    => 'https://developer.themoviedb.org/',
				'signup_url'  => 'https://www.themoviedb.org/settings/api',
				'auth_type'   => 'bearer',
				'fields'      => [
					'access_token' => [
						'label'    => __( 'API Read Access Token', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'password',
						'required' => true,
						'help'     => __( 'Use the "API Read Access Token" (v4 auth), not the API Key.', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			],
			'trakt'        => [
				'name'        => 'Trakt',
				'description' => __( 'Watch history tracking. Requires OAuth authentication.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'    => 'video',
				'docs_url'    => 'https://developer.trakt.tv/docs/authentication-oauth',
				'signup_url'  => 'https://developer.trakt.tv/apps',
				'auth_type'   => 'oauth',
				'oauth_url'   => self::TRAKT_AUTHORIZE_URL,
				'fields'      => [
					'client_id'     => [
						'label'    => __( 'Client ID', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'text',
						'required' => true,
					],
					'client_secret' => [
						'label'    => __( 'Client Secret', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'password',
						'required' => false,
						'help'     => __( 'Leave blank. Trakt sign-in uses PKCE, so new Trakt apps show "Not issued" here and Connect never sends a secret.', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'username'      => [
						'label'    => __( 'Trakt Username', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'text',
						'required' => false,
					],
				],
			],
			'simkl'        => [
				'name'        => 'Simkl',
				'description' => __( 'Watch tracking for movies, TV, and anime.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'    => 'video',
				'docs_url'    => 'https://simkl.docs.apiary.io/',
				'signup_url'  => 'https://simkl.com/settings/developer/',
				'auth_type'   => 'oauth',
				'fields'      => [
					'client_id' => [
						'label'    => __( 'Client ID', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'text',
						'required' => true,
					],
				],
			],
			'tvmaze'       => [
				'name'        => 'TVmaze',
				'description' => __( 'TV show database. Works without API key, but premium key gives higher rate limits.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'    => 'video',
				'docs_url'    => 'https://www.tvmaze.com/api',
				'signup_url'  => 'https://www.tvmaze.com/api#premium',
				'auth_type'   => 'api_key',
				'fields'      => [
					'api_key' => [
						'label'    => __( 'API Key (Optional)', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'password',
						'required' => false,
						'help'     => __( 'Premium API key for higher rate limits. Free tier works without a key.', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			],
			'openlibrary'  => [
				'name'        => 'Open Library',
				'description' => __( 'Book metadata from Internet Archive. Free, no API key required.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'    => 'books',
				'docs_url'    => 'https://openlibrary.org/developers/api',
				'auth_type'   => 'none',
				'fields'      => [],
			],
			'hardcover'    => [
				'name'        => 'Hardcover',
				'description' => __( 'Book tracking service. Get your token from your settings.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'    => 'books',
				'docs_url'    => 'https://hardcover.app/docs',
				'signup_url'  => 'https://hardcover.app/account/api',
				'auth_type'   => 'bearer',
				'fields'      => [
					'api_token' => [
						'label'    => __( 'API Token', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'password',
						'required' => true,
					],
					'username'  => [
						'label'    => __( 'Username', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'text',
						'required' => false,
					],
				],
			],
			'metron'       => [
				'name'        => 'Metron',
				'description' => __( 'Comic issue metadata from Metron.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'    => 'books',
				'docs_url'    => 'https://metron.cloud/',
				'signup_url'  => 'https://metron.cloud/',
				'auth_type'   => 'bearer',
				'fields'      => [
					'api_token' => [
						'label'    => __( 'API Token', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'password',
						'required' => true,
					],
				],
			],
			'google_books' => [
				'name'        => 'Google Books',
				'description' => __( 'Book metadata fallback. Optional API key for higher rate limits.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'    => 'books',
				'docs_url'    => 'https://developers.google.com/books',
				'signup_url'  => 'https://console.cloud.google.com/apis/library/books.googleapis.com',
				'auth_type'   => 'api_key',
				'fields'      => [
					'api_key' => [
						'label'    => __( 'API Key', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'text',
						'required' => false,
						'help'     => __( 'Optional. Works without API key but with lower rate limits.', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			],
			// Note: Podcast Index removed - API signup requires app/business email, not personal accounts.
			'foursquare'   => [
				'name'        => 'Foursquare',
				'description' => __( 'Venue search and bidirectional checkin sync. API key for venue lookup, OAuth for syncing checkins.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'    => 'location',
				'docs_url'    => 'https://location.foursquare.com/developer/',
				'signup_url'  => 'https://foursquare.com/developers/apps',
				'auth_type'   => 'oauth',
				'oauth_url'   => 'https://foursquare.com/oauth2/authorize',
				'fields'      => [
					'api_key'       => [
						'label'    => __( 'API Key (Places API)', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'password',
						'required' => false,
						'help'     => __( 'For venue search in the block editor. Get from Foursquare Developer Console.', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'client_id'     => [
						'label'    => __( 'Client ID (OAuth)', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'text',
						'required' => false,
						'help'     => __( 'For syncing checkins. Create an app at foursquare.com/developers/apps.', 'post-kinds-for-indieweb-in-block-themes' ),
					],
					'client_secret' => [
						'label'    => __( 'Client Secret (OAuth)', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'password',
						'required' => false,
					],
				],
			],
			'nominatim'    => [
				'name'        => 'Nominatim',
				'description' => __( 'OpenStreetMap geocoding. Free with usage policy.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'    => 'location',
				'docs_url'    => 'https://nominatim.org/release-docs/develop/api/Overview/',
				'auth_type'   => 'email',
				'fields'      => [
					'email' => [
						'label'    => __( 'Contact Email', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'email',
						'required' => true,
						'help'     => __( 'Required by Nominatim usage policy.', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			],
			'readwise'     => [
				'name'        => 'Readwise',
				'description' => __( 'Import highlights from books, articles, podcasts (Snipd), tweets, and more.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'    => 'aggregators',
				'docs_url'    => 'https://readwise.io/api_deets',
				'signup_url'  => 'https://readwise.io/access_token',
				'auth_type'   => 'token',
				'fields'      => [
					'access_token' => [
						'label'    => __( 'Access Token', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'password',
						'required' => true,
						'help'     => __( 'Get your token from readwise.io/access_token', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			],
			'bgg'          => [
				'name'        => 'BoardGameGeek',
				'description' => __( 'Board game and video game database. As of January 2026, BGG requires API token registration for all API access.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'    => 'games',
				'docs_url'    => 'https://boardgamegeek.com/wiki/page/BGG_XML_API2',
				'signup_url'  => 'https://boardgamegeek.com/applications',
				'auth_type'   => 'bearer',
				'notice'      => __( 'Note: BGG application approval may take a week or more. While waiting, you can still use the Play Card block by manually pasting BGG URLs - the game ID will be extracted automatically.', 'post-kinds-for-indieweb-in-block-themes' ),
				'fields'      => [
					'api_token' => [
						'label'    => __( 'API Token', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'password',
						'required' => true,
						'help'     => __( 'Register your app, wait for approval, then create a token from your Applications page.', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			],
			'rawg'         => [
				'name'        => 'RAWG',
				'description' => __( 'Video game database with 500,000+ games. Free tier: 20,000 requests/month.', 'post-kinds-for-indieweb-in-block-themes' ),
				'category'    => 'games',
				'docs_url'    => 'https://rawg.io/apidocs',
				'signup_url'  => 'https://rawg.io/apidocs',
				'auth_type'   => 'api_key',
				'fields'      => [
					'api_key' => [
						'label'    => __( 'API Key', 'post-kinds-for-indieweb-in-block-themes' ),
						'type'     => 'text',
						'required' => true,
						'help'     => __( 'Get your free API key from rawg.io/apidocs', 'post-kinds-for-indieweb-in-block-themes' ),
					],
				],
			],
			// Note: Untappd API requires a commercial agreement and is not available for personal use.
			// The sync class code remains in place in case API access becomes available in the future.
		];
	}

	/**
	 * Register settings.
	 *
	 * Settings are registered in the main Admin class to avoid duplication.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		// Settings are registered in Admin::register_settings().
		// This method is kept for potential future API-specific settings sections.
	}

	/**
	 * Render the API settings page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Check for OAuth success/error transients.
		$oauth_error   = get_transient( 'pkiw_oauth_error' );
		$oauth_success = get_transient( 'pkiw_oauth_success' );

		if ( $oauth_error ) {
			delete_transient( 'pkiw_oauth_error' );
		}
		if ( $oauth_success ) {
			delete_transient( 'pkiw_oauth_success' );
		}

		$credentials = get_option( 'pkiw_api_credentials', [] );
		$categories  = [
			'music'       => __( 'Music', 'post-kinds-for-indieweb-in-block-themes' ),
			'video'       => __( 'Movies & TV', 'post-kinds-for-indieweb-in-block-themes' ),
			'books'       => __( 'Books', 'post-kinds-for-indieweb-in-block-themes' ),
			'games'       => __( 'Games', 'post-kinds-for-indieweb-in-block-themes' ),
			'location'    => __( 'Location', 'post-kinds-for-indieweb-in-block-themes' ),
			'aggregators' => __( 'Aggregators', 'post-kinds-for-indieweb-in-block-themes' ),
		];

		?>
		<div class="wrap post-kinds-indieweb-api-settings">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php if ( $oauth_error ) : ?>
				<div class="notice notice-error is-dismissible">
					<p>
						<?php
						printf(
							/* translators: %s: Error message */
							esc_html__( 'OAuth authentication failed: %s', 'post-kinds-for-indieweb-in-block-themes' ),
							esc_html( $oauth_error )
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( $oauth_success ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Successfully connected! You can now import your watch history.', 'post-kinds-for-indieweb-in-block-themes' ); ?></p>
				</div>
			<?php endif; ?>

			<p class="description">
				<?php esc_html_e( 'Configure API connections for fetching media metadata and importing history.', 'post-kinds-for-indieweb-in-block-themes' ); ?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'pkiw_apis' ); ?>

				<?php foreach ( $categories as $category_slug => $category_name ) : ?>
					<h2><?php echo esc_html( $category_name ); ?></h2>

					<div class="post-kinds-api-cards">
						<?php foreach ( $this->api_configs as $api_id => $config ) : ?>
							<?php if ( $config['category'] === $category_slug ) : ?>
								<?php $this->render_api_card( $api_id, $config, $credentials[ $api_id ] ?? [] ); ?>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render an API configuration card.
	 *
	 * @param string               $api_id      API identifier.
	 * @param array<string, mixed> $config      API configuration.
	 * @param array<string, mixed> $credentials Saved credentials.
	 * @return void
	 */
	private function render_api_card( string $api_id, array $config, array $credentials ): void {
		$is_enabled   = ! empty( $credentials['enabled'] );
		$is_connected = $this->check_connection_status( $api_id, $credentials );
		$status_class = $is_enabled ? ( $is_connected ? 'connected' : 'error' ) : 'disabled';

		?>
		<div class="post-kinds-api-card <?php echo esc_attr( $status_class ); ?>" data-api="<?php echo esc_attr( $api_id ); ?>">
			<div class="api-card-header">
				<div class="api-card-title">
					<h3><?php echo esc_html( $config['name'] ); ?></h3>
					<span class="api-status-badge <?php echo esc_attr( $status_class ); ?>">
						<?php
						if ( ! $is_enabled ) {
							esc_html_e( 'Disabled', 'post-kinds-for-indieweb-in-block-themes' );
						} elseif ( $is_connected ) {
							esc_html_e( 'Connected', 'post-kinds-for-indieweb-in-block-themes' );
						} else {
							esc_html_e( 'Not connected', 'post-kinds-for-indieweb-in-block-themes' );
						}
						?>
					</span>
				</div>
				<label class="api-toggle">
					<input type="checkbox"
							name="pkiw_api_credentials[<?php echo esc_attr( $api_id ); ?>][enabled]"
							value="1"
							<?php checked( $is_enabled ); ?>
							class="api-enable-toggle">
					<span class="toggle-slider" aria-hidden="true"></span>
					<span class="toggle-label">
						<?php
						printf(
							/* translators: %s: service name, read only by screen readers. */
							esc_html__( 'Enable %s', 'post-kinds-for-indieweb-in-block-themes' ),
							'<span class="screen-reader-text">' . esc_html( $config['name'] ) . '</span>'
						);
						?>
					</span>
				</label>
			</div>

			<p class="api-description"><?php echo esc_html( $config['description'] ); ?></p>

			<?php if ( ! empty( $config['notice'] ) ) : ?>
				<div class="api-notice" style="background: #fff8e5; border-left: 4px solid #ffb900; padding: 8px 12px; margin: 8px 0; font-size: 13px;">
					<?php echo esc_html( $config['notice'] ); ?>
				</div>
			<?php endif; ?>

			<div class="api-card-body" <?php echo $is_enabled ? '' : 'style="display: none;"'; ?>>
				<?php if ( ! empty( $config['fields'] ) ) : ?>
					<table class="form-table api-fields">
						<?php foreach ( $config['fields'] as $field_id => $field ) : ?>
							<?php $this->render_field( $api_id, $field_id, $field, $credentials ); ?>
						<?php endforeach; ?>
					</table>
				<?php else : ?>
					<p class="no-config-needed">
						<span class="dashicons dashicons-yes"></span>
						<?php esc_html_e( 'No configuration needed.', 'post-kinds-for-indieweb-in-block-themes' ); ?>
					</p>
				<?php endif; ?>

				<?php if ( 'oauth' === $config['auth_type'] ) : ?>
					<?php $this->render_oauth_section( $api_id, $config, $credentials ); ?>
				<?php endif; ?>

				<?php if ( 'lastfm_oauth' === $config['auth_type'] ) : ?>
					<?php $this->render_lastfm_auth_section( $api_id, $credentials ); ?>
				<?php endif; ?>
			</div>

			<div class="api-card-footer">
				<div class="api-actions">
					<?php if ( $is_enabled && ! empty( $config['fields'] ) ) : ?>
						<button type="button" class="button api-test-button" data-api="<?php echo esc_attr( $api_id ); ?>">
							<span class="dashicons dashicons-update"></span>
							<?php esc_html_e( 'Test Connection', 'post-kinds-for-indieweb-in-block-themes' ); ?>
						</button>
					<?php endif; ?>
				</div>
				<div class="api-links">
					<?php if ( ! empty( $config['docs_url'] ) ) : ?>
						<a href="<?php echo esc_url( $config['docs_url'] ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Documentation', 'post-kinds-for-indieweb-in-block-themes' ); ?>
							<span class="dashicons dashicons-external"></span>
						</a>
					<?php endif; ?>
					<?php if ( ! empty( $config['signup_url'] ) ) : ?>
						<a href="<?php echo esc_url( $config['signup_url'] ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Get API Key', 'post-kinds-for-indieweb-in-block-themes' ); ?>
							<span class="dashicons dashicons-external"></span>
						</a>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a credential field.
	 *
	 * @param string               $api_id      API identifier.
	 * @param string               $field_id    Field identifier.
	 * @param array<string, mixed> $field       Field configuration.
	 * @param array<string, mixed> $credentials Saved credentials.
	 * @return void
	 */
	private function render_field( string $api_id, string $field_id, array $field, array $credentials ): void {
		$value = $credentials[ $field_id ] ?? '';
		if ( 'password' === $field['type'] && '' !== $value ) {
			$value = '************';
		}
		$name     = "pkiw_api_credentials[{$api_id}][{$field_id}]";
		$id       = "api_{$api_id}_{$field_id}";
		$required = ! empty( $field['required'] ) ? 'required' : '';

		?>
		<tr>
			<th scope="row">
				<label for="<?php echo esc_attr( $id ); ?>">
					<?php echo esc_html( $field['label'] ); ?>
					<?php if ( ! empty( $field['required'] ) ) : ?>
						<span class="required">*</span>
					<?php endif; ?>
				</label>
			</th>
			<td>
				<?php if ( 'password' === $field['type'] ) : ?>
					<div class="password-field-wrapper">
						<input type="password"
								name="<?php echo esc_attr( $name ); ?>"
								id="<?php echo esc_attr( $id ); ?>"
								value="<?php echo esc_attr( $value ); ?>"
								class="regular-text"
								placeholder="<?php echo esc_attr( $field['placeholder'] ?? '' ); ?>"
								autocomplete="new-password">
						<button type="button" class="button toggle-password" aria-label="<?php esc_attr_e( 'Toggle password visibility', 'post-kinds-for-indieweb-in-block-themes' ); ?>">
							<span class="dashicons dashicons-visibility"></span>
						</button>
					</div>
				<?php elseif ( 'email' === $field['type'] ) : ?>
					<input type="email"
							name="<?php echo esc_attr( $name ); ?>"
							id="<?php echo esc_attr( $id ); ?>"
							value="<?php echo esc_attr( $value ); ?>"
							class="regular-text"
							placeholder="<?php echo esc_attr( $field['placeholder'] ?? '' ); ?>">
				<?php else : ?>
					<input type="text"
							name="<?php echo esc_attr( $name ); ?>"
							id="<?php echo esc_attr( $id ); ?>"
							value="<?php echo esc_attr( $value ); ?>"
							class="regular-text"
							placeholder="<?php echo esc_attr( $field['placeholder'] ?? '' ); ?>">
				<?php endif; ?>

				<?php if ( ! empty( $field['help'] ) ) : ?>
					<p class="description"><?php echo esc_html( $field['help'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render OAuth section.
	 *
	 * @param string               $api_id      API identifier.
	 * @param array<string, mixed> $config      API configuration.
	 * @param array<string, mixed> $credentials Saved credentials.
	 * @return void
	 */
	private function render_oauth_section( string $api_id, array $config, array $credentials ): void {
		$has_tokens = ! empty( $credentials['access_token'] );
		$token_info = $this->get_token_info( $api_id, $credentials );

		?>
		<div class="oauth-section">
			<h4><?php esc_html_e( 'OAuth Connection', 'post-kinds-for-indieweb-in-block-themes' ); ?></h4>

			<?php if ( $has_tokens ) : ?>
				<div class="oauth-connected">
					<span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span>
					<?php esc_html_e( 'Connected', 'post-kinds-for-indieweb-in-block-themes' ); ?>

					<?php if ( ! empty( $token_info['username'] ) ) : ?>
						<span class="oauth-username">
							<?php
							printf(
								/* translators: %s: Username */
								esc_html__( 'as %s', 'post-kinds-for-indieweb-in-block-themes' ),
								esc_html( $token_info['username'] )
							);
							?>
						</span>
					<?php endif; ?>

					<?php if ( ! empty( $token_info['expires'] ) ) : ?>
						<span class="oauth-expires">
							<?php
							printf(
								/* translators: %s: Expiration date */
								esc_html__( '(expires %s)', 'post-kinds-for-indieweb-in-block-themes' ),
								esc_html( human_time_diff( time(), $token_info['expires'] ) )
							);
							?>
						</span>
					<?php endif; ?>
				</div>

				<p>
					<button type="button" class="button oauth-disconnect" data-api="<?php echo esc_attr( $api_id ); ?>">
						<?php esc_html_e( 'Disconnect', 'post-kinds-for-indieweb-in-block-themes' ); ?>
					</button>
					<?php if ( 'trakt' === $api_id ) : ?>
						<button type="button" class="button oauth-refresh" data-api="<?php echo esc_attr( $api_id ); ?>">
							<?php esc_html_e( 'Refresh Token', 'post-kinds-for-indieweb-in-block-themes' ); ?>
						</button>
					<?php endif; ?>
				</p>
			<?php else : ?>
				<div class="oauth-disconnected">
					<?php
					$redirect_uri  = $this->get_oauth_redirect_uri( $api_id );
					$reauth_reason = 'trakt' === $api_id ? \PKIW\Trakt_Token_Refresher::get_reauth_reason() : null;
					?>
					<?php if ( null !== $reauth_reason ) : ?>
						<div class="notice notice-warning inline">
							<p>
								<?php
								printf(
									/* translators: %s: reason Trakt gave, such as "session not found". */
									esc_html__( 'Trakt ended this connection (%s). Click Connect to Trakt to sign in again.', 'post-kinds-for-indieweb-in-block-themes' ),
									esc_html( $reauth_reason )
								);
								?>
							</p>
						</div>
					<?php endif; ?>
					<p style="margin-bottom: 8px;">
						<strong><?php esc_html_e( 'Redirect URI:', 'post-kinds-for-indieweb-in-block-themes' ); ?></strong><br>
						<code style="user-select: all; cursor: text; padding: 4px 8px; display: inline-block; margin-top: 4px; word-break: break-all;"><?php echo esc_url( $redirect_uri ); ?></code>
					</p>
					<p class="description" style="margin-bottom: 12px;">
						<?php
						printf(
							/* translators: %s: Service name */
							esc_html__( 'Copy this URL to your %s app settings as the Redirect URI.', 'post-kinds-for-indieweb-in-block-themes' ),
							esc_html( $config['name'] )
						);
						?>
					</p>
					<button type="button" class="button button-primary oauth-connect" data-api="<?php echo esc_attr( $api_id ); ?>">
						<?php
						printf(
							/* translators: %s: Service name */
							esc_html__( 'Connect to %s', 'post-kinds-for-indieweb-in-block-themes' ),
							esc_html( $config['name'] )
						);
						?>
					</button>
				</div>
			<?php endif; ?>

			<?php
			// Token fields post a placeholder, which the credentials sanitizer
			// reads as "keep the stored value". Posting the real values would
			// put tokens in the page source and, after a background refresh,
			// write back a Trakt refresh token that is already spent.
			// Disconnect blanks these fields, which clears the tokens.
			$token_fields = [
				'access_token'  => 'oauth-access-token',
				'refresh_token' => 'oauth-refresh-token',
				'token_expires' => 'oauth-token-expires',
			];
			foreach ( $token_fields as $token_field => $token_class ) :
				?>
				<input type="hidden"
						name="pkiw_api_credentials[<?php echo esc_attr( $api_id ); ?>][<?php echo esc_attr( $token_field ); ?>]"
						value="<?php echo empty( $credentials[ $token_field ] ) ? '' : '********'; ?>"
						class="<?php echo esc_attr( $token_class ); ?>">
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render Last.fm authentication section.
	 *
	 * @param string               $api_id      API identifier.
	 * @param array<string, mixed> $credentials Saved credentials.
	 * @return void
	 */
	private function render_lastfm_auth_section( string $api_id, array $credentials ): void {
		$has_session  = ! empty( $credentials['session_key'] );
		$username     = $credentials['username'] ?? '';
		$has_api_key  = ! empty( $credentials['api_key'] ) && ! empty( $credentials['api_secret'] );
		$callback_url = admin_url( 'admin-post.php?action=pkiw_lastfm_oauth' );

		?>
		<div class="oauth-section lastfm-auth-section">
			<h4><?php esc_html_e( 'Scrobbling Authorization', 'post-kinds-for-indieweb-in-block-themes' ); ?></h4>

			<?php if ( $has_session ) : ?>
				<div class="oauth-connected">
					<span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span>
					<?php esc_html_e( 'Authorized', 'post-kinds-for-indieweb-in-block-themes' ); ?>

					<?php if ( $username ) : ?>
						<span class="oauth-username">
							<?php
							printf(
								/* translators: %s: Username */
								esc_html__( 'as %s', 'post-kinds-for-indieweb-in-block-themes' ),
								esc_html( $username )
							);
							?>
						</span>
					<?php endif; ?>
				</div>

				<p class="description">
					<?php esc_html_e( 'You can scrobble listen posts to Last.fm.', 'post-kinds-for-indieweb-in-block-themes' ); ?>
				</p>

				<p>
					<button type="button" class="button lastfm-disconnect" data-api="<?php echo esc_attr( $api_id ); ?>">
						<?php esc_html_e( 'Disconnect', 'post-kinds-for-indieweb-in-block-themes' ); ?>
					</button>
				</p>
			<?php else : ?>
				<div class="oauth-disconnected">
					<p class="description">
						<?php esc_html_e( 'To scrobble listen posts to Last.fm, you need to authorize this application.', 'post-kinds-for-indieweb-in-block-themes' ); ?>
					</p>

					<?php if ( $has_api_key ) : ?>
						<?php
						$api          = new \PKIW\APIs\Lastfm();
						$lastfm_state = wp_generate_password( 32, false );
						set_transient( 'pkiw_admin_oauth_state_lastfm', $lastfm_state, HOUR_IN_SECONDS );
						$auth_url = $api->get_auth_url( add_query_arg( 'pkiw_state', $lastfm_state, $callback_url ) );
						?>
						<a href="<?php echo esc_url( $auth_url ); ?>" class="button button-primary">
							<?php esc_html_e( 'Connect to Last.fm', 'post-kinds-for-indieweb-in-block-themes' ); ?>
						</a>
					<?php else : ?>
						<p class="notice notice-warning" style="padding: 8px;">
							<?php esc_html_e( 'Please save your API Key and Shared Secret first, then you can connect.', 'post-kinds-for-indieweb-in-block-themes' ); ?>
						</p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<!-- Hidden field for session key -->
			<input type="hidden"
					name="pkiw_api_credentials[<?php echo esc_attr( $api_id ); ?>][session_key]"
					value="<?php echo esc_attr( $credentials['session_key'] ?? '' ); ?>"
					class="lastfm-session-key">
		</div>
		<?php
	}

	/**
	 * Check if an API connection is working.
	 *
	 * @param string               $api_id      API identifier.
	 * @param array<string, mixed> $credentials Saved credentials.
	 * @return bool True if connected.
	 */
	private function check_connection_status( string $api_id, array $credentials ): bool {
		if ( empty( $credentials['enabled'] ) ) {
			return false;
		}

		$config = $this->api_configs[ $api_id ] ?? null;
		if ( ! $config ) {
			return false;
		}

		// APIs with no required fields are always connected when enabled.
		if ( empty( $config['fields'] ) || 'none' === $config['auth_type'] ) {
			return true;
		}

		// Check OAuth tokens.
		if ( 'oauth' === $config['auth_type'] ) {
			return ! empty( $credentials['access_token'] );
		}

		// Check Last.fm session key.
		if ( 'lastfm_oauth' === $config['auth_type'] ) {
			// For Last.fm, having session_key means fully authenticated for scrobbling.
			// Without it, just having API key is enough for lookups but not scrobbling.
			return ! empty( $credentials['api_key'] );
		}

		// Check required fields.
		foreach ( $config['fields'] as $field_id => $field ) {
			if ( ! empty( $field['required'] ) && empty( $credentials[ $field_id ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get OAuth token info.
	 *
	 * @param string               $api_id      API identifier.
	 * @param array<string, mixed> $credentials Saved credentials.
	 * @return array<string, mixed> Token info.
	 */
	private function get_token_info( string $api_id, array $credentials ): array {
		$info = [];

		if ( ! empty( $credentials['username'] ) ) {
			$info['username'] = $credentials['username'];
		}

		if ( ! empty( $credentials['token_expires'] ) ) {
			$info['expires'] = (int) $credentials['token_expires'];
		}

		return $info;
	}

	/**
	 * Handle OAuth callback.
	 *
	 * @return void
	 */
	public function handle_oauth_callback(): void {
		check_ajax_referer( 'pkiw_admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'post-kinds-for-indieweb-in-block-themes' ) ] );
		}

		$api  = isset( $_POST['api'] ) ? sanitize_text_field( wp_unslash( $_POST['api'] ) ) : '';
		$code = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';

		if ( empty( $api ) || empty( $code ) ) {
			wp_send_json_error( [ 'message' => __( 'Missing API or authorization code.', 'post-kinds-for-indieweb-in-block-themes' ) ] );
		}

		$result = $this->exchange_oauth_code( $api, $code );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ] );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Exchange OAuth authorization code for tokens.
	 *
	 * @param string $api  API identifier.
	 * @param string $code Authorization code.
	 * @return array<string, mixed>|\WP_Error Token data or error.
	 */
	private function exchange_oauth_code( string $api, string $code ) {
		$credentials = get_option( 'pkiw_api_credentials', [] );
		$api_creds   = $credentials[ $api ] ?? [];

		switch ( $api ) {
			case 'trakt':
				return $this->exchange_trakt_code( $code, $api_creds );
			case 'simkl':
				return $this->exchange_simkl_code( $code, $api_creds );
			case 'foursquare':
				return $this->exchange_foursquare_code( $code, $api_creds );
			case 'untappd':
				return $this->exchange_untappd_code( $code, $api_creds );
			default:
				return new \WP_Error( 'unsupported', __( 'OAuth not supported for this API.', 'post-kinds-for-indieweb-in-block-themes' ) );
		}
	}

	/**
	 * Exchange Trakt authorization code.
	 *
	 * @param string               $code        Authorization code.
	 * @param array<string, mixed> $credentials API credentials.
	 * @return array<string, mixed>|\WP_Error Token data or error.
	 */
	private function exchange_trakt_code( string $code, array $credentials ) {
		// PKCE verifier issued in get_oauth_url(); single-use.
		$verifier = get_transient( 'pkiw_admin_oauth_pkce_trakt' );
		delete_transient( 'pkiw_admin_oauth_pkce_trakt' );
		if ( ! is_string( $verifier ) || '' === $verifier ) {
			return new \WP_Error( 'pkce_missing', __( 'The Trakt sign-in expired. Please click Connect again.', 'post-kinds-for-indieweb-in-block-themes' ) );
		}

		// No client_secret: Trakt's PKCE flow verifies the code_verifier
		// instead, and a secret saved from an older app must not be sent.
		$response = wp_remote_post(
			'https://api.trakt.tv/oauth/token',
			[
				'headers' => [
					'Content-Type' => 'application/json',
				],
				'body'    => wp_json_encode(
					[
						'code'          => $code,
						'client_id'     => $credentials['client_id'] ?? '',
						'code_verifier' => $verifier,
						'redirect_uri'  => $this->get_oauth_redirect_uri( 'trakt' ),
						'grant_type'    => 'authorization_code',
					]
				),
				'timeout' => 30,
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $body['access_token'] ) ) {
			$detail = is_array( $body ) ? ( $body['error_description'] ?? $body['error'] ?? '' ) : '';
			return new \WP_Error(
				'no_token',
				'' === $detail
					? __( 'No access token received.', 'post-kinds-for-indieweb-in-block-themes' )
					/* translators: %s: error description returned by Trakt. */
					: sprintf( __( 'Trakt did not issue a token: %s', 'post-kinds-for-indieweb-in-block-themes' ), sanitize_text_field( (string) $detail ) )
			);
		}

		// Save tokens.
		$all_credentials                           = get_option( 'pkiw_api_credentials', [] );
		$all_credentials['trakt']['access_token']  = $body['access_token'];
		$all_credentials['trakt']['refresh_token'] = $body['refresh_token'] ?? '';
		$all_credentials['trakt']['token_expires'] = time() + ( $body['expires_in'] ?? WEEK_IN_SECONDS );
		update_option( 'pkiw_api_credentials', $all_credentials );

		\PKIW\Trakt_Token_Refresher::clear_reauth_reason();
		( new \PKIW\Trakt_Token_Refresher() )->ensure_scheduled();

		return [
			'success'      => true,
			'access_token' => $body['access_token'],
			'expires_in'   => $body['expires_in'] ?? WEEK_IN_SECONDS,
		];
	}

	/**
	 * Exchange Simkl authorization code.
	 *
	 * @param string               $code        Authorization code.
	 * @param array<string, mixed> $credentials API credentials.
	 * @return array<string, mixed>|\WP_Error Token data or error.
	 */
	private function exchange_simkl_code( string $code, array $credentials ) {
		$response = wp_remote_post(
			'https://api.simkl.com/oauth/token',
			[
				'headers' => [
					'Content-Type' => 'application/json',
				],
				'body'    => wp_json_encode(
					[
						'code'         => $code,
						'client_id'    => $credentials['client_id'] ?? '',
						'redirect_uri' => $this->get_oauth_redirect_uri( 'simkl' ),
						'grant_type'   => 'authorization_code',
					]
				),
				'timeout' => 30,
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $body['access_token'] ) ) {
			return new \WP_Error( 'no_token', __( 'No access token received.', 'post-kinds-for-indieweb-in-block-themes' ) );
		}

		// Save token.
		$all_credentials                          = get_option( 'pkiw_api_credentials', [] );
		$all_credentials['simkl']['access_token'] = $body['access_token'];
		update_option( 'pkiw_api_credentials', $all_credentials );

		return [
			'success'      => true,
			'access_token' => $body['access_token'],
		];
	}

	/**
	 * Exchange Foursquare authorization code.
	 *
	 * @param string               $code        Authorization code.
	 * @param array<string, mixed> $credentials API credentials.
	 * @return array<string, mixed>|\WP_Error Token data or error.
	 */
	private function exchange_foursquare_code( string $code, array $credentials ) {
		$response = wp_remote_post(
			'https://foursquare.com/oauth2/access_token',
			[
				'body'    => [
					'client_id'     => $credentials['client_id'] ?? '',
					'client_secret' => $credentials['client_secret'] ?? '',
					'grant_type'    => 'authorization_code',
					'redirect_uri'  => $this->get_oauth_redirect_uri( 'foursquare' ),
					'code'          => $code,
				],
				'timeout' => 30,
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $body['access_token'] ) ) {
			$error_msg = $body['error'] ?? __( 'No access token received.', 'post-kinds-for-indieweb-in-block-themes' );
			return new \WP_Error( 'no_token', $error_msg );
		}

		// Fetch user info to get username.
		$user_response = wp_remote_get(
			'https://api.foursquare.com/v2/users/self',
			[
				'timeout' => 15,
				'headers' => [
					'Accept' => 'application/json',
				],
				'body'    => [
					'oauth_token' => $body['access_token'],
					'v'           => gmdate( 'Ymd' ),
				],
			]
		);

		$username = '';
		if ( ! is_wp_error( $user_response ) ) {
			$user_body = json_decode( wp_remote_retrieve_body( $user_response ), true );
			if ( ! empty( $user_body['response']['user']['firstName'] ) ) {
				$username = $user_body['response']['user']['firstName'];
				if ( ! empty( $user_body['response']['user']['lastName'] ) ) {
					$username .= ' ' . $user_body['response']['user']['lastName'];
				}
			}
		}

		// Save token and username.
		$all_credentials                               = get_option( 'pkiw_api_credentials', [] );
		$all_credentials['foursquare']['access_token'] = $body['access_token'];
		$all_credentials['foursquare']['username']     = $username;
		update_option( 'pkiw_api_credentials', $all_credentials );

		return [
			'success'      => true,
			'access_token' => $body['access_token'],
			'username'     => $username,
		];
	}

	/**
	 * Exchange Untappd authorization code.
	 *
	 * @param string               $code        Authorization code.
	 * @param array<string, mixed> $credentials API credentials.
	 * @return array<string, mixed>|\WP_Error Token data or error.
	 */
	private function exchange_untappd_code( string $code, array $credentials ) {
		// Untappd uses GET request for token exchange.
		$response = wp_remote_get(
			add_query_arg(
				[
					'client_id'     => $credentials['client_id'] ?? '',
					'client_secret' => $credentials['client_secret'] ?? '',
					'response_type' => 'code',
					'redirect_url'  => $this->get_oauth_redirect_uri( 'untappd' ),
					'code'          => $code,
				],
				'https://untappd.com/oauth/authorize'
			),
			[
				'timeout' => 30,
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $body['response']['access_token'] ) ) {
			$error_msg = $body['meta']['error_detail'] ?? __( 'No access token received.', 'post-kinds-for-indieweb-in-block-themes' );
			return new \WP_Error( 'no_token', $error_msg );
		}

		$access_token = $body['response']['access_token'];

		// Fetch user info.
		$user_response = wp_remote_get(
			add_query_arg(
				[
					'access_token' => $access_token,
				],
				'https://api.untappd.com/v4/user/info'
			),
			[
				'timeout' => 15,
				'headers' => [
					'User-Agent' => 'Post Kinds for IndieWeb in Block Themes WordPress Plugin',
				],
			]
		);

		$username = '';
		if ( ! is_wp_error( $user_response ) ) {
			$user_body = json_decode( wp_remote_retrieve_body( $user_response ), true );
			if ( ! empty( $user_body['response']['user']['user_name'] ) ) {
				$username = $user_body['response']['user']['user_name'];
			}
		}

		// Save token and username.
		$all_credentials                            = get_option( 'pkiw_api_credentials', [] );
		$all_credentials['untappd']['access_token'] = $access_token;
		$all_credentials['untappd']['username']     = $username;
		update_option( 'pkiw_api_credentials', $all_credentials );

		return [
			'success'      => true,
			'access_token' => $access_token,
			'username'     => $username,
		];
	}

	/**
	 * Get OAuth redirect URI for an API.
	 *
	 * Uses admin-post.php for cleaner URLs without query parameter encoding issues.
	 *
	 * @param string $api API identifier.
	 * @return string Redirect URI.
	 */
	public function get_oauth_redirect_uri( string $api ): string {
		if ( in_array( $api, self::QUERY_FREE_REDIRECT_APIS, true ) ) {
			return admin_url( 'admin-post.php' );
		}
		return admin_url( 'admin-post.php?action=pkiw_' . $api . '_oauth' );
	}

	/**
	 * PKCE S256 code challenge: base64url(SHA-256(verifier)) without padding.
	 *
	 * @param string $verifier PKCE code verifier.
	 * @return string Code challenge.
	 */
	private static function pkce_s256_challenge( string $verifier ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- RFC 7636 base64url encoding, not obfuscation.
		return rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
	}

	/**
	 * Route an OAuth callback that arrived at bare admin-post.php.
	 *
	 * Runs on the generic `admin_post` hook, which every plugin shares, so it
	 * acts only when the request's `state` matches a pending state PKIW issued
	 * for a query-free provider. process_oauth_callback() re-verifies and
	 * consumes that state.
	 *
	 * @return void
	 */
	public function route_query_free_oauth_callback(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The OAuth state is the CSRF check.
		if ( ! isset( $_GET['state'] ) || ! is_string( $_GET['state'] ) ) {
			return;
		}
		$state = sanitize_text_field( wp_unslash( $_GET['state'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( '' === $state ) {
			return;
		}

		foreach ( self::QUERY_FREE_REDIRECT_APIS as $api ) {
			$expected = get_transient( 'pkiw_admin_oauth_state_' . $api );
			if ( is_string( $expected ) && '' !== $expected && hash_equals( $expected, $state ) ) {
				$this->process_oauth_callback( $api );
				return;
			}
		}
	}

	/**
	 * Get OAuth authorization URL.
	 *
	 * @param string $api API identifier.
	 * @return string|null Authorization URL or null.
	 */
	public function get_oauth_url( string $api ): ?string {
		$credentials = get_option( 'pkiw_api_credentials', [] );
		$api_creds   = $credentials[ $api ] ?? [];

		$redirect_uri = $this->get_oauth_redirect_uri( $api );

		// CSRF state, verified single-use in process_oauth_callback().
		$state = wp_generate_password( 32, false );
		set_transient( 'pkiw_admin_oauth_state_' . $api, $state, HOUR_IN_SECONDS );

		switch ( $api ) {
			case 'trakt':
				if ( empty( $api_creds['client_id'] ) ) {
					return null;
				}
				// PKCE: a fresh 64-character verifier per sign-in (Trakt allows
				// 43-128 of [A-Za-z0-9-._~]); only its S256 hash leaves the server.
				$verifier = wp_generate_password( 64, false );
				set_transient( 'pkiw_admin_oauth_pkce_trakt', $verifier, HOUR_IN_SECONDS );
				return add_query_arg(
					rawurlencode_deep(
						[
							'response_type'         => 'code',
							'client_id'             => $api_creds['client_id'],
							'redirect_uri'          => $redirect_uri,
							'state'                 => $state,
							'code_challenge'        => self::pkce_s256_challenge( $verifier ),
							'code_challenge_method' => 'S256',
						]
					),
					self::TRAKT_AUTHORIZE_URL
				);

			case 'simkl':
				if ( empty( $api_creds['client_id'] ) ) {
					return null;
				}
				return add_query_arg(
					[
						'response_type' => 'code',
						'client_id'     => $api_creds['client_id'],
						'redirect_uri'  => $redirect_uri,
						'state'         => $state,
					],
					'https://simkl.com/oauth/authorize'
				);

			case 'foursquare':
				if ( empty( $api_creds['client_id'] ) ) {
					return null;
				}
				return add_query_arg(
					[
						'response_type' => 'code',
						'client_id'     => $api_creds['client_id'],
						'redirect_uri'  => $redirect_uri,
						'state'         => $state,
					],
					'https://foursquare.com/oauth2/authenticate'
				);

			case 'untappd':
				if ( empty( $api_creds['client_id'] ) ) {
					return null;
				}
				return add_query_arg(
					[
						'response_type' => 'code',
						'client_id'     => $api_creds['client_id'],
						'redirect_url'  => $redirect_uri, // Untappd uses redirect_url not redirect_uri.
						'state'         => $state, // Untappd documents optional state support.
					],
					'https://untappd.com/oauth/authenticate'
				);

			default:
				return null;
		}
	}

	/**
	 * Handle Trakt OAuth callback via admin-post.php.
	 *
	 * @return void
	 */
	public function handle_trakt_oauth_callback(): void {
		$this->process_oauth_callback( 'trakt' );
	}

	/**
	 * Handle Simkl OAuth callback via admin-post.php.
	 *
	 * @return void
	 */
	public function handle_simkl_oauth_callback(): void {
		$this->process_oauth_callback( 'simkl' );
	}

	/**
	 * Handle Foursquare OAuth callback via admin-post.php.
	 *
	 * @return void
	 */
	public function handle_foursquare_oauth_callback(): void {
		$this->process_oauth_callback( 'foursquare' );
	}

	/**
	 * Handle Last.fm OAuth callback via admin-post.php.
	 *
	 * Last.fm uses a token-based auth flow instead of standard OAuth.
	 *
	 * @return void
	 */
	public function handle_lastfm_oauth_callback(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'post-kinds-for-indieweb-in-block-themes' ) );
		}

		// Last.fm returns 'token' not 'code'.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['token'] ) ) {
			set_transient( 'pkiw_oauth_error', __( 'No token received from Last.fm.', 'post-kinds-for-indieweb-in-block-themes' ), 60 );
			wp_safe_redirect( admin_url( 'admin.php?page=post-kinds-indieweb-apis&oauth_error=1' ) );
			exit;
		}

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = sanitize_text_field( wp_unslash( $_GET['token'] ) );

		// Verify the CSRF state carried on the callback URL (single-use).
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state          = isset( $_GET['pkiw_state'] ) ? sanitize_text_field( wp_unslash( $_GET['pkiw_state'] ) ) : '';
		$expected_state = get_transient( 'pkiw_admin_oauth_state_lastfm' );
		delete_transient( 'pkiw_admin_oauth_state_lastfm' );
		if ( '' === $state || ! is_string( $expected_state ) || '' === $expected_state || ! hash_equals( $expected_state, $state ) ) {
			set_transient( 'pkiw_oauth_error', __( 'OAuth state check failed. Please try connecting again.', 'post-kinds-for-indieweb-in-block-themes' ), 60 );
			wp_safe_redirect( admin_url( 'admin.php?page=post-kinds-indieweb-apis&oauth_error=1' ) );
			exit;
		}

		// Get credentials.
		$credentials = get_option( 'pkiw_api_credentials', [] );
		$lastfm      = $credentials['lastfm'] ?? [];

		if ( empty( $lastfm['api_key'] ) || empty( $lastfm['api_secret'] ) ) {
			set_transient( 'pkiw_oauth_error', __( 'Last.fm API credentials not configured.', 'post-kinds-for-indieweb-in-block-themes' ), 60 );
			wp_safe_redirect( admin_url( 'admin.php?page=post-kinds-indieweb-apis&oauth_error=1' ) );
			exit;
		}

		// Exchange token for session key.
		$api     = new \PKIW\APIs\Lastfm();
		$session = $api->get_session( $token );

		if ( ! $session || empty( $session['session_key'] ) ) {
			set_transient( 'pkiw_oauth_error', __( 'Failed to get Last.fm session key.', 'post-kinds-for-indieweb-in-block-themes' ), 60 );
			wp_safe_redirect( admin_url( 'admin.php?page=post-kinds-indieweb-apis&oauth_error=1' ) );
			exit;
		}

		// Save session key and username.
		$credentials['lastfm']['session_key'] = $session['session_key'];
		if ( ! empty( $session['username'] ) ) {
			$credentials['lastfm']['username'] = $session['username'];
		}
		update_option( 'pkiw_api_credentials', $credentials );

		set_transient( 'pkiw_oauth_success', 'lastfm', 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=post-kinds-indieweb-apis&oauth_success=1' ) );
		exit;
	}

	/**
	 * Handle Untappd OAuth callback via admin-post.php.
	 *
	 * @return void
	 */
	public function handle_untappd_oauth_callback(): void {
		$this->process_oauth_callback( 'untappd' );
	}

	/**
	 * Process OAuth callback for any API.
	 *
	 * @param string $api API identifier.
	 * @return void
	 */
	private function process_oauth_callback( string $api ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'post-kinds-for-indieweb-in-block-themes' ) );
		}

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['code'] ) ) {
			// Check for error from OAuth provider.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$error = isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : '';
			if ( $error ) {
				set_transient( 'pkiw_oauth_error', $error, 60 );
			}
			wp_safe_redirect( admin_url( 'admin.php?page=post-kinds-indieweb-apis&oauth_error=1' ) );
			exit;
		}

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code = sanitize_text_field( wp_unslash( $_GET['code'] ) );

		// Verify the CSRF state issued in get_oauth_url(). Single-use: the
		// transient is deleted whether the comparison succeeds or fails.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state          = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$expected_state = get_transient( 'pkiw_admin_oauth_state_' . $api );
		delete_transient( 'pkiw_admin_oauth_state_' . $api );
		if ( '' === $state || ! is_string( $expected_state ) || '' === $expected_state || ! hash_equals( $expected_state, $state ) ) {
			set_transient( 'pkiw_oauth_error', __( 'OAuth state check failed. Please try connecting again.', 'post-kinds-for-indieweb-in-block-themes' ), 60 );
			wp_safe_redirect( admin_url( 'admin.php?page=post-kinds-indieweb-apis&oauth_error=1' ) );
			exit;
		}

		$result = $this->exchange_oauth_code( $api, $code );

		if ( is_wp_error( $result ) ) {
			set_transient( 'pkiw_oauth_error', $result->get_error_message(), 60 );
			wp_safe_redirect( admin_url( 'admin.php?page=post-kinds-indieweb-apis&oauth_error=1' ) );
		} else {
			set_transient( 'pkiw_oauth_success', $api, 60 );
			wp_safe_redirect( admin_url( 'admin.php?page=post-kinds-indieweb-apis&oauth_success=1' ) );
		}
		exit;
	}

	/**
	 * AJAX handler for the Refresh Token button.
	 *
	 * @return void
	 */
	public function ajax_refresh_oauth_token(): void {
		check_ajax_referer( 'pkiw_admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'post-kinds-for-indieweb-in-block-themes' ) ] );
		}

		$api = isset( $_POST['api'] ) ? sanitize_key( wp_unslash( $_POST['api'] ) ) : '';
		if ( 'trakt' !== $api ) {
			wp_send_json_error( [ 'message' => __( 'Token refresh is not supported for this API.', 'post-kinds-for-indieweb-in-block-themes' ) ] );
		}

		$status = ( new \PKIW\Trakt_Token_Refresher() )->refresh( true );

		switch ( $status ) {
			case 'refreshed':
				wp_send_json_success( [ 'message' => __( 'Trakt token refreshed.', 'post-kinds-for-indieweb-in-block-themes' ) ] );
				break;
			case 'locked':
				wp_send_json_error( [ 'message' => __( 'A refresh is already running. Reload the page in a minute.', 'post-kinds-for-indieweb-in-block-themes' ) ] );
				break;
			case 'reauth_required':
			case 'not_connected':
				wp_send_json_error( [ 'message' => __( 'Trakt needs you to sign in again. Reload the page and click Connect to Trakt.', 'post-kinds-for-indieweb-in-block-themes' ) ] );
				break;
			default:
				wp_send_json_error( [ 'message' => __( 'Trakt did not answer. Your connection is unchanged; try again later.', 'post-kinds-for-indieweb-in-block-themes' ) ] );
		}
	}

	/**
	 * AJAX handler to get OAuth URL.
	 *
	 * Saves credentials first, then returns the authorization URL.
	 *
	 * @return void
	 */
	public function ajax_get_oauth_url(): void {
		check_ajax_referer( 'pkiw_admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'post-kinds-for-indieweb-in-block-themes' ) ] );
		}

		$api           = isset( $_POST['api'] ) ? sanitize_text_field( wp_unslash( $_POST['api'] ) ) : '';
		$client_id     = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
		$client_secret = isset( $_POST['client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['client_secret'] ) ) : '';

		if ( empty( $api ) || empty( $client_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Missing API or Client ID.', 'post-kinds-for-indieweb-in-block-themes' ) ] );
		}

		// Save credentials first so they're available for the callback.
		$credentials = get_option( 'pkiw_api_credentials', [] );

		if ( ! isset( $credentials[ $api ] ) ) {
			$credentials[ $api ] = [];
		}

		$credentials[ $api ]['client_id']     = $client_id;
		$credentials[ $api ]['client_secret'] = $client_secret;
		$credentials[ $api ]['enabled']       = true;

		update_option( 'pkiw_api_credentials', $credentials );

		// Now get the OAuth URL.
		$url = $this->get_oauth_url( $api );

		if ( ! $url ) {
			wp_send_json_error( [ 'message' => __( 'Could not generate OAuth URL.', 'post-kinds-for-indieweb-in-block-themes' ) ] );
		}

		wp_send_json_success( [ 'url' => $url ] );
	}
}
