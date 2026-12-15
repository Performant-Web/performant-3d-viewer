<?php
/**
 * The performant/viewer-3d block (#18).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\Viewer;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Covers src/Block.php and blocks/viewer-3d/.
 */
class BlockTest extends WP_UnitTestCase {

	public function tear_down() {
		wp_dequeue_script( Viewer::SCRIPT );
		wp_dequeue_style( Viewer::STYLE );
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
			),
			array_intersect_key( $type->attributes, array_flip( array( 'modelId', 'posterId', 'alt' ) ) )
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
}
