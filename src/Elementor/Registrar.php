<?php
/**
 * Registers the Elementor widget (SPEC F12).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Elementor;

/**
 * Plugin hooks this class on `elementor/widgets/register` only when Elementor is active and new enough, so a
 * site without Elementor loads no Elementor code. ViewerWidget.php is required inside register(): it extends an
 * Elementor class that exists only then.
 */
final class Registrar {

	/**
	 * The oldest Elementor with the `elementor/widgets/register` action and Widgets_Manager::register():
	 * 3.5.0 (from the developer's knowledge of Elementor's API, not read from its docs in that run; the release
	 * checklist's Elementor step in `tests/manual/builders.md` confirms it on a real site).
	 */
	public const MIN_VERSION = '3.5.0';

	/**
	 * Whether Elementor is active and has the hook the widget needs.
	 */
	public static function supported(): bool {
		return did_action( 'elementor/loaded' ) > 0
			&& defined( 'ELEMENTOR_VERSION' )
			&& self::is_supported_version( (string) ELEMENTOR_VERSION );
	}

	/**
	 * Whether an Elementor version has the hook the widget needs.
	 *
	 * @param string $version Elementor's version, such as 3.5.0.
	 */
	public static function is_supported_version( string $version ): bool {
		return version_compare( $version, self::MIN_VERSION, '>=' );
	}

	/**
	 * Hook the registration in, when Elementor can run the widget. Called on plugins_loaded, after Elementor's own.
	 */
	public static function hook(): void {
		if ( self::supported() ) {
			add_action( 'elementor/widgets/register', array( self::class, 'register' ) );
		}
	}

	/**
	 * Add the widget to Elementor's manager.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor's \Elementor\Widgets_Manager.
	 */
	public static function register( \Elementor\Widgets_Manager $widgets_manager ): void {
		require_once __DIR__ . '/ViewerWidget.php';
		$widgets_manager->register( new ViewerWidget() );
	}
}
