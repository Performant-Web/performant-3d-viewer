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
	 * Bytes of a group's vertices held before they go to its stream.
	 */
	const FLUSH_BYTES = 65536;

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
				$p = self::vector( $data['positions'], $corner[0], 3 );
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
		$streams = self::vertices( $obj, $data, $groups );
		$images  = array();
		$doc     = self::document( $groups, $materials, $images );
		$json    = (string) wp_json_encode( $doc );
		$json   .= str_repeat( ' ', ( 4 - strlen( $json ) % 4 ) % 4 );
		$bin     = $doc['buffers'][0]['byteLength'];
		$out     = fopen( $glb, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams a large file.
		if ( false === $out ) {
			throw new \RuntimeException( 'The GLB could not be opened for writing.' );
		}
		try {
			self::put( $out, 'glTF' . pack( 'VVV', 2, 28 + strlen( $json ) + $bin, strlen( $json ) ) . 'JSON' . $json . pack( 'V', $bin ) . "BIN\0" );
			foreach ( $streams as $stream ) {
				rewind( $stream );
				if ( stream_copy_to_stream( $stream, $out ) === false ) {
					throw new \RuntimeException( 'The GLB could not be written.' );
				}
				fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}
			foreach ( $images as $image ) {
				self::put( $out, $image['bytes'] . str_repeat( "\0", ( 4 - strlen( $image['bytes'] ) % 4 ) % 4 ) );
			}
		} finally {
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
	}

	/**
	 * Each group's interleaved vertices (position, normal, then uv when the group has them) in a temp stream.
	 *
	 * @param string                           $obj    Path to the OBJ.
	 * @param array<string, mixed>             $data   From ObjReader::read().
	 * @param array<int, array<string, mixed>> $groups From scan().
	 * @return resource[]
	 */
	private static function vertices( string $obj, array $data, array $groups ): array {
		$index   = array();
		$streams = array();
		$buffers = array();
		foreach ( $groups as $i => $group ) {
			$index[ $group['name'] ] = $i;
			$streams[ $i ]           = self::temp();
			$buffers[ $i ]           = '';
		}
		foreach ( ObjReader::faces( $obj ) as $face ) {
			$g = $index[ $face[0] ];
			$p = array();
			foreach ( $face[1] as $corner ) {
				$p[] = self::vector( $data['positions'], $corner[0], 3 );
			}
			$face_normal = self::unit( self::cross( $p ) ) ?? array( 0.0, 0.0, 1.0 );
			foreach ( $face[1] as $k => $corner ) {
				$n = null === $corner[2] ? null : self::unit( self::vector( $data['normals'], $corner[2], 3 ) );
				$v = array_merge( $p[ $k ], $n ?? $face_normal );
				if ( $groups[ $g ]['uv'] ) {
					$uv = null === $corner[1] ? array( 0.0, 0.0 ) : self::vector( $data['uvs'], $corner[1], 2 );
					$v  = array_merge( $v, array( $uv[0], 1 - $uv[1] ) );
				}
				$buffers[ $g ] .= pack( 'g*', ...$v );
			}
			if ( strlen( $buffers[ $g ] ) >= self::FLUSH_BYTES ) {
				self::put( $streams[ $g ], $buffers[ $g ] );
				$buffers[ $g ] = '';
			}
		}
		foreach ( $streams as $i => $stream ) {
			self::put( $stream, $buffers[ $i ] );
		}
		return $streams;
	}

	/**
	 * The glTF 2.0 JSON: one node, one mesh, a primitive and a material per group. Texture bytes
	 * are collected in $images; they follow the vertex data in the BIN chunk.
	 *
	 * @param array<int, array<string, mixed>>    $groups    From scan().
	 * @param array<string, array<string, mixed>> $materials As convert().
	 * @param array<int, array<string, string>>   $images    Filled with the embedded images, each array{mime: string, bytes: string}.
	 * @return array<string, mixed>
	 */
	private static function document( array $groups, array $materials, array &$images ): array {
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
			$doc['materials'][]               = self::material( $group, $materials[ $group['name'] ] ?? null, $images );
			$offset                          += $length;
		}
		foreach ( $images as $n => $image ) {
			$size                 = strlen( $image['bytes'] );
			$doc['images'][]      = array(
				'bufferView' => count( $doc['bufferViews'] ),
				'mimeType'   => $image['mime'],
			);
			$doc['textures'][]    = array( 'source' => $n );
			$doc['bufferViews'][] = array(
				'buffer'     => 0,
				'byteOffset' => $offset,
				'byteLength' => $size,
			);
			$offset              += $size + ( 4 - $size % 4 ) % 4;
		}
		$doc['buffers'] = array( array( 'byteLength' => $offset ) );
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

	/**
	 * A group's glTF material. The default (light grey, non-metallic, half rough, double-sided) when
	 * the group has no entry. A PNG or JPEG texture is embedded only when the group has uvs.
	 *
	 * @param array<string, mixed>              $group    From scan().
	 * @param array<string, mixed>|null         $material The resolved material, if any.
	 * @param array<int, array<string, string>> $images   Embedded images so far; one is added for a texture.
	 * @return array<string, mixed>
	 */
	private static function material( array $group, ?array $material, array &$images ): array {
		$pbr = array(
			'baseColorFactor' => array( 0.8, 0.8, 0.8, 1 ),
			'metallicFactor'  => 0,
			'roughnessFactor' => 0.5,
		);
		$out = array(
			'name'                 => '' === $group['name'] ? 'OBJ default' : $group['name'],
			'pbrMetallicRoughness' => $pbr,
			'doubleSided'          => true,
		);
		if ( null === $material ) {
			return $out;
		}
		$bytes = '';
		if ( $group['uv'] && in_array( $material['texture_mime'], array( 'image/png', 'image/jpeg' ), true ) && '' !== $material['texture'] && is_readable( $material['texture'] ) ) {
			$bytes = (string) file_get_contents( $material['texture'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local image.
		}
		$color = $material['kd'] ?? ( '' === $bytes ? array( 0.8, 0.8, 0.8 ) : array( 1, 1, 1 ) );
		$out['pbrMetallicRoughness']['baseColorFactor'] = array( $color[0], $color[1], $color[2], $material['opacity'] );
		if ( '' !== $bytes ) {
			$images[] = array(
				'mime'  => $material['texture_mime'],
				'bytes' => $bytes,
			);

			$out['pbrMetallicRoughness']['baseColorTexture'] = array( 'index' => count( $images ) - 1 );
		}
		if ( $material['opacity'] < 1 ) {
			$out['alphaMode'] = 'BLEND';
		}
		return $out;
	}

	/**
	 * A temp stream that spills to disk past 1 MB.
	 *
	 * @return resource
	 * @throws \RuntimeException If it cannot be opened.
	 */
	private static function temp() {
		$stream = fopen( 'php://temp/maxmemory:1048576', 'w+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $stream ) {
			throw new \RuntimeException( 'No temporary stream.' );
		}
		return $stream;
	}

	/**
	 * Write bytes, or throw.
	 *
	 * @param resource $out   Open stream.
	 * @param string   $bytes What to write.
	 * @return void
	 * @throws \RuntimeException On a short write.
	 */
	private static function put( $out, string $bytes ): void {
		if ( fwrite( $out, $bytes ) !== strlen( $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			throw new \RuntimeException( 'The GLB could not be written.' );
		}
	}

	/**
	 * One entry of a packed float32 table.
	 *
	 * @param string $packed The table.
	 * @param int    $i      Entry number.
	 * @param int    $size   Floats per entry.
	 * @return float[]
	 */
	private static function vector( string $packed, int $i, int $size ): array {
		return array_map( 'floatval', array_values( (array) unpack( 'g' . $size, $packed, $i * 4 * $size ) ) );
	}

	/**
	 * The cross product of a triangle's two edges.
	 *
	 * @param float[][] $p Three points.
	 * @return float[]
	 */
	private static function cross( array $p ): array {
		$a = array( $p[1][0] - $p[0][0], $p[1][1] - $p[0][1], $p[1][2] - $p[0][2] );
		$b = array( $p[2][0] - $p[0][0], $p[2][1] - $p[0][1], $p[2][2] - $p[0][2] );
		return array( $a[1] * $b[2] - $a[2] * $b[1], $a[2] * $b[0] - $a[0] * $b[2], $a[0] * $b[1] - $a[1] * $b[0] );
	}

	/**
	 * A vector at unit length, or null when it is zero or not finite.
	 *
	 * @param float[] $v Three numbers.
	 * @return float[]|null
	 */
	private static function unit( array $v ): ?array {
		$squared = $v[0] * $v[0] + $v[1] * $v[1] + $v[2] * $v[2];
		if ( ! is_finite( $squared ) || $squared <= 1e-24 ) {
			return null;
		}
		$length = sqrt( $squared );
		return array( $v[0] / $length, $v[1] / $length, $v[2] / $length );
	}
}
