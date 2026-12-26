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

	/**
	 * One resolved material as ObjToGlb::convert() takes it.
	 *
	 * @param array $over Fields to change.
	 * @return array
	 */
	public static function material( array $over = array() ) {
		return $over + array(
			'kd'           => null,
			'opacity'      => 1.0,
			'texture'      => '',
			'texture_mime' => '',
		);
	}

	/**
	 * Every OBJ shape the converter handles, written into $dir, for the output regression test.
	 *
	 * @param string $dir Folder.
	 * @return array<string, array{obj: string, materials: array}> Keyed by case name.
	 */
	public static function conversions( $dir ) {
		$tri = "v 0 0 0\nv 1 0 0\nv 0 1 0\nvt 0 0\nvt 1 0\nvt 0 1\nusemtl t\nf 1/1 2/2 3/3\n";
		$png = self::image( $dir, 'png' );
		$jpg = self::image( $dir, 'jpg' );
		$web = self::write( $dir, 'tex.webp', 'RIFFxxxxWEBP' );
		return array(
			'cube'      => array(
				'obj'       => self::write( $dir, 'cube.obj', self::cube() ),
				'materials' => array(),
			),
			'groups'    => array(
				'obj'       => self::write( $dir, 'groups.obj', self::cube() . "usemtl red\nf 1 2 3\nusemtl blue\nf 1 3 4\nusemtl none\nf 1 4 5\n" ),
				'materials' => array(
					'blue' => self::material( array( 'kd' => array( 0, 0, 1 ) ) ),
					'red'  => self::material( array( 'kd' => array( 1, 0, 0 ) ) ),
				),
			),
			'png'       => array(
				'obj'       => self::write( $dir, 'png.obj', $tri ),
				'materials' => array(
					't' => self::material(
						array(
							'texture'      => $png,
							'texture_mime' => 'image/png',
						)
					),
				),
			),
			'jpeg'      => array(
				'obj'       => self::write( $dir, 'jpeg.obj', $tri ),
				'materials' => array(
					't' => self::material(
						array(
							'kd'           => array( 0.2, 0.4, 0.6 ),
							'texture'      => $jpg,
							'texture_mime' => 'image/jpeg',
						)
					),
				),
			),
			'webp'      => array(
				'obj'       => self::write( $dir, 'webp.obj', $tri ),
				'materials' => array(
					't' => self::material(
						array(
							'kd'           => array( 0, 1, 0 ),
							'texture'      => $web,
							'texture_mime' => 'image/webp',
						)
					),
				),
			),
			'opacity'   => array(
				'obj'       => self::write( $dir, 'opacity.obj', self::cube() . "usemtl g\nf 1 2 3\n" ),
				'materials' => array( 'g' => self::material( array( 'opacity' => 0.5 ) ) ),
			),
			'normals'   => array(
				'obj'       => self::write( $dir, 'normals.obj', self::square( "usemtl s\nf 1/1/1 2/2/1 3/3/1\nf 1//1 3//1 4//1\n" ) ),
				'materials' => array( 's' => self::material( array( 'kd' => array( 0.5, 0.5, 0.5 ) ) ) ),
			),
			'no_normal' => array(
				'obj'       => self::write( $dir, 'no_normal.obj', "v 0 0 0\nv 3 0 0\nv 0 3 0\nf 1 2 3\n" ),
				'materials' => array(),
			),
		);
	}
}
