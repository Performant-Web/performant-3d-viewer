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
}
