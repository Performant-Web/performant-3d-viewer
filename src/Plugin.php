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
		ObjAttachments::register();
		add_action( 'init', array( Shortcode::class, 'register' ) );
		add_action( 'init', array( Block::class, 'register' ) );
		// Fires inside WooCommerce::init() on init, after this boot on plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );
		// After Elementor's own plugins_loaded, so `elementor/loaded` has fired (SPEC F12). No Elementor, no Elementor code.
		add_action( 'plugins_loaded', array( Elementor\Registrar::class, 'hook' ), 20 );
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
	 * compatible. Does nothing without WooCommerce, nor on a plain front-end page (see needs_compatibility_declaration()).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) && self::needs_compatibility_declaration() ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERF3D_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERF3D_FILE, true );
		}
	}

	/**
	 * Whether this request reads WooCommerce's compatibility declarations: the admin screens (the Plugins list, the
	 * Features settings), AJAX, REST, WP-CLI (`wp wc hpos enable`) and cron. A shopper's page doesn't, and declaring
	 * makes WooCommerce build its feature list, which costs a query on every front-end page without a model (SPEC §8, #184).
	 */
	public static function needs_compatibility_declaration(): bool {
		return is_admin()
			|| wp_doing_ajax()
			|| wp_doing_cron()
			|| ( defined( 'WP_CLI' ) && WP_CLI )
			|| self::is_rest_request();
	}

	/**
	 * Whether the request is for the REST API. Read from the URL: REST_REQUEST isn't defined until after init,
	 * and WooCommerce declares on init (the same test as WooCommerce::is_rest_api_request()).
	 */
	private static function is_rest_request(): bool {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads the route's name, changes nothing.
		return wp_is_serving_rest_request() || str_contains( $uri, trailingslashit( rest_get_url_prefix() ) ) || isset( $_GET['rest_route'] );
	}
}
