<?php
/**
 * Gallery: model slides among WooCommerce's gallery images (#6).
 *
 * WooCommerce isn't loaded in the unit suite, so these tests run its gallery hooks the way its
 * single-product/product-image.php and product-thumbnails.php templates do.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\Gallery;
use Performant\ThreeDViewer\ProductModels;
use Performant\ThreeDViewer\Viewer;
use WP_UnitTestCase;

/**
 * Covers src/Gallery.php.
 */
class GalleryTest extends WP_UnitTestCase {

	public function tear_down() {
		wp_dequeue_script( Viewer::SCRIPT );
		wp_dequeue_style( Viewer::STYLE );
		parent::tear_down();
	}

	private function image( string $name ): int {
		return self::factory()->attachment->create_object(
			array(
				'file'           => $name . '.jpg',
				'post_title'     => $name,
				'post_mime_type' => 'image/jpeg',
			)
		);
	}

	private function model( string $name ): int {
		return self::factory()->attachment->create_object(
			array(
				'file'           => $name . '.glb',
				'post_title'     => $name,
				'post_mime_type' => 'model/gltf-binary',
			)
		);
	}

	/**
	 * A list of one stored model.
	 *
	 * @param int $id     Model attachment ID.
	 * @param int $poster Poster attachment ID, or 0.
	 * @param int $after  How many images come before it.
	 * @return array[]
	 */
	private function one( int $id, int $poster, int $after ): array {
		return array(
			array(
				'id'     => $id,
				'poster' => $poster,
				'after'  => $after,
			),
		);
	}

	/**
	 * A product (any post will do: ProductModels needs no WooCommerce) with its images and models.
	 *
	 * @param int[]   $images Main image, then gallery.
	 * @param array[] $models Stored models: id, poster, after.
	 */
	private function product( array $images, array $models ): int {
		$product = self::factory()->post->create();
		if ( array() !== $images ) {
			set_post_thumbnail( $product, $images[0] );
			update_post_meta( $product, '_product_image_gallery', implode( ',', array_slice( $images, 1 ) ) );
		}
		ProductModels::set( $product, $models );
		return $product;
	}

	/**
	 * What WooCommerce prints for one gallery image, unfiltered.
	 *
	 * @param int $id Image ID.
	 */
	private function image_html( int $id ): string {
		return sprintf( '<div data-thumb="t%1$d" class="woocommerce-product-gallery__image"><a href="#"><img src="i%1$d.jpg" data-large_image="i%1$d.jpg" /></a></div>', $id );
	}

	/**
	 * Run the gallery as WooCommerce's templates do: the main image (or the placeholder), then the
	 * woocommerce_product_thumbnails action, whose priority-20 callback prints the other images.
	 *
	 * @param int[] $images Main image, then gallery; empty for the placeholder.
	 */
	private function gallery( array $images ): string {
		add_action(
			'woocommerce_product_thumbnails',
			function () use ( $images ) {
				foreach ( array_slice( $images, 1 ) as $id ) {
					echo apply_filters( Gallery::FILTER, $this->image_html( $id ), $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
				}
			},
			20
		);

		ob_start();
		if ( array() === $images ) {
			echo apply_filters( Gallery::FILTER, '<div class="woocommerce-product-gallery__image--placeholder"><img src="placeholder.png" /></div>', 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
		} else {
			echo apply_filters( Gallery::FILTER, $this->image_html( $images[0] ), $images[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
		}
		do_action( 'woocommerce_product_thumbnails' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's action, as its template fires it.
		return (string) ob_get_clean();
	}

	/**
	 * The order of the slides in the output: "image:<id>" for each image HTML found byte for byte,
	 * "model:<id>" for each model slide.
	 *
	 * @param string $html   Gallery output.
	 * @param int[]  $images Image IDs.
	 * @return list<string>
	 */
	private function order( string $html, array $images ): array {
		$found = array();
		foreach ( $images as $id ) {
			$at = strpos( $html, $this->image_html( $id ) );
			$this->assertNotFalse( $at, "image $id's HTML is unchanged" );
			$found[ $at ] = 'image:' . $id;
		}
		preg_match_all( '/<div[^>]*class="woocommerce-product-gallery__image perf3d-slide"[^>]*>.*?data-perf3d-src="[^"]*\/(model-\d)\.glb"/', $html, $slides, PREG_OFFSET_CAPTURE | PREG_SET_ORDER );
		foreach ( $slides as $slide ) {
			$found[ $slide[0][1] ] = 'model:' . $slide[1][0];
		}
		ksort( $found );
		return array_values( $found );
	}

	public function test_slides_follow_product_models_order_and_the_images_pass_through_unchanged() {
		$images  = array( $this->image( 'a' ), $this->image( 'b' ), $this->image( 'c' ) );
		$models  = array(
			array(
				'id'     => $this->model( 'model-1' ),
				'poster' => 0,
				'after'  => 5,
			),
			array(
				'id'     => $this->model( 'model-2' ),
				'poster' => 0,
				'after'  => 0,
			),
			array(
				'id'     => $this->model( 'model-3' ),
				'poster' => 0,
				'after'  => 1,
			),
		);
		$product = $this->product( $images, $models );
		Gallery::for_product( $product );

		$expected = array_map(
			static fn ( $slide ) => 'image' === $slide['type'] ? 'image:' . $slide['id'] : 'model:' . get_the_title( $slide['id'] ),
			ProductModels::slides( $images, ProductModels::get( $product ) )
		);
		$this->assertSame(
			array( 'model:model-2', 'image:' . $images[0], 'model:model-3', 'image:' . $images[1], 'image:' . $images[2], 'model:model-1' ),
			$expected
		);
		$this->assertSame( $expected, $this->order( $this->gallery( $images ), $images ) );
	}

	public function test_a_model_slide_has_the_gallery_class_thumb_and_lightbox_attributes() {
		$poster = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$images = array( $this->image( 'a' ) );
		Gallery::for_product( $this->product( $images, $this->one( $this->model( 'model-1' ), $poster, 1 ) ) );

		$html = $this->gallery( $images );

		$full  = wp_get_attachment_image_src( $poster, 'full' );
		$thumb = wp_get_attachment_image_src( $poster, 'woocommerce_gallery_thumbnail' );
		$this->assertMatchesRegularExpression( '/<div data-thumb="' . preg_quote( esc_url( $thumb[0] ), '/' ) . '" data-thumb-alt="model-1" class="woocommerce-product-gallery__image perf3d-slide"/', $html );
		$this->assertMatchesRegularExpression( '/<img[^>]*class="perf3d-viewer__poster"/', $html );
		$this->assertMatchesRegularExpression( '/<img[^>]*data-large_image="' . preg_quote( esc_url( $full[0] ), '/' ) . '"/', $html );
		$this->assertMatchesRegularExpression( '/<img[^>]*data-src="' . preg_quote( esc_url( $full[0] ), '/' ) . '"/', $html );
		$this->assertMatchesRegularExpression( '/<img[^>]*data-large_image_width="' . $full[1] . '"/', $html );
		$this->assertMatchesRegularExpression( '/<img[^>]*data-large_image_height="' . $full[2] . '"/', $html );
		$this->assertStringContainsString( 'View in 3D', $html );
		$this->assertTrue( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
	}

	public function test_a_model_slide_carries_the_words_of_full_screens_previous_and_next() {
		$images = array( $this->image( 'a' ) );
		Gallery::for_product( $this->product( $images, $this->one( $this->model( 'model-1' ), 0, 1 ) ) );

		$html = $this->gallery( $images );

		$this->assertMatchesRegularExpression( '/<div[^>]*perf3d-slide"[^>]*data-perf3d-previous="Previous" data-perf3d-next="Next"/', $html );
	}

	public function test_without_a_poster_the_slide_uses_the_bundled_placeholder_for_thumb_and_lightbox() {
		$images = array( $this->image( 'a' ) );
		Gallery::for_product( $this->product( $images, $this->one( $this->model( 'model-1' ), 0, 0 ) ) );

		$html = $this->gallery( $images );

		$svg = esc_url( plugins_url( 'assets/img/model-placeholder.svg', PERF3D_FILE ) );
		$this->assertStringContainsString( 'data-thumb="' . $svg . '"', $html );
		$this->assertMatchesRegularExpression( '/<img[^>]*data-large_image="' . preg_quote( $svg, '/' ) . '"/', $html );
		$this->assertFileExists( dirname( PERF3D_FILE ) . '/assets/img/model-placeholder.svg' );
	}

	public function test_without_images_the_models_follow_the_placeholder() {
		Gallery::for_product( $this->product( array(), $this->one( $this->model( 'model-1' ), 0, 0 ) ) );

		$html = $this->gallery( array() );

		$placeholder = strpos( $html, 'placeholder.png' );
		$slide       = strpos( $html, 'perf3d-slide' );
		$this->assertNotFalse( $placeholder );
		$this->assertNotFalse( $slide );
		$this->assertGreaterThan( $placeholder, $slide );
		$this->assertSame( 1, substr_count( $html, 'perf3d-slide' ) );
	}

	public function test_a_product_without_models_adds_no_hook_and_no_asset() {
		Gallery::for_product( $this->product( array( $this->image( 'a' ) ), array() ) );
		Gallery::register();

		$this->assertFalse( has_filter( Gallery::FILTER ) );
		$this->assertFalse( has_action( 'woocommerce_product_thumbnails' ) );
		$this->assertFalse( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
	}

	public function test_a_model_the_viewer_cannot_show_gets_no_slide() {
		$images = array( $this->image( 'a' ) );
		$stl    = self::factory()->attachment->create_object(
			array(
				'file'           => 'part.stl',
				'post_mime_type' => 'model/stl',
			)
		);
		Gallery::for_product( $this->product( $images, $this->one( $stl, 0, 0 ) ) );

		$html = $this->gallery( $images );

		$this->assertSame( $this->image_html( $images[0] ), $html );
	}

	public function test_a_models_background_styles_its_slide_viewer() {
		$images        = array( $this->image( 'a' ) );
		$list          = $this->one( $this->model( 'model-1' ), 0, 1 );
		$list[0]['bg'] = '#fff';
		Gallery::for_product( $this->product( $images, $list ) );

		$this->assertStringContainsString( 'style="background-color:#ffffff"', $this->gallery( $images ) );
	}

	public function test_a_models_size_leaves_its_slide_unchanged() {
		$images = array( $this->image( 'a' ) );
		Gallery::for_product( $this->product( $images, $this->one( $this->model( 'model-1' ), 0, 1 ) ) );
		$plain = $this->gallery( $images );

		$list              = $this->one( $this->model( 'model-1' ), 0, 1 );
		$list[0]['height'] = 500;
		Gallery::for_product( $this->product( $images, $list ) );

		$this->assertSame( $plain, $this->gallery( $images ) );
	}
}
