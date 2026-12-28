<?php
/**
 * The performant/viewer-3d block (#18).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\ProductModels;
use Performant\ThreeDViewer\StlAttachments;
use Performant\ThreeDViewer\Viewer;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Covers src/Block.php and blocks/viewer-3d/.
 */
class BlockTest extends WP_UnitTestCase {

	/**
	 * Whether this test registered the product post type, so tear_down leaves WooCommerce's alone.
	 *
	 * @var bool
	 */
	private bool $registered = false;

	public function set_up() {
		parent::set_up();
		// WooCommerce isn't loaded in the unit suite: a bare `product` post type stands in (as ShortcodeTest).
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

	private function attachment( string $mime, string $file ): int {
		return self::factory()->attachment->create_object(
			array(
				'file'           => $file,
				'post_title'     => 'Oak chair',
				'post_mime_type' => $mime,
			)
		);
	}

	private function block( int $model, int $poster = 0, string $alt = '' ): string {
		$attributes = array( 'modelId' => $model );
		if ( $poster ) {
			$attributes['posterId'] = $poster;
		}
		if ( '' !== $alt ) {
			$attributes['alt'] = $alt;
		}
		return do_blocks( '<!-- wp:performant/viewer-3d ' . wp_json_encode( $attributes ) . ' /-->' );
	}

	public function test_saved_block_markup_parses_to_this_block() {
		$this->assertSame( 'performant/viewer-3d', parse_blocks( '<!-- wp:performant/viewer-3d {"modelId":1} /-->' )[0]['blockName'] );
	}

	public function test_the_block_is_registered_with_its_attributes_and_no_front_end_assets() {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'performant/viewer-3d' );

		$this->assertNotNull( $type );
		$this->assertSame( 'media', $type->category );
		$this->assertSame( 'performant-3d-viewer', wp_json_file_decode( PERF3D_DIR . '/blocks/viewer-3d/block.json', array( 'associative' => true ) )['textdomain'] );
		$this->assertSame(
			array(
				'modelId'  => array(
					'type'    => 'number',
					'default' => 0,
				),
				'posterId' => array(
					'type'    => 'number',
					'default' => 0,
				),
				'alt'      => array(
					'type'    => 'string',
					'default' => '',
				),
				'bg'       => array(
					'type'    => 'string',
					'default' => '',
				),
				'exposure' => array( 'type' => 'number' ),
				'shadow'   => array( 'type' => 'number' ),
			),
			array_intersect_key( $type->attributes, array_flip( array( 'modelId', 'posterId', 'alt', 'bg', 'exposure', 'shadow' ) ) )
		);
		$this->assertFalse( $type->supports['html'] );
		$this->assertSame( array( 'wide', 'full' ), $type->supports['align'] );
		$this->assertNotEmpty( $type->editor_script_handles );
		$this->assertSame( array(), $type->view_script_handles );
		$this->assertSame( array(), $type->script_handles );
		$this->assertSame( array(), $type->style_handles );
	}

	public function test_a_glb_prints_the_viewer_inside_the_block_wrapper_and_enqueues_the_loader() {
		$model  = $this->attachment( 'model/gltf-binary', 'chair.glb' );
		$poster = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );

		$html = $this->block( $model, $poster, 'A chair' );

		$viewer = Viewer::render(
			$model,
			array(
				'poster' => $poster,
				'alt'    => 'A chair',
			)
		);
		$this->assertStringStartsWith( '<div class="wp-block-performant-viewer-3d">', $html );
		$this->assertStringContainsString( $viewer, $html );
		$this->assertStringContainsString( 'perf3d-viewer__poster', $html );
		$this->assertStringContainsString( 'alt="A chair"', $html );
		$this->assertTrue( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
		$this->assertTrue( wp_style_is( Viewer::STYLE, 'enqueued' ) );
	}

	public function test_empty_alt_falls_back_to_the_models_title() {
		$html = $this->block( $this->attachment( 'model/gltf+json', 'chair.gltf' ) );

		$this->assertStringContainsString( 'Oak chair', html_entity_decode( $html ) );
	}

	public function test_an_stl_with_a_derived_glb_prints_the_viewer_of_that_glb() {
		$stl = $this->attachment( 'model/stl', 'part.stl' );
		wp_update_attachment_metadata( $stl, array( StlAttachments::META_GLB => '2026/12/part.stl.glb' ) );

		$html = $this->block( $stl );

		$this->assertMatchesRegularExpression( '#data-perf3d-src="[^"]*/2026/12/part\.stl\.glb"#', $html );
		$this->assertTrue( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
		$this->assertTrue( wp_style_is( Viewer::STYLE, 'enqueued' ) );
	}

	public function test_an_stl_whose_conversion_failed_prints_nothing_and_enqueues_nothing() {
		$stl = $this->attachment( 'model/stl', 'broken.stl' );
		wp_update_attachment_metadata( $stl, array( StlAttachments::META_ERROR => 'The STL file could not be read' ) );

		$this->assertSame( '', trim( $this->block( $stl ) ) );
		$this->assert_nothing_enqueued();
	}

	public function test_the_editor_gets_its_formats_from_formats_including_stl() {
		$handle = WP_Block_Type_Registry::get_instance()->get_registered( 'performant/viewer-3d' )->editor_script_handles[0];
		$inline = implode( "\n", (array) wp_scripts()->get_data( $handle, 'before' ) );

		$this->assertStringContainsString( '"stl":"model\\/stl"', $inline );
		$this->assertStringContainsString( '"glb":"model\\/gltf-binary"', $inline );
	}

	public function test_the_rest_api_says_whether_an_stl_can_be_viewed() {
		rest_get_server();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$stl = $this->attachment( 'model/stl', 'part.stl' );
		$get = static fn() => rest_do_request( new \WP_REST_Request( 'GET', '/wp/v2/media/' . $stl ) )->get_data()['perf3d_viewable'];

		$this->assertFalse( $get() );
		wp_update_attachment_metadata( $stl, array( StlAttachments::META_GLB => '2026/12/part.stl.glb' ) );
		$this->assertTrue( $get() );
	}

	public function test_the_rest_api_says_whether_an_obj_can_be_viewed() {
		rest_get_server();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$obj = $this->attachment( 'model/obj', 'house.obj' );
		$get = static fn() => rest_do_request( new \WP_REST_Request( 'GET', '/wp/v2/media/' . $obj ) )->get_data()['perf3d_viewable'];

		$this->assertFalse( $get() );
		wp_update_attachment_metadata( $obj, array( StlAttachments::META_GLB => '2026/12/house.obj.glb' ) );
		$this->assertTrue( $get() );
	}

	/**
	 * Reads or writes a media item over REST as the given user (0 for anonymous).
	 *
	 * @param string $method HTTP method.
	 * @param int    $id     Attachment ID.
	 * @param int    $user   User ID, 0 for anonymous.
	 * @param array  $body   Body parameters.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function rest_media( string $method, int $id, int $user, array $body = array() ) {
		rest_get_server();
		wp_set_current_user( $user );
		$request = new \WP_REST_Request( $method, '/wp/v2/media/' . $id );
		$request->set_body_params( $body );
		return rest_do_request( $request );
	}

	public function test_anonymous_and_subscribers_read_only_the_boolean_for_a_viewable_attachment() {
		$glb        = $this->attachment( 'model/gltf-binary', 'chair.glb' );
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		foreach ( array( 0, $subscriber ) as $user ) {
			$response = $this->rest_media( 'GET', $glb, $user );

			$this->assertSame( 200, $response->get_status() );
			$this->assertIsBool( $response->get_data()['perf3d_viewable'] );
			$this->assertTrue( $response->get_data()['perf3d_viewable'] );
		}
	}

	public function test_anonymous_and_subscribers_see_false_for_an_stl_with_no_glb() {
		$stl        = $this->attachment( 'model/stl', 'part.stl' );
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		foreach ( array( 0, $subscriber ) as $user ) {
			$this->assertFalse( $this->rest_media( 'GET', $stl, $user )->get_data()['perf3d_viewable'] );
		}
	}

	public function test_the_field_is_not_shown_for_an_attachment_the_requester_cannot_read() {
		$product = self::factory()->post->create(
			array(
				'post_type'   => 'product',
				'post_status' => 'draft',
			)
		);
		$stl     = $this->attachment( 'model/stl', 'part.stl' );
		wp_update_post(
			array(
				'ID'          => $stl,
				'post_parent' => $product,
			)
		);
		wp_update_attachment_metadata( $stl, array( StlAttachments::META_GLB => '2026/12/part.stl.glb' ) );
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$anonymous = $this->rest_media( 'GET', $stl, 0 );
		$this->assertSame( 401, $anonymous->get_status() );
		$this->assertArrayNotHasKey( 'perf3d_viewable', $anonymous->get_data() );

		$reader = $this->rest_media( 'GET', $stl, $subscriber );
		$this->assertSame( 403, $reader->get_status() );
		$this->assertArrayNotHasKey( 'perf3d_viewable', $reader->get_data() );
	}

	public function test_an_administrator_write_of_the_field_changes_no_attachment_metadata() {
		$stl = $this->attachment( 'model/stl', 'part.stl' );
		wp_update_attachment_metadata( $stl, array( StlAttachments::META_GLB => '2026/12/part.stl.glb' ) );
		$before = wp_get_attachment_metadata( $stl );
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$response = $this->rest_media( 'POST', $stl, $admin, array( 'perf3d_viewable' => false ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['perf3d_viewable'] );
		$this->assertSame( $before, wp_get_attachment_metadata( $stl ) );
	}

	public function test_a_subscriber_write_of_the_field_is_refused_and_changes_no_attachment_metadata() {
		$stl = $this->attachment( 'model/stl', 'part.stl' );
		wp_update_attachment_metadata( $stl, array( StlAttachments::META_GLB => '2026/12/part.stl.glb' ) );
		$before     = wp_get_attachment_metadata( $stl );
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$response = $this->rest_media( 'POST', $stl, $subscriber, array( 'perf3d_viewable' => false ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( $before, wp_get_attachment_metadata( $stl ) );
	}

	/**
	 * Nothing to show: no markup and nothing enqueued (SPEC §5.1).
	 *
	 * @dataProvider not_models
	 *
	 * @param string $mime MIME type of the attachment, or '' for modelId 0.
	 * @param string $file File name.
	 */
	public function test_no_model_prints_nothing_and_enqueues_nothing( string $mime, string $file ) {
		$id = '' === $mime ? 0 : $this->attachment( $mime, $file );

		$this->assertSame( '', trim( $this->block( $id ) ) );
		$this->assertFalse( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
		$this->assertFalse( wp_style_is( Viewer::STYLE, 'enqueued' ) );
	}

	/**
	 * Attachments the block shows nothing for.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function not_models(): array {
		return array(
			'no model' => array( '', '' ),
			'an image' => array( 'image/jpeg', 'photo.jpg' ),
			'an STL'   => array( 'model/stl', 'part.stl' ),
		);
	}

	/**
	 * A product whose "3D models" box holds the given models, without posters.
	 *
	 * @param int[] $models Model attachment IDs, in the box's order.
	 */
	private function product( array $models ): int {
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$list    = array();
		foreach ( $models as $model ) {
			$list[] = array(
				'id'     => $model,
				'poster' => 0,
				'after'  => 0,
			);
		}
		if ( $list ) {
			ProductModels::set( $product, $list );
		}
		return $product;
	}

	/**
	 * Go to a post's page and set it up as the current post, as a template does.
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

	public function test_no_model_on_a_product_with_two_models_prints_both_in_order_inside_one_wrapper() {
		$first  = $this->attachment( 'model/gltf-binary', 'first-chair.glb' );
		$second = $this->attachment( 'model/gltf+json', 'second-chair.gltf' );
		$poster = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->visit( $this->product( array( $first, $second ) ) );

		$html = do_blocks( '<!-- wp:performant/viewer-3d {"posterId":' . $poster . ',"alt":"Ignored","align":"wide"} /-->' );

		$this->assertStringStartsWith( '<div class="alignwide wp-block-performant-viewer-3d">', $html );
		$this->assertSame( 1, substr_count( $html, 'wp-block-performant-viewer-3d' ) );
		$this->assertSame( 2, substr_count( $html, '<div class="perf3d-viewer"' ) );
		$this->assertMatchesRegularExpression( '/first-chair\.glb.*second-chair\.gltf/s', $html );
		$this->assertSame( 2, substr_count( $html, 'perf3d-viewer__placeholder' ) );
		$this->assertSame( 2, substr_count( $html, '&quot;alt&quot;:&quot;Oak chair&quot;' ) );
		$this->assertStringNotContainsString( 'Ignored', $html );
		$this->assertStringEndsWith( '</div></div>', trim( $html ) );
		$this->assertTrue( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
		$this->assertTrue( wp_style_is( Viewer::STYLE, 'enqueued' ) );
	}

	public function test_no_model_on_a_product_without_models_prints_nothing() {
		$this->visit( $this->product( array() ) );

		$this->assertSame( '', trim( $this->block( 0 ) ) );
		$this->assert_nothing_enqueued();
	}

	public function test_no_model_on_a_page_prints_nothing() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_post_meta( $page, ProductModels::META_KEY, array( array( 'id' => $this->attachment( 'model/gltf-binary', 'chair.glb' ), 'poster' => 0, 'after' => 0 ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing -- one line of test data.
		$this->visit( $page );

		$this->assertSame( '', trim( $this->block( 0 ) ) );
		$this->assert_nothing_enqueued();
	}

	public function test_a_chosen_model_on_a_product_page_prints_that_model_only() {
		$chosen = $this->attachment( 'model/gltf-binary', 'chosen.glb' );
		$this->visit( $this->product( array( $this->attachment( 'model/gltf-binary', 'box.glb' ) ) ) );

		$html = $this->block( $chosen );

		$this->assertSame( '<div class="wp-block-performant-viewer-3d">' . Viewer::render( $chosen ) . '</div>', $html );
	}

	public function test_the_look_attributes_override_the_stored_look() {
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$model   = $this->attachment( 'model/gltf-binary', 'look.glb' );
		ProductModels::set(
			$product,
			array(
				array(
					'id'     => $model,
					'poster' => 0,
					'after'  => 0,
					'bg'     => '#000000',
				),
			)
		);
		$this->go_to( get_permalink( $product ) );
		the_post();

		$attributes = array(
			'modelId'  => $model,
			'bg'       => '#ffffff',
			'exposure' => 1.5,
			'shadow'   => 9,
		);
		$html       = do_blocks( '<!-- wp:performant/viewer-3d ' . wp_json_encode( $attributes ) . ' /-->' );

		$this->assertStringContainsString( 'style="background-color:#ffffff"', $html );
		$this->assertStringContainsString( '&quot;exposure&quot;:&quot;1.5&quot;', $html );
		$this->assertStringNotContainsString( 'shadow-intensity', $html );
	}

	public function test_away_from_a_product_page_without_a_look_it_is_v01_markup() {
		$model = $this->attachment( 'model/gltf-binary', 'plain.glb' );
		$this->assertStringNotContainsString( 'style=', $this->block( $model ) );
	}

	public function test_the_look_attributes_are_ignored_with_no_model_chosen() {
		$this->assertSame( '', do_blocks( '<!-- wp:performant/viewer-3d {"modelId":0,"bg":"#ffffff"} /-->' ) );
	}
}
