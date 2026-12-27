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

		// The same code path as the shortcode; with no model it prints the current product's models, elsewhere ''.
		$atts = 0 === $model_id ? array() : array(
			'id'     => (string) $model_id,
			'poster' => (string) $poster,
			'alt'    => $alt,
		);
		echo Shortcode::render( $atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Viewer::render() escapes its markup.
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
