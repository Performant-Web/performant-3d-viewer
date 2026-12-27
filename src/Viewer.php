<?php
/**
 * One model's viewer: a poster and a "View in 3D" button that loads <model-viewer> on first interaction.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * Prints the viewer markup and enqueues the small loader that swaps in <model-viewer> (SPEC F2, §7, §8).
 */
final class Viewer {

	public const SCRIPT = 'perf3d-loader';
	public const STYLE  = 'perf3d-viewer';

	/**
	 * Formats the viewer shows. An STL or OBJ shows as the GLB made from it at upload (StlAttachments F6, ObjAttachments F7).
	 */
	private const SUPPORTED = array( 'glb', 'gltf', 'stl', 'obj' );

	/**
	 * The markup for one model, and the loader and stylesheet enqueued for this request.
	 *
	 * @param int                  $model_id Attachment ID of a GLB, glTF or converted STL or OBJ file.
	 * @param array<string, mixed> $args     poster (image attachment ID), alt (default: the model's title), class,
	 *                                       poster_html (markup that replaces the poster; the caller escapes it),
	 *                                       appearance (cleaned bg, exposure and shadow, see Appearance),
	 *                                       screenshot (false leaves the "Screenshot" button out, F11).
	 * @return string The markup, or '' when the attachment isn't a model the viewer shows.
	 */
	public static function render( int $model_id, array $args = array() ): string {
		$url = self::model_url( $model_id );
		if ( '' === $url ) {
			return '';
		}

		$args = wp_parse_args(
			$args,
			array(
				'poster'      => 0,
				'alt'         => get_the_title( $model_id ),
				'class'       => '',
				'poster_html' => '',
				'appearance'  => array(),
				'screenshot'  => true,
			)
		);
		$alt  = (string) $args['alt'];

		$look  = is_array( $args['appearance'] ) ? $args['appearance'] : array();
		$style = Appearance::style( $look );

		self::enqueue();

		$names   = preg_split( '/\s+/', (string) $args['class'], -1, PREG_SPLIT_NO_EMPTY );
		$extra   = array_map( 'sanitize_html_class', false === $names ? array() : $names );
		$classes = trim( 'perf3d-viewer ' . implode( ' ', $extra ) );

		return sprintf(
			'<div class="%1$s" data-perf3d-src="%2$s" data-perf3d-attributes="%3$s" %7$s%8$s>%4$s<button type="button" class="perf3d-viewer__start">%5$s</button><p class="perf3d-viewer__error" hidden>%6$s</p></div>',
			esc_attr( $classes ),
			esc_url( $url ),
			esc_attr( (string) wp_json_encode( self::attributes( $model_id, $alt, $look ) ) ),
			'' !== $args['poster_html'] ? (string) $args['poster_html'] : self::poster( (int) $args['poster'], $alt ),
			esc_html__( 'View in 3D', 'performant-3d-viewer' ),
			esc_html__( '3D view unavailable', 'performant-3d-viewer' ),
			self::control_labels( false !== $args['screenshot'] ),
			'' === $style ? '' : ' style="' . esc_attr( $style ) . '"'
		);
	}

	/**
	 * The "Full screen", "Exit full screen", "Reset view" and "Screenshot" labels, as data- attributes: the loader and
	 * fullscreen.js make those buttons once the viewer starts, and the words are translated here (SPEC F3).
	 * The screenshot ones are left out when the model's box turned the button off (F11).
	 *
	 * @param bool $screenshot Whether to print the "Screenshot" labels.
	 */
	private static function control_labels( bool $screenshot ): string {
		$labels = sprintf(
			'data-perf3d-fullscreen="%1$s" data-perf3d-exit="%2$s" data-perf3d-reset="%3$s"',
			esc_attr__( 'Full screen', 'performant-3d-viewer' ),
			esc_attr__( 'Exit full screen', 'performant-3d-viewer' ),
			esc_attr__( 'Reset view', 'performant-3d-viewer' )
		);
		if ( $screenshot ) {
			$labels .= sprintf(
				' data-perf3d-screenshot="%1$s" data-perf3d-screenshot-error="%2$s"',
				esc_attr__( 'Screenshot', 'performant-3d-viewer' ),
				esc_attr__( 'Could not save the screenshot.', 'performant-3d-viewer' )
			);
		}
		return $labels;
	}

	/**
	 * The model file's URL, or '' when the attachment isn't a format the viewer shows.
	 * For an STL or OBJ, the URL of the GLB made from it, or '' when there is none (a failed or missing conversion).
	 *
	 * @param int $model_id Attachment ID.
	 */
	private static function model_url( int $model_id ): string {
		if ( $model_id <= 0 || 'attachment' !== get_post_type( $model_id ) ) {
			return '';
		}
		$extension = array_search( get_post_mime_type( $model_id ), Formats::MIME_TYPES, true );
		if ( ! in_array( $extension, self::SUPPORTED, true ) ) {
			return '';
		}
		return in_array( $extension, array( 'stl', 'obj' ), true ) ? self::derived_glb_url( $model_id ) : (string) wp_get_attachment_url( $model_id );
	}

	/**
	 * The URL of the GLB StlAttachments or ObjAttachments made from an STL or OBJ, or ''.
	 *
	 * @param int $model_id Attachment ID of an STL or OBJ.
	 */
	private static function derived_glb_url( int $model_id ): string {
		$metadata = wp_get_attachment_metadata( $model_id );
		$glb      = is_array( $metadata ) ? ( $metadata[ StlAttachments::META_GLB ] ?? '' ) : '';
		if ( ! is_string( $glb ) || '' === $glb ) {
			return '';
		}
		return trailingslashit( wp_get_upload_dir()['baseurl'] ) . ltrim( $glb, '/' );
	}

	/**
	 * The <model-viewer> attributes, apart from src.
	 *
	 * @param int                 $model_id Attachment ID.
	 * @param string              $alt      Accessible description of the model.
	 * @param array<mixed, mixed> $look     Cleaned appearance values.
	 * @return array<string, string|bool>
	 */
	private static function attributes( int $model_id, string $alt, array $look ): array {
		$attributes = array(
			'camera-controls'   => true,
			'touch-action'      => 'pan-y',
			'alt'               => $alt,
			'tone-mapping'      => 'neutral',
			'environment-image' => 'neutral',
			// <model-viewer> exists only once the shopper asks for it, so load the model now. Its default (auto)
			// waits until the element is near the viewport: a slide the gallery has scrolled away never loads.
			'loading'           => 'eager',
		);
		// Before the filter, so a filter sees them and can change them.
		$attributes = array_merge( $attributes, Appearance::attributes( $look ) );

		/**
		 * Filters the attributes the loader puts on <model-viewer>. true prints a bare attribute; false leaves it out.
		 *
		 * @param array<string, string|bool> $attributes Attribute name => value.
		 * @param int                        $model_id   The model's attachment ID.
		 */
		$filtered = apply_filters( 'perf3d_viewer_attributes', $attributes, $model_id );

		// A filter may return anything; keep the defaults rather than print nothing.
		return is_array( $filtered ) ? $filtered : $attributes; // @phpstan-ignore function.alreadyNarrowedType
	}

	/**
	 * The poster image, or a neutral placeholder block when there is none.
	 *
	 * @param int    $poster_id Image attachment ID, or 0.
	 * @param string $alt       Alternative text.
	 */
	private static function poster( int $poster_id, string $alt ): string {
		if ( $poster_id > 0 && wp_attachment_is_image( $poster_id ) ) {
			$image = wp_get_attachment_image(
				$poster_id,
				'large',
				false,
				array(
					'class'   => 'perf3d-viewer__poster',
					'alt'     => $alt,
					'loading' => 'lazy',
				)
			);
			if ( '' !== $image ) {
				return $image;
			}
		}
		return '<div class="perf3d-viewer__placeholder" aria-hidden="true"></div>';
	}

	/**
	 * Enqueue the loader (deferred, in the footer) and the stylesheet. Only render() calls this (SPEC §5.1).
	 */
	private static function enqueue(): void {
		wp_enqueue_script(
			self::SCRIPT,
			self::asset_url( 'assets/js/loader.js' ),
			array(),
			PERF3D_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_enqueue_style( self::STYLE, self::asset_url( 'assets/css/viewer.css' ), array(), PERF3D_VERSION );
	}

	/**
	 * URL of a file in this plugin.
	 *
	 * @param string $path Path relative to the plugin folder.
	 */
	private static function asset_url( string $path ): string {
		return plugins_url( $path, PERF3D_FILE );
	}
}
