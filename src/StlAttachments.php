<?php
/**
 * Keeps a GLB beside each uploaded STL, for the viewer.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * Converts an STL attachment to a GLB once, when its metadata is generated (the upload request,
 * never a front-end page load), and deletes that GLB with the attachment (SPEC §6 F6).
 * The STL itself is never changed.
 */
final class StlAttachments {

	/**
	 * Metadata key: the GLB's path relative to the uploads folder.
	 */
	const META_GLB = 'perf3d_glb';

	/**
	 * Metadata key: why there is no GLB.
	 */
	const META_ERROR = 'perf3d_glb_error';

	/**
	 * Most triangles converted, by default.
	 */
	const MAX_TRIANGLES = 2000000;

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register() {
		// The filter also runs in the admin-ajax request of "Convert again" (ProductPanel::ajax_convert), which is how it re-runs the converter.
		add_filter( 'wp_generate_attachment_metadata', array( self::class, 'convert' ), 10, 2 );
		add_action( 'delete_attachment', array( self::class, 'delete_glb' ) );
	}

	/**
	 * Convert an STL attachment and record the GLB, or the reason there isn't one, in its metadata.
	 *
	 * @param mixed $metadata      The attachment's metadata.
	 * @param int   $attachment_id Attachment ID.
	 * @return mixed
	 */
	public static function convert( $metadata, $attachment_id ) {
		$stl  = get_attached_file( (int) $attachment_id );
		$mime = get_post_mime_type( (int) $attachment_id );
		if ( Formats::MIME_TYPES['stl'] !== $mime || ! is_string( $stl ) || '' === $stl ) {
			return $metadata;
		}
		// Generating again (a regenerate tool) replaces the GLB made last time.
		self::delete_glb( (int) $attachment_id );

		$metadata = is_array( $metadata ) ? $metadata : array();
		unset( $metadata[ self::META_GLB ], $metadata[ self::META_ERROR ] );

		$glb    = self::free_name( $stl . '.glb' );
		$temp   = $glb . '.' . wp_generate_password( 8, false ) . '.tmp';
		$max    = self::max_triangles();
		$result = StlToGlb::convert( $stl, $temp, $max );
		if ( '' === $result && rename( $temp, $glb ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Same folder, so the GLB appears whole or not at all.
			$metadata[ self::META_GLB ] = self::relative( $glb );
			return $metadata;
		}
		if ( file_exists( $temp ) ) {
			wp_delete_file( $temp );
		}
		$metadata[ self::META_ERROR ] = StlToGlb::TOO_MANY === $result
			/* translators: %s: the most triangles allowed, e.g. 2,000,000. */
			? sprintf( __( 'The STL has more than %s triangles', 'performant-3d-viewer' ), number_format_i18n( $max ) )
			: __( 'The STL file could not be read', 'performant-3d-viewer' );
		return $metadata;
	}

	/**
	 * Delete an attachment's GLB, if it has one.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return void
	 */
	public static function delete_glb( $attachment_id ) {
		$metadata = wp_get_attachment_metadata( (int) $attachment_id );
		if ( ! is_array( $metadata ) || empty( $metadata[ self::META_GLB ] ) || ! is_string( $metadata[ self::META_GLB ] ) ) {
			return;
		}
		$basedir = wp_get_upload_dir()['basedir'];
		$glb     = path_join( $basedir, $metadata[ self::META_GLB ] );
		if ( '.glb' === strtolower( substr( $glb, -4 ) ) ) {
			wp_delete_file_from_directory( $glb, $basedir );
		}
	}

	/**
	 * The triangle limit.
	 *
	 * @return int
	 */
	private static function max_triangles() {
		/**
		 * Filters the most triangles an STL may have to be converted to a GLB.
		 * Peak memory doesn't grow with the count; the time and the GLB's size do (72 bytes a triangle).
		 *
		 * @param int $max Default 2,000,000.
		 */
		return max( 1, (int) apply_filters( 'perf3d_stl_max_triangles', self::MAX_TRIANGLES ) );
	}

	/**
	 * $path, or $path with -1, -2, … before '.glb' if that name is taken.
	 *
	 * @param string $path Wanted path, ending in '.glb'.
	 * @return string
	 */
	private static function free_name( $path ) {
		$stem = substr( $path, 0, -4 );
		$i    = 0;
		while ( file_exists( $path ) ) {
			$path = $stem . '-' . ( ++$i ) . '.glb';
		}
		return $path;
	}

	/**
	 * A path relative to the uploads folder.
	 *
	 * @param string $path Absolute path inside the uploads folder.
	 * @return string
	 */
	private static function relative( $path ) {
		$basedir = trailingslashit( wp_get_upload_dir()['basedir'] );
		return 0 === strpos( $path, $basedir ) ? substr( $path, strlen( $basedir ) ) : wp_basename( $path );
	}
}
