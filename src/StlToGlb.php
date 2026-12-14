<?php
/**
 * Turns a binary or ASCII STL file into a GLB with one mesh and a default material.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * The STL converter (SPEC §6 F6). Static, no hooks: StlAttachments calls it; StlReader parses.
 *
 * It reads the STL twice, a chunk at a time: once to count the triangles and find the bounds the
 * GLB's JSON needs before the binary data, and once to write that data. Peak memory stays a few
 * megabytes whatever the file size.
 */
final class StlToGlb {

	/**
	 * Result: the STL has more triangles than allowed.
	 */
	const TOO_MANY = 'too_many';

	/**
	 * Result: the STL could not be read (not an STL, cut short, or a bad number).
	 */
	const UNREADABLE = 'unreadable';

	/**
	 * Bytes of GLB data held before they are written out.
	 */
	const FLUSH_BYTES = 1048576;

	/**
	 * Bytes per vertex in the GLB: POSITION then NORMAL, both float32 VEC3, interleaved.
	 */
	const VERTEX_BYTES = 24;

	/**
	 * Convert $stl into a GLB at $glb. On failure nothing is left at $glb.
	 *
	 * @param string $stl           Path to the STL file.
	 * @param string $glb           Path to write the GLB to (overwritten).
	 * @param int    $max_triangles The most triangles allowed.
	 * @return string '' on success, or self::TOO_MANY or self::UNREADABLE.
	 */
	public static function convert( string $stl, string $glb, int $max_triangles ): string {
		try {
			$bounds = self::scan( $stl, $max_triangles );
			self::write( $stl, $glb, $bounds );
			return '';
		} catch ( \LengthException $e ) {
			$result = self::TOO_MANY;
		} catch ( \Exception $e ) {
			$result = self::UNREADABLE;
		}
		if ( file_exists( $glb ) ) {
			wp_delete_file( $glb );
		}
		return $result;
	}

	/**
	 * First pass: the triangle count and the bounds of the positions.
	 *
	 * @param string $stl           Path to the STL file.
	 * @param int    $max_triangles The most triangles allowed.
	 * @return array{count: int, min: float[], max: float[]}
	 * @throws \LengthException Over the limit.
	 * @throws \UnexpectedValueException Not readable, or no triangles.
	 */
	private static function scan( string $stl, int $max_triangles ): array {
		$count = 0;
		$min   = array( INF, INF, INF );
		$max   = array( -INF, -INF, -INF );
		foreach ( self::triangles( $stl ) as $triangle ) {
			if ( ++$count > $max_triangles ) {
				throw new \LengthException( 'Too many triangles.' );
			}
			for ( $i = 3; $i < 12; $i++ ) {
				if ( ! is_finite( $triangle[ $i ] ) ) {
					throw new \UnexpectedValueException( 'A vertex is not a finite number.' );
				}
				$axis         = $i % 3;
				$min[ $axis ] = min( $min[ $axis ], $triangle[ $i ] );
				$max[ $axis ] = max( $max[ $axis ], $triangle[ $i ] );
			}
		}
		if ( 0 === $count ) {
			throw new \UnexpectedValueException( 'No triangles.' );
		}
		return array(
			'count' => $count,
			'min'   => $min,
			'max'   => $max,
		);
	}

	/**
	 * Second pass: the GLB header, its JSON chunk, then the binary chunk a megabyte at a time.
	 *
	 * @param string                                        $stl    Path to the STL file.
	 * @param string                                        $glb    Path to write the GLB to.
	 * @param array{count: int, min: float[], max: float[]} $bounds From scan().
	 * @return void
	 * @throws \RuntimeException The GLB could not be written.
	 */
	private static function write( string $stl, string $glb, array $bounds ): void {
		$bin_length = $bounds['count'] * 3 * self::VERTEX_BYTES;
		$json       = self::json( $bounds, $bin_length );
		$json      .= str_repeat( ' ', ( 4 - strlen( $json ) % 4 ) % 4 );
		$total      = 12 + 8 + strlen( $json ) + 8 + $bin_length;

		$out = fopen( $glb, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams a large file; WP_Filesystem can't.
		if ( false === $out ) {
			throw new \RuntimeException( 'The GLB could not be opened for writing.' );
		}
		try {
			$buffer = 'glTF' . pack( 'VV', 2, $total ) . pack( 'V', strlen( $json ) ) . 'JSON' . $json . pack( 'V', $bin_length ) . "BIN\0";
			foreach ( self::triangles( $stl ) as $triangle ) {
				$n       = self::normal( $triangle );
				$buffer .= pack( 'g18', $triangle[3], $triangle[4], $triangle[5], $n[0], $n[1], $n[2], $triangle[6], $triangle[7], $triangle[8], $n[0], $n[1], $n[2], $triangle[9], $triangle[10], $triangle[11], $n[0], $n[1], $n[2] );
				if ( strlen( $buffer ) >= self::FLUSH_BYTES ) {
					self::put( $out, $buffer );
					$buffer = '';
				}
			}
			self::put( $out, $buffer );
		} finally {
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
	}

	/**
	 * Write bytes, or throw.
	 *
	 * @param resource $out   The open GLB.
	 * @param string   $bytes What to write.
	 * @return void
	 * @throws \RuntimeException On a short write (a full disk).
	 */
	private static function put( $out, string $bytes ): void {
		if ( fwrite( $out, $bytes ) !== strlen( $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			throw new \RuntimeException( 'The GLB could not be written.' );
		}
	}

	/**
	 * The glTF 2.0 JSON: one scene, one node turning Z-up into Y-up, one mesh, one material.
	 *
	 * @param array{count: int, min: float[], max: float[]} $bounds     From scan().
	 * @param int                                           $bin_length Bytes in the binary chunk.
	 * @return string
	 */
	private static function json( array $bounds, int $bin_length ): string {
		$vertices = $bounds['count'] * 3;
		$doc      = array(
			'asset'       => array(
				'version'   => '2.0',
				'generator' => 'Performant 3D Viewer (STL)',
			),
			'scene'       => 0,
			'scenes'      => array( array( 'nodes' => array( 0 ) ) ),
			// −90° about X: CAD tools export STL Z-up, glTF is Y-up.
			'nodes'       => array(
				array(
					'mesh'     => 0,
					'rotation' => array( -M_SQRT1_2, 0, 0, M_SQRT1_2 ),
				),
			),
			'meshes'      => array(
				array(
					'primitives' => array(
						array(
							'attributes' => array(
								'POSITION' => 0,
								'NORMAL'   => 1,
							),
							'material'   => 0,
							'mode'       => 4,
						),
					),
				),
			),
			// Light grey, non-metallic, half rough; double-sided because STL files often have flipped triangles.
			'materials'   => array(
				array(
					'name'                 => 'STL default',
					'pbrMetallicRoughness' => array(
						'baseColorFactor' => array( 0.8, 0.8, 0.8, 1 ),
						'metallicFactor'  => 0,
						'roughnessFactor' => 0.5,
					),
					'doubleSided'          => true,
				),
			),
			'buffers'     => array( array( 'byteLength' => $bin_length ) ),
			'bufferViews' => array(
				array(
					'buffer'     => 0,
					'byteLength' => $bin_length,
					'byteStride' => self::VERTEX_BYTES,
					'target'     => 34962, // ARRAY_BUFFER.
				),
			),
			'accessors'   => array(
				array(
					'bufferView'    => 0,
					'componentType' => 5126, // FLOAT.
					'count'         => $vertices,
					'type'          => 'VEC3',
					'min'           => $bounds['min'],
					'max'           => $bounds['max'],
				),
				array(
					'bufferView'    => 0,
					'byteOffset'    => 12,
					'componentType' => 5126,
					'count'         => $vertices,
					'type'          => 'VEC3',
				),
			),
		);
		return (string) wp_json_encode( $doc );
	}

	/**
	 * A triangle's unit normal: the file's, or computed from its vertices when the file's is zero
	 * or not a number. A triangle with no area gets +Z, so every normal stays unit length.
	 *
	 * @param float[] $t Normal (0–2) then three vertices (3–11).
	 * @return float[]
	 */
	private static function normal( array $t ): array {
		$n = array( $t[0], $t[1], $t[2] );
		if ( ! self::usable( $n ) ) {
			$a = array( $t[6] - $t[3], $t[7] - $t[4], $t[8] - $t[5] );
			$b = array( $t[9] - $t[3], $t[10] - $t[4], $t[11] - $t[5] );
			$n = array( $a[1] * $b[2] - $a[2] * $b[1], $a[2] * $b[0] - $a[0] * $b[2], $a[0] * $b[1] - $a[1] * $b[0] );
			if ( ! self::usable( $n ) ) {
				return array( 0.0, 0.0, 1.0 );
			}
		}
		$length = sqrt( $n[0] * $n[0] + $n[1] * $n[1] + $n[2] * $n[2] );
		return array( $n[0] / $length, $n[1] / $length, $n[2] / $length );
	}

	/**
	 * Whether a vector is finite and not (nearly) zero.
	 *
	 * @param float[] $v Three numbers.
	 * @return bool
	 */
	private static function usable( array $v ): bool {
		$squared = $v[0] * $v[0] + $v[1] * $v[1] + $v[2] * $v[2];
		return is_finite( $squared ) && $squared > 1e-24;
	}

	/**
	 * The STL's triangles, one at a time, each as 12 floats: normal, then three vertices.
	 *
	 * @param string $stl Path to the STL file.
	 * @return \Generator<int, float[]>
	 * @throws \UnexpectedValueException Not an STL, or cut short.
	 */
	private static function triangles( string $stl ): \Generator {
		$size   = is_readable( $stl ) ? filesize( $stl ) : false;
		$handle = false === $size ? false : fopen( $stl, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reads a large file in chunks.
		if ( false === $handle ) {
			throw new \UnexpectedValueException( 'The STL could not be opened.' );
		}
		try {
			$head   = (string) fread( $handle, 84 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			$fields = strlen( $head ) === 84 ? unpack( 'V', $head, 80 ) : false;
			$count  = is_array( $fields ) ? (int) $fields[1] : -1;
			if ( 84 + 50 * $count === $size ) {
				yield from StlReader::binary( $handle, $count );
			} elseif ( 0 === strncasecmp( ltrim( $head ), 'solid', 5 ) ) {
				rewind( $handle );
				yield from StlReader::ascii( $handle );
			} else {
				throw new \UnexpectedValueException( 'Not an STL file.' );
			}
		} finally {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
	}
}
