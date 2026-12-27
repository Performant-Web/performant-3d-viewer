<?php
/**
 * A product's models, posters and gallery positions (issue #3).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\ProductModels;
use WP_UnitTestCase;

/**
 * Covers ProductModels.
 */
class ProductModelsTest extends WP_UnitTestCase {

	/**
	 * The product (a plain post: the class must work without WooCommerce).
	 *
	 * @var int
	 */
	private int $product;

	public function set_up() {
		parent::set_up();
		$this->product = self::factory()->post->create( array( 'post_type' => 'product' ) );
	}

	private function attachment( string $file, string $mime ): int {
		return self::factory()->attachment->create(
			array(
				'file'           => $file,
				'post_mime_type' => $mime,
				'post_parent'    => $this->product,
			)
		);
	}

	private function model( string $ext = 'glb', string $mime = 'model/gltf-binary' ): int {
		return $this->attachment( 'model-' . wp_generate_password( 6, false ) . '.' . $ext, $mime );
	}

	private function image(): int {
		return $this->attachment( 'image-' . wp_generate_password( 6, false ) . '.jpg', 'image/jpeg' );
	}

	public function test_an_mtl_companion_is_not_a_model() {
		$mtl = $this->attachment( 'cube-' . wp_generate_password( 6, false ) . '.mtl', 'model/mtl' );
		update_post_meta(
			$this->product,
			ProductModels::META_KEY,
			array(
				array(
					'id'     => $mtl,
					'poster' => 0,
					'after'  => 0,
				),
			)
		);

		$this->assertSame( array(), ProductModels::get( $this->product ) );
	}

	public function test_set_then_get_round_trips_a_valid_list() {
		$models = array(
			array(
				'id'     => $this->model(),
				'poster' => $this->image(),
				'after'  => 0,
			),
			array(
				'id'     => $this->model( 'gltf', 'model/gltf+json' ),
				'poster' => 0,
				'after'  => 2,
			),
			array(
				'id'     => $this->model( 'stl', 'model/stl' ),
				'poster' => 0,
				'after'  => 2,
			),
		);

		$this->assertSame( $models, ProductModels::set( $this->product, $models ) );
		$this->assertSame( $models, ProductModels::get( $this->product ) );
		$this->assertTrue( ProductModels::has( $this->product ) );
	}

	public function test_strings_become_integers_and_after_is_never_negative() {
		$model  = $this->model();
		$poster = $this->image();

		$saved = ProductModels::set(
			$this->product,
			array(
				array(
					'id'     => (string) $model,
					'poster' => (string) $poster,
					'after'  => '-3',
				),
			)
		);

		$expected = array(
			array(
				'id'     => $model,
				'poster' => $poster,
				'after'  => 0,
			),
		);
		$this->assertSame( $expected, $saved );
		$this->assertSame( $expected, get_post_meta( $this->product, ProductModels::META_KEY, true ) );
	}

	public function test_non_model_missing_and_malformed_entries_are_dropped() {
		$model = $this->model();

		$saved = ProductModels::set(
			$this->product,
			array(
				array( 'id' => $this->image() ),
				array( 'id' => $this->attachment( 'doc.pdf', 'application/pdf' ) ),
				array( 'id' => PHP_INT_MAX ),
				array( 'id' => $this->product ),
				array( 'id' => 'abc' ),
				'not an entry',
				array( 'id' => $model ),
			)
		);

		$this->assertSame(
			array(
				array(
					'id'     => $model,
					'poster' => 0,
					'after'  => 0,
				),
			),
			$saved
		);
	}

	public function test_an_eleventh_entry_is_dropped() {
		$models = array();
		for ( $i = 0; $i < 11; $i++ ) {
			$models[] = array( 'id' => $this->model() );
		}

		$saved = ProductModels::set( $this->product, $models );

		$this->assertCount( 10, $saved );
		$this->assertSame( array_slice( array_column( $models, 'id' ), 0, 10 ), array_column( $saved, 'id' ) );
	}

	public function test_the_maximum_is_filterable() {
		add_filter(
			'perf3d_max_models',
			static function () {
				return 2;
			}
		);

		$saved = ProductModels::set(
			$this->product,
			array( array( 'id' => $this->model() ), array( 'id' => $this->model() ), array( 'id' => $this->model() ) )
		);

		$this->assertCount( 2, $saved );
	}

	public function test_a_non_image_poster_becomes_zero() {
		$saved = ProductModels::set(
			$this->product,
			array(
				array(
					'id'     => $this->model(),
					'poster' => $this->model(),
				),
				array(
					'id'     => $this->model(),
					'poster' => PHP_INT_MAX,
				),
			)
		);

		$this->assertSame( array( 0, 0 ), array_column( $saved, 'poster' ) );
	}

	public function test_an_empty_list_removes_the_meta() {
		ProductModels::set( $this->product, array( array( 'id' => $this->model() ) ) );
		$this->assertTrue( metadata_exists( 'post', $this->product, ProductModels::META_KEY ) );

		$this->assertSame( array(), ProductModels::set( $this->product, array() ) );

		$this->assertFalse( metadata_exists( 'post', $this->product, ProductModels::META_KEY ) );
		$this->assertFalse( ProductModels::has( $this->product ) );
		$this->assertSame( array(), ProductModels::get( $this->product ) );
	}

	public function test_a_product_id_below_one_saves_nothing() {
		$this->assertSame( array(), ProductModels::set( 0, array( array( 'id' => $this->model() ) ) ) );
		$this->assertSame( array(), ProductModels::set( -1, array() ) );
	}

	public function test_a_list_with_only_invalid_entries_removes_the_meta() {
		ProductModels::set( $this->product, array( array( 'id' => $this->model() ) ) );

		$this->assertSame( array(), ProductModels::set( $this->product, array( array( 'id' => $this->image() ) ) ) );
		$this->assertFalse( metadata_exists( 'post', $this->product, ProductModels::META_KEY ) );
	}

	public function test_get_leaves_out_a_deleted_attachment_without_writing() {
		$kept    = $this->model();
		$deleted = $this->model();
		ProductModels::set( $this->product, array( array( 'id' => $deleted ), array( 'id' => $kept ) ) );
		$stored = get_post_meta( $this->product, ProductModels::META_KEY, true );

		wp_delete_attachment( $deleted, true );

		$this->assertSame( array( $kept ), array_column( ProductModels::get( $this->product ), 'id' ) );
		$this->assertSame( $stored, get_post_meta( $this->product, ProductModels::META_KEY, true ) );
	}

	public function test_get_ignores_meta_that_is_not_a_list() {
		update_post_meta( $this->product, ProductModels::META_KEY, 'junk' );

		$this->assertSame( array(), ProductModels::get( $this->product ) );
		$this->assertFalse( ProductModels::has( $this->product ) );
	}

	public function test_has_adds_no_query_when_the_meta_cache_is_primed() {
		global $wpdb;
		ProductModels::set( $this->product, array( array( 'id' => $this->model() ) ) );
		$without = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_meta_cache( 'post', array( $this->product, $without ) );

		$before = $wpdb->num_queries;
		$this->assertTrue( ProductModels::has( $this->product ) );
		$this->assertFalse( ProductModels::has( $without ) );

		$this->assertSame( $before, $wpdb->num_queries );
	}

	/**
	 * A model entry for slides().
	 *
	 * @param int $id    Model attachment ID.
	 * @param int $after Images before it.
	 * @return array{id: int, poster: int, after: int}
	 */
	private static function entry( int $id, int $after ): array {
		return array(
			'id'     => $id,
			'poster' => $id + 100,
			'after'  => $after,
		);
	}

	/**
	 * Slides as compact strings, e.g. 'i12' and 'm34/134'.
	 *
	 * @param array<int, array<string, mixed>> $slides The slides.
	 * @return string[]
	 */
	private static function compact( array $slides ): array {
		return array_map(
			static function ( $slide ) {
				return 'image' === $slide['type'] ? 'i' . $slide['id'] : 'm' . $slide['id'] . '/' . $slide['poster'];
			},
			$slides
		);
	}

	public function test_slides_after_zero_comes_first() {
		$this->assertSame(
			array( 'm1/101', 'i12', 'i11', 'i13' ),
			self::compact( ProductModels::slides( array( 12, 11, 13 ), array( self::entry( 1, 0 ) ) ) )
		);
	}

	public function test_slides_a_middle_value() {
		$this->assertSame(
			array( 'i12', 'i11', 'm1/101', 'i13' ),
			self::compact( ProductModels::slides( array( 12, 11, 13 ), array( self::entry( 1, 2 ) ) ) )
		);
	}

	public function test_slides_a_value_past_the_end_comes_last() {
		$this->assertSame(
			array( 'i12', 'i11', 'i13', 'm2/102', 'm1/101' ),
			self::compact( ProductModels::slides( array( 12, 11, 13 ), array( self::entry( 2, 3 ), self::entry( 1, 99 ) ) ) )
		);
	}

	public function test_slides_models_with_the_same_after_keep_their_list_order() {
		$this->assertSame(
			array( 'i12', 'm3/103', 'm1/101', 'i11', 'm2/102' ),
			self::compact(
				ProductModels::slides(
					array( 12, 11 ),
					array( self::entry( 3, 1 ), self::entry( 2, 5 ), self::entry( 1, 1 ) )
				)
			)
		);
	}

	public function test_slides_a_product_with_no_images() {
		$this->assertSame(
			array( 'm2/102', 'm1/101' ),
			self::compact( ProductModels::slides( array(), array( self::entry( 2, 4 ), self::entry( 1, 0 ) ) ) )
		);
	}

	public function test_slides_without_models_are_the_images_in_order() {
		$this->assertSame(
			array(
				array(
					'type' => 'image',
					'id'   => 12,
				),
				array(
					'type' => 'image',
					'id'   => 11,
				),
			),
			ProductModels::slides( array( 12, 11 ), array() )
		);
	}

	public function test_valid_appearance_keys_are_kept_and_invalid_ones_dropped() {
		$id    = $this->model();
		$saved = ProductModels::set(
			$this->product,
			array(
				array(
					'id'       => $id,
					'poster'   => 0,
					'after'    => 0,
					'bg'       => '#ABC',
					'exposure' => '9',
					'shadow'   => '1.5',
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'id'     => $id,
					'poster' => 0,
					'after'  => 0,
					'bg'     => '#abc',
					'shadow' => 1.5,
				),
			),
			$saved
		);
		$this->assertSame( $saved, ProductModels::get( $this->product ) );
	}

	public function test_an_unticked_screenshot_is_stored_as_false_and_a_ticked_one_stores_nothing() {
		$off = $this->model();
		$on  = $this->model();
		ProductModels::set(
			$this->product,
			array(
				array(
					'id'         => $off,
					'screenshot' => '0',
				),
				array(
					'id'         => $on,
					'screenshot' => '1',
				),
			)
		);

		$saved = ProductModels::get( $this->product );
		$this->assertFalse( $saved[0]['screenshot'] );
		$this->assertArrayNotHasKey( 'screenshot', $saved[1] );
		$this->assertFalse( ProductModels::shows_screenshot( $saved[0] ) );
		$this->assertTrue( ProductModels::shows_screenshot( $saved[1] ) );
	}

	public function test_an_entry_without_appearance_keys_keeps_exactly_the_v0_1_shape() {
		$id = $this->model();
		ProductModels::set(
			$this->product,
			array(
				array(
					'id'       => $id,
					'poster'   => 0,
					'after'    => 2,
					'exposure' => 1,
					'shadow'   => 0,
					'bg'       => 'transparent',
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'id'     => $id,
					'poster' => 0,
					'after'  => 2,
				),
			),
			ProductModels::get( $this->product )
		);
	}
}
