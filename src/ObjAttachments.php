<?php
/**
 * Keeps a GLB beside each uploaded OBJ, with the colours and textures of its MTL.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * Converts an OBJ attachment to a GLB once, when its metadata is generated (the upload request,
 * never a front-end page load), and deletes that GLB with the attachment (SPEC §12 F7).
 * The OBJ, its MTL and its images are never changed.
 */
final class ObjAttachments {

	/**
	 * Metadata key: names of the MTL and texture files not in the media library.
	 */
	const META_MISSING = 'perf3d_obj_missing';

	/**
	 * Most triangles converted, by default.
	 */
	const MAX_TRIANGLES = 2000000;

	/**
	 * Most bytes of texture images embedded, by default.
	 */
	const MAX_TEXTURE_BYTES = 33554432;

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register() {
		// The filter also runs in the admin-ajax request of "Convert again" (ProductPanel::ajax_convert).
		add_filter( 'wp_generate_attachment_metadata', array( self::class, 'convert' ), 10, 2 );
		add_action( 'delete_attachment', array( self::class, 'delete_glb' ) );
	}

	/**
	 * Convert an OBJ attachment and record the GLB, or the reason there isn't one, in its metadata.
	 *
	 * @param mixed $metadata      The attachment's metadata.
	 * @param int   $attachment_id Attachment ID.
	 * @return mixed
	 */
	public static function convert( $metadata, $attachment_id ) {
		$obj  = get_attached_file( (int) $attachment_id );
		$mime = get_post_mime_type( (int) $attachment_id );
		if ( Formats::MIME_TYPES['obj'] !== $mime || ! is_string( $obj ) || '' === $obj ) {
			return $metadata;
		}
		GlbFiles::delete( (int) $attachment_id );

		$metadata = is_array( $metadata ) ? $metadata : array();
		unset( $metadata[ StlAttachments::META_GLB ], $metadata[ StlAttachments::META_ERROR ], $metadata[ self::META_MISSING ] );

		$max      = self::max_triangles();
		$resolved = self::resolve( $obj, $max );
		if ( is_string( $resolved ) ) {
			$metadata[ StlAttachments::META_ERROR ] = self::message( $resolved, $max );
			return $metadata;
		}
		$limit = self::max_texture_bytes();
		if ( $resolved['bytes'] > $limit ) {
			/* translators: %s: the size limit, e.g. 32 MB. */
			$metadata[ StlAttachments::META_ERROR ] = sprintf( __( 'The OBJ\'s texture images are larger than %s together', 'performant-3d-viewer' ), size_format( $limit ) );
			return $metadata;
		}

		$glb    = GlbFiles::free_name( $obj . '.glb' );
		$temp   = $glb . '.' . wp_generate_password( 8, false ) . '.tmp';
		$result = ObjToGlb::convert( $obj, $temp, $resolved['materials'], $max );
		if ( '' === $result && rename( $temp, $glb ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Same folder, so the GLB appears whole or not at all.
			$metadata[ StlAttachments::META_GLB ] = GlbFiles::relative( $glb );
			if ( $resolved['missing'] ) {
				$metadata[ self::META_MISSING ] = $resolved['missing'];
			}
			return $metadata;
		}
		if ( file_exists( $temp ) ) {
			wp_delete_file( $temp );
		}
		$metadata[ StlAttachments::META_ERROR ] = self::message( '' === $result ? ObjToGlb::UNREADABLE : $result, $max );
		return $metadata;
	}

	/**
	 * Delete an attachment's GLB, if it has one.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return void
	 */
	public static function delete_glb( $attachment_id ) {
		GlbFiles::delete( (int) $attachment_id );
	}

	/**
	 * The text for a failed conversion.
	 *
	 * @param string $status ObjToGlb::TOO_MANY, NO_FACES or UNREADABLE.
	 * @param int    $max    The triangle limit.
	 */
	private static function message( string $status, int $max ): string {
		if ( ObjToGlb::TOO_MANY === $status ) {
			/* translators: %s: the most triangles allowed, e.g. 2,000,000. */
			return sprintf( __( 'The OBJ has more than %s triangles', 'performant-3d-viewer' ), number_format_i18n( $max ) );
		}
		if ( ObjToGlb::NO_FACES === $status ) {
			return __( 'The file has no faces.', 'performant-3d-viewer' );
		}
		return __( 'The OBJ file could not be read', 'performant-3d-viewer' );
	}

	/**
	 * The materials of the OBJ's MTL files, with their textures, found by file name in the media library.
	 *
	 * @param string $obj Path to the OBJ.
	 * @param int    $max The triangle limit.
	 * @return array{materials: array<string, array<string, mixed>>, missing: string[], bytes: int}|string
	 *         Or the ObjReader status when the OBJ cannot be read, has no faces or is too big.
	 */
	private static function resolve( string $obj, int $max ) {
		$data = ObjReader::read( $obj, $max );
		if ( is_string( $data ) ) {
			return $data;
		}
		$out   = array(
			'materials' => array(),
			'missing'   => array(),
			'bytes'     => 0,
		);
		$files = array();
		foreach ( array_unique( array_map( array( ObjReader::class, 'base_name' ), $data['mtllibs'] ) ) as $name ) {
			$mtl = self::find( $name, 'model/mtl' );
			if ( null === $mtl ) {
				$out['missing'][] = $name;
				continue;
			}
			foreach ( MtlReader::read( $mtl[1] ) as $material => $values ) {
				if ( isset( $out['materials'][ $material ] ) ) {
					continue;
				}
				$values['texture_mime'] = '';
				$wanted                 = $values['texture'];
				$values['texture']      = '';
				if ( '' !== $wanted ) {
					$image = self::find( $wanted, 'image' );
					if ( null === $image ) {
						$out['missing'][] = $wanted;
					} else {
						$values['texture']      = $image[1];
						$values['texture_mime'] = (string) get_post_mime_type( $image[0] );
						$files[ $image[1] ]     = (int) filesize( $image[1] );
					}
				}
				$out['materials'][ $material ] = $values;
			}
		}
		$out['missing'] = array_values( array_unique( $out['missing'] ) );
		$out['bytes']   = array_sum( $files );
		return $out;
	}

	/**
	 * The attachment whose file has this base name (or, for an image, the name with -scaled): the newest, then the highest ID.
	 *
	 * @param string $name Base name.
	 * @param string $mime 'model/mtl' or 'image'.
	 * @return array{0: int, 1: string}|null The ID and the file's path.
	 */
	private static function find( string $name, string $mime ) {
		$dot  = strrpos( $name, '.' );
		$stem = false === $dot ? $name : substr( $name, 0, $dot );
		$ext  = false === $dot ? '' : substr( $name, $dot );
		$ids  = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'inherit',
				'post_mime_type'   => $mime,
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'orderby'          => array(
					'post_date' => 'DESC',
					'ID'        => 'DESC',
				),
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One lookup per file name, at upload only.
					array(
						'key'     => '_wp_attached_file',
						'value'   => $stem,
						'compare' => 'LIKE',
					),
				),
				'suppress_filters' => true,
			)
		);
		foreach ( $ids as $id ) {
			$file = get_attached_file( (int) $id );
			if ( ! is_string( $file ) || ! is_file( $file ) ) {
				continue;
			}
			$base  = wp_basename( $file );
			$match = 'image' === $mime
				? ( $base === $name || $base === $stem . '-scaled' . $ext ) && wp_attachment_is_image( (int) $id )
				: $base === $name;
			if ( $match ) {
				return array( (int) $id, $file );
			}
		}
		return null;
	}

	/**
	 * The triangle limit.
	 *
	 * @return int
	 */
	private static function max_triangles() {
		/**
		 * Filters the most triangles an OBJ may have to be converted to a GLB.
		 *
		 * @param int $max Default 2,000,000.
		 */
		return max( 1, (int) apply_filters( 'perf3d_obj_max_triangles', self::MAX_TRIANGLES ) );
	}

	/**
	 * The limit on the texture images embedded in one GLB.
	 *
	 * @return int
	 */
	private static function max_texture_bytes() {
		/**
		 * Filters the most bytes of texture images an OBJ's GLB may embed, all textures together.
		 *
		 * @param int $max Default 32 MB.
		 */
		return max( 1, (int) apply_filters( 'perf3d_obj_max_texture_bytes', self::MAX_TEXTURE_BYTES ) );
	}
}
