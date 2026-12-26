<?php
/**
 * OBJ and MTL files made in the tests.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

/**
 * Test helpers for ObjReaderTest and MtlReaderTest.
 */
final class ObjFixtures {

	/**
	 * Four vertices of a unit square in z = 0, then the given lines.
	 *
	 * @param string $body Lines after the vertices.
	 * @return string
	 */
	public static function square( $body ) {
		return "# square\nv 0 0 0\nv 1 0 0\nv 1 1 0\nv 0 1 0\nv 0.5 2 0 1 0 0\nvt 0 0\nvt 1 0 0\nvt 1 1\nvn 0 0 1\n" . $body;
	}

	/**
	 * Write text to a file.
	 *
	 * @param string $dir  Folder.
	 * @param string $name File name.
	 * @param string $text Contents.
	 * @return string The path.
	 */
	public static function write( $dir, $name, $text ) {
		$path = $dir . '/' . $name;
		file_put_contents( $path, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return $path;
	}

	/**
	 * A cube of 12 triangles (unit, from 0 to 1) with no normals or uvs.
	 *
	 * @return string
	 */
	public static function cube() {
		$text = '';
		foreach ( array( 0, 1 ) as $x ) {
			foreach ( array( 0, 1 ) as $y ) {
				foreach ( array( 0, 1 ) as $z ) {
					$text .= "v $x $y $z\n";
				}
			}
		}
		foreach ( array( '1 2 4 3', '5 7 8 6', '1 5 6 2', '3 4 8 7', '1 3 7 5', '2 6 8 4' ) as $quad ) {
			$text .= "f $quad\n";
		}
		return $text;
	}

	/**
	 * Write a tiny PNG or JPEG-signed file (the converter embeds the bytes as they are).
	 *
	 * @param string $dir  Folder.
	 * @param string $kind 'png' or 'jpg'.
	 * @return string The path.
	 */
	public static function image( $dir, $kind ) {
		$bytes = 'png' === $kind ? "\x89PNG\r\n\x1a\n" . 'fake-png-data' : "\xff\xd8\xff\xe0" . 'fake-jpeg-data!';
		return self::write( $dir, 'tex.' . $kind, $bytes );
	}
}
