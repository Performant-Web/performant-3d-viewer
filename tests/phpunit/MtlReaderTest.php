<?php
/**
 * MtlReader: colour, opacity and texture of each material.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\MtlReader;
use WP_UnitTestCase;

require_once __DIR__ . '/ObjFixtures.php';

/**
 * Covers src/MtlReader.php.
 */
class MtlReaderTest extends WP_UnitTestCase {

	/**
	 * Read MTL text.
	 *
	 * @param string $text The MTL.
	 * @return array
	 */
	private function read( $text ) {
		$path   = ObjFixtures::write( get_temp_dir(), 'perf3d-' . wp_generate_password( 8, false ) . '.mtl', $text );
		$result = MtlReader::read( $path );
		wp_delete_file( $path );
		return $result;
	}

	public function test_colour_opacity_and_texture() {
		$m = $this->read( "newmtl a\nKd 0.5 2 -1\nd 0.25\nmap_Kd tex.png\n" );
		$this->assertSame( array( 0.5, 1.0, 0.0 ), $m['a']['kd'] );
		$this->assertSame( 0.25, $m['a']['opacity'] );
		$this->assertSame( 'tex.png', $m['a']['texture'] );
	}

	public function test_tr_is_inverted_and_the_last_of_d_and_tr_wins() {
		$m = $this->read( "newmtl a\nTr 0.25\nnewmtl b\nTr 0.25\nd 0.5\nnewmtl c\nd 0.5\nTr 0.25\n" );
		$this->assertSame( 0.75, $m['a']['opacity'] );
		$this->assertSame( 0.5, $m['b']['opacity'] );
		$this->assertSame( 0.75, $m['c']['opacity'] );
	}

	public function test_map_kd_options_and_paths() {
		$m = $this->read( "newmtl a\nmap_Kd -s 1 1 1 -o 0 0 maps\\tex one.png\nnewmtl b\nmap_Kd /x/y/z.jpg\n" );
		$this->assertSame( 'one.png', $m['a']['texture'] );
		$this->assertSame( 'z.jpg', $m['b']['texture'] );
	}

	public function test_unknown_lines_are_ignored_and_defaults_apply() {
		$m = $this->read( "# c\nKd 1 0 0\nnewmtl a\nKs 1 1 1\nNs 10\nillum 2\nmap_Bump b.png\n" );
		$this->assertSame(
			array( 'a' => array( 'kd' => null, 'opacity' => 1.0, 'texture' => '' ) ), // phpcs:ignore
			$m
		);
	}

	public function test_two_materials_and_a_duplicate_keeps_the_first() {
		$m = $this->read( "newmtl a\nKd 1 0 0\nnewmtl b\nKd 0 1 0\nnewmtl a\nKd 0 0 1\n" );
		$this->assertSame( array( 'a', 'b' ), array_keys( $m ) );
		$this->assertSame( array( 1.0, 0.0, 0.0 ), $m['a']['kd'] );
	}

	public function test_unreadable_file() {
		$this->assertSame( array(), MtlReader::read( get_temp_dir() . 'perf3d-missing.mtl' ) );
	}
}
