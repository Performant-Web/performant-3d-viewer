<?php
/**
 * Uploads: the formats are allowed for users who can edit products, and checked by content.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use WP_UnitTestCase;

/**
 * Covers src/Uploads.php.
 */
class UploadsTest extends WP_UnitTestCase {

	/**
	 * Temporary files made by the test.
	 *
	 * @var string[]
	 */
	private array $files = array();

	public function set_up() {
		parent::set_up();
		$user = self::factory()->user->create_and_get( array( 'role' => 'author' ) );
		$user->add_cap( 'edit_products' );
		wp_set_current_user( $user->ID );
	}

	public function tear_down() {
		foreach ( $this->files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
		parent::tear_down();
	}

	public function test_valid_files_pass_with_their_mime_types() {
		$cases = array(
			'model.glb'   => array( self::glb(), 'glb', 'model/gltf-binary' ),
			'model.gltf'  => array( self::gltf(), 'gltf', 'model/gltf+json' ),
			'binary.stl'  => array( self::binary_stl( 2 ), 'stl', 'model/stl' ),
			'ascii.stl'   => array( self::ascii_stl(), 'stl', 'model/stl' ),
			'GLB-up.GLB'  => array( self::glb(), 'glb', 'model/gltf-binary' ),
			'images.gltf' => array( self::gltf( array( 'images' => array( array( 'uri' => 'data:image/png;base64,AAAA' ) ) ) ), 'gltf', 'model/gltf+json' ),
		);
		foreach ( $cases as $name => list( $bytes, $ext, $type ) ) {
			$result = $this->check( $bytes, $name );
			$this->assertSame( $ext, $result['ext'], $name );
			$this->assertSame( $type, $result['type'], $name );
		}
	}

	public function test_mismatched_content_is_refused() {
		$gltf_external = self::gltf(
			array(
				'buffers' => array(
					array(
						'uri'        => 'model.bin',
						'byteLength' => 4,
					),
				),
			)
		);
		$glb_wrong_len = substr_replace( self::glb(), pack( 'V', 999 ), 8, 4 );
		$cases         = array(
			'png.glb'           => self::png(),
			'bad-length.glb'    => $glb_wrong_len,
			'external.gltf'     => $gltf_external,
			'notes.stl'         => "Just some notes, not a model.\n",
			'version-one.gltf'  => self::gltf( array( 'asset' => array( 'version' => '1.0' ) ) ),
			'array.gltf'        => '[1, 2]',
			'external-img.gltf' => self::gltf( array( 'images' => array( array( 'uri' => 'texture.png' ) ) ) ),
		);
		foreach ( $cases as $name => $bytes ) {
			$result = $this->check( $bytes, $name );
			$this->assertFalse( $result['ext'], $name );
			$this->assertFalse( $result['type'], $name );
		}
	}

	public function test_a_gltf_with_external_files_gets_its_own_message() {
		$path   = $this->temp_file( self::gltf( array( 'buffers' => array( array( 'uri' => 'model.bin' ) ) ) ) );
		$result = $this->prefilter( $this->upload( $path, 'model.gltf' ) );
		$this->assertStringContainsString( 'Export the model as GLB', $result['error'] );
	}

	public function test_a_gltf_over_ten_megabytes_gets_its_own_message() {
		$json   = self::gltf();
		$bytes  = substr( $json, 0, -1 ) . ',"extras":"' . str_repeat( 'a', 10 * MB_IN_BYTES ) . '"}';
		$path   = $this->temp_file( $bytes );
		$result = $this->prefilter( $this->upload( $path, 'big.gltf' ) );
		$this->assertStringContainsString( 'Export the model as GLB', $result['error'] );
		$this->assertFalse( $this->check( $bytes, 'big.gltf' )['ext'] );
	}

	public function test_a_self_contained_gltf_and_other_files_pass_the_prefilter_unchanged() {
		$files = array(
			'model.gltf' => self::gltf(),
			'model.glb'  => self::glb(),
			'photo.png'  => self::png(),
		);
		foreach ( $files as $name => $bytes ) {
			$upload = $this->upload( $this->temp_file( $bytes ), $name );
			$this->assertSame( $upload, $this->prefilter( $upload ), $name );
		}
	}

	public function test_users_without_the_capability_get_nothing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$mimes = get_allowed_mime_types();
		foreach ( array( 'glb', 'gltf', 'stl' ) as $ext ) {
			$this->assertArrayNotHasKey( $ext, $mimes );
		}
		$this->assertFalse( $this->check( self::glb(), 'model.glb' )['ext'] );
		$this->assertFalse( $this->check( self::binary_stl( 1 ), 'model.stl' )['type'] );

		$path   = $this->temp_file( self::gltf( array( 'buffers' => array( array( 'uri' => 'model.bin' ) ) ) ) );
		$upload = $this->upload( $path, 'model.gltf' );
		$this->assertSame( $upload, $this->prefilter( $upload ) );
	}

	public function test_the_capability_is_filterable() {
		add_filter( 'perf3d_upload_capability', static fn() => 'manage_options' );
		$this->assertArrayNotHasKey( 'glb', get_allowed_mime_types() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertArrayHasKey( 'glb', get_allowed_mime_types() );
	}

	public function test_without_woocommerce_editors_may_upload_and_subscribers_may_not() {
		// The shortcode works on any site (#51): without WooCommerce, nobody has edit_products.
		$this->assertFalse( class_exists( 'WooCommerce', false ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertArrayHasKey( 'glb', get_allowed_mime_types() );
		$this->assertSame( 'glb', $this->check( self::glb(), 'model.glb' )['ext'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertArrayNotHasKey( 'glb', get_allowed_mime_types() );
		$this->assertFalse( $this->check( self::glb(), 'model.glb' )['ext'] );
	}

	public function test_without_woocommerce_uploading_files_alone_is_not_enough() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$user->add_cap( 'upload_files' );
		$this->assertArrayNotHasKey( 'glb', get_allowed_mime_types( $user ) );

		$user->add_cap( 'edit_posts' );
		$this->assertArrayHasKey( 'glb', get_allowed_mime_types( $user ) );
	}

	public function test_without_woocommerce_the_filter_still_decides() {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		add_filter( 'perf3d_upload_capability', static fn() => 'manage_options' );

		$this->assertArrayNotHasKey( 'glb', get_allowed_mime_types( $editor ) );
		$this->assertArrayHasKey( 'glb', get_allowed_mime_types( $admin ) );
	}

	public function test_upload_mimes_respects_the_user_argument() {
		$without = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->assertArrayHasKey( 'stl', get_allowed_mime_types() );
		$this->assertArrayNotHasKey( 'stl', get_allowed_mime_types( $without ) );
	}

	public function test_other_file_types_are_unchanged_by_the_plugin() {
		$files = array(
			'photo.png'   => self::png(),
			'doc.pdf'     => "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n",
			'png-as.jpg'  => self::png(),
			'notes.txt'   => "Plain text.\n",
			'archive.zip' => "PK\x05\x06" . str_repeat( "\0", 18 ),
		);
		if ( function_exists( 'imagecreatetruecolor' ) ) {
			ob_start();
			imagejpeg( imagecreatetruecolor( 2, 2 ) );
			$files['photo.jpg'] = (string) ob_get_clean();
		}

		$with = array();
		foreach ( $files as $name => $bytes ) {
			$with[ $name ] = $this->check( $bytes, $name );
		}
		remove_all_filters( 'upload_mimes' );
		remove_all_filters( 'wp_check_filetype_and_ext' );
		foreach ( $files as $name => $bytes ) {
			$this->assertSame( $this->check( $bytes, $name ), $with[ $name ], $name );
		}
		if ( isset( $with['photo.jpg'] ) ) {
			$this->assertSame( 'image/jpeg', $with['photo.jpg']['type'] );
		}
		$this->assertSame( 'application/pdf', $with['doc.pdf']['type'] );
	}

	public function test_obj_files_pass_with_model_obj() {
		$cases = array(
			'minimal.obj' => "v 0 0 0\nv 1 0 0\nv 0 1 0\nf 1 2 3\n",
			'smooth.obj'  => "v 0 0 0\nvn 0 0 1\nvt 0 0\nvp 0.5\ns 1\nf 1/1/1 2/1/1 3/1/1\nl 1 2\np 3\n",
			'blender.obj' => "# Blender v3.6\n# www.blender.org\nmtllib cube.mtl\no Cube\nv 1 1 1\nv -1 1 1\nv 1 -1 1\ng default\nusemtl Material\ns off\nf 1 2 3\n",
			'crlf.obj'    => "v 0 0 0\r\nf 1 1 1\r\n",
			'blank.obj'   => "\n\nv 0 0 0\n\n",
		);
		foreach ( $cases as $name => $bytes ) {
			$result = $this->check( $bytes, $name );
			$this->assertSame( 'obj', $result['ext'], $name );
			$this->assertSame( 'model/obj', $result['type'], $name );
		}
	}

	public function test_obj_files_that_are_not_obj_are_refused() {
		$cases = array(
			'png.obj'       => self::png(),
			'nul.obj'       => "v 0 0 0\n\0\0\0",
			'prose.obj'     => "v 0 0 0\nThis is a note about the model.\n",
			'no-vertex.obj' => "f 1 2 3\n",
			'empty.obj'     => '',
		);
		foreach ( $cases as $name => $bytes ) {
			$result = $this->check( $bytes, $name );
			$this->assertFalse( $result['ext'], $name );
			$this->assertFalse( $result['type'], $name );
		}
	}

	public function test_an_obj_line_cut_at_the_64_kb_edge_is_not_judged() {
		// 8191 vertex lines are 65528 bytes, so the first 64 KB ends in the middle of 'Note: lo'.
		$cut = str_repeat( "v 1 1 1\n", 8191 ) . 'Note: lo' . str_repeat( 'x', 100 ) . "\n";
		$this->assertSame( 'obj', $this->check( $cut, 'cut.obj' )['ext'] );

		$whole = "v 0 0 0\nNote: a whole line\n" . str_repeat( "v 1 1 1\n", 9000 );
		$this->assertFalse( $this->check( $whole, 'whole.obj' )['ext'] );
	}

	public function test_mtl_files_pass_with_model_mtl() {
		$bytes  = "# Material library\nnewmtl Material\nKd 0.8 0.8 0.8\nmap_Kd texture.png\n";
		$result = $this->check( $bytes, 'cube.mtl' );
		$this->assertSame( 'mtl', $result['ext'] );
		$this->assertSame( 'model/mtl', $result['type'] );
	}

	public function test_mtl_files_without_a_material_are_refused() {
		$cases = array(
			'prose.mtl'  => "Colours for the chair, see the design notes.\n",
			'binary.mtl' => self::png(),
			'empty.mtl'  => '',
		);
		foreach ( $cases as $name => $bytes ) {
			$result = $this->check( $bytes, $name );
			$this->assertFalse( $result['ext'], $name );
			$this->assertFalse( $result['type'], $name );
		}
	}

	public function test_subscribers_get_no_obj_or_mtl_types() {
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->assertArrayNotHasKey( 'obj', get_allowed_mime_types( $subscriber ) );
		$this->assertArrayNotHasKey( 'mtl', get_allowed_mime_types( $subscriber ) );
		$this->assertArrayHasKey( 'obj', get_allowed_mime_types() );
		$this->assertArrayHasKey( 'mtl', get_allowed_mime_types() );
	}

	/**
	 * Run an upload through core's prefilter hook.
	 *
	 * @param array<string, mixed> $upload A $_FILES-style entry.
	 * @return array<string, mixed>
	 */
	private function prefilter( $upload ) {
		return apply_filters( 'wp_handle_upload_prefilter', $upload ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook, under test.
	}

	/**
	 * Run core's check on bytes saved under a temporary path.
	 *
	 * @param string $bytes    File content.
	 * @param string $filename Name as uploaded.
	 * @return array<string, mixed>
	 */
	private function check( $bytes, $filename ) {
		return wp_check_filetype_and_ext( $this->temp_file( $bytes ), $filename );
	}

	/**
	 * Save bytes to a temporary file, removed in tear_down.
	 *
	 * @param string $bytes File content.
	 * @return string The path.
	 */
	private function temp_file( $bytes ) {
		$path = wp_tempnam( 'perf3d-upload' );
		file_put_contents( $path, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->files[] = $path;
		return $path;
	}

	/**
	 * A $_FILES-style entry.
	 *
	 * @param string $path Temporary path.
	 * @param string $name Name as uploaded.
	 * @return array<string, mixed>
	 */
	private function upload( $path, $name ) {
		return array(
			'name'     => $name,
			'type'     => 'application/octet-stream',
			'tmp_name' => $path,
			'error'    => 0,
			'size'     => filesize( $path ),
		);
	}

	/**
	 * A minimal valid GLB: header plus one JSON chunk.
	 *
	 * @return string
	 */
	private static function glb() {
		$json = str_pad( '{"asset":{"version":"2.0"}}', 28, ' ' );
		$body = pack( 'V', strlen( $json ) ) . 'JSON' . $json;
		return 'glTF' . pack( 'VV', 2, 12 + strlen( $body ) ) . $body;
	}

	/**
	 * A glTF document, with $extra merged in.
	 *
	 * @param array<string, mixed> $extra Top-level properties to add or replace.
	 * @return string
	 */
	private static function gltf( $extra = array() ) {
		$doc = array_merge(
			array(
				'asset'   => array( 'version' => '2.0' ),
				'buffers' => array(
					array(
						'uri'        => 'data:application/octet-stream;base64,AAAAAA==',
						'byteLength' => 4,
					),
				),
			),
			$extra
		);
		return (string) wp_json_encode( $doc );
	}

	/**
	 * A binary STL with $triangles zeroed triangles.
	 *
	 * @param int $triangles Triangle count.
	 * @return string
	 */
	private static function binary_stl( $triangles ) {
		return str_pad( 'binary stl', 80, "\0" ) . pack( 'V', $triangles ) . str_repeat( "\0", 50 * $triangles );
	}

	/**
	 * A one-facet ASCII STL.
	 *
	 * @return string
	 */
	private static function ascii_stl() {
		return "solid cube\n facet normal 0 0 1\n  outer loop\n   vertex 0 0 0\n   vertex 1 0 0\n   vertex 0 1 0\n  endloop\n endfacet\nendsolid cube\n";
	}

	/**
	 * A 1×1 PNG.
	 *
	 * @return string
	 */
	private static function png() {
		return (string) base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- A test image.
	}
}
