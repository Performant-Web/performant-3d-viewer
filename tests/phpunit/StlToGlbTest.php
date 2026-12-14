<?php
/**
 * StlToGlb: binary and ASCII STL files become valid GLB files with the default material.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\StlToGlb;
use WP_UnitTestCase;

require_once __DIR__ . '/StlFixtures.php';

/**
 * Covers src/StlToGlb.php and src/StlReader.php.
 */
class StlToGlbTest extends WP_UnitTestCase {

	/**
	 * A folder for this test's files, removed in tear_down.
	 *
	 * @var string
	 */
	private string $dir = '';

	public function set_up() {
		parent::set_up();
		$this->dir = get_temp_dir() . 'perf3d-stl-' . wp_generate_password( 8, false );
		wp_mkdir_p( $this->dir );
	}

	public function tear_down() {
		foreach ( (array) glob( $this->dir . '/*' ) as $file ) {
			wp_delete_file( (string) $file );
		}
		rmdir( $this->dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		parent::tear_down();
	}

	public function test_binary_and_ascii_cubes_convert_to_the_same_glb() {
		$cube = StlFixtures::cube();
		$glbs = array();
		foreach ( array( 'binary', 'ascii' ) as $format ) {
			$glb = $this->convert( StlFixtures::$format( $cube ) );
			$this->assertSame( 'glTF', $glb['magic'], $format );
			$this->assertSame( 2, $glb['version'], $format );
			$this->assertSame( filesize( $this->dir . '/model.glb' ), $glb['length'], $format );
			$this->assertSame( 0, $glb['json_bytes'] % 4, $format );
			$this->assertSame( 'JSON', $glb['json_type'], $format );
			$this->assertSame( "BIN\0", $glb['bin_type'], $format );
			$this->assertSame( 36 * 24, strlen( $glb['bin'] ), $format );
			$glbs[ $format ] = $glb;
		}
		$this->assertSame( $glbs['binary']['bin'], $glbs['ascii']['bin'] );
		$this->assertSame( $glbs['binary']['json'], $glbs['ascii']['json'] );
	}

	public function test_the_json_has_36_positions_their_bounds_and_the_default_material() {
		$json = $this->convert( StlFixtures::binary( StlFixtures::cube() ) )['json'];

		$this->assertSame( '2.0', $json['asset']['version'] );
		$primitive = $json['meshes'][0]['primitives'][0];
		$position  = $json['accessors'][ $primitive['attributes']['POSITION'] ];
		$normal    = $json['accessors'][ $primitive['attributes']['NORMAL'] ];
		$this->assertSame( 36, $position['count'] );
		$this->assertSame( 36, $normal['count'] );
		$this->assertSame( array( 'VEC3', 5126 ), array( $position['type'], $position['componentType'] ) );
		$this->assertEquals( array( -1, 0, 0.5 ), $position['min'] );
		$this->assertEquals( array( 1, 2, 1.5 ), $position['max'] );

		$material = $json['materials'][ $primitive['material'] ];
		$this->assertEquals( array( 0.8, 0.8, 0.8, 1 ), $material['pbrMetallicRoughness']['baseColorFactor'] );
		$this->assertEquals( 0, $material['pbrMetallicRoughness']['metallicFactor'] );
		$this->assertEquals( 0.5, $material['pbrMetallicRoughness']['roughnessFactor'] );
		$this->assertTrue( $material['doubleSided'] );

		$this->assertCount( 1, $json['meshes'] );
		$this->assertCount( 1, $json['nodes'] );
		$this->assertEqualsWithDelta( array( -M_SQRT1_2, 0, 0, M_SQRT1_2 ), $json['nodes'][0]['rotation'], 1e-9 );
		$this->assertSame( strlen( StlFixtures::read_glb( (string) file_get_contents( $this->dir . '/model.glb' ) )['bin'] ), $json['buffers'][0]['byteLength'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local test file.
	}

	public function test_positions_are_the_files_and_zero_normals_are_computed_outward() {
		$cube = StlFixtures::cube();
		$data = $this->vertices( $this->convert( StlFixtures::binary( $cube ) )['bin'] );

		foreach ( $cube as $t => $triangle ) {
			for ( $corner = 0; $corner < 3; $corner++ ) {
				$vertex = $data[ $t * 3 + $corner ];
				$this->assertEquals( array_slice( $triangle, 3 + 3 * $corner, 3 ), array_slice( $vertex, 0, 3 ) );
			}
		}
		// The bottom face (z = 0.5) points down, the top up, the front (y = 0) towards -Y.
		$this->assertEqualsWithDelta( array( 0, 0, -1 ), array_slice( $data[0], 3 ), 1e-6 );
		$this->assertEqualsWithDelta( array( 0, 0, 1 ), array_slice( $data[6], 3 ), 1e-6 );
		$this->assertEqualsWithDelta( array( 0, -1, 0 ), array_slice( $data[12], 3 ), 1e-6 );
	}

	public function test_a_files_own_normal_is_kept_at_unit_length_and_a_flat_triangle_gets_one_too() {
		$triangles = array(
			array( 0, 2, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1 ), // The file says +Y (twice as long); the vertices say -Y.
			array( 0, 0, 0, 0, 0, 0, 1, 1, 1, 2, 2, 2 ), // No area, no normal.
		);

		$data = $this->vertices( $this->convert( StlFixtures::ascii( $triangles ) )['bin'] );

		$this->assertEqualsWithDelta( array( 0, 1, 0 ), array_slice( $data[0], 3 ), 1e-6 );
		$this->assertEqualsWithDelta( array( 0, 0, 1 ), array_slice( $data[3], 3 ), 1e-6 );
	}

	public function test_an_ascii_facet_without_a_normal_gets_a_computed_one() {
		$text = "solid t\nfacet\nouter loop\nvertex 0 0 0\nvertex 1 0 0\nvertex 0 1 0\nendloop\nendfacet\nendsolid t\n";
		$data = $this->vertices( $this->convert( $text )['bin'] );
		$this->assertEqualsWithDelta( array( 0, 0, 1 ), array_slice( $data[0], 3 ), 1e-6 );
	}

	public function test_over_the_limit_leaves_no_glb() {
		$stl = $this->dir . '/model.stl';
		file_put_contents( $stl, StlFixtures::binary( StlFixtures::cube() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$this->assertSame( StlToGlb::TOO_MANY, StlToGlb::convert( $stl, $this->dir . '/model.glb', 11 ) );
		$this->assertFileDoesNotExist( $this->dir . '/model.glb' );
		$this->assertSame( '', StlToGlb::convert( $stl, $this->dir . '/model.glb', 12 ) );
	}

	public function test_files_that_are_not_readable_stl_leave_no_glb() {
		$cube   = StlFixtures::binary( StlFixtures::cube() );
		$facet  = "solid t\nfacet normal 0 0 1\nouter loop\nvertex 0 0 0\nvertex 1 0 0\n";
		$broken = array(
			'notes'          => "Just some notes, not a model.\n",
			'empty'          => '',
			'cut short'      => substr( $cube, 0, -10 ),
			'no facets'      => "solid empty\nendsolid empty\n",
			'two vertices'   => $facet . "endloop\nendfacet\nendsolid t\n",
			'no endfacet'    => $facet . "vertex 0 1 0\nendloop\n",
			'bad number'     => $facet . "vertex 0 one 0\nendloop\nendfacet\nendsolid t\n",
			'bad normal'     => "solid t\nfacet normal 0 up 1\nouter loop\nvertex 0 0 0\nvertex 1 0 0\nvertex 0 1 0\nendloop\nendfacet\n",
			'NaN vertex'     => substr_replace( $cube, pack( 'g', NAN ), 84 + 12, 4 ),
			'infinite value' => str_replace( 'vertex 1 0 0', 'vertex 1e39 0 0', $facet ) . "vertex 0 1 0\nendloop\nendfacet\n",
		);
		foreach ( $broken as $name => $bytes ) {
			$stl = $this->dir . '/model.stl';
			file_put_contents( $stl, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$this->assertSame( StlToGlb::UNREADABLE, StlToGlb::convert( $stl, $this->dir . '/model.glb', 100 ), $name );
			$this->assertFileDoesNotExist( $this->dir . '/model.glb', $name );
		}
		$this->assertSame( StlToGlb::UNREADABLE, StlToGlb::convert( $this->dir . '/missing.stl', $this->dir . '/model.glb', 100 ) );
	}

	public function test_a_million_triangles_convert_in_under_64_mb() {
		$stl = $this->dir . '/big.stl';
		StlFixtures::write_big_binary( $stl, 1000000 );
		$before = memory_get_usage();
		if ( function_exists( 'memory_reset_peak_usage' ) ) {
			memory_reset_peak_usage();
		}

		$this->assertSame( '', StlToGlb::convert( $stl, $this->dir . '/model.glb', 2000000 ) );

		$this->assertLessThan( 64 * MB_IN_BYTES, memory_get_peak_usage() - $before );
		$glb  = $this->dir . '/model.glb';
		$head = unpack( 'a4magic/Vversion/Vlength/Vjson_bytes', (string) file_get_contents( $glb, false, null, 0, 16 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local test file.
		$this->assertSame( filesize( $glb ), $head['length'] );
		$json = json_decode( (string) file_get_contents( $glb, false, null, 20, $head['json_bytes'] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local test file.
		$this->assertSame( 3000000, $json['accessors'][0]['count'] );
	}

	/**
	 * Convert STL bytes and read the GLB back.
	 *
	 * @param string $stl_bytes The STL.
	 * @return array<string, mixed> From StlFixtures::read_glb().
	 */
	private function convert( $stl_bytes ) {
		$stl = $this->dir . '/model.stl';
		$glb = $this->dir . '/model.glb';
		file_put_contents( $stl, $stl_bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->assertSame( '', StlToGlb::convert( $stl, $glb, 100 ) );
		return StlFixtures::read_glb( (string) file_get_contents( $glb ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local test file.
	}

	/**
	 * The binary chunk as vertices of six floats: position, then normal. Every normal is unit length.
	 *
	 * @param string $bin The binary chunk.
	 * @return array<int, float[]>
	 */
	private function vertices( $bin ) {
		$vertices = array();
		$length   = strlen( $bin );
		for ( $offset = 0; $offset < $length; $offset += 24 ) {
			$vertex = array_values( (array) unpack( 'g6', $bin, $offset ) );
			$this->assertEqualsWithDelta( 1.0, sqrt( $vertex[3] ** 2 + $vertex[4] ** 2 + $vertex[5] ** 2 ), 1e-6 );
			$vertices[] = $vertex;
		}
		return $vertices;
	}
}
