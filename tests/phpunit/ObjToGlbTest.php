<?php
/**
 * ObjToGlb: OBJ files and their resolved materials become valid GLB files.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\ObjToGlb;
use WP_UnitTestCase;

require_once __DIR__ . '/ObjFixtures.php';

/**
 * Covers src/ObjToGlb.php.
 */
class ObjToGlbTest extends WP_UnitTestCase {

	/**
	 * A folder for this test's files, removed in tear_down.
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
	 * Convert and parse the GLB.
	 *
	 * @param string $text      The OBJ.
	 * @param array  $materials Resolved materials.
	 * @return array{json: array, bin: string}
	 */
	private function convert( string $text, array $materials = array() ): array {
		$obj    = ObjFixtures::write( $this->dir, 'model.obj', $text );
		$glb    = $this->dir . '/model.glb';
		$result = ObjToGlb::convert( $obj, $glb, $materials, 1000 );
		$this->assertSame( '', $result );
		$bytes = (string) file_get_contents( $glb ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$head  = unpack( 'a4magic/Vversion/Vlength/Vjson_length/a4json_type', $bytes );
		$this->assertSame( 'glTF', $head['magic'] );
		$this->assertSame( 2, $head['version'] );
		$this->assertSame( strlen( $bytes ), $head['length'] );
		$json = json_decode( substr( $bytes, 20, $head['json_length'] ), true );
		$this->assertIsArray( $json );
		$bin_head = unpack( 'Vlength/a4type', $bytes, 20 + $head['json_length'] );
		$this->assertSame( 0, $bin_head['length'] % 4 );
		$bin = substr( $bytes, 28 + $head['json_length'] );
		$this->assertSame( $bin_head['length'], strlen( $bin ) );
		return array(
			'json' => $json,
			'bin'  => $bin,
		);
	}

	private function default_material(): array {
		return array(
			'name'                 => 'OBJ default',
			'pbrMetallicRoughness' => array(
				'baseColorFactor' => array( 0.8, 0.8, 0.8, 1 ),
				'metallicFactor'  => 0,
				'roughnessFactor' => 0.5,
			),
			'doubleSided'          => true,
		);
	}

	private function material( array $over = array() ): array {
		return $over + array(
			'kd'           => null,
			'opacity'      => 1.0,
			'texture'      => '',
			'texture_mime' => '',
		);
	}

	private function textured( string $path, string $mime, ?array $kd = null ): array {
		return $this->material(
			array(
				'kd'           => $kd,
				'texture'      => $path,
				'texture_mime' => $mime,
			)
		);
	}

	public function test_a_cube_without_mtl_is_one_primitive_with_the_default_material() {
		$glb  = $this->convert( ObjFixtures::cube() );
		$json = $glb['json'];
		$this->assertCount( 1, $json['meshes'][0]['primitives'] );
		$this->assertSame( 36, $json['accessors'][0]['count'] );
		$this->assertEquals( array( 0, 0, 0 ), $json['accessors'][0]['min'] );
		$this->assertEquals( array( 1, 1, 1 ), $json['accessors'][0]['max'] );
		$this->assertSame( 36 * 24, strlen( $glb['bin'] ) );
		$this->assertArrayNotHasKey( 'rotation', $json['nodes'][0] );
		$this->assertEquals( $this->default_material(), $json['materials'][0] );
		$this->assertArrayNotHasKey( 'TEXCOORD_0', $json['meshes'][0]['primitives'][0]['attributes'] );
	}

	public function test_two_groups_are_two_primitives_in_file_order_and_a_missing_one_is_default() {
		$text = ObjFixtures::cube() . "usemtl red\nf 1 2 3\nusemtl blue\nf 1 3 4\nusemtl none\nf 1 4 5\n";
		$json = $this->convert(
			$text,
			array(
				'blue' => $this->material( array( 'kd' => array( 0, 0, 1 ) ) ),
				'red'  => $this->material( array( 'kd' => array( 1, 0, 0 ) ) ),
			)
		)['json'];
		$this->assertCount( 4, $json['meshes'][0]['primitives'] );
		$this->assertEquals( array( 1, 0, 0, 1 ), $json['materials'][1]['pbrMetallicRoughness']['baseColorFactor'] );
		$this->assertEquals( array( 0, 0, 1, 1 ), $json['materials'][2]['pbrMetallicRoughness']['baseColorFactor'] );
		foreach ( array( 0, 3 ) as $i ) {
			unset( $json['materials'][ $i ]['name'] );
		}
		$default = $this->default_material();
		unset( $default['name'] );
		$this->assertEquals( $default, $json['materials'][0] );
		$this->assertEquals( $default, $json['materials'][3] );
	}

	public function test_a_png_texture_is_embedded_with_uvs_and_a_flipped_v() {
		$png  = ObjFixtures::image( $this->dir, 'png' );
		$text = "v 0 0 0\nv 1 0 0\nv 0 1 0\nvt 0 0\nvt 1 0\nvt 0 1\nusemtl t\nf 1/1 2/2 3/3\n";
		$glb  = $this->convert( $text, array( 't' => $this->textured( $png, 'image/png' ) ) );
		$json = $glb['json'];
		$this->assertArrayHasKey( 'TEXCOORD_0', $json['meshes'][0]['primitives'][0]['attributes'] );
		$this->assertCount( 1, $json['images'] );
		$this->assertSame( 'image/png', $json['images'][0]['mimeType'] );
		$view  = $json['bufferViews'][ $json['images'][0]['bufferView'] ];
		$bytes = (string) file_get_contents( $png ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertSame( $bytes, substr( $glb['bin'], $view['byteOffset'], $view['byteLength'] ) );
		$this->assertEquals( array( 1, 1, 1, 1 ), $json['materials'][0]['pbrMetallicRoughness']['baseColorFactor'] );
		$uv = unpack( 'g2', $glb['bin'], 24 );
		$this->assertSame( 0.0, $uv[1] );
		$this->assertSame( 1.0, $uv[2] );
	}

	public function test_a_webp_texture_keeps_the_colour_and_is_not_embedded() {
		$path = ObjFixtures::write( $this->dir, 'tex.webp', 'RIFFxxxxWEBP' );
		$text = "v 0 0 0\nv 1 0 0\nv 0 1 0\nvt 0 0\nvt 1 0\nvt 0 1\nusemtl t\nf 1/1 2/2 3/3\n";
		$json = $this->convert( $text, array( 't' => $this->textured( $path, 'image/webp', array( 0, 1, 0 ) ) ) )['json'];
		$this->assertArrayNotHasKey( 'images', $json );
		$this->assertEquals( array( 0, 1, 0, 1 ), $json['materials'][0]['pbrMetallicRoughness']['baseColorFactor'] );
	}

	public function test_opacity_below_one_is_alpha_and_blend() {
		$json = $this->convert( ObjFixtures::cube() . "usemtl g\nf 1 2 3\n", array( 'g' => $this->material( array( 'opacity' => 0.5 ) ) ) )['json'];
		$this->assertEquals( 0.5, $json['materials'][1]['pbrMetallicRoughness']['baseColorFactor'][3] );
		$this->assertSame( 'BLEND', $json['materials'][1]['alphaMode'] );
	}

	public function test_a_face_without_normals_gets_its_own_at_unit_length() {
		$glb = $this->convert( "v 0 0 0\nv 3 0 0\nv 0 3 0\nf 1 2 3\n" );
		for ( $i = 0; $i < 3; $i++ ) {
			$n = array_values( unpack( 'g3', $glb['bin'], $i * 24 + 12 ) );
			$this->assertEqualsWithDelta( array( 0, 0, 1 ), $n, 1e-6 );
		}
	}

	public function test_limits_and_empty_files() {
		$obj = ObjFixtures::write( $this->dir, 'a.obj', ObjFixtures::cube() );
		$glb = $this->dir . '/a.glb';
		$this->assertSame( ObjToGlb::TOO_MANY, ObjToGlb::convert( $obj, $glb, array(), 11 ) );
		$this->assertSame( '', ObjToGlb::convert( $obj, $glb, array(), 12 ) );
		$empty = ObjFixtures::write( $this->dir, 'b.obj', "v 0 0 0\n" );
		$this->assertSame( ObjToGlb::NO_FACES, ObjToGlb::convert( $empty, $glb, array(), 12 ) );
		$this->assertSame( ObjToGlb::UNREADABLE, ObjToGlb::convert( $this->dir . '/missing.obj', $glb, array(), 12 ) );
	}

	/**
	 * SHA-256 of each case's GLB, recorded from main before the split (#221). The split must not change a byte.
	 */
	const GLB_HASHES = array(
		'cube'      => 'c526f340fdeb0b0a00d5a6b9447959998facb3448b7e2c08199f133df9837fc8',
		'groups'    => 'bcd1dcc7bccd7abd98712a4d8a6c45e76884cddde4ed53880c01632bb805ae5f',
		'png'       => 'af35c5779c65bc600ba222daad88e9aba56a106e918d03bbe104c0d30fde56b1',
		'jpeg'      => 'a14a0eab411a1bec9850d4878b6715a7359a278164d629ee715f0abf346fc917',
		'webp'      => 'e0b2acfad6783ef6aff714de234c0d19b07ca39dce3d542e8c4eab2603300955',
		'opacity'   => '98c35d452b4792f79c9b0d56b8a45aed6c20c0724ef64629f61a822edd66e843',
		'normals'   => '3eb6d28bd864bbe73f7bddcb0570cfda68b42370ffcefab3f4955c50e648321b',
		'no_normal' => '5756abec30ed9f7e24441d1a90b3d05d902e8f6c577b94aca6270f0944307a61',
	);

	public function test_every_fixture_converts_to_the_same_bytes_as_before_the_split() {
		foreach ( ObjFixtures::conversions( $this->dir ) as $name => $case ) {
			$glb = $this->dir . '/' . $name . '.glb';
			$this->assertSame( '', ObjToGlb::convert( $case['obj'], $glb, $case['materials'], 1000 ), $name );
			$this->assertSame( self::GLB_HASHES[ $name ], hash_file( 'sha256', $glb ), $name );
		}
	}
}
