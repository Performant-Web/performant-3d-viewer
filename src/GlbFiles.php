<?php
/**
 * Paths of the GLB files made beside STL and OBJ uploads.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * The file handling StlAttachments and ObjAttachments share: a free name, a path relative to the uploads
 * folder, and deleting an attachment's GLB.
 */
final class GlbFiles {

	/**
	 * $path, or $path with -1, -2, … before '.glb' if that name is taken.
	 *
	 * @param string $path Wanted path, ending in '.glb'.
	 * @return string
	 */
	public static function free_name( string $path ): string {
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
	public static function relative( string $path ): string {
		$basedir = trailingslashit( wp_get_upload_dir()['basedir'] );
		return 0 === strpos( $path, $basedir ) ? substr( $path, strlen( $basedir ) ) : wp_basename( $path );
	}

	/**
	 * Delete an attachment's GLB, if it has one.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return void
	 */
	public static function delete( int $attachment_id ): void {
		$metadata = wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $metadata ) || empty( $metadata[ StlAttachments::META_GLB ] ) || ! is_string( $metadata[ StlAttachments::META_GLB ] ) ) {
			return;
		}
		$basedir = wp_get_upload_dir()['basedir'];
		$glb     = path_join( $basedir, $metadata[ StlAttachments::META_GLB ] );
		if ( '.glb' === strtolower( substr( $glb, -4 ) ) ) {
			wp_delete_file_from_directory( $glb, $basedir );
		}
	}
}
