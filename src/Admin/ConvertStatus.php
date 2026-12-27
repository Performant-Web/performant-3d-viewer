<?php
/**
 * The conversion state under an STL's or OBJ's row in the "3D models" box (SPEC F6, F7).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Admin;

use Performant\ThreeDViewer\Formats;
use Performant\ThreeDViewer\ObjAttachments;
use Performant\ThreeDViewer\StlAttachments;

/**
 * Says why an STL or OBJ has no GLB, and prints the "Convert again" button.
 */
final class ConvertStatus {

	/**
	 * Under an STL's or OBJ's row: why it has no GLB (or, for an OBJ, what is shown with the default material) and "Convert again", or "Prepare for 3D view" if it was never converted.
	 *
	 * @param int    $id      The model's attachment ID.
	 * @param string $name_id ID of the row's name, which describes the button.
	 */
	public static function notice( int $id, string $name_id ): void {
		$status = self::of( $id );
		if ( ! $status['button'] ) {
			return;
		}
		printf(
			'<span class="perf3d-model__stl"><span class="perf3d-model__error" aria-live="polite"%1$s>%2$s</span> <button type="button" class="button perf3d-model__convert" data-attachment="%3$s" aria-describedby="%4$s">%5$s</button></span>',
			'' === $status['error'] ? ' hidden' : '',
			esc_html( $status['error'] ),
			esc_attr( (string) $id ),
			esc_attr( $name_id ),
			esc_html( $status['fresh'] ? __( 'Prepare for 3D view', 'performant-3d-viewer' ) : __( 'Convert again', 'performant-3d-viewer' ) )
		);
	}

	/**
	 * An STL's or OBJ's conversion status: the text to show (the error, or for an OBJ the files shown with the
	 * default material), whether it needs the button, and whether it was never converted. Nothing for other files.
	 *
	 * @param int $id Attachment ID.
	 * @return array{error: string, button: bool, fresh: bool}
	 */
	public static function of( int $id ): array {
		$mime = $id > 0 ? get_post_mime_type( $id ) : false;
		$none = array(
			'error'  => '',
			'button' => false,
			'fresh'  => false,
		);
		if ( ! in_array( $mime, array( Formats::MIME_TYPES['stl'], Formats::MIME_TYPES['obj'] ), true ) ) {
			return $none;
		}
		$metadata = wp_get_attachment_metadata( $id );
		$metadata = is_array( $metadata ) ? $metadata : array();
		$error    = $metadata[ StlAttachments::META_ERROR ] ?? '';
		$error    = is_string( $error ) ? $error : '';
		$missing  = $metadata[ ObjAttachments::META_MISSING ] ?? array();
		if ( '' === $error && is_array( $missing ) && $missing ) {
			/* translators: %s: file names, e.g. model.mtl, wood.png. */
			$error = sprintf( __( 'Shown with the default material: %s is not in the media library.', 'performant-3d-viewer' ), implode( ', ', array_map( 'strval', $missing ) ) );
		}
		$no_glb = empty( $metadata[ StlAttachments::META_GLB ] );
		return array(
			'error'  => $error,
			'button' => $no_glb || '' !== $error,
			'fresh'  => '' === $error,
		);
	}
}
