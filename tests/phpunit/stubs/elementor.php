<?php
/**
 * Minimal stand-ins for the Elementor classes the widget uses (CI has no Elementor). Loaded by ElementorWidgetTest only.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:ignoreFile -- Stand-ins for another plugin's classes and namespace: they follow Elementor's shape, not our coding standard.

namespace Elementor;

if ( ! class_exists( Controls_Manager::class, false ) ) {
	class Controls_Manager {
		const TAB_CONTENT = 'content';
		const TAB_STYLE   = 'style';
		const COLOR       = 'color';
		const NUMBER      = 'number';
		const SELECT      = 'select';
		const SWITCHER    = 'switcher';
		const MEDIA       = 'media';
		const TEXT        = 'text';
	}

	class Widget_Base {
		/** @var array<string, mixed> */
		public array $controls = array();
		/** @var array<string, mixed> */
		protected array $settings = array();

		public function __construct( $data = array(), $args = null ) {
			$this->settings = $data['settings'] ?? array();
			$this->register_controls();
		}

		public function get_settings_for_display() {
			return $this->settings;
		}

		protected function start_controls_section( $id, $args = array() ) {}

		protected function end_controls_section() {}

		protected function add_control( $id, $args = array() ) {
			$this->controls[ $id ] = $args;
		}

		public function print_render() {
			$this->render();
		}
	}

	class Widgets_Manager {
		/** @var array<int, Widget_Base> */
		public array $widgets = array();

		public function register( $widget ) {
			$this->widgets[] = $widget;
		}
	}

	class Editor {
		public bool $edit = false;

		public function is_edit_mode() {
			return $this->edit;
		}
	}

	class Plugin {
		public static $instance;
		public $editor;
	}
	Plugin::$instance         = new Plugin();
	Plugin::$instance->editor = new Editor();
}
