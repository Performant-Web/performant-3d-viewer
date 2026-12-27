<?php
/**
 * Viewer::render() and the shortcode (#4).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\Viewer;
use WP_UnitTestCase;

/**
 * Covers src/Viewer.php and src/Shortcode.php.
 */
class ViewerTest extends WP_UnitTestCase {

	public function tear_down() {
		wp_dequeue_script( Viewer::SCRIPT );
		wp_dequeue_style( Viewer::STYLE );
		parent::tear_down();
	}

	private function model( string $mime = 'model/gltf-binary', string $file = 'chair.glb' ): int {
		return self::factory()->attachment->create_object(
			array(
				'file'           => $file,
				'post_title'     => 'Oak chair',
				'post_mime_type' => $mime,
			)
		);
	}

	public function test_without_a_poster_prints_the_button_the_hidden_error_and_a_placeholder() {
		$html = Viewer::render( $this->model(), array( 'class' => 'extra "bad' ) );

		$this->assertStringContainsString( '<div class="perf3d-viewer extra bad"', $html );
		$this->assertStringContainsString( 'data-perf3d-src="' . esc_url( wp_get_upload_dir()['baseurl'] . '/chair.glb' ) . '"', $html );
		$this->assertStringContainsString( '<button type="button" class="perf3d-viewer__start">View in 3D</button>', $html );
		$this->assertStringContainsString( '<p class="perf3d-viewer__error" hidden>3D view unavailable</p>', $html );
		$this->assertStringContainsString( 'perf3d-viewer__placeholder', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( '<model-viewer', $html );
	}

	public function test_the_attributes_default_to_neutral_and_the_title_as_alt_and_pass_through_the_filter() {
		$model = $this->model();
		add_filter(
			'perf3d_viewer_attributes',
			static function ( $attributes, $id ) use ( $model ) {
				$attributes['exposure'] = $id === $model ? '1.2' : 'wrong';
				return $attributes;
			},
			10,
			2
		);

		$html = Viewer::render( $model );
		preg_match( '/data-perf3d-attributes="([^"]*)"/', $html, $match );
		$attributes = json_decode( html_entity_decode( $match[1] ), true );

		$this->assertSame(
			array(
				'camera-controls'   => true,
				'touch-action'      => 'pan-y',
				'alt'               => 'Oak chair',
				'tone-mapping'      => 'neutral',
				'environment-image' => 'neutral',
				'loading'           => 'eager',
				'exposure'          => '1.2',
			),
			$attributes
		);
	}

	public function test_the_screenshot_labels_print_by_default_and_not_when_turned_off() {
		$on = Viewer::render( $this->model() );
		$this->assertStringContainsString( 'data-perf3d-screenshot="Screenshot"', $on );
		$this->assertStringContainsString( 'data-perf3d-screenshot-error="Could not save the screenshot."', $on );

		$off = Viewer::render( $this->model(), array( 'screenshot' => false ) );
		$this->assertStringNotContainsString( 'data-perf3d-screenshot', $off );
	}

	public function test_the_environment_image_is_its_url_and_without_it_the_output_is_v01s() {
		$env   = self::factory()->attachment->create_object(
			array(
				'file'           => 'env.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$model = $this->model();
		$read  = static function ( string $html ): array {
			preg_match( '/data-perf3d-attributes="([^"]*)"/', $html, $match );
			return json_decode( html_entity_decode( $match[1] ), true );
		};

		$with = Viewer::render( $model, array( 'appearance' => array( 'env' => $env ) ) );
		$this->assertSame( wp_get_attachment_url( $env ), $read( $with )['environment-image'] );
		$this->assertArrayNotHasKey( 'skybox-image', $read( $with ) );

		$without = Viewer::render( $model, array( 'appearance' => array() ) );
		$this->assertSame( 'neutral', $read( $without )['environment-image'] );
		$this->assertSame( Viewer::render( $model ), $without );
	}

	public function test_with_a_poster_prints_a_lazy_image_with_the_alt() {
		$poster = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );

		$html = Viewer::render(
			$this->model(),
			array(
				'poster' => $poster,
				'alt'    => 'A chair',
			)
		);

		$this->assertMatchesRegularExpression( '/<img[^>]*class="perf3d-viewer__poster"/', $html );
		$this->assertMatchesRegularExpression( '/<img[^>]*loading="lazy"/', $html );
		$this->assertMatchesRegularExpression( '/<img[^>]*alt="A chair"/', $html );
		$this->assertStringNotContainsString( 'perf3d-viewer__placeholder', $html );
	}

	public function test_returns_nothing_for_an_image_or_a_post() {
		$image = self::factory()->attachment->create_object(
			array(
				'file'           => 'a.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);

		$this->assertSame( '', Viewer::render( $image ) );
		$this->assertSame( '', Viewer::render( self::factory()->post->create() ) );
		$this->assertSame( '', Viewer::render( 0 ) );
		$this->assertFalse( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
	}

	public function test_a_converted_stl_shows_the_glb_made_from_it() {
		$stl = $this->model( 'model/stl', 'part.stl' );
		wp_update_attachment_metadata( $stl, array( 'perf3d_glb' => '2026/12/part.stl.glb' ) );

		$html = Viewer::render( $stl );

		$this->assertStringContainsString( 'data-perf3d-src="' . esc_url( wp_get_upload_dir()['baseurl'] . '/2026/12/part.stl.glb' ) . '"', $html );
		$this->assertTrue( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
	}

	public function test_an_stl_without_a_glb_prints_and_enqueues_nothing() {
		$failed = $this->model( 'model/stl', 'failed.stl' );
		wp_update_attachment_metadata( $failed, array( 'perf3d_glb_error' => 'The STL file could not be read' ) );

		$this->assertSame( '', Viewer::render( $failed ) );
		$this->assertSame( '', Viewer::render( $this->model( 'model/stl', 'before-25.stl' ) ) );
		$this->assertFalse( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
		$this->assertFalse( wp_style_is( Viewer::STYLE, 'enqueued' ) );
	}

	public function test_enqueues_the_loader_and_stylesheet_only_when_called() {
		$this->assertFalse( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
		$this->assertFalse( wp_style_is( Viewer::STYLE, 'enqueued' ) );

		Viewer::render( $this->model( 'model/gltf+json', 'chair.gltf' ) );

		$this->assertTrue( wp_script_is( Viewer::SCRIPT, 'enqueued' ) );
		$this->assertTrue( wp_style_is( Viewer::STYLE, 'enqueued' ) );
		$script = wp_scripts()->registered[ Viewer::SCRIPT ];
		$this->assertStringEndsWith( '/assets/js/loader.js', $script->src );
		$this->assertSame( 'defer', $script->extra['strategy'] ?? '' );
		$this->assertSame( 1, $script->extra['group'] ?? 0 );
	}

	public function test_carries_the_full_screen_and_reset_labels_translated_through_the_text_domain() {
		$translate = static function ( $translation, $text, $domain ) {
			return 'performant-3d-viewer' === $domain ? 'xx ' . $text : $translation;
		};
		add_filter( 'gettext', $translate, 10, 3 );

		$html = Viewer::render( $this->model() );
		remove_filter( 'gettext', $translate, 10 );

		$this->assertStringContainsString( 'data-perf3d-fullscreen="xx Full screen"', $html );
		$this->assertStringContainsString( 'data-perf3d-exit="xx Exit full screen"', $html );
		$this->assertStringContainsString( 'data-perf3d-reset="xx Reset view"', $html );
	}

	public function test_the_shortcode_prints_the_viewer() {
		$model = $this->model();

		$html = do_shortcode( sprintf( '[performant_3d_viewer id="%d" alt="Chair"]', $model ) );

		$this->assertStringContainsString( 'class="perf3d-viewer"', $html );
		$this->assertStringContainsString( '&quot;alt&quot;:&quot;Chair&quot;', $html );
		$this->assertSame( '', do_shortcode( '[performant_3d_viewer]' ) );
	}

	public function test_an_entry_without_appearance_prints_the_v0_1_markup() {
		$html = Viewer::render( $this->model() );

		$this->assertStringContainsString( '" data-perf3d-fullscreen="Full screen" data-perf3d-exit="Exit full screen" data-perf3d-reset="Reset view" data-perf3d-screenshot="Screenshot" data-perf3d-screenshot-error="Could not save the screenshot."><', $html );
		$this->assertStringNotContainsString( 'style=', $html );
		$this->assertStringNotContainsString( 'shadow-intensity', $html );
		$this->assertStringNotContainsString( 'exposure', $html );
	}

	public function test_a_background_styles_the_box_and_the_filter_sees_exposure() {
		$seen = array();
		add_filter(
			'perf3d_viewer_attributes',
			static function ( $attributes ) use ( &$seen ) {
				$seen = $attributes;
				return $attributes;
			}
		);

		$html = Viewer::render(
			$this->model(),
			array(
				'appearance' => array(
					'bg'       => '#ffffff',
					'exposure' => 1.5,
				),
			)
		);

		$this->assertStringContainsString( 'style="background-color:#ffffff"', $html );
		$this->assertSame( '1.5', $seen['exposure'] );
	}

	public function test_a_models_height_or_ratio_is_the_box_style_after_the_background() {
		$model = $this->model();

		$this->assertStringContainsString( 'style="--perf3d-height:500px"', Viewer::render( $model, array( 'appearance' => array( 'height' => 500 ) ) ) );
		$this->assertStringContainsString( 'style="aspect-ratio:16/9"', Viewer::render( $model, array( 'appearance' => array( 'ratio' => '16:9' ) ) ) );
		$this->assertStringContainsString(
			'style="background-color:#ffffff;aspect-ratio:16/9"',
			Viewer::render(
				$model,
				array(
					'appearance' => array(
						'bg'    => '#fff',
						'ratio' => '16:9',
					),
				)
			)
		);
	}
}
