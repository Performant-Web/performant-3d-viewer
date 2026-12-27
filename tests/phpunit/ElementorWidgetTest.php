<?php
/**
 * The Elementor widget (SPEC F12, #234), against stand-ins for Elementor's classes.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\Elementor\Registrar;
use Performant\ThreeDViewer\Elementor\ViewerWidget;
use Performant\ThreeDViewer\ProductModels;
use Performant\ThreeDViewer\Shortcode;
use Performant\ThreeDViewer\Viewer;
use WP_UnitTestCase;

require_once __DIR__ . '/stubs/elementor.php';

/**
 * Covers src/Elementor/.
 */
class ElementorWidgetTest extends WP_UnitTestCase {

	/**
	 * Whether this test registered the product post type.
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
		\Elementor\Plugin::$instance->editor->edit = false;
		wp_dequeue_script( Viewer::SCRIPT );
		wp_dequeue_style( Viewer::STYLE );
		if ( $this->registered ) {
			unregister_post_type( 'product' );
		}
		parent::tear_down();
	}

	private function model(): int {
		return self::factory()->attachment->create_object(
			array(
				'file'           => 'chair.glb',
				'post_title'     => 'Chair',
				'post_mime_type' => 'model/gltf-binary',
			)
		);
	}

	private function render( array $settings ): string {
		$widget = new ViewerWidget( array( 'settings' => $settings ) );
		ob_start();
		$widget->print_render();
		return (string) ob_get_clean();
	}

	public function test_register_adds_one_widget_named_perf3d_viewer() {
		$manager = new \Elementor\Widgets_Manager();
		Registrar::register( $manager );
		$this->assertCount( 1, $manager->widgets );
		$this->assertSame( 'perf3d-viewer', $manager->widgets[0]->get_name() );
		$this->assertSame( 'Performant 3D Viewer', $manager->widgets[0]->get_title() );
		$this->assertSame( array( 'general' ), $manager->widgets[0]->get_categories() );
		$this->assertSame( array( 'model', 'poster', 'alt' ), array_keys( $manager->widgets[0]->controls ) );
	}

	public function test_a_model_prints_what_the_shortcode_prints() {
		$model  = $this->model();
		$poster = self::factory()->attachment->create_object(
			array(
				'file'           => 'chair.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);

		$html = $this->render(
			array(
				'model'  => array( 'id' => $model ),
				'poster' => array( 'id' => $poster ),
				'alt'    => 'Oak chair',
			)
		);
		$this->assertNotSame( '', $html );
		$this->assertSame(
			Shortcode::render(
				array(
					'id'     => $model,
					'poster' => $poster,
					'alt'    => 'Oak chair',
				)
			),
			$html
		);
		$this->assertTrue( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
	}

	public function test_no_model_away_from_a_product_prints_nothing_and_enqueues_nothing() {
		$this->go_to( home_url( '/' ) );
		$this->assertSame( '', $this->render( array() ) );
		$this->assertFalse( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
		$this->assertFalse( wp_style_is( Viewer::STYLE, 'enqueued' ) );
	}

	public function test_no_model_on_a_product_page_prints_the_products_models() {
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		ProductModels::set(
			$product,
			array(
				array(
					'id'     => $this->model(),
					'poster' => 0,
					'after'  => 0,
				),
			)
		);
		$this->go_to( get_permalink( $product ) );
		the_post();

		$html = $this->render( array() );
		$this->assertNotSame( '', $html );
		$this->assertSame( Shortcode::render( array() ), $html );
	}

	public function test_the_editor_shows_a_note_without_a_model_and_loads_no_viewer() {
		\Elementor\Plugin::$instance->editor->edit = true;
		$this->assertSame( '<div>Choose a 3D model</div>', $this->render( array() ) );
		$this->assertFalse( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
	}

	public function test_the_editor_shows_only_the_poster_with_a_model() {
		\Elementor\Plugin::$instance->editor->edit = true;

		$poster = self::factory()->attachment->create_object(
			array(
				'file'           => 'chair.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);

		$html = $this->render(
			array(
				'model'  => array( 'id' => $this->model() ),
				'poster' => array( 'id' => $poster ),
			)
		);
		$this->assertStringContainsString( '<img', $html );
		$this->assertStringNotContainsString( 'model-viewer', $html );
		$this->assertFalse( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
	}

	public function test_versions_below_the_minimum_are_not_supported() {
		$this->assertFalse( Registrar::is_supported_version( '3.4.8' ) );
		$this->assertTrue( Registrar::is_supported_version( '3.5.0' ) );
		$this->assertTrue( Registrar::is_supported_version( '4.4.3' ) );
	}
}
