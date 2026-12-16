<?php
/**
 * The performant/viewer-3d block (SPEC F5).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * Registers the block from blocks/viewer-3d/block.json. Its render.php prints Viewer::render()'s markup.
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
	 *
	 * @param array<string, mixed> $attributes Block attributes: modelId, posterId, alt.
	 */
	public static function render( array $attributes ): string {
		$args = array( 'poster' => absint( $attributes['posterId'] ?? 0 ) );
		$alt  = trim( (string) ( $attributes['alt'] ?? '' ) );
		// Like the shortcode: no alt text means the model's title.
		if ( '' !== $alt ) {
			$args['alt'] = $alt;
		}

		$viewer = Viewer::render( absint( $attributes['modelId'] ?? 0 ), $args );
		if ( '' === $viewer ) {
			return '';
		}
		return sprintf( '<div %1$s>%2$s</div>', get_block_wrapper_attributes(), $viewer );
	}
}
