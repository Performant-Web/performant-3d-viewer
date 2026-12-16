<?php
/**
 * The performant/viewer-3d block (SPEC F5).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * Registers the block from blocks/viewer-3d/block.json. Its render.php prints Viewer::render()'s markup, or with
 * no model chosen, the current product's models (Shortcode::current_product()).
 */
final class Block {

	/**
	 * Register the block type. Hooked on init.
	 */
	public static function register(): void {
		register_block_type( PERF3D_DIR . '/blocks/viewer-3d' );
	}

	/**
	 * The block's front-end markup: the viewer inside the block wrapper, or '' when there is no model to show.
	 * With no model chosen, on a single product page, that product's models, as the shortcode without id (#83).
	 *
	 * @param array<string, mixed> $attributes Block attributes: modelId, posterId, alt.
	 */
	public static function render( array $attributes ): string {
		$model_id = absint( $attributes['modelId'] ?? 0 );
		$viewer   = 0 === $model_id ? Shortcode::current_product() : self::chosen( $model_id, $attributes );
		if ( '' === $viewer ) {
			return '';
		}
		return sprintf( '<div %1$s>%2$s</div>', get_block_wrapper_attributes(), $viewer );
	}

	/**
	 * The chosen model's viewer, with the block's poster and alt text.
	 *
	 * @param int                  $model_id   The model's attachment ID.
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	private static function chosen( int $model_id, array $attributes ): string {
		$args = array( 'poster' => absint( $attributes['posterId'] ?? 0 ) );
		$alt  = trim( (string) ( $attributes['alt'] ?? '' ) );
		// Like the shortcode: no alt text means the model's title.
		if ( '' !== $alt ) {
			$args['alt'] = $alt;
		}

		return Viewer::render( $model_id, $args );
	}
}
