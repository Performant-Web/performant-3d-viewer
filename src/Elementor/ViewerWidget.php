<?php
/**
 * The "Performant 3D Viewer" Elementor widget (SPEC F12).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Elementor;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use Performant\ThreeDViewer\Formats;
use Performant\ThreeDViewer\Viewer;
use Performant\ThreeDViewer\Shortcode;

/**
 * Model, poster and alt text; render() prints what the shortcode prints for the same values, so F5's behaviour
 * (and Must never 1: assets only when a viewer prints) holds. Only Registrar::register() loads this file.
 */
class ViewerWidget extends Widget_Base {

	/**
	 * The widget's name, as Elementor stores it.
	 */
	public function get_name(): string {
		return 'perf3d-viewer';
	}

	/**
	 * The widget's title in the panel.
	 */
	public function get_title(): string {
		return __( 'Performant 3D Viewer', 'performant-3d-viewer' );
	}

	/**
	 * Elementor's own icon class.
	 */
	public function get_icon(): string {
		return 'eicon-photo-library';
	}

	/**
	 * The panel category.
	 *
	 * @return string[]
	 */
	public function get_categories(): array {
		return array( 'general' );
	}

	/**
	 * The controls: model, poster, alt text.
	 */
	protected function register_controls(): void {
		$this->start_controls_section(
			'perf3d_content',
			array(
				'label' => __( '3D model', 'performant-3d-viewer' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);
		$this->add_control(
			'model',
			array(
				'label'       => __( '3D model', 'performant-3d-viewer' ),
				'type'        => Controls_Manager::MEDIA,
				'media_types' => array_values( Formats::MIME_TYPES ),
			)
		);
		$this->add_control(
			'poster',
			array(
				'label'       => __( 'Poster', 'performant-3d-viewer' ),
				'type'        => Controls_Manager::MEDIA,
				'media_types' => array( 'image' ),
			)
		);
		$this->add_control(
			'alt',
			array(
				'label' => __( 'Alt text', 'performant-3d-viewer' ),
				'type'  => Controls_Manager::TEXT,
			)
		);
		$this->end_controls_section();
		$this->register_look_controls();
	}

	/**
	 * The "Look" section (F8 to F11): each setting empty or default means "not set", so the model's stored value stays.
	 */
	private function register_look_controls(): void {
		$this->start_controls_section(
			'perf3d_look',
			array(
				'label' => __( 'Look', 'performant-3d-viewer' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'bg',
			array(
				'label'       => __( 'Background colour', 'performant-3d-viewer' ),
				'type'        => Controls_Manager::COLOR,
				'description' => __( 'Solid colours only.', 'performant-3d-viewer' ),
			)
		);
		foreach ( array(
			'exposure' => array( __( 'Exposure', 'performant-3d-viewer' ), 0.2, 3 ),
			'shadow'   => array( __( 'Shadow intensity', 'performant-3d-viewer' ), 0, 2 ),
		) as $name => list( $label, $min, $max ) ) {
			$this->add_control(
				$name,
				array(
					'label' => $label,
					'type'  => Controls_Manager::NUMBER,
					'min'   => $min,
					'max'   => $max,
					'step'  => 0.1,
				)
			);
		}
		$this->add_control(
			'env',
			array(
				'label'       => __( 'Environment image', 'performant-3d-viewer' ),
				'type'        => Controls_Manager::MEDIA,
				'media_types' => array( 'image' ),
			)
		);
		$this->add_control(
			'size',
			array(
				'label'   => __( 'Size', 'performant-3d-viewer' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''       => __( 'Default', 'performant-3d-viewer' ),
					'height' => __( 'Height', 'performant-3d-viewer' ),
					'1:1'    => '1:1',
					'4:3'    => '4:3',
					'16:9'   => '16:9',
					'3:4'    => '3:4',
				),
			)
		);
		$this->add_control(
			'height',
			array(
				'label'     => __( 'Height (px)', 'performant-3d-viewer' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 100,
				'max'       => 2000,
				'condition' => array( 'size' => 'height' ),
			)
		);
		$this->add_control(
			'screenshot',
			array(
				'label'        => __( 'Show the screenshot button', 'performant-3d-viewer' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * The look overrides from the settings, raw: Appearance::merge() drops what is invalid or unset.
	 *
	 * @param array<string, mixed> $settings The widget's settings.
	 * @return array<string, mixed>
	 */
	private function overrides( array $settings ): array {
		$size = (string) ( $settings['size'] ?? '' );
		// No image chosen is '' (not set), never '0': Appearance::merge() would take '0' as an override.
		$env = absint( $settings['env']['id'] ?? 0 );
		return array(
			'bg'       => $settings['bg'] ?? '',
			'exposure' => $settings['exposure'] ?? '',
			'shadow'   => $settings['shadow'] ?? '',
			'env'      => $env > 0 ? (string) $env : '',
			'height'   => 'height' === $size ? (string) ( $settings['height'] ?? '' ) : '',
			'ratio'    => '' !== $size && 'height' !== $size ? $size : '',
		);
	}

	/**
	 * Print the viewer (or the editor's stand-in).
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$model_id = absint( $settings['model']['id'] ?? 0 );
		$poster   = absint( $settings['poster']['id'] ?? 0 );
		$alt      = (string) ( $settings['alt'] ?? '' );

		if ( $this->in_editor() ) {
			// The editor loads no viewer: the poster, or a note (as the block's static preview).
			echo wp_kses_post( $this->editor_preview( $model_id, $poster, $alt ) );
			return;
		}

		if ( 0 === $model_id ) {
			// With no model the overrides are ignored: the current product's models print, elsewhere ''.
			echo Shortcode::render( array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Viewer::render() escapes its markup.
			return;
		}

		$args = array(
			'poster'     => $poster,
			'appearance' => Shortcode::look( $model_id, $this->overrides( $settings ) ),
			'screenshot' => 'yes' === ( $settings['screenshot'] ?? 'yes' ) && Shortcode::screenshot( $model_id ),
		);
		if ( '' !== $alt ) {
			$args['alt'] = $alt;
		}
		echo Viewer::render( $model_id, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Viewer::render() escapes its markup.
	}

	/**
	 * Whether Elementor's editor is drawing this widget.
	 */
	protected function in_editor(): bool {
		return class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->editor->is_edit_mode();
	}

	/**
	 * What the editor shows in place of the viewer.
	 *
	 * @param int    $model_id Chosen model's attachment ID, 0 for none.
	 * @param int    $poster   Poster attachment ID.
	 * @param string $alt      Alt text.
	 */
	private function editor_preview( int $model_id, int $poster, string $alt ): string {
		if ( 0 === $model_id ) {
			return '<div>' . esc_html__( 'Choose a 3D model', 'performant-3d-viewer' ) . '</div>';
		}
		$image = $poster > 0 ? wp_get_attachment_image( $poster, 'large', false, array( 'alt' => $alt ) ) : '';
		return '<div>' . ( '' !== $image ? $image : esc_html__( '3D model', 'performant-3d-viewer' ) ) . '</div>';
	}
}
