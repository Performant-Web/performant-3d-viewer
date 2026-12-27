<?php
/**
 * Packs an OBJ's vertices, one temp stream per material group, for ObjToGlb.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer;

/**
 * The vertex side of ObjToGlb (SPEC §12 F7). Static, no hooks. Each vertex is position, normal and,
 * for a group with texture coordinates, uv, as float32 (glTF's Y-up, uv v flipped).
 */
final class ObjVertices {

	/**
	 * Bytes of a group's vertices held before they go to its stream.
	 */
	const FLUSH_BYTES = 65536;

	/**
	 * Each group's interleaved vertices (position, normal, then uv when the group has them) in a temp stream.
	 *
	 * @param string                           $obj    Path to the OBJ.
	 * @param array<string, mixed>             $data   From ObjReader::read().
	 * @param array<int, array<string, mixed>> $groups From scan().
	 * @return resource[]
	 */
	public static function streams( string $obj, array $data, array $groups ): array {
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
	public static function put( $out, string $bytes ): void {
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
	public static function vector( string $packed, int $i, int $size ): array {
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
