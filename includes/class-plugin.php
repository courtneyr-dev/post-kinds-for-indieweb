<?php
/**
 * Main Plugin Orchestrator Class
 *
 * Initializes all plugin components and manages the plugin lifecycle.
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
 * Main Plugin class.
 *
 * Orchestrates the initialization of all plugin components and manages
 * integration with IndieBlocks and other IndieWeb plugins.
 *
 * @since 1.0.0
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether IndieBlocks plugin is active.
	 *
	 * @var bool
	 */
	private bool $indieblocks_active = false;

	/**
	 * Whether Post Kinds plugin is active (conflict).
	 *
	 * @var bool
	 */
	private bool $pkiw_conflict = false;

	/**
	 * Whether Bookmark Card plugin is active.
	 *
	 * @var bool
	 */
	private bool $bookmark_card_active = false;

	/**
	 * Taxonomy component instance.
	 *
	 * @var Taxonomy|null
	 */
	private ?Taxonomy $taxonomy = null;

	/**
	 * Card Meta Sync component instance.
	 *
	 * @var Card_Meta_Sync|null
	 */
	private ?Card_Meta_Sync $card_meta_sync = null;

	/**
	 * Meta Fields component instance.
	 *
	 * @var Meta_Fields|null
	 */
	private ?Meta_Fields $meta_fields = null;

	/**
	 * Book Completion Controller component instance.
	 *
	 * @var Book_Completion_Controller|null
	 */
	private ?Book_Completion_Controller $book_completion_controller = null;

	/**
	 * Block Bindings component instance.
	 *
	 * @var Block_Bindings|null
	 */
	private ?Block_Bindings $block_bindings = null;

	/**
	 * Block Bindings Source component instance (WP 7.0+).
	 *
	 * @var Block_Bindings_Source|null
	 */
	private ?Block_Bindings_Source $block_bindings_source = null;

	/**
	 * Kindle Embed Bridge component instance (WP 7.0+).
	 *
	 * @var Kindle_Embed_Bridge|null
	 */
	private ?Kindle_Embed_Bridge $kindle_embed_bridge = null;

	/**
	 * Now Playing block instance (WP 7.0+).
	 *
	 * @var Blocks\Now_Playing|null
	 */
	private ?Blocks\Now_Playing $now_playing_block = null;

	/**
	 * Media Stats block instance (WP 7.0+).
	 *
	 * @var Blocks\Media_Stats|null
	 */
	private ?Blocks\Media_Stats $media_stats_block = null;

	/**
	 * Recent Kinds block instance (WP 7.0+).
	 *
	 * @var Blocks\Recent_Kinds|null
	 */
	private ?Blocks\Recent_Kinds $recent_kinds_block = null;

	/**
	 * Block Bindings Formats component instance (WP 7.0+).
	 *
	 * @var Block_Bindings_Formats|null
	 */
	private ?Block_Bindings_Formats $block_bindings_formats = null;

	/**
	 * AI Enhancements instance (WP 7.0+).
	 *
	 * @var AI_Enhancements|null
	 */
	private ?AI_Enhancements $ai_enhancements = null;

	/**
	 * Microformats component instance.
	 *
	 * @var Microformats|null
	 */
	private ?Microformats $microformats = null;

	/**
	 * REST API component instance.
	 *
	 * @var REST_API|null
	 */
	private ?REST_API $rest_api = null;

	/**
	 * External APIs component instance.
	 *
	 * @var External_APIs|null
	 */
	private ?External_APIs $external_apis = null;

	/**
	 * Admin component instance.
	 *
	 * @var Admin\Admin|null
	 */
	private ?Admin\Admin $admin = null;

	/**
	 * Post Type component instance.
	 *
	 * @var Post_Type|null
	 */
	private ?Post_Type $post_type = null;

	/**
	 * Query Filter component instance.
	 *
	 * @var Query_Filter|null
	 */
	private ?Query_Filter $query_filter = null;

	/**
	 * Checkin sync services.
	 *
	 * @var array<Sync\Checkin_Sync_Base>
	 */
	private array $checkin_sync_services = [];

	/**
	 * Listen sync services.
	 *
	 * @var array<Sync\Listen_Sync_Base>
	 */
	private array $listen_sync_services = [];

	/**
	 * Watch sync services.
	 *
	 * @var array<Sync\Watch_Sync_Base>
	 */
	private array $watch_sync_services = [];

	/**
	 * Import Manager component instance.
	 *
	 * @var Import_Manager|null
	 */
	private ?Import_Manager $import_manager = null;

	/**
	 * Scheduled Sync component instance.
	 *
	 * @var Scheduled_Sync|null
	 */
	private ?Scheduled_Sync $scheduled_sync = null;

	/**
	 * WP Recipe Maker integration instance.
	 *
	 * @var Integrations\WP_Recipe_Maker|null
	 */
	private ?Integrations\WP_Recipe_Maker $wprm_integration = null;

	/**
	 * Yoast SEO integration instance.
	 *
	 * @var Integrations\Yoast_SEO|null
	 */
	private ?Integrations\Yoast_SEO $yoast_integration = null;

	/**
	 * ATmosphere (Standard.site publishing) integration instance.
	 *
	 * @var Integrations\Atmosphere|null
	 */
	private ?Integrations\Atmosphere $atmosphere_integration = null;

	/**
	 * Featured-artwork behavior instance.
	 *
	 * @var Featured_Artwork|null
	 */
	private ?Featured_Artwork $featured_artwork = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Plugin The singleton instance.
	 */
	public static function get_instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor to enforce singleton pattern.
	 */
	private function __construct() {
		// Singleton pattern - prevent direct instantiation.
	}

	/**
	 * Prevent cloning of the singleton.
	 *
	 * @return void
	 */
	private function __clone(): void {
		// Prevent cloning.
	}

	/**
	 * Prevent unserialization of the singleton.
	 *
	 * @throws \Exception If unserialization is attempted.
	 * @return void
	 */
	public function __wakeup(): void {
		throw new \Exception( 'Cannot unserialize singleton.' );
	}

	/**
	 * Initialize the plugin.
	 *
	 * Sets up all plugin components and hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		// Check for Post Kinds plugin conflict.
		if ( $this->detect_pkiw_conflict() ) {
			add_action( 'admin_notices', [ $this, 'pkiw_conflict_notice' ] );
			return; // Don't initialize - Post Kinds is active.
		}

		// Detect IndieBlocks presence.
		$this->detect_indieblocks();

		// Detect Bookmark Card plugin.
		$this->detect_bookmark_card();

		// Initialize components.
		$this->init_components();

		// Register hooks.
		$this->register_hooks();
	}

	/**
	 * Detect if Post Kinds plugin is active (conflict).
	 *
	 * Post Kinds and Post Kinds for IndieWeb in Block Themes both use the 'kind' taxonomy
	 * and provide similar functionality. Only one should be active.
	 *
	 * @return bool True if Post Kinds is active (conflict detected).
	 */
	private function detect_pkiw_conflict(): bool {
		// Check for Post Kinds plugin file.
		$active_plugins = (array) get_option( 'active_plugins', [] );
		if ( in_array( 'indieweb-post-kinds/indieweb-post-kinds.php', $active_plugins, true ) ) {
			$this->pkiw_conflict = true;
			return true;
		}

		// Check network-activated plugins for multisite.
		if ( is_multisite() ) {
			$network_plugins = (array) get_site_option( 'active_sitewide_plugins', [] );
			if ( isset( $network_plugins['indieweb-post-kinds/indieweb-post-kinds.php'] ) ) {
				$this->pkiw_conflict = true;
				return true;
			}
		}

		// Check for Post Kinds main class.
		if ( class_exists( 'Kind_Taxonomy' ) ) {
			$this->pkiw_conflict = true;
			return true;
		}

		return false;
	}

	/**
	 * Detect if IndieBlocks plugin is active.
	 *
	 * Checks for IndieBlocks presence to enable enhanced integration.
	 *
	 * @return void
	 */
	private function detect_indieblocks(): void {
		// Check using active_plugins option directly (works at plugins_loaded).
		$active_plugins = (array) get_option( 'active_plugins', [] );
		if ( in_array( 'indieblocks/indieblocks.php', $active_plugins, true ) ) {
			$this->indieblocks_active = true;
			return;
		}

		// Also check network-activated plugins for multisite.
		if ( is_multisite() ) {
			$network_plugins = (array) get_site_option( 'active_sitewide_plugins', [] );
			if ( isset( $network_plugins['indieblocks/indieblocks.php'] ) ) {
				$this->indieblocks_active = true;
				return;
			}
		}

		// Fallback: Check if IndieBlocks is active by looking for its main class.
		if ( class_exists( 'IndieBlocks\\IndieBlocks' ) ) {
			$this->indieblocks_active = true;
			return;
		}

		// Alternative check: see if IndieBlocks blocks are registered (runs later).
		add_action(
			'init',
			function (): void {
				if ( \WP_Block_Type_Registry::get_instance()->is_registered( 'indieblocks/context' ) ) {
					$this->indieblocks_active = true;
				}
			},
			20
		);
	}

	/**
	 * Detect if Bookmark Card plugin is active.
	 *
	 * Checks for the Bookmark Card plugin (mamaduka/bookmark-card) to enable
	 * integration with the bookmark post kind.
	 *
	 * @return void
	 */
	private function detect_bookmark_card(): void {
		// Check using active_plugins option directly.
		$active_plugins = (array) get_option( 'active_plugins', [] );
		if ( in_array( 'bookmark-card/bookmark-card.php', $active_plugins, true ) ) {
			$this->bookmark_card_active = true;
			return;
		}

		// Check network-activated plugins for multisite.
		if ( is_multisite() ) {
			$network_plugins = (array) get_site_option( 'active_sitewide_plugins', [] );
			if ( isset( $network_plugins['bookmark-card/bookmark-card.php'] ) ) {
				$this->bookmark_card_active = true;
				return;
			}
		}

		// Alternative check: see if Bookmark Card block is registered (runs later).
		add_action(
			'init',
			function (): void {
				if ( \WP_Block_Type_Registry::get_instance()->is_registered( 'mamaduka/bookmark-card' ) ) {
					$this->bookmark_card_active = true;
				}
			},
			20
		);
	}

	/**
	 * Check if Bookmark Card plugin is active.
	 *
	 * @return bool True if Bookmark Card is active.
	 */
	public function is_bookmark_card_active(): bool {
		return $this->bookmark_card_active;
	}

	/**
	 * Initialize all plugin components.
	 *
	 * Creates instances of all component classes.
	 *
	 * @return void
	 */
	private function init_components(): void {
		Public_Eligibility::register();
		Public_Listing::register();

		// Core components - always loaded.
		if ( class_exists( __NAMESPACE__ . '\\Taxonomy' ) ) {
			$this->taxonomy = new Taxonomy();
		}

		if ( class_exists( __NAMESPACE__ . '\\Meta_Fields' ) ) {
			$this->meta_fields = new Meta_Fields();
		}

		if ( class_exists( __NAMESPACE__ . '\\Card_Meta_Sync' ) ) {
			$this->card_meta_sync = new Card_Meta_Sync();
		}

		// game_ref: saving one mirrors the per-provider play keys.
		Game_Ref::register();

		// Wishes keep no catalog record; a wish converts to one acquisition.
		Game_Activity::register();

		// Write-once idempotency keys: prune settled/stale option rows daily.
		Write_Once::register();

		// Featured image from kind artwork (sideloads once per URL,
		// respects editorial choice — see Featured_Artwork).
		if ( class_exists( __NAMESPACE__ . '\\Featured_Artwork' ) ) {
			$this->featured_artwork = new Featured_Artwork();
		}

		// Resolves cited URLs to standard.site document records on AT
		// Protocol. Read-only and unauthenticated, so it needs no account,
		// connection, or third-party service.
		if ( class_exists( __NAMESPACE__ . '\\Standard_Site' ) ) {
			new Standard_Site();
		}

		// Applies the site default category to kind-bearing posts (opt-in).
		if ( class_exists( __NAMESPACE__ . '\\Default_Category' ) ) {
			new Default_Category();
		}

		// Mood identities and their spelling-resolved labels (REST /moods).
		Mood_Vocabulary::register();

		if ( class_exists( __NAMESPACE__ . '\\Book_Completion_Controller' ) ) {
			$this->book_completion_controller = new Book_Completion_Controller();
		}

		if ( class_exists( __NAMESPACE__ . '\\Block_Bindings' ) ) {
			$this->block_bindings = new Block_Bindings();
		}

		// WordPress 7.0+ components.
		$this->init_wp70_components();

		if ( class_exists( __NAMESPACE__ . '\\Microformats' ) ) {
			$this->microformats = new Microformats();
		}

		new Title_Privacy();

		// REST API component.
		if ( class_exists( __NAMESPACE__ . '\\REST_API' ) ) {
			$this->rest_api = new REST_API();
		}

		// External APIs component.
		if ( class_exists( __NAMESPACE__ . '\\External_APIs' ) ) {
			$this->external_apis = new External_APIs();
		}

		// Admin component - only in admin context.
		if ( is_admin() && class_exists( __NAMESPACE__ . '\\Admin\\Admin' ) ) {
			$this->admin = new Admin\Admin( $this );
			$this->admin->init();
		}

		// Post Type component (for CPT mode).
		if ( class_exists( __NAMESPACE__ . '\\Post_Type' ) ) {
			$this->post_type = new Post_Type();
		}

		// Venue Taxonomy component.
		if ( class_exists( __NAMESPACE__ . '\\Venue_Taxonomy' ) ) {
			new Venue_Taxonomy();
		}

		// Query Filter component (for hidden mode).
		if ( class_exists( __NAMESPACE__ . '\\Query_Filter' ) ) {
			$this->query_filter = new Query_Filter();
		}

		// Firehose feed (all posts, including imports).
		if ( class_exists( __NAMESPACE__ . '\\Firehose_Feed' ) ) {
			( new Firehose_Feed() )->register();
		}

		// Initialize sync services.
		$this->init_checkin_sync_services();
		$this->init_listen_sync_services();
		$this->init_watch_sync_services();

		// Initialize import manager and scheduled sync.
		if ( class_exists( __NAMESPACE__ . '\\Import_Manager' ) ) {
			$this->import_manager = new Import_Manager();
		}

		if ( class_exists( __NAMESPACE__ . '\\Scheduled_Sync' ) && $this->import_manager ) {
			$this->scheduled_sync = new Scheduled_Sync( $this->import_manager );
			$this->scheduled_sync->init();
		}

		$this->init_trakt_token_refresher();

		// Initialize third-party integrations.
		$this->init_integrations();

		// Abilities API integration (WordPress 6.9+).
		if ( Feature_Flags::has_abilities_api() ) {
			Abilities_Manager::instance();
		}
	}

	/**
	 * Keep Trakt connected past its 7-day access token. Registered outside
	 * wp-admin too, because WP-Cron fires the refresh.
	 *
	 * @return void
	 */
	private function init_trakt_token_refresher(): void {
		( new Trakt_Token_Refresher() )->init();
	}

	/**
	 * Initialize WordPress 7.0+ components.
	 *
	 * @return void
	 */
	private function init_wp70_components(): void {
		// Kind-aware block bindings source.
		if ( class_exists( __NAMESPACE__ . '\\Block_Bindings_Source' ) ) {
			$this->block_bindings_source = new Block_Bindings_Source();
		}

		// core/embed opt-in + server render bridge for Kindle previews.
		if ( class_exists( __NAMESPACE__ . '\\Kindle_Embed_Bridge' ) ) {
			$this->kindle_embed_bridge = new Kindle_Embed_Bridge();
		}

		// Synced Reply pattern: instances override the Reply Card's display text.
		Reply_Pattern_Overrides::register();

		// PHP-only blocks.
		if ( class_exists( __NAMESPACE__ . '\\Blocks\\Now_Playing' ) ) {
			$this->now_playing_block = new Blocks\Now_Playing();
		}

		if ( class_exists( __NAMESPACE__ . '\\Blocks\\Media_Stats' ) ) {
			$this->media_stats_block = new Blocks\Media_Stats();
		}

		if ( class_exists( __NAMESPACE__ . '\\Blocks\\Recent_Kinds' ) ) {
			$this->recent_kinds_block = new Blocks\Recent_Kinds();
		}

		// Post format block bindings source.
		if ( class_exists( __NAMESPACE__ . '\\Block_Bindings_Formats' ) ) {
			$this->block_bindings_formats = new Block_Bindings_Formats();
		}

		if ( class_exists( __NAMESPACE__ . '\\AI_Enhancements' ) ) {
			$this->ai_enhancements = AI_Enhancements::get_instance();
		}

		// Post-surface classification (stream vs main) + promote override.
		if ( class_exists( __NAMESPACE__ . '\\Post_Surface' ) ) {
			( new Post_Surface() )->register();
		}

		// Kind archive layouts: shelf/menu styles, Query variations,
		// grouped ordering, menu entry block (issue 233).
		if ( class_exists( __NAMESPACE__ . '\\Kind_Archive_Layouts' ) ) {
			( new Kind_Archive_Layouts() )->register();
		}

		// Recipe archive: course filter, stable title order, plural heading (issue 229).
		if ( class_exists( __NAMESPACE__ . '\\Recipe_Archive' ) ) {
			( new Recipe_Archive() )->register();
		}

		// Read archive: status shelves and the A to Z order (issue 234).
		if ( class_exists( __NAMESPACE__ . '\\Read_Archive' ) ) {
			( new Read_Archive() )->register();
		}

		// Staff Picks: the top-rated board game plays above the play archive (issue 232).
		if ( class_exists( __NAMESPACE__ . '\\Staff_Picks' ) ) {
			( new Staff_Picks() )->register();
		}

		// Review, reply, like and bookmark archives: sections by category, host and tag (issues 252, 253, 254 and 258). The classes arrive with their lanes.
		if ( class_exists( __NAMESPACE__ . '\\Review_Archive' ) ) {
			( new Review_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Reply_Archive' ) ) {
			( new Reply_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Like_Archive' ) ) {
			( new Like_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Bookmark_Archive' ) ) {
			( new Bookmark_Archive() )->register();
		}

		$this->init_media_archives();
		$this->init_month_archives();
		$this->init_calendar_kinds();
	}

	/**
	 * Wire the video, audio, jam, listen, wish, question and issue classes.
	 *
	 * Each class arrives with its own lane, so each is wired only when it
	 * exists. The PKIW\ autoloader loads them.
	 *
	 * @return void
	 */
	private function init_media_archives(): void {
		if ( class_exists( __NAMESPACE__ . '\\Video_Archive' ) ) {
			( new Video_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Audio_Archive' ) ) {
			( new Audio_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Audio_Transcript' ) ) {
			( new Audio_Transcript() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Jam_Archive' ) ) {
			( new Jam_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Listen_Archive' ) ) {
			( new Listen_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Comic_Strip' ) ) {
			( new Comic_Strip() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Wish_Archive' ) ) {
			( new Wish_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Question_Archive' ) ) {
			( new Question_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Question_Answers' ) ) {
			( new Question_Answers() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Question_Location' ) ) {
			( new Question_Location() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Collection_Items' ) ) {
			( new Collection_Items() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Issue_Archive' ) ) {
			( new Issue_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Quote_Archive' ) ) {
			( new Quote_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Event_Calendar' ) ) {
			( new Event_Calendar() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Zine_Export' ) ) {
			( new Zine_Export() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Travel' ) ) {
			( new Travel() )->register();
			( new Travel_Archive() )->register();
			( new Travel_Map() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Travel_Location' ) ) {
			( new Travel_Location() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Presentation' ) ) {
			( new Presentation() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Presentation_Archive' ) ) {
			( new Presentation_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Rsvp_Archive' ) ) {
			( new Rsvp_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Follow_Archive' ) ) {
			( new Follow_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Tag_Archive' ) ) {
			( new Tag_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\On_This_Day' ) ) {
			( new On_This_Day() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Wrapped_Stats' ) ) {
			( new Wrapped_Stats() )->register();
			( new Wrapped_Post() )->register();
			( new Wrapped_Blocks() )->register();
		}
		( new Kind_Query_Variations() )->register();
	}

	/**
	 * Wire the calendar kind classes: mood, weather, exercise, sleep and craft (issues 245 to 249).
	 *
	 * Each class arrives with its own lane, so each is wired only when it
	 * exists. The PKIW\ autoloader loads them. Mood_Vocabulary and
	 * Simple_Location_Weather are wired elsewhere. Note_Archive (issue 265)
	 * rides here too.
	 *
	 * @return void
	 */
	private function init_calendar_kinds(): void {
		if ( class_exists( __NAMESPACE__ . '\\Mood_Year_Grid' ) ) {
			( new Mood_Year_Grid() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Almanac_Month' ) ) {
			( new Almanac_Month() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Exercise_Archive' ) ) {
			( new Exercise_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Exercise_Medals' ) ) {
			( new Exercise_Medals() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Exercise_Location' ) ) {
			( new Exercise_Location() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Sleep_Archive' ) ) {
			( new Sleep_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Sleep_Night' ) ) {
			( new Sleep_Night() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Sleep_Location' ) ) {
			( new Sleep_Location() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Location_Timezone' ) ) {
			( new Location_Timezone() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Craft_Archive' ) ) {
			( new Craft_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Note_Archive' ) ) {
			( new Note_Archive() )->register();
		}
	}

	/**
	 * Wire the month archive classes.
	 *
	 * Each class arrives with its own lane (issues 250, 241, 259, 239, 255 and
	 * 263), so each is wired only when it exists. The PKIW\ autoloader loads them.
	 *
	 * @return void
	 */
	private function init_month_archives(): void {
		if ( class_exists( __NAMESPACE__ . '\\Chicken_Archive' ) ) {
			( new Chicken_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Photo_Archive' ) ) {
			( new Photo_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Favorite_Archive' ) ) {
			( new Favorite_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Acquisition_Archive' ) ) {
			( new Acquisition_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Repost_Archive' ) ) {
			( new Repost_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Article_Archive' ) ) {
			( new Article_Archive() )->register();
		}
		if ( class_exists( __NAMESPACE__ . '\\Reading_Time' ) ) {
			( new Reading_Time() )->register();
		}
	}

	/**
	 * Initialize third-party plugin integrations.
	 *
	 * @return void
	 */
	private function init_integrations(): void {
		( new Recipe_Matrix_Renderer() )->register();

		// WP Recipe Maker integration.
		if ( class_exists( __NAMESPACE__ . '\\Integrations\\WP_Recipe_Maker' ) ) {
			$this->wprm_integration = new Integrations\WP_Recipe_Maker();
		}

		// Yoast SEO integration (inert unless Yoast is active).
		if ( class_exists( __NAMESPACE__ . '\\Integrations\\Yoast_SEO' ) ) {
			$this->yoast_integration = new Integrations\Yoast_SEO();
			$this->yoast_integration->register();
		}

		// ATmosphere integration (Standard.site publishing; inert without
		// a compatible ATmosphere beyond a dependency notice).
		if ( class_exists( __NAMESPACE__ . '\\Integrations\\Atmosphere' ) ) {
			$this->atmosphere_integration = new Integrations\Atmosphere();
			$this->atmosphere_integration->register();
		}

		// Simple Location weather: hide SL's inline weather on weather posts (issue 209).
		if ( class_exists( __NAMESPACE__ . '\\Integrations\\Simple_Location_Weather' ) ) {
			Integrations\Simple_Location_Weather::register();
		}

		// Daymark Marks: classification, kind archive and microformats
		// choices. Registers nothing without Daymark.
		if ( Integrations\Daymark_Marks::active() ) {
			( new Integrations\Daymark_Marks() )->register();
		}

		// Games Collector: the local `/lookup/game` source registers only
		// while Games Collector is active. The game_ref visibility filter
		// registers either way, so a catalog reference stays hidden from
		// readers who can't read the record after Games Collector is off.
		Integrations\Games_Collector::maybe_register();

		/**
		 * Fires after third-party integrations are initialized.
		 *
		 * @since 1.1.0
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'pkiw_integrations_init', $this );
	}

	/**
	 * Initialize checkin synchronization services.
	 *
	 * Sets up bidirectional sync for supported services.
	 *
	 * @return void
	 */
	private function init_checkin_sync_services(): void {
		// Foursquare sync (venues/locations).
		if ( class_exists( __NAMESPACE__ . '\\Sync\\Foursquare_Checkin_Sync' ) ) {
			$foursquare_sync = new Sync\Foursquare_Checkin_Sync();
			$foursquare_sync->init();
			$this->checkin_sync_services['foursquare'] = $foursquare_sync;
		}

		// Untappd sync (beer checkins).
		if ( class_exists( __NAMESPACE__ . '\\Sync\\Untappd_Checkin_Sync' ) ) {
			$untappd_sync = new Sync\Untappd_Checkin_Sync();
			$untappd_sync->init();
			$this->checkin_sync_services['untappd'] = $untappd_sync;
		}

		// OwnTracks (self-hosted location tracking via webhook).
		if ( class_exists( __NAMESPACE__ . '\\Sync\\OwnTracks_Checkin_Sync' ) ) {
			$owntracks_sync = new Sync\OwnTracks_Checkin_Sync();
			$owntracks_sync->init();
			$this->checkin_sync_services['owntracks'] = $owntracks_sync;
		}

		/**
		 * Filter to add additional checkin sync services.
		 *
		 * @since 1.0.0
		 *
		 * @param array<Sync\Checkin_Sync_Base> $services Checkin sync services.
		 */
		$this->checkin_sync_services = apply_filters(
			'pkiw_checkin_sync_services',
			$this->checkin_sync_services
		);
	}

	/**
	 * Get a checkin sync service by ID.
	 *
	 * @param string $service_id Service ID.
	 * @return Sync\Checkin_Sync_Base|null
	 */
	public function get_checkin_sync_service( string $service_id ): ?Sync\Checkin_Sync_Base {
		return $this->checkin_sync_services[ $service_id ] ?? null;
	}

	/**
	 * Get all checkin sync services.
	 *
	 * @return array<Sync\Checkin_Sync_Base>
	 */
	public function get_checkin_sync_services(): array {
		return $this->checkin_sync_services;
	}

	/**
	 * Initialize listen synchronization services.
	 *
	 * Sets up POSSE for listen/scrobble posts.
	 *
	 * @return void
	 */
	private function init_listen_sync_services(): void {
		// Last.fm scrobble sync.
		if ( class_exists( __NAMESPACE__ . '\\Sync\\Lastfm_Listen_Sync' ) ) {
			$lastfm_sync = new Sync\Lastfm_Listen_Sync();
			$lastfm_sync->init();
			$this->listen_sync_services['lastfm'] = $lastfm_sync;
		}

		/**
		 * Filter to add additional listen sync services.
		 *
		 * @since 1.0.0
		 *
		 * @param array<Sync\Listen_Sync_Base> $services Listen sync services.
		 */
		$this->listen_sync_services = apply_filters(
			'pkiw_listen_sync_services',
			$this->listen_sync_services
		);
	}

	/**
	 * Get a listen sync service by ID.
	 *
	 * @param string $service_id Service ID.
	 * @return Sync\Listen_Sync_Base|null
	 */
	public function get_listen_sync_service( string $service_id ): ?Sync\Listen_Sync_Base {
		return $this->listen_sync_services[ $service_id ] ?? null;
	}

	/**
	 * Get all listen sync services.
	 *
	 * @return array<Sync\Listen_Sync_Base>
	 */
	public function get_listen_sync_services(): array {
		return $this->listen_sync_services;
	}

	/**
	 * Initialize watch synchronization services.
	 *
	 * Sets up POSSE for watch posts.
	 *
	 * @return void
	 */
	private function init_watch_sync_services(): void {
		// Trakt watch sync.
		if ( class_exists( __NAMESPACE__ . '\\Sync\\Trakt_Watch_Sync' ) ) {
			$trakt_sync = new Sync\Trakt_Watch_Sync();
			$trakt_sync->init();
			$this->watch_sync_services['trakt'] = $trakt_sync;
		}

		/**
		 * Filter to add additional watch sync services.
		 *
		 * @since 1.0.0
		 *
		 * @param array<Sync\Watch_Sync_Base> $services Watch sync services.
		 */
		$this->watch_sync_services = apply_filters(
			'pkiw_watch_sync_services',
			$this->watch_sync_services
		);
	}

	/**
	 * Get a watch sync service by ID.
	 *
	 * @param string $service_id Service ID.
	 * @return Sync\Watch_Sync_Base|null
	 */
	public function get_watch_sync_service( string $service_id ): ?Sync\Watch_Sync_Base {
		return $this->watch_sync_services[ $service_id ] ?? null;
	}

	/**
	 * Get all watch sync services.
	 *
	 * @return array<Sync\Watch_Sync_Base>
	 */
	public function get_watch_sync_services(): array {
		return $this->watch_sync_services;
	}

	/**
	 * Register WordPress hooks.
	 *
	 * Sets up actions and filters for the plugin.
	 *
	 * @return void
	 */
	private function register_hooks(): void {
		// Flush rewrite rules if needed (after storage mode change).
		add_action( 'init', [ $this, 'maybe_flush_rewrite_rules' ], 999 );

		// Delete stored Plex artwork URLs that carry the Plex token (issue 213).
		add_action( 'init', [ Webhook_Handler::class, 'maybe_purge_plex_tokens' ] );

		// Register custom blocks.
		add_action( 'init', [ $this, 'register_blocks' ] );

		// Enqueue editor assets.
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_assets' ] );

		// Enqueue frontend block styles.
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_block_styles' ] );

		// Register block patterns.
		add_action( 'init', [ $this, 'register_block_patterns' ] );

		// Bridge: rewrite Micropub-created post_content to use card blocks.
		// Hooks `after_micropub` priority 30 so any client (Outpost,
		// Quill, etc.) can post a checkin/eat/listen/etc. h-entry and the
		// front-end will render the corresponding card block instead of
		// plain text. Idempotent — only writes the first time per post.
		Micropub_Content_Builder::register();

		// Micropub q=source shows a token what a visitor sees (issue 351).
		Micropub_Source_Privacy::register();

		// Register block templates for CPT and taxonomy archives.
		add_filter( 'get_block_templates', [ $this, 'add_plugin_templates' ], 10, 3 );
		add_filter( 'pre_get_block_file_template', [ $this, 'get_plugin_template' ], 10, 3 );

		// Plugin action links are registered in Admin class.

		// Display admin notice if IndieBlocks is not active (check deferred to admin_notices time).
		add_action( 'admin_notices', [ $this, 'indieblocks_notice' ] );
	}

	/**
	 * Register custom Gutenberg blocks.
	 *
	 * Registers all custom blocks from the blocks directory.
	 *
	 * @return void
	 */
	public function register_blocks(): void {
		// Register block category. The slug matches the category every block.json
		// and editor script declares; saved content and patterns reference it.
		add_filter(
			'block_categories_all',
			function ( array $categories ): array {
				return array_merge(
					[
						[
							'slug'  => 'post-kinds-indieweb',
							'title' => __( 'Post Kinds for IndieWeb in Block Themes', 'post-kinds-for-indieweb-in-block-themes' ),
							'icon'  => 'heart',
						],
					],
					$categories
				);
			}
		);

		// Define blocks to register.
		$blocks = [
			'listen-card',
			'watch-card',
			'read-card',
			'comic-card',
			'checkin-card',
			'rsvp-card',
			'event-card',
			'play-card',
			'eat-card',
			'drink-card',
			'favorite-card',
			'jam-card',
			'like-card',
			'repost-card',
			'bookmark-card',
			'wrapped',
			'wrapped-strip',
			'tag-card',
			'reply-card',
			'wish-card',
			'mood-card',
			'acquisition-card',
			'collection-item',
			'checkin-dashboard',
			'checkins-feed',
			'venue-detail',
			'star-rating',
			'media-lookup',
			// Registered once PBUNDLE adds each block.json; the loop below skips a block without one.
			'exercise-card',
			'sleep-card',
			'craft-card',
			'steps',
			'step',
		];

		// Enqueue blocks script first so it's available for registration.
		$blocks_asset_file = \PKIW_PATH . 'build/blocks.asset.php';

		if ( file_exists( $blocks_asset_file ) ) {
			$blocks_asset = require $blocks_asset_file;

			wp_register_script(
				'post-kinds-indieweb-blocks',
				\PKIW_URL . 'build/blocks.js',
				$blocks_asset['dependencies'],
				$blocks_asset['version'],
				true
			);

			wp_set_script_translations(
				'post-kinds-indieweb-blocks',
				'post-kinds-for-indieweb-in-block-themes',
				\PKIW_PATH . 'languages'
			);
		}

		// Register the design token catalog. Every block stylesheet depends
		// on it so token defaults always load before their consumers.
		$tokens_file = \PKIW_PATH . 'styles/kind-tokens.css';
		$style_deps  = [];

		if ( file_exists( $tokens_file ) ) {
			wp_register_style(
				'pkiw-kind-tokens',
				\PKIW_URL . 'styles/kind-tokens.css',
				[],
				filemtime( $tokens_file )
			);
			$style_deps[] = 'pkiw-kind-tokens';
		}

		// Register shared block styles for editor and frontend.
		$blocks_style_file = \PKIW_PATH . 'build/blocks.css';

		if ( file_exists( $blocks_style_file ) ) {
			wp_register_style(
				'post-kinds-indieweb-blocks',
				\PKIW_URL . 'build/blocks.css',
				$style_deps,
				filemtime( $blocks_style_file )
			);
		}

		// Register each block with the shared editor script and styles.
		// Blocks register from build/blocks (kept in sync by
		// bin/sync-block-assets.mjs after each build) so the distributed
		// plugin works without src/; src is the dev-only fallback.
		foreach ( $blocks as $block ) {
			$block_dir     = \PKIW_PATH . 'build/blocks/' . $block;
			$block_dir_url = \PKIW_URL . 'build/blocks/' . $block;

			if ( ! file_exists( $block_dir . '/block.json' ) ) {
				$block_dir     = \PKIW_PATH . 'src/blocks/' . $block;
				$block_dir_url = \PKIW_URL . 'src/blocks/' . $block;
			}

			if ( ! file_exists( $block_dir . '/block.json' ) ) {
				continue;
			}

			// Style handles passed here override the block.json file:./ style
			// references, so per-block stylesheets must be registered and
			// appended explicitly or they never load.
			$args = [
				'editor_script' => 'post-kinds-indieweb-blocks',
				'editor_style'  => [ 'post-kinds-indieweb-blocks' ],
				'style'         => [ 'post-kinds-indieweb-blocks' ],
			];

			$style_file = $block_dir . '/style.css';

			if ( file_exists( $style_file ) ) {
				wp_register_style(
					'pkiw-block-' . $block,
					$block_dir_url . '/style.css',
					$style_deps,
					filemtime( $style_file )
				);
				$args['style'][] = 'pkiw-block-' . $block;

				// Frontend block styles also apply inside the editor canvas.
				$args['editor_style'][] = 'pkiw-block-' . $block;
			}

			$editor_style_file = $block_dir . '/editor.css';

			if ( file_exists( $editor_style_file ) ) {
				wp_register_style(
					'pkiw-block-' . $block . '-editor',
					$block_dir_url . '/editor.css',
					$style_deps,
					filemtime( $editor_style_file )
				);
				$args['editor_style'][] = 'pkiw-block-' . $block . '-editor';
			}

			register_block_type( $block_dir, $args );
		}
	}

	/**
	 * Enqueue frontend block styles.
	 *
	 * Loads CSS for blocks on the frontend. The style is already registered
	 * in register_blocks() and will be auto-loaded when blocks are present,
	 * but we also enqueue it globally for posts with saved block content.
	 *
	 * @return void
	 */
	public function enqueue_block_styles(): void {
		// Enqueue the already-registered block styles for the frontend.
		if ( wp_style_is( 'post-kinds-indieweb-blocks', 'registered' ) ) {
			wp_enqueue_style( 'post-kinds-indieweb-blocks' );
		}

		// Stream-card gallery. Enhancement only — the hero, its caption and the
		// thumbnail row are server-rendered and correct without this file, so it
		// loads in the footer and nothing waits on it.
		$gallery = \PKIW_PATH . 'assets/js/stream-card-gallery.js';
		if ( file_exists( $gallery ) ) {
			wp_enqueue_script(
				'pkiw-stream-card-gallery',
				\PKIW_URL . 'assets/js/stream-card-gallery.js',
				[],
				(string) filemtime( $gallery ),
				true
			);
		}
	}

	/**
	 * Enqueue editor assets.
	 *
	 * Loads JavaScript and CSS for the block editor.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		// The bundle registers the Kind selector and Promote panels only, so
		// skip screens whose post type cannot carry a kind (site editor,
		// navigation menus, widgets): the panels would render there without
		// a post to describe.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen instanceof \WP_Screen ) {
			$post_type = (string) $screen->post_type;
			if ( '' === $post_type || ! is_object_in_taxonomy( $post_type, 'kind' ) ) {
				return;
			}
		}

		$asset_file = \PKIW_PATH . 'build/index.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script(
			'post-kinds-indieweb-editor',
			\PKIW_URL . 'build/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_set_script_translations(
			'post-kinds-indieweb-editor',
			'post-kinds-for-indieweb-in-block-themes',
			\PKIW_PATH . 'languages'
		);

		// Get syndication services data.
		$syndication_services = $this->get_available_syndication_services();

		// Data to pass to JavaScript.
		$localize_data = [
			'indieBlocksActive'   => $this->indieblocks_active,
			'bookmarkCardActive'  => $this->bookmark_card_active,
			'restUrl'             => rest_url( 'post-kinds-indieweb/v1/' ),
			'nonce'               => wp_create_nonce( 'wp_rest' ),
			'syndicationServices' => $syndication_services,
			// Registered type per kind-meta field, so the editor store can
			// coerce API lookup values before they hit REST validation.
			// External APIs return numbers for fields registered as strings
			// (OpenLibrary ISBNs, TMDB ids, years); an uncoerced write makes
			// the next save fail with "meta.<key> is not of type string".
			'metaFieldTypes'      => $this->get_meta_field_types(),
		];

		// Pass data to JavaScript using wp_add_inline_script for more reliable delivery.
		// Use a unique name to avoid conflicts with admin.js which also uses pkiwAdmin.
		wp_add_inline_script(
			'post-kinds-indieweb-editor',
			'window.pkiwAdminEditor = ' . wp_json_encode( $localize_data ) . ';',
			'before'
		);

		// Enqueue editor styles if they exist.
		$style_file = \PKIW_PATH . 'build/index.css';

		if ( file_exists( $style_file ) ) {
			wp_enqueue_style(
				'post-kinds-indieweb-editor',
				\PKIW_URL . 'build/index.css',
				[],
				$asset['version']
			);
		}

		// Enqueue block styles in the editor. The style is registered in register_blocks()
		// and attached to blocks via editor_style, but we also enqueue it directly to ensure
		// it's available before any block is inserted.
		if ( wp_style_is( 'post-kinds-indieweb-blocks', 'registered' ) ) {
			wp_enqueue_style( 'post-kinds-indieweb-blocks' );
		}
	}

	/**
	 * Register block patterns.
	 *
	 * Registers the pattern category and loads pattern files.
	 *
	 * @return void
	 */
	public function register_block_patterns(): void {
		// Register pattern category.
		register_block_pattern_category(
			'post-kinds-for-indieweb-in-block-themes',
			[
				'label'       => __( 'Post Kinds for IndieWeb in Block Themes', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Patterns for IndieWeb post kinds and reactions.', 'post-kinds-for-indieweb-in-block-themes' ),
			]
		);

		// Load pattern files from patterns directory.
		$patterns_dir = \PKIW_PATH . 'patterns/';

		if ( ! is_dir( $patterns_dir ) ) {
			return;
		}

		$pattern_files = glob( $patterns_dir . '*.php' );

		if ( empty( $pattern_files ) ) {
			return;
		}

		foreach ( $pattern_files as $pattern_file ) {
			// Pattern files should register themselves when included.
			require_once $pattern_file;
		}
	}

	/**
	 * Get plugin template definitions.
	 *
	 * Returns template slugs and their metadata for registration.
	 *
	 * @return array<string, array<string, string>> Template definitions.
	 */
	private function get_plugin_template_definitions(): array {
		return [
			'on-this-day'                  => [
				'title'       => __( 'On This Day', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Posts from earlier years on today’s month and day.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			// Venue taxonomy template.
			'taxonomy-pkiw_venue'          => [
				'title'       => __( 'Venue Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Template for displaying venue taxonomy archives.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			// Kind archives (issue 233). Generic shelf for every kind; the
			// menu layout only where the layout differs.
			'taxonomy-kind'                => [
				'title'       => __( 'Kind Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Shelf layout for any post kind archive.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-eat'            => [
				'title'       => __( 'Eat Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Menu layout for the eat archive, grouped by cuisine.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-checkin'        => [
				'title'       => __( 'Check-in Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Map and list of the check-ins on each archive page.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-drink'          => [
				'title'       => __( 'Drink Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Menu layout for the drink archive, grouped by drink type.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-play'           => [
				'title'       => __( 'Play Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Play archive in sections: video games, board games, then other plays.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-read'           => [
				'title'       => __( 'Read Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Read archive on shelves by reading status.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-review'         => [
				'title'       => __( 'Review Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Review archive in sections by category.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-chicken'        => [
				'title'       => __( 'Chicken Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Chicken archive in month sections, one line for each post.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-photo'          => [
				'title'       => __( 'Photo Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Photo archive in month sections.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-favorite'       => [
				'title'       => __( 'Favorite Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Favorite archive in month sections.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-acquisition'    => [
				'title'       => __( 'Acquisition Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Acquisition archive in month sections.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-repost'         => [
				'title'       => __( 'Repost Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Repost archive in month sections.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-article'        => [
				'title'       => __( 'Article Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Article archive as a contents page: month sections and reading time.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			// Calendar kinds (issues 245 to 249 and 265). A slug serves only once its file exists.
			'taxonomy-kind-mood'           => [
				'title'       => __( 'Mood Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'A year of moods on a grid, one calendar year per page.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-weather'        => [
				'title'       => __( 'Weather Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'One calendar month of weather per page.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-exercise'       => [
				'title'       => __( 'Exercise Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Exercise archive as a training log: whole weeks of workouts on each page.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-sleep'          => [
				'title'       => __( 'Sleep Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Sleep archive as one chart sheet per month.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-craft'          => [
				'title'       => __( 'Craft Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Craft archive on a pegboard, in sections by craft type.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-note'           => [
				'title'       => __( 'Note Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Note archive as a board of notes, in sections by week.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			// A slug serves only once its file exists.
			'taxonomy-kind-video'          => [
				'title'       => __( 'Video Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Video archive in sections by year.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-audio'          => [
				'title'       => __( 'Audio Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Audio archive in month sections.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-jam'            => [
				'title'       => __( 'Jam Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Jam archive in month sections, with the newest jam featured on the first page.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-listen-podcast' => [
				'title'       => __( 'Podcast Listens Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Podcast listens in sections by show, a view of the listen archive.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-wish'           => [
				'title'       => __( 'Wish Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Wish archive in sections by type, high priority first.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-question'       => [
				'title'       => __( 'Question Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Question archive in sections: answered, then waiting for an answer.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-comics-drawn'   => [
				'title'       => __( 'Comics Drawn Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Drawn comics in sections by series, a view of the comics archive.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-collection'     => [
				'title'       => __( 'Collection Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Collection archive: one cabinet per collection with its item count.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-issue'          => [
				'title'       => __( 'Issue Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Issue archive in sections by repository, with waiting issues before picked-up ones.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-quote'          => [
				'title'       => __( 'Quote Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Quote archive as a commonplace book: quotes by author, with a source-work index.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-event'          => [
				'title'       => __( 'Event Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Event archive showing the My Calendar calendar.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-trip'           => [
				'title'       => __( 'Trip Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Trip archive: a route map and trips by year.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-itinerary'      => [
				'title'       => __( 'Itinerary Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Itinerary archive: a route map and itineraries by year.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-presentation'   => [
				'title'       => __( 'Presentation Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Presentation archive as a badge wall: talks grouped by year, with event and type.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-rsvp'           => [
				'title'       => __( 'RSVP Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'RSVP archive in two groups: upcoming events soonest first, then past events latest first.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-follow'         => [
				'title'       => __( 'Follow Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Follows A to Z with a first-letter index and an OPML link.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
			'taxonomy-kind-tag'            => [
				'title'       => __( 'Tag Archive', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Tag archive as label sheets: each post once, under its first label.', 'post-kinds-for-indieweb-in-block-themes' ),
				'post_types'  => [],
			],
		];
	}

	/**
	 * Add plugin templates to the block templates list.
	 *
	 * Injects our custom templates for CPT and taxonomy archives when
	 * the theme doesn't provide them.
	 *
	 * @param \WP_Block_Template[] $query_result Array of templates.
	 * @param array                $query        Query parameters.
	 * @param string               $template_type Type of template.
	 * @return \WP_Block_Template[] Modified array of templates.
	 */
	public function add_plugin_templates( array $query_result, array $query, string $template_type ): array {
		// Only handle wp_template type.
		if ( 'wp_template' !== $template_type ) {
			return $query_result;
		}

		// Respect the slug filter when WordPress is resolving the block-template
		// hierarchy (e.g. resolve_block_template('singular') queries with
		// slug__in => ['singular']). Without this guard, the plugin's templates
		// get appended to every hierarchy lookup and can win a match they were
		// never meant to answer — which is exactly how taxonomy-venue ended up
		// rendered for single posts.
		$slug_filter = isset( $query['slug__in'] ) && is_array( $query['slug__in'] )
			? $query['slug__in']
			: null;

		$template_definitions = $this->get_plugin_template_definitions();

		foreach ( $template_definitions as $slug => $definition ) {
			if ( null !== $slug_filter && ! in_array( $slug, $slug_filter, true ) ) {
				continue;
			}

			// A theme file or Site Editor template for this slug wins. For a
			// term-specific kind template (taxonomy-kind-eat), a theme or user
			// taxonomy-kind wins too: otherwise the plugin's more specific slug
			// would outrank the theme's own kind archive in the hierarchy.
			$blocking = [ $slug ];
			if ( str_starts_with( $slug, 'taxonomy-kind-' ) ) {
				$blocking[] = 'taxonomy-kind';
			}

			$exists = false;
			foreach ( $query_result as $template ) {
				if ( 'post-kinds-for-indieweb//' . $template->slug === $template->id ) {
					continue; // Our own template, added earlier in this loop.
				}
				if ( in_array( $template->slug, $blocking, true ) ) {
					$exists = true;
					break;
				}
			}

			// If template doesn't exist and we have a file for it, add it.
			if ( ! $exists ) {
				$template_file = \PKIW_PATH . 'templates/' . $slug . '.html';

				if ( file_exists( $template_file ) ) {
					$template = $this->build_template_object( $slug, $definition, $template_file );

					if ( $template ) {
						$query_result[] = $template;
					}
				}
			}
		}

		return $query_result;
	}

	/**
	 * Get a plugin template by ID.
	 *
	 * Handles requests for specific plugin templates.
	 *
	 * @param \WP_Block_Template|null $template The template to return.
	 * @param string                  $id       Template ID in format theme//slug.
	 * @param string                  $template_type Type of template.
	 * @return \WP_Block_Template|null The template object or null.
	 */
	public function get_plugin_template( $template, string $id, string $template_type ) {
		// Only handle wp_template type.
		if ( 'wp_template' !== $template_type ) {
			return $template;
		}

		// Extract slug from ID (format: theme//slug). Only answer for the
		// plugin's own IDs: a theme's file of the same slug must keep loading.
		$parts = explode( '//', $id );
		if ( 2 !== count( $parts ) || 'post-kinds-for-indieweb' !== $parts[0] ) {
			return $template;
		}
		$slug = $parts[1];

		$template_definitions = $this->get_plugin_template_definitions();

		// Check if this is one of our templates.
		if ( ! isset( $template_definitions[ $slug ] ) ) {
			return $template;
		}

		$template_file = \PKIW_PATH . 'templates/' . $slug . '.html';

		if ( file_exists( $template_file ) ) {
			return $this->build_template_object( $slug, $template_definitions[ $slug ], $template_file );
		}

		return $template;
	}

	/**
	 * Build a WP_Block_Template object from a file.
	 *
	 * @param string $slug       Template slug.
	 * @param array  $definition Template definition with title and description.
	 * @param string $file_path  Path to the template file.
	 * @return \WP_Block_Template|null Template object or null on failure.
	 */
	private function build_template_object( string $slug, array $definition, string $file_path ): ?\WP_Block_Template {
		$content = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file read.

		if ( false === $content ) {
			return null;
		}

		$template                 = new \WP_Block_Template();
		$template->id             = 'post-kinds-for-indieweb//' . $slug;
		$template->theme          = 'post-kinds-for-indieweb-in-block-themes';
		$template->source         = 'plugin';
		$template->slug           = $slug;
		$template->type           = 'wp_template';
		$template->title          = $definition['title'];
		$template->description    = $definition['description'];
		$template->status         = 'publish';
		$template->has_theme_file = true;
		$template->is_custom      = false;
		$template->content        = $content;
		$template->post_types     = $definition['post_types'] ?? [];
		$template->origin         = 'plugin';

		return $template;
	}


	/**
	 * Display Post Kinds conflict error notice.
	 *
	 * Shows an error notice when Post Kinds plugin is active.
	 * These plugins are mutually exclusive.
	 *
	 * @return void
	 */
	public function pkiw_conflict_notice(): void {
		$message = sprintf(
			/* translators: %s: Post Kinds plugin name */
			esc_html__(
				'Post Kinds for IndieWeb in Block Themes cannot run while %s is active. These plugins provide the same functionality - Post Kinds for IndieWeb in Block Themes is the block editor successor to Post Kinds. Please deactivate one of them.',
				'post-kinds-for-indieweb-in-block-themes'
			),
			'<strong>Post Kinds</strong>'
		);

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			wp_kses(
				$message,
				[
					'strong' => [],
				]
			)
		);
	}

	/**
	 * Display IndieBlocks recommendation notice.
	 *
	 * Shows a non-dismissible notice recommending IndieBlocks installation.
	 *
	 * @return void
	 */
	public function indieblocks_notice(): void {
		// Re-check IndieBlocks status at runtime (it may have loaded after our initial check).
		if ( ! $this->indieblocks_active ) {
			// Check active_plugins option directly.
			$active_plugins = (array) get_option( 'active_plugins', [] );
			if ( in_array( 'indieblocks/indieblocks.php', $active_plugins, true ) ) {
				$this->indieblocks_active = true;
			} elseif ( class_exists( 'IndieBlocks\\IndieBlocks' ) ) {
				$this->indieblocks_active = true;
			}
		}

		// Don't show notice if IndieBlocks is active.
		if ( $this->indieblocks_active ) {
			return;
		}

		// Only show on relevant admin pages.
		$screen = get_current_screen();

		if ( ! $screen || ! in_array( $screen->id, [ 'plugins', 'dashboard', 'options-general' ], true ) ) {
			return;
		}

		$message = sprintf(
			/* translators: %s: IndieBlocks plugin link */
			esc_html__(
				'Post Kinds for IndieWeb in Block Themes works best with %s installed. While not required, IndieBlocks provides essential blocks for bookmarks, likes, replies, and more.',
				'post-kinds-for-indieweb-in-block-themes'
			),
			'<a href="https://wordpress.org/plugins/indieblocks/" target="_blank" rel="noopener noreferrer">IndieBlocks</a>'
		);

		printf(
			'<div class="notice notice-info"><p>%s</p></div>',
			wp_kses(
				$message,
				[
					'a' => [
						'href'   => [],
						'target' => [],
						'rel'    => [],
					],
				]
			)
		);
	}

	/**
	 * Check if IndieBlocks is active.
	 *
	 * @return bool True if IndieBlocks is active, false otherwise.
	 */
	public function is_indieblocks_active(): bool {
		return $this->indieblocks_active;
	}

	/**
	 * Get the Taxonomy component.
	 *
	 * @return Taxonomy|null The Taxonomy instance or null if not loaded.
	 */
	public function get_taxonomy(): ?Taxonomy {
		return $this->taxonomy;
	}

	/**
	 * Map of kind-meta field name => registered REST type.
	 *
	 * Consumed by the editor store to coerce values before writing meta.
	 *
	 * @return array<string, string> Field name to type.
	 */
	public function get_meta_field_types(): array {
		$types = [];

		if ( ! $this->meta_fields ) {
			return $types;
		}

		foreach ( $this->meta_fields->get_fields() as $field => $config ) {
			$types[ $field ] = $config['type'] ?? 'string';
		}

		return $types;
	}

	/**
	 * Get the Meta_Fields component.
	 *
	 * @return Meta_Fields|null The Meta_Fields instance or null if not loaded.
	 */
	public function get_meta_fields(): ?Meta_Fields {
		return $this->meta_fields;
	}

	/**
	 * Get the Card_Meta_Sync component.
	 *
	 * @return Card_Meta_Sync|null The Card_Meta_Sync instance or null if not loaded.
	 */
	public function get_card_meta_sync(): ?Card_Meta_Sync {
		return $this->card_meta_sync;
	}

	/**
	 * Get the Featured_Artwork component.
	 *
	 * @return Featured_Artwork|null The Featured_Artwork instance or null if not loaded.
	 */
	public function get_featured_artwork(): ?Featured_Artwork {
		return $this->featured_artwork;
	}

	/**
	 * Get the Book_Completion_Controller component.
	 *
	 * @return Book_Completion_Controller|null The instance or null if not loaded.
	 */
	public function get_book_completion_controller(): ?Book_Completion_Controller {
		return $this->book_completion_controller;
	}

	/**
	 * Get the Block_Bindings component.
	 *
	 * @return Block_Bindings|null The Block_Bindings instance or null if not loaded.
	 */
	public function get_block_bindings(): ?Block_Bindings {
		return $this->block_bindings;
	}

	/**
	 * Get the Block_Bindings_Source component (WP 7.0+).
	 *
	 * @return Block_Bindings_Source|null The instance or null if not loaded.
	 */
	public function get_block_bindings_source(): ?Block_Bindings_Source {
		return $this->block_bindings_source;
	}

	/**
	 * Get the Kindle_Embed_Bridge component (WP 7.0+).
	 *
	 * @return Kindle_Embed_Bridge|null The instance or null if not loaded.
	 */
	public function get_kindle_embed_bridge(): ?Kindle_Embed_Bridge {
		return $this->kindle_embed_bridge;
	}

	/**
	 * Get the Now Playing block (WP 7.0+).
	 *
	 * @return Blocks\Now_Playing|null The instance or null if not loaded.
	 */
	public function get_now_playing_block(): ?Blocks\Now_Playing {
		return $this->now_playing_block;
	}

	/**
	 * Get the Media Stats block (WP 7.0+).
	 *
	 * @return Blocks\Media_Stats|null The instance or null if not loaded.
	 */
	public function get_media_stats_block(): ?Blocks\Media_Stats {
		return $this->media_stats_block;
	}

	/**
	 * Get the Recent Kinds block (WP 7.0+).
	 *
	 * @return Blocks\Recent_Kinds|null The instance or null if not loaded.
	 */
	public function get_recent_kinds_block(): ?Blocks\Recent_Kinds {
		return $this->recent_kinds_block;
	}

	/**
	 * Get the Block_Bindings_Formats component (WP 7.0+).
	 *
	 * @return Block_Bindings_Formats|null The instance or null if not loaded.
	 */
	public function get_block_bindings_formats(): ?Block_Bindings_Formats {
		return $this->block_bindings_formats;
	}

	/**
	 * Get the AI Enhancements instance (WP 7.0+).
	 *
	 * @return AI_Enhancements|null The instance or null if not loaded.
	 */
	public function get_ai_enhancements(): ?AI_Enhancements {
		return $this->ai_enhancements;
	}

	/**
	 * Get the Microformats component.
	 *
	 * @return Microformats|null The Microformats instance or null if not loaded.
	 */
	public function get_microformats(): ?Microformats {
		return $this->microformats;
	}

	/**
	 * Get the REST_API component.
	 *
	 * @return REST_API|null The REST_API instance or null if not loaded.
	 */
	public function get_rest_api(): ?REST_API {
		return $this->rest_api;
	}

	/**
	 * Get the External_APIs component.
	 *
	 * @return External_APIs|null The External_APIs instance or null if not loaded.
	 */
	public function get_external_apis(): ?External_APIs {
		return $this->external_apis;
	}

	/**
	 * Get the Admin component.
	 *
	 * @return Admin\Admin|null The Admin instance or null if not loaded.
	 */
	public function get_admin(): ?Admin\Admin {
		return $this->admin;
	}

	/**
	 * Get the Post_Type component.
	 *
	 * @return Post_Type|null The Post_Type instance or null if not loaded.
	 */
	public function get_post_type(): ?Post_Type {
		return $this->post_type;
	}

	/**
	 * Get the Query_Filter component.
	 *
	 * @return Query_Filter|null The Query_Filter instance or null if not loaded.
	 */
	public function get_query_filter(): ?Query_Filter {
		return $this->query_filter;
	}

	/**
	 * Get the Import_Manager component.
	 *
	 * @return Import_Manager|null The Import_Manager instance or null if not loaded.
	 */
	public function get_import_manager(): ?Import_Manager {
		return $this->import_manager;
	}

	/**
	 * Get the Scheduled_Sync component.
	 *
	 * @return Scheduled_Sync|null The Scheduled_Sync instance or null if not loaded.
	 */
	public function get_scheduled_sync(): ?Scheduled_Sync {
		return $this->scheduled_sync;
	}

	/**
	 * Flush rewrite rules when they are stale.
	 *
	 * Two triggers. The `pkiw_flush_rewrite` flag covers activation and a
	 * storage-mode change. The version stamp covers plugin updates, which
	 * WordPress handles without firing the activation hook — so a release
	 * that adds a feed or rewrite rule (1.5.0 added `/firehose`) would
	 * otherwise leave every upgrading site serving the ruleset generated
	 * at its original activation, and the new URL 404s until someone
	 * re-saves permalinks.
	 *
	 * Runs at init priority 999 so every add_feed()/add_rewrite_rule()
	 * registration has already happened.
	 *
	 * @return void
	 */
	public function maybe_flush_rewrite_rules(): void {
		$requested   = (bool) get_option( 'pkiw_flush_rewrite' );
		$stale_rules = PKIW_VERSION !== get_option( 'pkiw_rewrite_version' );

		if ( ! $requested && ! $stale_rules ) {
			return;
		}

		flush_rewrite_rules();

		if ( $requested ) {
			delete_option( 'pkiw_flush_rewrite' );
		}

		update_option( 'pkiw_rewrite_version', PKIW_VERSION );
	}

	/**
	 * Get available syndication services for the editor.
	 *
	 * Returns information about which POSSE syndication services are
	 * connected and enabled, so the editor can show opt-out toggles.
	 *
	 * @return array<string, array<string, mixed>> Array of service info.
	 */
	private function get_available_syndication_services(): array {
		$services    = [];
		$settings    = get_option( 'pkiw_settings', [] );
		$credentials = get_option( 'pkiw_api_credentials', [] );

		// Check Last.fm for listen posts.
		if ( ! empty( $settings['listen_sync_to_lastfm'] ) ) {
			$lastfm = $credentials['lastfm'] ?? [];

			// Include service if enabled, even if not fully connected.
			// This allows showing a helpful message in the editor.
			$services['lastfm'] = [
				'name'      => 'Last.fm',
				'kind'      => 'listen',
				'metaKey'   => '_pkiw_syndicate_lastfm',
				'connected' => ! empty( $lastfm['session_key'] ),
				'needsAuth' => empty( $lastfm['session_key'] ),
			];
		}

		// Check Trakt for watch posts.
		if ( ! empty( $settings['watch_sync_to_trakt'] ) ) {
			$trakt = $credentials['trakt'] ?? [];

			$services['trakt'] = [
				'name'      => 'Trakt',
				'kind'      => 'watch',
				'metaKey'   => '_pkiw_syndicate_trakt',
				'connected' => ! empty( $trakt['access_token'] ),
				'needsAuth' => empty( $trakt['access_token'] ),
			];
		}

		// Check Foursquare for checkin posts.
		if ( ! empty( $settings['checkin_sync_to_foursquare'] ) ) {
			$foursquare = $credentials['foursquare'] ?? [];

			$services['foursquare'] = [
				'name'      => 'Foursquare',
				'kind'      => 'checkin',
				'metaKey'   => '_pkiw_syndicate_foursquare',
				'connected' => ! empty( $foursquare['access_token'] ),
				'needsAuth' => empty( $foursquare['access_token'] ),
			];
		}

		/**
		 * Filters the available syndication services.
		 *
		 * Allows adding additional syndication services for the editor UI.
		 *
		 * @since 1.0.0
		 *
		 * @param array $services Array of service configurations.
		 */
		return apply_filters( 'pkiw_syndication_services', $services );
	}
}
