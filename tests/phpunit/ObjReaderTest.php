<?php
/**
 * ObjReader: OBJ faces, indices, materials and limits.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\ObjReader;
use WP_UnitTestCase;

require_once __DIR__ . '/ObjFixtures.php';

/**
 * Covers src/ObjReader.php.
 */
class ObjReaderTest extends WP_UnitTestCase {

	/**
	 * Folder for this test's files.
	 *
	 * @var string
	 */
	private string $dir = '';

	public function set_up() {
		parent::set_up();
		$this->dir = get_temp_dir() . 'perf3d-obj-' . wp_generate_password( 8, false );
		wp_mkdir_p( $this->dir );
	}

	public function tear_down() {
		foreach ( (array) glob( $this->dir . '/*' ) as $file ) {
			wp_delete_file( (string) $file );
		}
		rmdir( $this->dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		parent::tear_down();
	}

	/**
	 * Read an OBJ made from the square fixture.
	 *
	 * @param string $body Lines after the vertices.
	 * @param int    $max  Triangle limit.
	 * @return mixed
	 */
	private function read( $body, $max = 100 ) {
		return ObjReader::read( ObjFixtures::write( $this->dir, 'a.obj', ObjFixtures::square( $body ) ), $max );
	}

	/**
	 * The triangles of an OBJ made from the square fixture.
	 *
	 * @param string $body Lines after the vertices.
	 * @return array<int, array>
	 */
	private function faces( $body ) {
		ObjFixtures::write( $this->dir, 'a.obj', ObjFixtures::square( $body ) );
		return iterator_to_array( ObjReader::faces( $this->dir . '/a.obj' ), false );
	}

	public function test_vertex_data_is_packed_float32_and_extra_numbers_are_ignored() {
		$data = $this->read( "f 1 2 3\n" );
		$this->assertSame( pack( 'g*', 0, 0, 0, 1, 0, 0, 1, 1, 0, 0, 1, 0, 0.5, 2, 0 ), $data['positions'] );
		$this->assertSame( pack( 'g*', 0, 0, 1, 0, 1, 1 ), $data['uvs'] );
		$this->assertSame( pack( 'g*', 0, 0, 1 ), $data['normals'] );
		$this->assertSame( array( '' => 1 ), $data['groups'] );
	}

	/**
	 * Each corner form gives the same triangle shape.
	 *
	 * @dataProvider corner_forms
	 *
	 * @param string $face The face line.
	 * @param array  $want The corners.
	 */
	public function test_corner_forms( $face, $want ) {
		$this->assertSame( array( array( '', $want ) ), $this->faces( $face . "\n" ) );
	}

	public function corner_forms() {
		return array(
			'v'        => array( 'f 1 2 3', array( array( 0, null, null ), array( 1, null, null ), array( 2, null, null ) ) ),
			'v/vt'     => array( 'f 1/1 2/2 3/3', array( array( 0, 0, null ), array( 1, 1, null ), array( 2, 2, null ) ) ),
			'v//vn'    => array( 'f 1//1 2//1 3//1', array( array( 0, null, 0 ), array( 1, null, 0 ), array( 2, null, 0 ) ) ),
			'v/vt/vn'  => array( 'f 1/1/1 2/2/1 3/3/1', array( array( 0, 0, 0 ), array( 1, 1, 0 ), array( 2, 2, 0 ) ) ),
			'negative' => array( 'f -5 -4 -3', array( array( 0, null, null ), array( 1, null, null ), array( 2, null, null ) ) ),
		);
	}

	public function test_negative_indices_match_positive_ones() {
		$this->assertSame( $this->faces( "f 3 4 5\n" ), $this->faces( "f -3 -2 -1\n" ) );
	}

	public function test_quad_and_pentagon_are_fanned_from_the_first_corner() {
		$quad = array_column( $this->faces( "f 1 2 3 4\n" ), 1 );
		$this->assertSame( array( 0, 1, 2 ), array_column( $quad[0], 0 ) );
		$this->assertSame( array( 0, 2, 3 ), array_column( $quad[1], 0 ) );
		$this->assertCount( 3, $this->faces( "f 1 2 3 4 5\n" ) );
	}

	public function test_usemtl_groups_count_in_file_order_and_mtllib_names_are_base_names() {
		$data = $this->read( "mtllib a.mtl C:\\x\\b.mtl sub/c.mtl\nf 1 2 3\nusemtl red\nf 1 2 3 4\nusemtl blue\nf 1 2 3\nusemtl red\nf 1 2 3\n" );
		$this->assertSame(
			array(
				''     => 1,
				'red'  => 3,
				'blue' => 1,
			),
			$data['groups']
		);
		$this->assertSame( array( 'a.mtl', 'b.mtl', 'c.mtl' ), $data['mtllibs'] );
	}

	public function test_a_bad_face_is_skipped_and_the_rest_read() {
		$data = $this->read( "f 1 2 99\nf 1 2\nf 1/9 2 3\nf 1 2 3\nf 0 1 2\n" );
		$this->assertSame( array( '' => 1 ), $data['groups'] );
	}

	public function test_other_lines_and_overlong_lines_are_ignored() {
		$long = 'f ' . str_repeat( '1 ', 1000 ) . "\n";
		$data = $this->read( "o x\ng y\ns off\nl 1 2\np 1\nvp 0\n{$long}f 1 2 3\n" );
		$this->assertSame( array( '' => 1 ), $data['groups'] );
	}

	public function test_no_faces_too_many_and_unreadable() {
		$this->assertSame( ObjReader::NO_FACES, $this->read( '' ) );
		$this->assertSame( ObjReader::TOO_MANY, $this->read( "f 1 2 3\nf 1 2 3\nf 1 3 4\n", 2 ) );
		$this->assertIsArray( $this->read( "f 1 2 3\nf 1 2 3\n", 2 ) );
		$this->assertSame( ObjReader::UNREADABLE, ObjReader::read( $this->dir . '/missing.obj', 10 ) );
	}
}
