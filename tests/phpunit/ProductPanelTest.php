<?php
/**
 * The "3D models" panel on the product edit screen (#5).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\Admin\ProductPanel;
use Performant\ThreeDViewer\ProductModels;
use Performant\ThreeDViewer\StlAttachments;
use WP_UnitTestCase;

require_once __DIR__ . '/StlFixtures.php';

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

	/**
	 * STL attachments to delete, with their files.
	 *
	 * @var int[]
	 */
	private array $stls = array();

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
		foreach ( $this->stls as $id ) {
			StlAttachments::delete_glb( $id );
			wp_delete_attachment( $id, true );
		}
		unset( $_POST['perf3d_models'], $_POST[ ProductPanel::FIELD_PRESENT ], $_POST['_ajax_nonce'], $_POST['attachment'] );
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

	private function render_box(): string {
		ob_start();
		ProductPanel::render( get_post( $this->product ) );
		return (string) ob_get_clean();
	}

	public function test_the_look_fields_are_saved_and_shown_again() {
		$this->post(
			array(
				array(
					'id'       => (string) $this->model(),
					'after'    => '0',
					'bg'       => '#ff0000',
					'exposure' => '1.5',
					'shadow'   => '1',
				),
			)
		);

		ProductPanel::save( $this->product );
		$saved = ProductModels::get( $this->product );

		$this->assertSame( '#ff0000', $saved[0]['bg'] );
		$this->assertSame( 1.5, $saved[0]['exposure'] );
		$this->assertSame( 1.0, $saved[0]['shadow'] );
		$html = $this->render_box();
		$this->assertStringContainsString( 'name="perf3d_models[0][bg]" value="#ff0000"', $html );
		$this->assertStringContainsString( 'name="perf3d_models[0][exposure]" value="1.5"', $html );
		$this->assertStringContainsString( 'name="perf3d_models[0][shadow]" value="1"', $html );
		$this->assertStringContainsString( 'Empty: transparent.', $html );
		$this->assertStringNotContainsString( 'Not saved:', $html );
	}

	public function test_the_screenshot_checkbox_is_ticked_by_default_and_unticked_when_stored_false() {
		$id = $this->model();
		$this->post( array( array( 'id' => (string) $id ) ) );
		ProductPanel::save( $this->product );
		// The saved rows only: the row template is always ticked.
		$rows = explode( '<template', $this->render_box() )[0];
		$this->assertStringContainsString( 'name="perf3d_models[0][screenshot]" value="0"', $rows );
		$this->assertStringContainsString( "value=\"1\" checked='checked'> Show the screenshot button", $rows );

		$this->post(
			array(
				array(
					'id'         => (string) $id,
					'screenshot' => '0',
				),
			)
		);
		ProductPanel::save( $this->product );
		$this->assertFalse( ProductModels::get( $this->product )[0]['screenshot'] );
		$this->assertStringNotContainsString( 'checked', explode( '<template', $this->render_box() )[0] );
	}

	public function test_a_height_is_saved_and_shown_again() {
		$this->post(
			array(
				array(
					'id'     => (string) $this->model(),
					'after'  => '0',
					'height' => '500',
					'ratio'  => '',
				),
			)
		);

		ProductPanel::save( $this->product );

		$this->assertSame( 500, ProductModels::get( $this->product )[0]['height'] );
		$html = $this->render_box();
		$this->assertStringContainsString( 'name="perf3d_models[0][height]"', $html );
		$this->assertStringContainsString( 'value="500"', $html );
		$this->assertStringContainsString( '<option value="height" selected=\'selected\'>Height</option>', $html );
		$this->assertStringContainsString( 'Height (px)', $html );
	}

	public function test_a_height_of_5_is_refused_and_named() {
		$this->post(
			array(
				array(
					'id'     => (string) $this->model(),
					'after'  => '0',
					'height' => '5',
				),
			)
		);

		ProductPanel::save( $this->product );
		$saved = ProductModels::get( $this->product );
		$id    = $saved[0]['id'];

		$this->assertArrayNotHasKey( 'height', $saved[0] );
		$this->assertStringContainsString( 'perf3d_invalid=' . $id . ':height', ProductPanel::add_invalid_to_redirect( 'https://example.org/wp-admin/post.php' ) );
		$_GET[ ProductPanel::ARG_INVALID ] = $id . ':height';
		$this->assertStringContainsString( 'Not saved: Height was not valid.', $this->render_box() );
	}

	public function test_a_ratio_is_saved_and_one_posted_by_hand_is_refused() {
		$this->post(
			array(
				array(
					'id'    => (string) $this->model(),
					'after' => '0',
					'ratio' => '16:9',
				),
			)
		);
		ProductPanel::save( $this->product );
		$this->assertSame( '16:9', ProductModels::get( $this->product )[0]['ratio'] );

		$this->post(
			array(
				array(
					'id'    => (string) $this->model(),
					'after' => '0',
					'ratio' => '2:1',
				),
			)
		);
		ProductPanel::save( $this->product );
		$saved = ProductModels::get( $this->product );
		$this->assertArrayNotHasKey( 'ratio', $saved[0] );
		$_GET[ ProductPanel::ARG_INVALID ] = $saved[0]['id'] . ':ratio';
		$this->assertStringContainsString( 'Not saved: Size was not valid.', $this->render_box() );
	}

	public function test_an_environment_image_is_saved_and_shown_again() {
		$png = $this->attachment( 'png', 'image/png' );
		$this->post(
			array(
				array(
					'id'    => (string) $this->model(),
					'after' => '0',
					'env'   => (string) $png,
				),
			)
		);

		ProductPanel::save( $this->product );

		$this->assertSame( $png, ProductModels::get( $this->product )[0]['env'] );
		$html = $this->render_box();
		$this->assertStringContainsString( 'name="perf3d_models[0][env]" value="' . $png . '"', $html );
		$this->assertStringContainsString( 'Choose image', $html );
		$this->assertStringContainsString( 'Keep it under 1 MB', $html );
		$this->assertStringNotContainsString( 'The environment image is missing.', $html );
	}

	public function test_a_pdf_is_not_stored_as_the_environment_image() {
		$pdf = $this->attachment( 'pdf', 'application/pdf' );
		$this->post(
			array(
				array(
					'id'    => (string) $this->model(),
					'after' => '0',
					'env'   => (string) $pdf,
				),
			)
		);

		ProductPanel::save( $this->product );
		$saved = ProductModels::get( $this->product );

		$_GET[ ProductPanel::ARG_INVALID ] = $saved[0]['id'] . ':env';
		$html                              = $this->render_box();
		unset( $_GET[ ProductPanel::ARG_INVALID ] );

		$this->assertArrayNotHasKey( 'env', $saved[0] );
		$this->assertStringContainsString( 'Not saved: Environment image was not valid.', $html );
	}

	public function test_a_deleted_environment_image_is_reported_with_remove() {
		$png = $this->attachment( 'png', 'image/png' );
		$this->post(
			array(
				array(
					'id'    => (string) $this->model(),
					'after' => '0',
					'env'   => (string) $png,
				),
			)
		);
		ProductPanel::save( $this->product );
		wp_delete_attachment( $png, true );

		$html = $this->render_box();

		$this->assertStringContainsString( 'The environment image is missing.', $html );
		$this->assertStringContainsString( 'perf3d-model__env-remove', $html );
		$this->assertStringContainsString( '<details class="perf3d-model__look" open>', $html );
	}

	public function test_every_aria_describedby_in_the_box_names_an_id_in_the_output() {
		$png = $this->attachment( 'png', 'image/png' );
		$this->post(
			array(
				array(
					'id'     => (string) $this->model(),
					'after'  => '0',
					'height' => '500',
					'env'    => (string) $png,
				),
			)
		);
		ProductPanel::save( $this->product );

		// A row with an image, the Size select and Height input.
		$html = $this->render_box();
		$this->assert_describedby_resolves( $html );
		$this->assertMatchesRegularExpression( '/<select class="perf3d-model__size"[^>]*aria-describedby="perf3d-size-[a-f0-9]+"/', $html );
		$this->assertMatchesRegularExpression( '/class="perf3d-model__field perf3d-model__height"[^>]*aria-describedby="perf3d-size-[a-f0-9]+"/', $html );

		// The same row with its image deleted: the missing line has no describedby, and the rest still resolve.
		wp_delete_attachment( $png, true );
		$html = $this->render_box();
		$this->assert_describedby_resolves( $html );
		$this->assertStringContainsString( 'The environment image is missing.', $html );

		// A row without an image.
		$this->post(
			array(
				array(
					'id'    => (string) $this->model(),
					'after' => '0',
				),
			)
		);
		ProductPanel::save( $this->product );
		$this->assert_describedby_resolves( $this->render_box() );
	}

	/**
	 * Every aria-describedby in the markup names ids that exist in the same markup.
	 *
	 * @param string $html The box's markup.
	 */
	private function assert_describedby_resolves( string $html ): void {
		preg_match_all( '/aria-describedby="([^"]+)"/', $html, $matches );
		$this->assertNotEmpty( $matches[1], 'The box has no aria-describedby to check.' );
		foreach ( $matches[1] as $ids ) {
			foreach ( explode( ' ', $ids ) as $id ) {
				$this->assertStringContainsString( 'id="' . $id . '"', $html, "aria-describedby names \"{$id}\", which no element in the box has." );
			}
		}
	}

	public function test_an_invalid_field_is_left_out_and_named_on_the_redirect() {
		$this->post(
			array(
				array(
					'id'       => (string) $this->model(),
					'after'    => '0',
					'bg'       => '#00ff00',
					'exposure' => '9',
				),
			)
		);

		ProductPanel::save( $this->product );
		$saved    = ProductModels::get( $this->product );
		$location = ProductPanel::add_invalid_to_redirect( 'https://example.org/wp-admin/post.php' );

		$this->assertArrayNotHasKey( 'exposure', $saved[0] );
		$this->assertSame( '#00ff00', $saved[0]['bg'] );
		$this->assertStringContainsString( 'perf3d_invalid=' . $saved[0]['id'] . ':exposure', $location );
	}

	public function test_a_dropped_row_does_not_move_the_message_to_another_model() {
		$gone = $this->model();
		wp_delete_attachment( $gone, true );
		$kept = $this->model();
		$this->post(
			array(
				array(
					'id'    => (string) $gone,
					'after' => '0',
				),
				array(
					'id'       => (string) $kept,
					'after'    => '0',
					'exposure' => '9',
				),
			)
		);

		ProductPanel::save( $this->product );
		$location = ProductPanel::add_invalid_to_redirect( 'https://example.org/wp-admin/post.php' );
		$this->assertSame( array( $kept ), array_column( ProductModels::get( $this->product ), 'id' ) );
		$this->assertStringContainsString( 'perf3d_invalid=' . $kept . ':exposure', $location );

		$_GET[ ProductPanel::ARG_INVALID ] = $kept . ':exposure';
		$html                              = $this->render_box();
		unset( $_GET[ ProductPanel::ARG_INVALID ] );

		$this->assertSame( 1, substr_count( $html, 'Not saved: Exposure was not valid.' ) );
		$this->assertStringContainsString( 'name="perf3d_models[0][exposure]"', $html );
		$this->assertStringContainsString( 'aria-invalid="true"', $html );
	}

	public function test_the_box_names_the_field_that_was_not_saved() {
		$id = $this->model();
		ProductModels::set( $this->product, array( array( 'id' => $id ) ) );
		$_GET[ ProductPanel::ARG_INVALID ] = $id . ':exposure';

		$html = $this->render_box();
		unset( $_GET[ ProductPanel::ARG_INVALID ] );

		$this->assertStringContainsString( 'Not saved: Exposure was not valid.', $html );
		$this->assertStringContainsString( 'aria-invalid="true"', $html );
	}

	public function test_an_unknown_field_in_the_query_argument_prints_nothing() {
		$id = $this->model();
		ProductModels::set( $this->product, array( array( 'id' => $id ) ) );
		$_GET[ ProductPanel::ARG_INVALID ] = $id . ':<b>evil</b>,x:exposure,' . $id . ':id';

		$html = $this->render_box();
		unset( $_GET[ ProductPanel::ARG_INVALID ] );

		$this->assertStringNotContainsString( 'Not saved:', $html );
		$this->assertStringNotContainsString( 'evil', $html );
		$this->assertStringNotContainsString( 'aria-invalid', $html );
	}

	public function test_a_post_without_the_look_fields_clears_them() {
		$id = $this->model();
		ProductModels::set(
			$this->product,
			array(
				array(
					'id'       => $id,
					'exposure' => '1.5',
				),
			)
		);
		$this->assertSame( 1.5, ProductModels::get( $this->product )[0]['exposure'] );

		$this->post(
			array(
				array(
					'id'    => (string) $id,
					'after' => '0',
				),
			)
		);
		ProductPanel::save( $this->product );

		$saved = ProductModels::get( $this->product );
		$this->assertSame( $id, $saved[0]['id'] );
		$this->assertArrayNotHasKey( 'exposure', $saved[0] );
		$this->assertSame( 'x', ProductPanel::add_invalid_to_redirect( 'x' ) );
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

	/**
	 * A real STL upload of a cube; its metadata is set to $meta afterwards.
	 *
	 * @param array<string, string> $meta The STL's metadata.
	 */
	private function stl( array $meta ): int {
		wp_get_current_user()->add_cap( 'edit_products' );
		$path = get_temp_dir() . 'perf3d-panel-' . wp_generate_password( 6, false, false ) . '.stl';
		file_put_contents( $path, StlFixtures::binary( StlFixtures::cube() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$id = self::factory()->attachment->create_upload_object( $path, $this->product );
		wp_delete_file( $path );
		wp_get_current_user()->remove_cap( 'edit_products' );
		StlAttachments::delete_glb( $id );
		wp_update_attachment_metadata( $id, $meta );
		$this->stls[] = $id;
		return $id;
	}

	private function render_with( int $model ): string {
		ProductModels::set( $this->product, array( array( 'id' => $model ) ) );
		ob_start();
		ProductPanel::render( get_post( $this->product ) );
		return (string) ob_get_clean();
	}

	public function test_a_failed_stl_row_shows_its_error_and_convert_again() {
		$html = $this->render_with( $this->stl( array( 'perf3d_glb_error' => 'The STL file could not be read' ) ) );

		$this->assertStringContainsString( '<span class="perf3d-model__error" aria-live="polite">The STL file could not be read</span>', $html );
		$this->assertStringContainsString( '>Convert again</button>', $html );
	}

	public function test_an_stl_never_converted_offers_prepare_and_a_converted_one_nothing() {
		$this->assertStringContainsString( '>Prepare for 3D view</button>', $this->render_with( $this->stl( array() ) ) );

		$html = $this->render_with( $this->stl( array( 'perf3d_glb' => 'a.stl.glb' ) ) );
		$this->assertStringNotContainsString( 'perf3d-model__convert', $html );
	}

	public function test_convert_again_needs_the_nonce_and_the_capability() {
		$stl  = $this->stl( array( 'perf3d_glb_error' => 'The STL file could not be read' ) );
		$user = wp_get_current_user();

		$_POST['attachment']  = (string) $stl;
		$_POST['_ajax_nonce'] = 'wrong';
		$user->add_cap( 'edit_products' );
		$this->assertFalse( ProductPanel::convert_posted() );

		$_POST['_ajax_nonce'] = wp_create_nonce( ProductPanel::CONVERT_ACTION );
		$user->remove_cap( 'edit_products' );
		if ( is_multisite() ) {
			revoke_super_admin( $user->ID );
		}
		$this->assertFalse( ProductPanel::convert_posted() );
		$this->assertSame( array( 'perf3d_glb_error' => 'The STL file could not be read' ), wp_get_attachment_metadata( $stl ) );
	}

	public function test_convert_again_converts_the_stl() {
		$stl = $this->stl( array( 'perf3d_glb_error' => 'The STL file could not be read' ) );
		wp_get_current_user()->add_cap( 'edit_products' );
		$_POST['attachment']  = (string) $stl;
		$_POST['_ajax_nonce'] = wp_create_nonce( ProductPanel::CONVERT_ACTION );

		$this->assertTrue( ProductPanel::convert_posted() );
		$meta = wp_get_attachment_metadata( $stl );
		$this->assertArrayHasKey( 'perf3d_glb', $meta );
		$this->assertArrayNotHasKey( 'perf3d_glb_error', $meta );
		$this->assertFileExists( path_join( wp_get_upload_dir()['basedir'], $meta['perf3d_glb'] ) );
	}
}
