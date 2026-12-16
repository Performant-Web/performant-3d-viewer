<?php
/**
 * Plugin entry point.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §7, ROADMAP).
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

		Uploads::register();
		StlAttachments::register();
		add_action( 'init', array( Shortcode::class, 'register' ) );
		add_action( 'init', array( Block::class, 'register' ) );
		// Fires inside WooCommerce::init() on init, after this boot on plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );
		// Copy diagnostics (CORE C8): our facts in Site Health → Info, with or without WooCommerce.
		if ( is_admin() ) {
			Admin\SiteHealth::register();
		}

		// The product box and the gallery hook WooCommerce's own actions: without it, they have nothing to do.
		// The shortcode works on any WordPress site (SPEC §6 F5).
		if ( class_exists( 'WooCommerce' ) ) {
			self::register_store();
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perf3d_loaded' );
	}

	/**
	 * The parts that need WooCommerce: the gallery slides and the "3D models" box.
	 */
	private static function register_store(): void {
		add_action( 'wp', array( Gallery::class, 'register' ) );
		if ( is_admin() ) {
			Admin\ProductPanel::register();
		}
	}

	/**
	 * Tell WooCommerce the plugin works with HPOS and the cart and checkout blocks (SPEC §9): it never touches
	 * orders, the cart or checkout, and a store using them (the default for new stores) should list it as
	 * compatible. Does nothing without WooCommerce.
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERF3D_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERF3D_FILE, true );
		}
	}
}
