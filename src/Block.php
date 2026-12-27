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
	 * Register the block type and the editor's data. Hooked on init.
	 */
	public static function register(): void {
		$type = register_block_type( PERF3D_DIR . '/blocks/viewer-3d' );
		if ( $type && ! empty( $type->editor_script_handles[0] ) ) {
			// The editor takes its file types from Formats, not a second list in editor.js (#94).
			wp_add_inline_script( $type->editor_script_handles[0], 'window.perf3dBlockFormats = ' . (string) wp_json_encode( Formats::MIME_TYPES ) . ';', 'before' );
		}
		add_action( 'rest_api_init', array( self::class, 'register_rest_field' ) );
	}

	/**
	 * Tells the block editor whether the viewer can show an attachment: false for an STL or OBJ with no GLB made from it,
	 * so the editor can say so instead of previewing a model that won't show (#94).
	 */
	public static function register_rest_field(): void {
		register_rest_field(
			'attachment',
			'perf3d_viewable',
			array(
				'get_callback' => static function ( array $item ): bool {
					$mime = get_post_mime_type( (int) $item['id'] );
					if ( ! in_array( $mime, array( Formats::MIME_TYPES['stl'], Formats::MIME_TYPES['obj'] ), true ) ) {
						return true;
					}
					$metadata = wp_get_attachment_metadata( (int) $item['id'] );
					return is_array( $metadata ) && ! empty( $metadata[ StlAttachments::META_GLB ] );
				},
				'schema'       => array(
					'description' => __( 'Whether the 3D viewer can show this file.', 'performant-3d-viewer' ),
					'type'        => 'boolean',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
			)
		);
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
		$args = array(
			'poster'     => absint( $attributes['posterId'] ?? 0 ),
			'appearance' => Shortcode::look( $model_id, $attributes ),
			'screenshot' => Shortcode::screenshot( $model_id ),
		);
		$alt  = trim( (string) ( $attributes['alt'] ?? '' ) );
		// Like the shortcode: no alt text means the model's title.
		if ( '' !== $alt ) {
			$args['alt'] = $alt;
		}

		return Viewer::render( $model_id, $args );
	}
}
