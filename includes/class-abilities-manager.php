<?php
/**
 * Abilities Manager for Post Kinds for IndieWeb in Block Themes
 *
 * Orchestrates registration of WordPress Abilities API abilities
 * for IndieWeb post kinds.
 *
 * @package PKIW
 * @since 1.1.0
 */

declare(strict_types=1);

namespace PKIW;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abilities Manager
 *
 * Handles registration and management of WordPress Abilities API abilities.
 * Uses singleton pattern for consistent state across the plugin.
 *
 * @since 1.1.0
 */
final class Abilities_Manager {

	/**
	 * Singleton instance.
	 *
	 * @var Abilities_Manager|null
	 */
	private static ?Abilities_Manager $instance = null;

	/**
	 * Plugin ability category slug.
	 */
	const CATEGORY_SLUG = 'post-kinds';

	/**
	 * Read abilities exposed on the MCP Adapter's default server.
	 *
	 * The get-post-meta ability applies the same password, location and cost
	 * redaction REST does; the lookups need edit_posts and mirror the /lookup/
	 * routes.
	 *
	 * @var string[]
	 */
	const MCP_PUBLIC_ABILITIES = [
		'post-kinds/list-kinds',
		'post-kinds/list-kind-fields',
		'post-kinds/get-kind',
		'post-kinds/get-post-meta',
		'post-kinds/get-quote-index',
		'post-kinds/get-trip-facts',
		'post-kinds/get-itinerary-facts',
		'post-kinds/get-rsvp-facts',
		'post-kinds/get-follow-index',
		'post-kinds/get-tag-facts',
		'post-kinds/get-on-this-day',
		'post-kinds/kind-year-stats',
		'post-kinds/zine-manifest',
		'post-kinds/list-presentation-event-types',
		'post-kinds/get-collection-items',
		'post-kinds/lookup-music',
		'post-kinds/lookup-video',
		'post-kinds/lookup-book',
		'post-kinds/lookup-podcast',
		'post-kinds/lookup-venue',
		'post-kinds/lookup-game',
		'post-kinds/lookup-comic',
		'post-kinds/get-surface',
		'post-kinds/get-public-location-fields',
		'post-kinds/get-checkin-stats',
		'post-kinds/list-venues',
		'post-kinds/search-games',
		'post-kinds/resolve-game',
		'post-kinds/link-game',
		'post-kinds/preview-game',
	];

	/**
	 * Registered ability providers.
	 *
	 * @var array<string, object>
	 */
	private array $providers = [];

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
	 * Constructor.
	 *
	 * @since 1.1.0
	 */
	private function __construct() {
		$this->init();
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
	 * Prevent cloning.
	 */
	private function __clone(): void {
		// Prevent cloning.
	}

	/**
	 * Prevent unserialization.
	 *
	 * @throws \Exception If unserialization is attempted.
	 */
	public function __wakeup(): void {
		throw new \Exception( 'Cannot unserialize singleton.' );
	}

	/**
	 * Initialize abilities registration.
	 *
	 * Hooks into the Abilities API if available and enabled.
	 *
	 * @since 1.1.0
	 */
	private function init(): void {
		if ( ! Feature_Flags::has_abilities_api() ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', [ $this, 'register_category' ] );
		add_action( 'wp_abilities_api_init', [ $this, 'register_abilities' ] );

		if ( Feature_Flags::is_enabled( 'mcp_integration' ) ) {
			add_filter( 'wp_register_ability_args', [ self::class, 'filter_ability_args' ], 10, 2 );
		}
	}

	/**
	 * Register the post-kinds ability category.
	 *
	 * @since 1.1.0
	 */
	public function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY_SLUG,
			[
				'label'       => __( 'Post Kinds', 'post-kinds-for-indieweb-in-block-themes' ),
				'description' => __( 'Abilities for managing IndieWeb post kinds, including notes, articles, bookmarks, likes, replies, and other interaction types.', 'post-kinds-for-indieweb-in-block-themes' ),
			]
		);
	}

	/**
	 * Register all plugin abilities.
	 *
	 * Instantiates ability providers and calls their register methods.
	 *
	 * @since 1.1.0
	 */
	public function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		// Register core abilities.
		if ( class_exists( __NAMESPACE__ . '\\Abilities\\Core_Abilities' ) ) {
			$core                    = Abilities\Core_Abilities::instance();
			$this->providers['core'] = $core;
			$core->register();
		}

		// Register lookup abilities.
		if ( class_exists( __NAMESPACE__ . '\\Abilities\\Lookup_Abilities' ) ) {
			$lookup                    = Abilities\Lookup_Abilities::instance();
			$this->providers['lookup'] = $lookup;
			$lookup->register();
		}

		// Register operational abilities and reads.
		if ( class_exists( __NAMESPACE__ . '\\Abilities\\Operations_Abilities' ) ) {
			$operations                    = Abilities\Operations_Abilities::instance();
			$this->providers['operations'] = $operations;
			$operations->register();
		}

		if ( class_exists( __NAMESPACE__ . '\\Abilities\\Quote_Abilities' ) ) {
			$quote                    = Abilities\Quote_Abilities::instance();
			$this->providers['quote'] = $quote;
			$quote->register();
		}

		if ( class_exists( __NAMESPACE__ . '\\Abilities\\Travel_Abilities' ) ) {
			$travel                    = Abilities\Travel_Abilities::instance();
			$this->providers['travel'] = $travel;
			$travel->register();
		}

		if ( class_exists( __NAMESPACE__ . '\\Abilities\\Presentation_Abilities' ) ) {
			$presentation                    = Abilities\Presentation_Abilities::instance();
			$this->providers['presentation'] = $presentation;
			$presentation->register();
		}

		if ( class_exists( __NAMESPACE__ . '\\Abilities\\Rsvp_Abilities' ) ) {
			$rsvp                    = Abilities\Rsvp_Abilities::instance();
			$this->providers['rsvp'] = $rsvp;
			$rsvp->register();
		}

		if ( class_exists( __NAMESPACE__ . '\\Abilities\\Follow_Abilities' ) ) {
			$follow                    = Abilities\Follow_Abilities::instance();
			$this->providers['follow'] = $follow;
			$follow->register();
		}

		if ( class_exists( __NAMESPACE__ . '\\Abilities\\Tag_Abilities' ) ) {
			$tag                    = Abilities\Tag_Abilities::instance();
			$this->providers['tag'] = $tag;
			$tag->register();
		}

		if ( class_exists( __NAMESPACE__ . '\\Abilities\\On_This_Day_Abilities' ) ) {
			$on_this_day                    = Abilities\On_This_Day_Abilities::instance();
			$this->providers['on-this-day'] = $on_this_day;
			$on_this_day->register();
		}

		if ( class_exists( __NAMESPACE__ . '\\Abilities\\Wrapped_Abilities' ) ) {
			$wrapped                    = Abilities\Wrapped_Abilities::instance();
			$this->providers['wrapped'] = $wrapped;
			$wrapped->register();
		}

		if ( class_exists( __NAMESPACE__ . '\\Abilities\\Zine_Abilities' ) ) {
			$zine                    = Abilities\Zine_Abilities::instance();
			$this->providers['zine'] = $zine;
			$zine->register();
		}

		if ( Integrations\Games_Collector::active() && class_exists( __NAMESPACE__ . '\\Abilities\\Game_Abilities' ) ) {
			$game                    = Abilities\Game_Abilities::instance();
			$this->providers['game'] = $game;
			$game->register();
		}

		/**
		 * Fires after all post kind abilities are registered.
		 *
		 * Allows other plugins to register additional abilities
		 * in the post-kinds category.
		 *
		 * @since 1.1.0
		 *
		 * @param Abilities_Manager $manager The abilities manager instance.
		 */
		do_action( 'pkiw_abilities_registered', $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}

	/**
	 * Get a registered ability provider.
	 *
	 * @since 1.1.0
	 *
	 * @param string $name Provider name (core, lookup, operations).
	 * @return object|null The provider instance or null if not registered.
	 */
	public function get_provider( string $name ): ?object {
		return $this->providers[ $name ] ?? null;
	}

	/**
	 * Get all registered providers.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, object> All registered providers.
	 */
	public function get_providers(): array {
		return $this->providers;
	}

	/**
	 * Get all Post Kinds ability names.
	 *
	 * @since 1.1.0
	 *
	 * @return array<int, string> Ability name strings.
	 */
	public static function get_ability_names(): array {
		$names = [
			'post-kinds/list-kinds',
			'post-kinds/list-kind-fields',
			'post-kinds/create-post',
			'post-kinds/set-kind',
			'post-kinds/get-kind',
			'post-kinds/update-post-meta',
			'post-kinds/get-post-meta',
			'post-kinds/get-quote-index',
			'post-kinds/get-trip-facts',
			'post-kinds/get-itinerary-facts',
			'post-kinds/get-rsvp-facts',
			'post-kinds/get-follow-index',
			'post-kinds/get-tag-facts',
			'post-kinds/get-on-this-day',
			'post-kinds/kind-year-stats',
			'post-kinds/create-wrapped-draft',
			'post-kinds/zine-manifest',
			'post-kinds/list-presentation-event-types',
			'post-kinds/reclassify-presentations',
			'post-kinds/get-collection-items',
			'post-kinds/lookup-music',
			'post-kinds/lookup-video',
			'post-kinds/lookup-book',
			'post-kinds/lookup-podcast',
			'post-kinds/lookup-venue',
			'post-kinds/lookup-game',
			'post-kinds/lookup-comic',
			'post-kinds/backfill-surfaces',
			'post-kinds/backfill-card-meta',
			'post-kinds/backfill-listen-media-type',
			'post-kinds/backfill-rsvp-meta',
			'post-kinds/backfill-tag-labels',
			'post-kinds/backfill-featured-artwork',
			'post-kinds/retry-featured-artwork',
			'post-kinds/get-surface',
			'post-kinds/get-public-location-fields',
			'post-kinds/get-checkin-stats',
			'post-kinds/list-venues',
		];

		// Game abilities exist only while Games Collector is active.
		return Integrations\Games_Collector::active() ? array_merge( $names, Abilities\Game_Abilities::NAMES ) : $names;
	}

	/**
	 * Set each Post Kinds ability's exposure on the MCP Adapter's default server.
	 *
	 * Abilities in MCP_PUBLIC_ABILITIES are public; the writes get an
	 * explicit false, which also stops MCP Adapter 0.6+ from falling back to
	 * a top-level meta.public flag. Permission callbacks still apply.
	 *
	 * @since 1.1.0
	 *
	 * @param array  $args Ability registration arguments.
	 * @param string $name Ability name.
	 * @return array Modified arguments.
	 */
	public static function filter_ability_args( array $args, string $name ): array {
		if ( ! str_starts_with( $name, 'post-kinds/' ) ) {
			return $args;
		}

		if ( ! isset( $args['meta'] ) ) {
			$args['meta'] = [];
		}
		if ( ! isset( $args['meta']['mcp'] ) || ! is_array( $args['meta']['mcp'] ) ) {
			$args['meta']['mcp'] = [];
		}
		$args['meta']['mcp']['public'] = in_array( $name, self::MCP_PUBLIC_ABILITIES, true );

		return $args;
	}
}
