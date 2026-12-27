<?php
/**
 * ObjMaterials: MTL values become glTF materials, textures and embedded images.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\ObjMaterials;
use WP_UnitTestCase;

require_once __DIR__ . '/ObjFixtures.php';

/**
 * Covers src/ObjMaterials.php.
 */
class ObjMaterialsTest extends WP_UnitTestCase {

	/**
	 * A folder for this test's files, removed in tear_down.
	 *
	 * @var string
	 */
	private string $dir = '';

	public function set_up() {
		parent::set_up();
		$this->dir = get_temp_dir() . 'perf3d-mat-' . wp_generate_password( 8, false );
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
	 * A group as ObjToGlb::scan() describes it (only name and uv matter here).
	 *
	 * @param string $name The usemtl name.
	 * @param bool   $uv   Whether the group has texture coordinates.
	 * @return array<string, mixed>
	 */
	private function group( string $name, bool $uv = false ): array {
		return array(
			'name'  => $name,
			'count' => 1,
			'min'   => array( 0, 0, 0 ),
			'max'   => array( 1, 1, 1 ),
			'uv'    => $uv,
		);
	}

	public function test_kd_gives_the_base_colour() {
		$material = ObjFixtures::material( array( 'kd' => array( 1, 0, 0 ) ) );
		$built    = ObjMaterials::build( array( $this->group( 'red' ) ), array( 'red' => $material ), 100 );
		$this->assertEquals( array( 1, 0, 0, 1 ), $built['materials'][0]['pbrMetallicRoughness']['baseColorFactor'] );
		$this->assertArrayNotHasKey( 'alphaMode', $built['materials'][0] );
		$this->assertSame( array(), $built['images'] );
	}

	public function test_d_below_one_gives_alpha_and_blend() {
		$built = ObjMaterials::build( array( $this->group( 'g' ) ), array( 'g' => ObjFixtures::material( array( 'opacity' => 0.5 ) ) ), 100 );
		$this->assertEquals( 0.5, $built['materials'][0]['pbrMetallicRoughness']['baseColorFactor'][3] );
		$this->assertSame( 'BLEND', $built['materials'][0]['alphaMode'] );
	}

	public function test_a_png_is_one_image_one_texture_and_one_buffer_view_of_its_bytes() {
		$png = ObjFixtures::image( $this->dir, 'png' );

		$material = ObjFixtures::material(
			array(
				'texture'      => $png,
				'texture_mime' => 'image/png',
			)
		);

		$built = ObjMaterials::build( array( $this->group( 't', true ) ), array( 't' => $material ), 100 );
		$bytes = (string) file_get_contents( $png ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$pad   = ( 4 - strlen( $bytes ) % 4 ) % 4;
		$this->assertCount( 1, $built['images'] );
		$this->assertCount( 1, $built['textures'] );
		$this->assertSame( 'image/png', $built['images'][0]['mimeType'] );
		$this->assertSame( 1, $built['images'][0]['bufferView'] ); // After the one group's view.
		$this->assertSame( 0, $built['textures'][0]['source'] );
		$this->assertSame( 0, $built['materials'][0]['pbrMetallicRoughness']['baseColorTexture']['index'] );
		$this->assertSame( 100, $built['bufferViews'][0]['byteOffset'] );
		$this->assertSame( strlen( $bytes ), $built['bufferViews'][0]['byteLength'] );
		$this->assertSame( $bytes, substr( $built['blobs'][0], 0, strlen( $bytes ) ) );
		$this->assertSame( 100 + strlen( $bytes ) + $pad, $built['end'] );
	}

	public function test_a_webp_keeps_the_colour_and_adds_no_image() {
		$path = ObjFixtures::write( $this->dir, 'tex.webp', 'RIFFxxxxWEBP' );

		$material = ObjFixtures::material(
			array(
				'kd'           => array( 0, 1, 0 ),
				'texture'      => $path,
				'texture_mime' => 'image/webp',
			)
		);

		$built = ObjMaterials::build( array( $this->group( 't', true ) ), array( 't' => $material ), 100 );
		$this->assertEquals( array( 0, 1, 0, 1 ), $built['materials'][0]['pbrMetallicRoughness']['baseColorFactor'] );
		$this->assertArrayNotHasKey( 'baseColorTexture', $built['materials'][0]['pbrMetallicRoughness'] );
		$this->assertSame( array(), $built['images'] );
		$this->assertSame( array(), $built['textures'] );
		$this->assertSame( 100, $built['end'] );
	}

	public function test_a_group_with_no_material_gets_the_default() {
		$built   = ObjMaterials::build( array( $this->group( 'missing' ), $this->group( '' ) ), array(), 0 );
		$default = array(
			'pbrMetallicRoughness' => array(
				'baseColorFactor' => array( 0.8, 0.8, 0.8, 1 ),
				'metallicFactor'  => 0,
				'roughnessFactor' => 0.5,
			),
			'doubleSided'          => true,
		);
		$this->assertSame( 'missing', $built['materials'][0]['name'] );
		$this->assertSame( 'OBJ default', $built['materials'][1]['name'] );
		$this->assertEquals( $default, array_diff_key( $built['materials'][0], array( 'name' => 1 ) ) );
		$this->assertEquals( $default, array_diff_key( $built['materials'][1], array( 'name' => 1 ) ) );
	}
}
