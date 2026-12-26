<?php
/**
 * Plugin entry point.
 *
 * @package Performant\CheckoutFields
 */

namespace Performant\CheckoutFields;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		// Outside the gate, so it can report a WooCommerce that is too old.
		Health\SiteHealthTest::register();
		Health\Diagnostics::register();

		// Without a recent enough WooCommerce our code stays inert and our screen is absent; no notice (SPEC §12, §14).
		if ( Lifecycle::woocommerce_ready() ) {
			self::register_components();
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfcf_loaded' );
	}

	/**
	 * Test seam: lets boot() run again, without the hooks it added.
	 *
	 * @internal
	 * @return void
	 */
	public static function reset(): void {
		remove_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );
		remove_action( 'admin_init', array( Lifecycle::class, 'maybe_upgrade' ) );
		remove_action( 'admin_menu', array( Admin\Screen::class, 'add_menu' ) );
		remove_action( 'admin_enqueue_scripts', array( Admin\Sorter::class, 'enqueue' ) );
		Classic\Filter::unregister();
		Classic\Save::unregister();
		Blocks\Register::unregister();
		Express\Guard::unregister();
		Orders\Display::unregister();
		Privacy::unregister();
		Health\SiteHealthTest::unregister();
		Health\Diagnostics::unregister();
		remove_action( 'admin_enqueue_scripts', array( Admin\Screen::class, 'enqueue' ) );
		self::$booted = false;
	}

	/**
	 * The components that need WooCommerce. Upgrades run in the admin only, so the front end does no upgrade work
	 * (SPEC §10).
	 */
	private static function register_components(): void {
		add_action( 'admin_init', array( Lifecycle::class, 'maybe_upgrade' ) );
		Admin\Screen::register();
		Admin\Sorter::register();
		Classic\Filter::register();
		Classic\Save::register();
		Blocks\Register::register();
		Express\Guard::register();
		Orders\Display::register();
		Privacy::register();
	}

	/**
	 * Tell WooCommerce the plugin works with its order tables (HPOS) and the cart and checkout blocks
	 * (STANDARDS §7.3).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFCF_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFCF_FILE, true );
		}
	}
}
