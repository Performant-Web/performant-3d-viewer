<?php
/**
 * STL files made in the tests, and a GLB reader to check what the converter wrote.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

/**
 * Test helpers for StlToGlbTest and StlAttachmentsTest.
 */
final class StlFixtures {

	/**
	 * A box from (-1, 0, 0.5) to (1, 2, 1.5): 12 triangles, wound outward, zero normals.
	 *
	 * @return array<int, float[]> Each: normal (3) then three vertices (9).
	 */
	public static function cube() {
		$v = array(
			array( -1, 0, 0.5 ),
			array( 1, 0, 0.5 ),
			array( 1, 2, 0.5 ),
			array( -1, 2, 0.5 ),
			array( -1, 0, 1.5 ),
			array( 1, 0, 1.5 ),
			array( 1, 2, 1.5 ),
			array( -1, 2, 1.5 ),
		);

		$faces     = array( array( 0, 2, 1 ), array( 0, 3, 2 ), array( 4, 5, 6 ), array( 4, 6, 7 ), array( 0, 1, 5 ), array( 0, 5, 4 ), array( 1, 2, 6 ), array( 1, 6, 5 ), array( 2, 3, 7 ), array( 2, 7, 6 ), array( 3, 0, 4 ), array( 3, 4, 7 ) );
		$triangles = array();
		foreach ( $faces as $face ) {
			$triangles[] = array_merge( array( 0, 0, 0 ), $v[ $face[0] ], $v[ $face[1] ], $v[ $face[2] ] );
		}
		return $triangles;
	}

	/**
	 * A binary STL. Its header starts with 'solid', as some exporters' do.
	 *
	 * @param array<int, float[]> $triangles From cube().
	 * @return string
	 */
	public static function binary( $triangles ) {
		$bytes = str_pad( 'solid binary', 80, "\0" ) . pack( 'V', count( $triangles ) );
		foreach ( $triangles as $t ) {
			$bytes .= pack( 'g12', ...$t ) . "\x12\x34";
		}
		return $bytes;
	}

	/**
	 * An ASCII STL.
	 *
	 * @param array<int, float[]> $triangles From cube().
	 * @return string
	 */
	public static function ascii( $triangles ) {
		$text = "solid cube\n";
		foreach ( $triangles as $t ) {
			$text .= sprintf( "  facet normal %s %s %s\n    outer loop\n", ...array_slice( $t, 0, 3 ) );
			for ( $i = 3; $i < 12; $i += 3 ) {
				$text .= sprintf( "      vertex %e %e %e\n", $t[ $i ], $t[ $i + 1 ], $t[ $i + 2 ] );
			}
			$text .= "    endloop\n  endfacet\n";
		}
		return $text . "endsolid cube\n";
	}

	/**
	 * Write a binary STL of $count triangles to $path, a chunk at a time.
	 *
	 * @param string $path  Where.
	 * @param int    $count Triangles.
	 * @return void
	 */
	public static function write_big_binary( $path, $count ) {
		$cube  = self::binary( self::cube() );
		$tris  = substr( $cube, 84 );
		$chunk = str_repeat( $tris, 1000 ); // 12,000 triangles.
		$file  = fopen( $path, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $file, substr( $cube, 0, 80 ) . pack( 'V', $count ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		for ( $left = $count; $left > 0; $left -= 12000 ) {
			fwrite( $file, $left >= 12000 ? $chunk : substr( $chunk, 0, 50 * $left ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		}
		fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}

	/**
	 * Split a GLB into its header fields, JSON and binary chunk.
	 *
	 * @param string $bytes The GLB.
	 * @return array<string, mixed> magic, version, length, json (decoded), json_bytes, json_type, bin_type, bin.
	 */
	public static function read_glb( $bytes ) {
		$head       = unpack( 'a4magic/Vversion/Vlength/Vjson_bytes/a4json_type', $bytes );
		$json       = substr( $bytes, 20, $head['json_bytes'] );
		$bin_header = unpack( 'Vbytes/a4type', $bytes, 20 + $head['json_bytes'] );
		return array(
			'magic'      => $head['magic'],
			'version'    => $head['version'],
			'length'     => $head['length'],
			'json'       => json_decode( $json, true ),
			'json_bytes' => $head['json_bytes'],
			'json_type'  => $head['json_type'],
			'bin_type'   => $bin_header['type'],
			'bin'        => substr( $bytes, 28 + $head['json_bytes'], $bin_header['bytes'] ),
		);
	}
}
