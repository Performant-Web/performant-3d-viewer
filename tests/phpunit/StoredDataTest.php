<?php
/**
 * Stored data: what v0.1 saved must read back the same after any update (SPEC §3 P6, issue #80).
 *
 * The keys and shapes are literals here on purpose, never the class constants: a refactor that
 * renames a key or changes a shape on both the writing and the reading side must fail this test.
 *
 * When a later change needs a new shape, it adds a reader for the old one and a new case here.
 * It never edits case 1 (the _perf3d_models list) or case 3 (the perf3d_glb metadata key).
 * Changing a stored shape itself is a data migration, and needs a human decision first.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\ProductModels;
use Performant\ThreeDViewer\Viewer;
use ReflectionClassConstant;
use WP_UnitTestCase;

/**
 * Pins the _perf3d_models post meta and the perf3d_glb attachment metadata.
 */
class StoredDataTest extends WP_UnitTestCase {

	/**
	 * The product (a plain post: the reading code works without WooCommerce).
	 *
	 * @var int
	 */
	private int $product;

	/**
	 * Files made by the test, deleted in tear_down.
	 *
	 * @var string[]
	 */
	private array $files = array();

	public function set_up() {
		parent::set_up();
		$this->product = self::factory()->post->create( array( 'post_type' => 'product' ) );
	}

	public function tear_down() {
		foreach ( $this->files as $file ) {
			wp_delete_file( $file );
		}
		parent::tear_down();
	}

	/**
	 * Case 1: the list as v0.1 writes it reads back unchanged, in order, and places the slides.
	 */
	public function test_models_stored_by_v0_1_read_back_the_same() {
		$glb    = $this->attachment( 'glb', 'model/gltf-binary' );
		$gltf   = $this->attachment( 'gltf', 'model/gltf+json' );
		$image  = $this->attachment( 'jpg', 'image/jpeg' );
		$image2 = $this->attachment( 'jpg', 'image/jpeg' );
		$stored = array(
			array(
				'id'     => $glb,
				'poster' => $image,
				'after'  => 1,
			),
			array(
				'id'     => $gltf,
				'poster' => 0,
				'after'  => 99,
			),
		);
		update_post_meta( $this->product, '_perf3d_models', $stored );

		$models = ProductModels::get( $this->product );

		$this->assertSame( $stored, $models );
		$this->assertTrue( ProductModels::has( $this->product ) );
		$this->assertSame(
			array( 'image:' . $image, 'model:' . $glb, 'image:' . $image2, 'model:' . $gltf ),
			array_map(
				static fn( $slide ) => $slide['type'] . ':' . $slide['id'],
				ProductModels::slides( array( $image, $image2 ), $models )
			)
		);
	}

	/**
	 * Case 2: the same list with numeric strings, as form round-trips may leave it, reads as integers.
	 */
	public function test_models_stored_as_numeric_strings_read_as_integers() {
		$glb   = $this->attachment( 'glb', 'model/gltf-binary' );
		$gltf  = $this->attachment( 'gltf', 'model/gltf+json' );
		$image = $this->attachment( 'jpg', 'image/jpeg' );
		update_post_meta(
			$this->product,
			'_perf3d_models',
			array(
				array(
					'id'     => (string) $glb,
					'poster' => (string) $image,
					'after'  => '1',
				),
				array(
					'id'     => (string) $gltf,
					'poster' => '0',
					'after'  => '99',
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'id'     => $glb,
					'poster' => $image,
					'after'  => 1,
				),
				array(
					'id'     => $gltf,
					'poster' => 0,
					'after'  => 99,
				),
			),
			ProductModels::get( $this->product )
		);
	}

	/**
	 * Case 3: an STL whose metadata names a GLB beside it shows that GLB.
	 */
	public function test_an_stl_shows_the_glb_named_in_its_metadata() {
		$supported = ( new ReflectionClassConstant( Viewer::class, 'SUPPORTED' ) )->getValue();
		if ( ! is_array( $supported ) || ! in_array( 'stl', $supported, true ) ) {
			$this->markTestSkipped( 'The viewer does not show STL yet (issue #26 adds it).' );
		}

		$name    = 'perf3d-stored-' . wp_generate_password( 6, false, false ) . '.stl';
		$stl     = $this->attachment( 'stl', 'model/stl', $name );
		$uploads = wp_get_upload_dir();
		$glb     = path_join( $uploads['basedir'], $name . '.glb' );
		copy( DIR_TESTDATA . '/images/canola.jpg', $glb ); // Any bytes: the viewer only links to the file.
		$this->files[] = $glb;
		update_post_meta( $stl, '_wp_attachment_metadata', array( 'perf3d_glb' => $name . '.glb' ) );

		$html = Viewer::render( $stl );

		$this->assertStringContainsString(
			'data-perf3d-src="' . esc_url( $uploads['baseurl'] . '/' . $name . '.glb' ) . '"',
			$html
		);
	}

	/**
	 * An attachment of the product, with a file name relative to the uploads folder.
	 *
	 * @param string $ext  File extension.
	 * @param string $mime MIME type.
	 * @param string $file File name; a random one by default.
	 */
	private function attachment( string $ext, string $mime, string $file = '' ): int {
		return self::factory()->attachment->create(
			array(
				'file'           => '' !== $file ? $file : 'stored-' . wp_generate_password( 6, false, false ) . '.' . $ext,
				'post_mime_type' => $mime,
				'post_parent'    => $this->product,
			)
		);
	}

	/**
	 * An entry with the F8 keys reads back with them.
	 */
	public function test_an_entry_with_appearance_keys_reads_back_with_them() {
		$glb    = $this->attachment( 'glb', 'model/gltf-binary' );
		$stored = array(
			array(
				'id'       => $glb,
				'poster'   => 0,
				'after'    => 0,
				'bg'       => '#ffffff',
				'exposure' => 1.5,
				'shadow'   => 1.0,
			),
		);
		update_post_meta( $this->product, '_perf3d_models', $stored );

		$this->assertSame( $stored, ProductModels::get( $this->product ) );
	}
}
