<?php
/**
 * The [performant_3d_viewer] shortcode (SPEC F5).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * [performant_3d_viewer id="123" poster="456" alt="…" class="…"] prints one viewer.
 */
final class Shortcode {

	public const TAG = 'performant_3d_viewer';

	/**
	 * Register the shortcode. Hooked on init.
	 */
	public static function register(): void {
		add_shortcode( self::TAG, array( self::class, 'render' ) );
	}

	/**
	 * The shortcode callback.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes ('' when there are none).
	 * @return string The viewer markup, or '' when the ID isn't a model.
	 */
	public static function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'     => 0,
				'poster' => 0,
				'alt'    => '',
				'class'  => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		$args = array(
			'poster' => absint( $atts['poster'] ),
			'class'  => (string) $atts['class'],
		);
		if ( '' !== $atts['alt'] ) {
			$args['alt'] = (string) $atts['alt'];
		}

		return Viewer::render( absint( $atts['id'] ), $args );
	}
}
