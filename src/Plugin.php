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

		add_action( 'init', array( Shortcode::class, 'register' ) );
		add_action( 'init', array( Block::class, 'register' ) );
		add_action( 'wp', array( Gallery::class, 'register' ) );

		if ( is_admin() ) {
			Admin\ProductPanel::register();
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perf3d_loaded' );
	}
}
