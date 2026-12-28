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
		$this->assertSame( array( 'model', 'poster', 'alt', 'bg', 'exposure', 'shadow', 'env', 'size', 'height', 'screenshot' ), array_keys( $manager->widgets[0]->controls ) );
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

	/**
	 * Widget settings and the shortcode attributes that must print the same.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, string>}>
	 */
	public static function shortcode_looks(): array {
		return array(
			'bg'       => array( array( 'bg' => '#ff0000' ), array( 'bg' => '#ff0000' ) ),
			'exposure' => array( array( 'exposure' => 1.5 ), array( 'exposure' => '1.5' ) ),
			'shadow'   => array( array( 'shadow' => 1 ), array( 'shadow' => '1' ) ),
		);
	}

	/**
	 * The three settings the shortcode also has.
	 *
	 * @dataProvider shortcode_looks
	 * @param array<string, mixed>  $settings Widget settings.
	 * @param array<string, string> $atts     The same as shortcode attributes.
	 */
	public function test_bg_exposure_and_shadow_print_what_the_shortcode_prints( array $settings, array $atts ) {
		$model = $this->model();
		$html  = $this->render( array_merge( array( 'model' => array( 'id' => $model ) ), $settings ) );
		$this->assertNotSame( '', $html );
		$this->assertSame( Shortcode::render( array_merge( array( 'id' => $model ), $atts ) ), $html );
	}

	public function test_height_ratio_environment_and_screenshot_off_match_viewer_render() {
		$model = $this->model();
		$env   = self::factory()->attachment->create_object(
			array(
				'file'           => 'env.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$cases = array(
			array(
				array(
					'size'   => 'height',
					'height' => 500,
				),
				array( 'appearance' => array( 'height' => 500 ) ),
			),
			array( array( 'size' => '16:9' ), array( 'appearance' => array( 'ratio' => '16:9' ) ) ),
			array( array( 'env' => array( 'id' => $env ) ), array( 'appearance' => array( 'env' => $env ) ) ),
			array( array( 'screenshot' => '' ), array( 'screenshot' => false ) ),
		);
		foreach ( $cases as list( $settings, $args ) ) {
			$html = $this->render( array_merge( array( 'model' => array( 'id' => $model ) ), $settings ) );
			$this->assertSame( Viewer::render( $model, array_merge( array( 'poster' => 0 ), $args ) ), $html );
		}
	}

	public function test_an_rgba_colour_is_ignored() {
		$model = $this->model();
		$this->assertSame(
			Shortcode::render( array( 'id' => $model ) ),
			$this->render(
				array(
					'model' => array( 'id' => $model ),
					'bg'    => 'rgba(255,0,0,0.5)',
				)
			)
		);
	}

	public function test_overrides_with_no_model_change_nothing() {
		$this->go_to( home_url( '/' ) );
		$html = $this->render(
			array(
				'bg'   => '#ff0000',
				'size' => '4:3',
			)
		);
		$this->assertSame( '', $html );
	}

	/**
	 * Puts the model on a product page with a stored look, and goes there.
	 *
	 * @param array<string, mixed> $look Stored look keys, added to the entry.
	 * @return int The model's attachment ID.
	 */
	private function on_product_with_stored_look( array $look ): int {
		$model   = $this->model();
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		ProductModels::set(
			$product,
			array(
				array_merge(
					array(
						'id'     => $model,
						'poster' => 0,
						'after'  => 0,
					),
					$look
				),
			)
		);
		$this->go_to( get_permalink( $product ) );
		the_post();
		return $model;
	}

	public function test_an_empty_widget_on_a_product_keeps_the_stored_look() {
		$env   = self::factory()->attachment->create_object(
			array(
				'file'           => 'env.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$model = $this->on_product_with_stored_look(
			array(
				'bg'     => '#00ff00',
				'env'    => $env,
				'height' => 600,
			)
		);

		$html = $this->render( array( 'model' => array( 'id' => $model ) ) );
		$this->assertSame( Shortcode::render( array( 'id' => $model ) ), $html );
		$this->assertStringContainsString( '#00ff00', $html );
		// The attributes are JSON, so the URL's slashes are escaped.
		$this->assertStringContainsString( str_replace( '/', '\/', (string) wp_get_attachment_url( $env ) ), $html );
		$this->assertStringContainsString( '600', $html );
	}

	public function test_a_valid_widget_size_replaces_the_stored_height() {
		$model = $this->on_product_with_stored_look( array( 'height' => 600 ) );

		$html = $this->render(
			array(
				'model' => array( 'id' => $model ),
				'size'  => '16:9',
			)
		);
		$this->assertStringContainsString( 'aspect-ratio:16/9', $html );
		$this->assertStringNotContainsString( '600', $html );
	}

	public function test_an_invalid_widget_height_keeps_the_stored_ratio() {
		$model = $this->on_product_with_stored_look( array( 'ratio' => '4:3' ) );

		$html = $this->render(
			array(
				'model'  => array( 'id' => $model ),
				'size'   => 'height',
				'height' => 50,
			)
		);
		$this->assertSame( Shortcode::render( array( 'id' => $model ) ), $html );
		$this->assertStringContainsString( 'aspect-ratio:4/3', $html );
	}

	public function test_a_non_numeric_poster_renders_as_no_poster() {
		$model = $this->model();
		$this->assertSame(
			$this->render( array( 'model' => array( 'id' => $model ) ) ),
			$this->render(
				array(
					'model'  => array( 'id' => $model ),
					'poster' => array( 'id' => 'abc' ),
				)
			)
		);
	}

	public function test_versions_below_the_minimum_are_not_supported() {
		$this->assertFalse( Registrar::is_supported_version( '3.4.8' ) );
		$this->assertTrue( Registrar::is_supported_version( '3.5.0' ) );
		$this->assertTrue( Registrar::is_supported_version( '4.4.3' ) );
	}

	/**
	 * Without Elementor, nothing is hooked and ViewerWidget.php is never loaded. Its own process, so no other test
	 * in this file has loaded the class first.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_without_elementor_no_hook_is_added_and_the_widget_class_is_not_loaded() {
		Registrar::hook();
		$this->assertFalse( has_action( 'elementor/widgets/register', array( Registrar::class, 'register' ) ) );
		$this->assertFalse( class_exists( ViewerWidget::class, false ) );
	}
}
