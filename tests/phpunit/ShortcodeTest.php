<?php
/**
 * The shortcode without an id on a single product page: that product's models (#67).
 *
 * WooCommerce isn't loaded in the unit suite, so these tests register a bare `product` post type.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\ProductModels;
use Performant\ThreeDViewer\Viewer;
use WP_UnitTestCase;

/**
 * Covers src/Shortcode.php.
 */
class ShortcodeTest extends WP_UnitTestCase {

	/**
	 * Whether this test registered the product post type, so tear_down leaves WooCommerce's alone.
	 *
	 * @var bool
	 */
	private bool $registered = false;

	public function set_up() {
		parent::set_up();
		if ( ! post_type_exists( 'product' ) ) {
			register_post_type( 'product', array( 'public' => true ) );
			$this->registered = true;
		}
	}

	public function tear_down() {
		wp_dequeue_script( Viewer::SCRIPT );
		wp_dequeue_style( Viewer::STYLE );
		if ( $this->registered ) {
			unregister_post_type( 'product' );
		}
		parent::tear_down();
	}

	private function model( string $name ): int {
		return self::factory()->attachment->create_object(
			array(
				'file'           => sanitize_title( $name ) . '.glb',
				'post_title'     => $name,
				'post_mime_type' => 'model/gltf-binary',
			)
		);
	}

	/**
	 * A list of one new model, without a poster.
	 *
	 * @param string $name The model's title.
	 * @return array[]
	 */
	private function only( string $name ): array {
		return array(
			array(
				'id'     => $this->model( $name ),
				'poster' => 0,
				'after'  => 0,
			),
		);
	}

	/**
	 * Go to a post's page and set it up as the current post, as a template does inside the loop.
	 *
	 * @param int $post_id Post ID.
	 */
	private function visit( int $post_id ): void {
		$this->go_to( get_permalink( $post_id ) );
		the_post();
	}

	private function assert_nothing_enqueued(): void {
		$this->assertFalse( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
		$this->assertFalse( wp_style_is( Viewer::STYLE, 'enqueued' ) );
	}

	public function test_on_a_product_with_two_models_it_prints_both_in_order_with_their_posters() {
		$poster  = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$first   = $this->model( 'First chair' );
		$second  = $this->model( 'Second chair' );
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		ProductModels::set(
			$product,
			array(
				array(
					'id'     => $first,
					'poster' => $poster,
					'after'  => 3,
				),
				array(
					'id'     => $second,
					'poster' => 0,
					'after'  => 0,
				),
			)
		);
		$this->visit( $product );

		$html = do_shortcode( '[performant_3d_viewer class="mine" poster="999" alt="Ignored"]' );

		$this->assertSame( 2, substr_count( $html, '<div class="perf3d-viewer mine"' ) );
		$this->assertMatchesRegularExpression( '/first-chair\.glb.*second-chair\.glb/s', $html );
		$this->assertSame( 1, substr_count( $html, 'class="perf3d-viewer__poster' ) );
		$this->assertSame( 1, substr_count( $html, 'perf3d-viewer__placeholder' ) );
		$this->assertStringContainsString( '&quot;alt&quot;:&quot;First chair&quot;', $html );
		$this->assertStringContainsString( '&quot;alt&quot;:&quot;Second chair&quot;', $html );
		$this->assertStringNotContainsString( 'Ignored', $html );
		$this->assertTrue( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
	}

	public function test_on_a_product_without_models_it_prints_nothing_and_enqueues_nothing() {
		$this->visit( self::factory()->post->create( array( 'post_type' => 'product' ) ) );

		$this->assertSame( '', do_shortcode( '[performant_3d_viewer]' ) );
		$this->assert_nothing_enqueued();
	}

	public function test_on_a_page_it_prints_nothing_and_enqueues_nothing() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		// Even a page that somehow carries the meta isn't a product.
		update_post_meta( $page, ProductModels::META_KEY, $this->only( 'Chair' ) );
		$this->visit( $page );

		$this->assertSame( '', do_shortcode( '[performant_3d_viewer]' ) );
		$this->assertSame( '', do_shortcode( '[performant_3d_viewer id="0"]' ) );
		$this->assert_nothing_enqueued();
	}

	public function test_with_no_current_post_it_prints_nothing_and_enqueues_nothing() {
		$this->assertSame( '', do_shortcode( '[performant_3d_viewer]' ) );
		$this->assert_nothing_enqueued();
	}

	public function test_a_product_shown_outside_its_own_page_prints_nothing() {
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		ProductModels::set( $product, $this->only( 'Chair' ) );
		// A list of posts (the home page) whose loop reaches the product: single product pages only.
		$this->go_to( home_url( '/' ) );
		$GLOBALS['post'] = get_post( $product ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- the loop's current post.
		setup_postdata( $product );

		$this->assertSame( '', do_shortcode( '[performant_3d_viewer]' ) );
		$this->assert_nothing_enqueued();
	}

	public function test_with_an_id_on_a_product_page_it_prints_that_model_only_as_before() {
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		ProductModels::set( $product, $this->only( 'Box model' ) );
		$chosen = $this->model( 'Chosen' );
		$this->visit( $product );

		$html = do_shortcode( sprintf( '[performant_3d_viewer id="%d" alt="Chair"]', $chosen ) );

		$this->assertSame( Viewer::render( $chosen, array( 'alt' => 'Chair' ) ), $html );
		$this->assertSame( 1, substr_count( $html, 'class="perf3d-viewer"' ) );
	}

	/**
	 * A product page whose box holds one model with a stored black background.
	 *
	 * @return int The model's ID.
	 */
	private function product_with_black_model(): int {
		$product       = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$list          = $this->only( 'Stored look' );
		$list[0]['bg'] = '#000000';
		ProductModels::set( $product, $list );
		$this->visit( $product );
		return $list[0]['id'];
	}

	public function test_an_override_wins_over_the_stored_look() {
		$model = $this->product_with_black_model();

		$this->assertStringContainsString( 'style="background-color:#000000"', do_shortcode( sprintf( '[performant_3d_viewer id="%d"]', $model ) ) );
		$html = do_shortcode( sprintf( '[performant_3d_viewer id="%d" bg="#ffffff" exposure="1.5"]', $model ) );
		$this->assertStringContainsString( 'style="background-color:#ffffff"', $html );
		$this->assertStringContainsString( '&quot;exposure&quot;:&quot;1.5&quot;', $html );
	}

	public function test_a_bad_override_is_ignored() {
		$model = $this->product_with_black_model();

		$html = do_shortcode( sprintf( '[performant_3d_viewer id="%d" exposure="9"]', $model ) );

		$this->assertStringNotContainsString( 'exposure', $html );
		$this->assertStringContainsString( 'background-color:#000000', $html );
	}

	public function test_away_from_a_product_page_without_an_override_it_is_v01_markup() {
		$model = $this->model( 'Plain' );
		$this->assertSame( Viewer::render( $model ), do_shortcode( sprintf( '[performant_3d_viewer id="%d"]', $model ) ) );
		$this->assertStringContainsString( 'background-color:#ffffff', do_shortcode( sprintf( '[performant_3d_viewer id="%d" bg="#ffffff"]', $model ) ) );
	}

	public function test_without_an_id_the_look_attributes_are_ignored() {
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		ProductModels::set( $product, $this->only( 'No id' ) );
		$this->visit( $product );

		$this->assertSame( do_shortcode( '[performant_3d_viewer]' ), do_shortcode( '[performant_3d_viewer bg="#ffffff" exposure="2"]' ) );
	}

	public function test_a_product_models_size_sizes_its_box_with_and_without_an_id() {
		$product           = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$list              = $this->only( 'Sized' );
		$list[0]['height'] = 500;
		$list[0]['bg']     = '#000000';
		ProductModels::set( $product, $list );
		$this->visit( $product );

		$this->assertStringContainsString( 'style="background-color:#000000;--perf3d-height:500px"', do_shortcode( '[performant_3d_viewer]' ) );
		$this->assertStringContainsString( '--perf3d-height:500px', do_shortcode( sprintf( '[performant_3d_viewer id="%d"]', $list[0]['id'] ) ) );
	}
}
