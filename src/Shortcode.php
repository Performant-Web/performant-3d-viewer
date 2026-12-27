<?php
/**
 * The [performant_3d_viewer] shortcode (SPEC F5).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * [performant_3d_viewer id="123" poster="456" alt="…" class="…" bg exposure shadow] prints one viewer. Without an id, on a
 * single product page, it prints that product's models from the "3D models" box, so a builder's shared
 * product template (Oxygen) can show them (#67).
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
	 * @return string The viewer markup, or '' when there is no model to show.
	 */
	public static function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'       => 0,
				'poster'   => 0,
				'alt'      => '',
				'class'    => '',
				'bg'       => '',
				'exposure' => '',
				'shadow'   => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		$model_id = absint( $atts['id'] );
		if ( 0 === $model_id ) {
			return self::current_product( (string) $atts['class'] );
		}

		$args = array(
			'poster'     => absint( $atts['poster'] ),
			'class'      => (string) $atts['class'],
			'appearance' => self::look( $model_id, $atts ),
			'screenshot' => self::screenshot( $model_id ),
		);
		if ( '' !== $atts['alt'] ) {
			$args['alt'] = (string) $atts['alt'];
		}

		return Viewer::render( $model_id, $args );
	}

	/**
	 * The look for one chosen model: on a single product page whose "3D models" box holds it, the first
	 * entry's stored values are the base; anywhere else the base is empty. The overrides (bg, exposure,
	 * shadow) then win per key (F8).
	 *
	 * @param int                  $model_id The model's attachment ID.
	 * @param array<string, mixed> $raw      Raw overrides: bg, exposure, shadow (the shortcode's) and env, height, ratio (the Elementor widget's).
	 * @return array<string, string|float|int>
	 */
	public static function look( int $model_id, array $raw ): array {
		$stored     = array();
		$product_id = (int) get_the_ID();
		if ( $product_id > 0 && is_singular( 'product' ) && 'product' === get_post_type( $product_id ) ) {
			foreach ( ProductModels::get( $product_id ) as $model ) {
				if ( $model['id'] === $model_id ) {
					$stored = ProductModels::appearance( $model );
					break;
				}
			}
		}
		return Appearance::merge(
			$stored,
			array(
				'bg'       => $raw['bg'] ?? '',
				'exposure' => $raw['exposure'] ?? '',
				'shadow'   => $raw['shadow'] ?? '',
				'env'      => $raw['env'] ?? '',
				'height'   => $raw['height'] ?? '',
				'ratio'    => $raw['ratio'] ?? '',
			)
		);
	}

	/**
	 * Whether the "Screenshot" button shows for a chosen model: on, unless the product page's box turned it off.
	 *
	 * @param int $model_id The model's attachment ID.
	 */
	public static function screenshot( int $model_id ): bool {
		$product_id = (int) get_the_ID();
		if ( $product_id > 0 && is_singular( 'product' ) && 'product' === get_post_type( $product_id ) ) {
			foreach ( ProductModels::get( $product_id ) as $model ) {
				if ( $model['id'] === $model_id ) {
					return ProductModels::shows_screenshot( $model );
				}
			}
		}
		return true;
	}

	/**
	 * One viewer per model of the current product, in the box's order, each with its own poster and its
	 * title as alt. '' anywhere but a single product page whose product has models (SPEC §5.1).
	 * The block with no model chosen prints the same (#83).
	 *
	 * @param string $css_class Extra classes for each viewer.
	 */
	public static function current_product( string $css_class = '' ): string {
		$product_id = (int) get_the_ID();
		if ( $product_id <= 0 || ! is_singular( 'product' ) || 'product' !== get_post_type( $product_id )
			|| ! ProductModels::has( $product_id ) ) {
			return '';
		}

		$html = '';
		foreach ( ProductModels::get( $product_id ) as $model ) {
			$html .= Viewer::render(
				$model['id'],
				array(
					'poster'     => $model['poster'],
					'class'      => $css_class,
					'appearance' => ProductModels::appearance( $model ),
					'screenshot' => ProductModels::shows_screenshot( $model ),
				)
			);
		}
		return $html;
	}
}
