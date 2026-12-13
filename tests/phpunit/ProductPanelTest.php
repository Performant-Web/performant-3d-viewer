<?php
/**
 * The "3D models" panel on the product edit screen (#5).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\Admin\ProductPanel;
use Performant\ThreeDViewer\ProductModels;
use WP_UnitTestCase;

/**
 * Covers src/Admin/ProductPanel.php.
 */
class ProductPanelTest extends WP_UnitTestCase {

	/**
	 * The product.
	 *
	 * @var int
	 */
	private int $product;

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';
	}

	public function set_up() {
		parent::set_up();
		// PHPUnit runs without WooCommerce: a stand-in product type, so edit_post maps as it does in a store.
		register_post_type(
			'product',
			array(
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
		$this->product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	public function tear_down() {
		unset( $_POST['perf3d_models'], $_POST[ ProductPanel::FIELD_PRESENT ] );
		wp_dequeue_script( ProductPanel::SCRIPT );
		wp_dequeue_style( ProductPanel::STYLE );
		set_current_screen( 'front' );
		unregister_post_type( 'product' );
		parent::tear_down();
	}

	private function attachment( string $ext, string $mime ): int {
		return self::factory()->attachment->create_object(
			array(
				'file'           => 'file-' . wp_generate_password( 6, false ) . '.' . $ext,
				'post_mime_type' => $mime,
				'post_parent'    => $this->product,
			)
		);
	}

	private function model(): int {
		return $this->attachment( 'glb', 'model/gltf-binary' );
	}

	private function image(): int {
		return $this->attachment( 'jpg', 'image/jpeg' );
	}

	/**
	 * Post the panel's fields, slashed as WordPress does.
	 *
	 * @param mixed $models The perf3d_models value, or null to leave it out.
	 */
	private function post( $models ): void {
		$_POST[ ProductPanel::FIELD_PRESENT ] = '1';
		if ( null !== $models ) {
			$_POST['perf3d_models'] = wp_slash( $models );
		}
	}

	public function test_saving_stores_the_sanitised_list() {
		$model  = $this->model();
		$poster = $this->image();
		$this->post(
			array(
				array(
					'id'     => (string) $model,
					'poster' => (string) $poster,
					'after'  => '1',
				),
				array(
					'id'     => (string) $this->image(),
					'poster' => '0',
					'after'  => '0',
				),
				array(
					'id'     => (string) $model,
					'poster' => '<script>',
					'after'  => '-4',
				),
			)
		);

		ProductPanel::save( $this->product );

		$this->assertSame(
			array(
				array(
					'id'     => $model,
					'poster' => $poster,
					'after'  => 1,
				),
				array(
					'id'     => $model,
					'poster' => 0,
					'after'  => 0,
				),
			),
			get_post_meta( $this->product, ProductModels::META_KEY, true )
		);
	}

	public function test_posting_no_models_clears_the_list() {
		ProductModels::set( $this->product, array( array( 'id' => $this->model() ) ) );
		$this->post( null );

		ProductPanel::save( $this->product );

		$this->assertFalse( metadata_exists( 'post', $this->product, ProductModels::META_KEY ) );
	}

	public function test_a_save_without_the_panel_on_the_form_leaves_the_list_alone() {
		ProductModels::set( $this->product, array( array( 'id' => $this->model() ) ) );

		ProductPanel::save( $this->product );

		$this->assertTrue( ProductModels::has( $this->product ) );
	}

	public function test_the_save_does_nothing_for_a_user_who_cannot_edit_the_product() {
		$model = $this->model();
		ProductModels::set( $this->product, array( array( 'id' => $model ) ) );
		$stored = get_post_meta( $this->product, ProductModels::META_KEY, true );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->post( array( array( 'id' => (string) $this->model() ) ) );

		ProductPanel::save( $this->product );

		$this->assertSame( $stored, get_post_meta( $this->product, ProductModels::META_KEY, true ) );
	}

	public function test_the_box_is_added_to_the_side_of_the_product_screen_under_the_gallery() {
		global $wp_meta_boxes;
		ProductPanel::add_meta_box();

		$this->assertSame( '3D models', $wp_meta_boxes['product']['side']['low']['perf3d_models']['title'] ?? null );
	}

	public function test_the_box_lists_saved_models_with_one_position_per_image() {
		$model     = $this->model();
		$poster    = $this->image();
		$thumbnail = $this->image();
		set_post_thumbnail( $this->product, $thumbnail );
		update_post_meta( $this->product, '_product_image_gallery', $this->image() . ',' . $this->image() );
		ProductModels::set(
			$this->product,
			array(
				array(
					'id'     => $model,
					'poster' => $poster,
					'after'  => 1,
				),
			)
		);

		ob_start();
		ProductPanel::render( get_post( $this->product ) );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'name="perf3d_models[0][id]" value="' . $model . '"', $html );
		$this->assertStringContainsString( 'name="perf3d_models[0][poster]" value="' . $poster . '"', $html );
		$this->assertStringContainsString( '<option value="1" selected=\'selected\'>After image 1</option>', $html );
		$this->assertStringContainsString( '>After image 3</option>', $html );
		$this->assertStringNotContainsString( '>After image 4</option>', $html );
		$this->assertStringContainsString( 'Change poster', $html );
		$this->assertStringContainsString( 'name="' . ProductPanel::FIELD_PRESENT . '"', $html );
		$this->assertStringContainsString( 'The poster image shows until a shopper opens the 3D view.', $html );
	}

	public function test_a_saved_position_past_the_images_shows_as_the_last_one() {
		ProductModels::set(
			$this->product,
			array(
				array(
					'id'    => $this->model(),
					'after' => 7,
				),
			)
		);

		ob_start();
		ProductPanel::render( get_post( $this->product ) );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<option value="0" selected=\'selected\'>First</option>', $html );
		$this->assertStringContainsString( 'Choose poster', $html );
	}

	public function test_the_assets_load_on_the_product_edit_screen() {
		set_current_screen( 'product' );

		ProductPanel::enqueue();

		$this->assertTrue( wp_script_is( ProductPanel::SCRIPT, 'enqueued' ) );
		$this->assertTrue( wp_style_is( ProductPanel::STYLE, 'enqueued' ) );
	}

	public function test_the_assets_do_not_load_on_other_admin_screens() {
		foreach ( array( 'edit-product', 'post', 'dashboard', 'upload', 'woocommerce_page_wc-settings' ) as $screen ) {
			set_current_screen( $screen );

			ProductPanel::enqueue();

			$this->assertFalse( wp_script_is( ProductPanel::SCRIPT, 'enqueued' ), $screen );
			$this->assertFalse( wp_style_is( ProductPanel::STYLE, 'enqueued' ), $screen );
		}
	}
}
