<?php
/**
 * ObjAttachments: an uploaded OBJ gets a GLB beside it, using its MTL and textures from the media library.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\Admin\ProductPanel;
use Performant\ThreeDViewer\Viewer;
use WP_UnitTestCase;

require_once __DIR__ . '/StlFixtures.php';
require_once __DIR__ . '/ObjFixtures.php';

/**
 * Covers src/ObjAttachments.php.
 */
class ObjAttachmentsTest extends WP_UnitTestCase {

	/**
	 * Attachments made by the test, deleted with their files in tear_down.
	 *
	 * @var int[]
	 */
	private array $attachments = array();

	public function set_up() {
		parent::set_up();
		$user = self::factory()->user->create_and_get( array( 'role' => 'author' ) );
		$user->add_cap( 'edit_products' );
		wp_set_current_user( $user->ID );
	}

	public function tear_down() {
		foreach ( $this->attachments as $id ) {
			wp_delete_attachment( $id, true );
		}
		remove_all_filters( 'perf3d_obj_max_triangles' );
		remove_all_filters( 'perf3d_obj_max_texture_bytes' );
		unset( $_POST['attachment'], $_POST['_ajax_nonce'] );
		parent::tear_down();
	}

	private function upload( string $name, string $bytes, string $mime ): int {
		$dir = get_temp_dir() . 'perf3d-obj-' . wp_generate_password( 6, false, false );
		wp_mkdir_p( $dir );
		$path = ObjFixtures::write( $dir, $name, $bytes );
		$id   = self::factory()->attachment->create_upload_object( $path );
		wp_delete_file( $path );
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		$this->assertSame( $mime, get_post_mime_type( $id ) );
		$this->attachments[] = $id;
		return $id;
	}

	private function obj( string $mtl = 'house.mtl', string $name = 'house.obj' ): int {
		return $this->upload( $name, "mtllib $mtl\nusemtl red\n" . ObjFixtures::square( "f 1/1 2/2 3/3\n" ), 'model/obj' );
	}

	private function mtl( string $kd = '1 0 0', string $texture = '', string $name = 'house.mtl' ): int {
		return $this->upload( $name, "newmtl red\nKd $kd\n" . ( '' === $texture ? '' : "map_Kd $texture\n" ), 'model/mtl' );
	}

	private function png( string $name = 'tex.png' ): int {
		return $this->upload( $name, self::png_bytes(), 'image/png' );
	}

	private static function png_bytes(): string {
		return (string) base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	}

	public function test_a_texture_name_with_an_underscore_matches_only_that_name() {
		// The lookup's LIKE may also return myXtex.png (_ matches any one character); the exact base name must drop it.
		$this->mtl( '1 1 1', 'my_tex.png' );
		$this->png( 'my_tex.png' );
		$this->upload( 'myXtex.png', 'decoy-texture-bytes', 'image/png' ); // Newer, so it would win if it matched.
		$id   = $this->obj();
		$path = path_join( wp_get_upload_dir()['basedir'], $this->meta( $id )['perf3d_glb'] );
		$raw  = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertStringContainsString( self::png_bytes(), $raw );
		$this->assertStringNotContainsString( 'decoy-texture-bytes', $raw );
		$this->assertArrayNotHasKey( 'perf3d_obj_missing', $this->meta( $id ) );
	}

	private function meta( int $id ): array {
		$meta = wp_get_attachment_metadata( $id );
		return is_array( $meta ) ? $meta : array();
	}

	private function glb( int $id ): array {
		$meta = $this->meta( $id );
		$this->assertArrayHasKey( 'perf3d_glb', $meta );
		$path = path_join( wp_get_upload_dir()['basedir'], $meta['perf3d_glb'] );
		$this->assertFileExists( $path );
		return StlFixtures::read_glb( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	public function test_an_obj_with_its_mtl_and_texture_gets_their_colour_and_image() {
		$this->mtl( '0.5 0.25 0.125', 'tex.png' );
		$this->png();
		$id   = $this->obj();
		$glb  = $this->glb( $id );
		$pbr  = $glb['json']['materials'][0]['pbrMetallicRoughness'];
		$meta = $this->meta( $id );

		$this->assertEquals( array( 0.5, 0.25, 0.125, 1 ), $pbr['baseColorFactor'] );
		$this->assertArrayHasKey( 'baseColorTexture', $pbr );
		$this->assertCount( 1, $glb['json']['images'] );
		$this->assertArrayNotHasKey( 'perf3d_glb_error', $meta );
		$this->assertArrayNotHasKey( 'perf3d_obj_missing', $meta );
	}

	public function test_a_big_image_copy_named_scaled_is_found() {
		$this->mtl( '1 1 1', 'tex.png' );
		// WordPress renames an upload called -scaled, so rename the file afterwards, as its big-image copy is.
		$png    = $this->png();
		$file   = (string) get_attached_file( $png );
		$scaled = dirname( $file ) . '/tex-scaled.png';
		rename( $file, $scaled ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		update_attached_file( $png, $scaled );
		$glb = $this->glb( $this->obj() );

		$this->assertCount( 1, $glb['json']['images'] );
	}

	public function test_a_missing_mtl_gives_the_default_material_and_names_the_file() {
		$id   = $this->obj();
		$glb  = $this->glb( $id );
		$meta = $this->meta( $id );

		$this->assertEquals( array( 0.8, 0.8, 0.8, 1 ), $glb['json']['materials'][0]['pbrMetallicRoughness']['baseColorFactor'] );
		$this->assertArrayNotHasKey( 'perf3d_glb_error', $meta );
		$this->assertSame( array( 'house.mtl' ), $meta['perf3d_obj_missing'] );
	}

	public function test_a_missing_texture_is_named_and_the_colour_is_kept() {
		$this->mtl( '1 0 0', 'wood.png' );
		$id   = $this->obj();
		$glb  = $this->glb( $id );
		$meta = $this->meta( $id );

		$this->assertEquals( array( 1, 0, 0, 1 ), $glb['json']['materials'][0]['pbrMetallicRoughness']['baseColorFactor'] );
		$this->assertSame( array( 'wood.png' ), $meta['perf3d_obj_missing'] );
	}

	public function test_the_newer_of_two_mtls_with_the_same_name_is_used() {
		// A same-named upload goes to another folder (WordPress renames it within one), as in another month.
		$in_old = static function ( $dirs ) {
			$dirs['subdir'] = '/2020/01';
			$dirs['path']   = $dirs['basedir'] . '/2020/01';
			$dirs['url']    = $dirs['baseurl'] . '/2020/01';
			return $dirs;
		};
		add_filter( 'upload_dir', $in_old );
		$old = $this->mtl( '1 0 0' );
		remove_filter( 'upload_dir', $in_old );
		wp_update_post(
			array(
				'ID'            => $old,
				'post_date'     => '2020-01-01 00:00:00',
				'post_date_gmt' => '2020-01-01 00:00:00',
			)
		);
		$this->mtl( '0 0 1' );
		$glb = $this->glb( $this->obj() );

		$this->assertEquals( array( 0, 0, 1, 1 ), $glb['json']['materials'][0]['pbrMetallicRoughness']['baseColorFactor'] );
	}

	public function test_an_obj_with_no_faces_has_no_glb_and_says_why() {
		$id   = $this->upload( 'empty.obj', "v 0 0 0\nv 1 0 0\n", 'model/obj' );
		$meta = $this->meta( $id );

		$this->assertArrayNotHasKey( 'perf3d_glb', $meta );
		$this->assertSame( 'The file has no faces.', $meta['perf3d_glb_error'] );
	}

	public function test_over_the_triangle_limit_there_is_no_glb() {
		add_filter( 'perf3d_obj_max_triangles', '__return_true' );
		$id   = $this->upload( 'two.obj', ObjFixtures::square( "f 1 2 3\nf 1 3 4\n" ), 'model/obj' );
		$meta = $this->meta( $id );

		$this->assertArrayNotHasKey( 'perf3d_glb', $meta );
		$this->assertSame( 'The OBJ has more than 1 triangles', $meta['perf3d_glb_error'] );
		$this->assertStringContainsString( 'Convert again', $this->row( $id ) );
	}

	public function test_over_the_texture_limit_there_is_no_glb() {
		add_filter(
			'perf3d_obj_max_texture_bytes',
			static function () {
				return 10;
			}
		);
		$this->mtl( '1 1 1', 'tex.png' );
		$this->png();
		$meta = $this->meta( $this->obj() );

		$this->assertArrayNotHasKey( 'perf3d_glb', $meta );
		$this->assertStringContainsString( 'texture images are larger than 10 B together', $meta['perf3d_glb_error'] );
	}

	public function test_deleting_the_obj_deletes_its_glb_only() {
		$mtl = $this->mtl();
		$png = $this->png();
		$id  = $this->obj();
		$obj = (string) get_attached_file( $id );
		$glb = path_join( wp_get_upload_dir()['basedir'], $this->meta( $id )['perf3d_glb'] );
		$this->assertSame( $obj . '.glb', $glb );

		wp_delete_attachment( $id, true );

		$this->assertFileDoesNotExist( $glb );
		$this->assertFileExists( (string) get_attached_file( $mtl ) );
		$this->assertFileExists( (string) get_attached_file( $png ) );
	}

	public function test_the_viewer_shows_a_converted_obj_and_nothing_for_an_unconverted_one() {
		$id   = $this->obj();
		$html = Viewer::render( $id );
		$this->assertStringContainsString( 'data-perf3d-src="' . esc_url( wp_get_upload_dir()['baseurl'] . '/' . $this->meta( $id )['perf3d_glb'] ) . '"', $html );

		wp_dequeue_script( Viewer::SCRIPT );
		wp_deregister_script( Viewer::SCRIPT );
		$bad = $this->upload( 'bad.obj', "v 0 0 0\n", 'model/obj' );
		$this->assertSame( '', Viewer::render( $bad ) );
	}

	public function test_the_box_row_says_what_is_shown_with_the_default_material() {
		$row = $this->row( $this->obj() );

		$this->assertStringContainsString( 'Shown with the default material: house.mtl is not in the media library.', $row );
		$this->assertStringContainsString( 'Convert again', $row );
	}

	public function test_convert_again_needs_the_nonce_and_the_capability() {
		$id                   = $this->obj();
		$_POST['attachment']  = (string) $id;
		$_POST['_ajax_nonce'] = 'wrong';
		$this->assertFalse( ProductPanel::convert_posted() );

		$_POST['_ajax_nonce'] = wp_create_nonce( ProductPanel::CONVERT_ACTION );
		wp_get_current_user()->remove_cap( 'edit_products' );
		if ( is_multisite() ) {
			revoke_super_admin( get_current_user_id() );
		}
		$this->assertFalse( ProductPanel::convert_posted() );
	}

	public function test_convert_again_converts_the_obj_with_a_mtl_added_since() {
		$id = $this->obj();
		$this->assertArrayHasKey( 'perf3d_obj_missing', $this->meta( $id ) );
		$this->mtl( '0 1 0' );
		wp_get_current_user()->add_cap( 'edit_products' );
		$_POST['attachment']  = (string) $id;
		$_POST['_ajax_nonce'] = wp_create_nonce( ProductPanel::CONVERT_ACTION );

		$this->assertTrue( ProductPanel::convert_posted() );
		$this->assertArrayNotHasKey( 'perf3d_obj_missing', $this->meta( $id ) );
		$this->assertEquals( array( 0, 1, 0, 1 ), $this->glb( $id )['json']['materials'][0]['pbrMetallicRoughness']['baseColorFactor'] );
	}

	private function row( int $id ): string {
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'product' ) );
		\Performant\ThreeDViewer\ProductModels::set( $post->ID, array( array( 'id' => $id ) ) );
		ob_start();
		ProductPanel::render( $post );
		return (string) ob_get_clean();
	}
}
