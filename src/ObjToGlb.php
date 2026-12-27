<?php
/**
 * Turns a Wavefront OBJ file, with its resolved materials, into a GLB.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * The OBJ converter (SPEC §12 F7). Static, no hooks and no WordPress calls: ObjAttachments will
 * call it, ObjReader parses. As StlToGlb it reads the file twice (bounds, then data); each
 * material group's vertices go to their own temp stream and are copied into the BIN chunk in order.
 */
final class ObjToGlb {

	/**
	 * Result: more triangles than allowed.
	 */
	const TOO_MANY = ObjReader::TOO_MANY;

	/**
	 * Result: the OBJ could not be read, or the GLB not written.
	 */
	const UNREADABLE = ObjReader::UNREADABLE;

	/**
	 * Result: the OBJ has no face.
	 */
	const NO_FACES = ObjReader::NO_FACES;

	/**
	 * Convert $obj into a GLB at $glb. On failure a partial file may be left for the caller to delete.
	 *
	 * @param string                              $obj           Path to the OBJ.
	 * @param string                              $glb           Path to write the GLB to (overwritten).
	 * @param array<string, array<string, mixed>> $materials     Resolved materials by usemtl name.
	 * @param int                                 $max_triangles The most triangles allowed.
	 * @return string '' on success, or self::TOO_MANY, UNREADABLE or NO_FACES.
	 */
	public static function convert( string $obj, string $glb, array $materials, int $max_triangles ): string {
		$data = ObjReader::read( $obj, $max_triangles );
		if ( is_string( $data ) ) {
			return $data;
		}
		try {
			$groups = self::scan( $obj, $data );
			self::write( $obj, $glb, $data, $groups, $materials );
			return '';
		} catch ( \Exception $e ) {
			return self::UNREADABLE;
		}
	}

	/**
	 * First pass: each group's bounds and whether any of its faces has a texture coordinate.
	 *
	 * @param string               $obj  Path to the OBJ.
	 * @param array<string, mixed> $data From ObjReader::read().
	 * @return array<int, array<string, mixed>>
	 * @throws \UnexpectedValueException A position is not a finite number.
	 */
	private static function scan( string $obj, array $data ): array {
		$index = array();
		$min   = array();
		$max   = array();
		$uv    = array();
		$i     = 0;
		foreach ( array_keys( $data['groups'] ) as $name ) {
			$index[ (string) $name ] = $i;
			$min[ $i ]               = array( INF, INF, INF );
			$max[ $i ]               = array( -INF, -INF, -INF );
			$uv[ $i++ ]              = false;
		}
		foreach ( ObjReader::faces( $obj ) as $face ) {
			$g = $index[ $face[0] ];
			foreach ( $face[1] as $corner ) {
				$p = ObjVertices::vector( $data['positions'], $corner[0], 3 );
				foreach ( $p as $a => $value ) {
					if ( ! is_finite( $value ) ) {
						throw new \UnexpectedValueException( 'A vertex is not a finite number.' );
					}
					$min[ $g ][ $a ] = min( $min[ $g ][ $a ], $value );
					$max[ $g ][ $a ] = max( $max[ $g ][ $a ], $value );
				}
				$uv[ $g ] = $uv[ $g ] || null !== $corner[1];
			}
		}
		$groups = array();
		foreach ( array_keys( $data['groups'] ) as $i => $name ) {
			$groups[] = array(
				'name'  => (string) $name,
				'count' => $data['groups'][ $name ],
				'min'   => $min[ $i ],
				'max'   => $max[ $i ],
				'uv'    => $uv[ $i ],
			);
		}
		return $groups;
	}

	/**
	 * Second pass: the GLB header, JSON, then the BIN chunk (vertices by group, then textures).
	 *
	 * @param string                              $obj       Path to the OBJ.
	 * @param string                              $glb       Path to write.
	 * @param array<string, mixed>                $data      From ObjReader::read().
	 * @param array<int, array<string, mixed>>    $groups    From scan().
	 * @param array<string, array<string, mixed>> $materials As convert().
	 * @return void
	 * @throws \RuntimeException The GLB could not be written.
	 */
	private static function write( string $obj, string $glb, array $data, array $groups, array $materials ): void {
		$streams = ObjVertices::streams( $obj, $data, $groups );
		$blobs   = array();
		$doc     = self::document( $groups, $materials, $blobs );
		$json    = (string) wp_json_encode( $doc );
		$json   .= str_repeat( ' ', ( 4 - strlen( $json ) % 4 ) % 4 );
		$bin     = $doc['buffers'][0]['byteLength'];
		$out     = fopen( $glb, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams a large file.
		if ( false === $out ) {
			throw new \RuntimeException( 'The GLB could not be opened for writing.' );
		}
		try {
			ObjVertices::put( $out, 'glTF' . pack( 'VVV', 2, 28 + strlen( $json ) + $bin, strlen( $json ) ) . 'JSON' . $json . pack( 'V', $bin ) . "BIN\0" );
			foreach ( $streams as $stream ) {
				rewind( $stream );
				if ( stream_copy_to_stream( $stream, $out ) === false ) {
					throw new \RuntimeException( 'The GLB could not be written.' );
				}
				fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}
			foreach ( $blobs as $blob ) {
				ObjVertices::put( $out, $blob );
			}
		} finally {
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
	}

	/**
	 * The glTF 2.0 JSON: one node, one mesh, a primitive and a material per group. Texture bytes
	 * are returned in $blobs; they follow the vertex data in the BIN chunk.
	 *
	 * @param array<int, array<string, mixed>>    $groups    From scan().
	 * @param array<string, array<string, mixed>> $materials As convert().
	 * @param string[]                            $blobs     Filled with the padded image bytes, in order.
	 * @return array<string, mixed>
	 */
	private static function document( array $groups, array $materials, array &$blobs ): array {
		$doc    = array(
			'asset'       => array(
				'version'   => '2.0',
				'generator' => 'Performant 3D Viewer (OBJ)',
			),
			'scene'       => 0,
			'scenes'      => array( array( 'nodes' => array( 0 ) ) ),
			'nodes'       => array( array( 'mesh' => 0 ) ), // OBJ is read as Y-up: no rotation.
			'meshes'      => array( array( 'primitives' => array() ) ),
			'materials'   => array(),
			'bufferViews' => array(),
			'accessors'   => array(),
		);
		$offset = 0;
		foreach ( $groups as $i => $group ) {
			$stride                           = $group['uv'] ? 32 : 24;
			$length                           = $group['count'] * 3 * $stride;
			$first                            = count( $doc['accessors'] );
			$doc['accessors']                 = array_merge( $doc['accessors'], self::accessors( $group, $i ) );
			$doc['bufferViews'][]             = array(
				'buffer'     => 0,
				'byteOffset' => $offset,
				'byteLength' => $length,
				'byteStride' => $stride,
				'target'     => 34962, // ARRAY_BUFFER.
			);
			$doc['meshes'][0]['primitives'][] = array(
				'attributes' => array_combine( $group['uv'] ? array( 'POSITION', 'NORMAL', 'TEXCOORD_0' ) : array( 'POSITION', 'NORMAL' ), range( $first, $first + ( $group['uv'] ? 2 : 1 ) ) ),
				'material'   => $i,
				'mode'       => 4,
			);
			$offset                          += $length;
		}
		$built              = ObjMaterials::build( $groups, $materials, $offset );
		$doc['materials']   = $built['materials'];
		$doc['bufferViews'] = array_merge( $doc['bufferViews'], $built['bufferViews'] );
		if ( array() !== $built['images'] ) {
			$doc['images']   = $built['images'];
			$doc['textures'] = $built['textures'];
		}
		$doc['buffers'] = array( array( 'byteLength' => $built['end'] ) );
		$blobs          = $built['blobs'];
		return $doc;
	}

	/**
	 * A group's accessors: position (with bounds), normal and, with uvs, TEXCOORD_0.
	 *
	 * @param array<string, mixed> $group From scan().
	 * @param int                  $view  The group's bufferView.
	 * @return array<int, array<string, mixed>>
	 */
	private static function accessors( array $group, int $view ): array {
		$base = array(
			'bufferView'    => $view,
			'componentType' => 5126, // FLOAT.
			'count'         => $group['count'] * 3,
			'type'          => 'VEC3',
		);
		$out  = array(
			$base + array(
				'min' => $group['min'],
				'max' => $group['max'],
			),
			array( 'byteOffset' => 12 ) + $base,
		);
		if ( $group['uv'] ) {
			$out[] = array(
				'byteOffset' => 24,
				'type'       => 'VEC2',
			) + $base;
		}
		return $out;
	}
}
