<?php
/**
 * Smoke test: the plugin bootstraps inside WordPress.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\Plugin;
use WP_UnitTestCase;

/**
 * Covers the bootstrap file.
 */
class PluginLoadsTest extends WP_UnitTestCase {

	public function test_constants_are_defined() {
		$this->assertTrue( defined( 'PERF3D_VERSION' ) );
		$this->assertTrue( defined( 'PERF3D_FILE' ) );
		$this->assertTrue( defined( 'PERF3D_DIR' ) );
		$this->assertFileExists( PERF3D_FILE );
	}

	public function test_version_constant_matches_the_header() {
		$data = get_plugin_data( PERF3D_FILE, false, false );
		$this->assertSame( $data['Version'], PERF3D_VERSION );
	}

	public function test_the_header_names_the_supported_woocommerce_versions() {
		// SPEC §9, #63: WooCommerce current and one back, shown on the Plugins screen.
		$data = get_file_data(
			PERF3D_FILE,
			array(
				'requires' => 'WC requires at least',
				'tested'   => 'WC tested up to',
			)
		);
		$this->assertNotSame( '', $data['requires'] );
		$this->assertNotSame( '', $data['tested'] );
		$this->assertTrue( version_compare( $data['requires'], $data['tested'], '<' ) );
	}

	public function test_classes_autoload() {
		$this->assertTrue( class_exists( Plugin::class ) );
	}

	public function test_boot_runs_once() {
		Plugin::boot();
		$this->assertSame( 1, did_action( 'perf3d_loaded' ) );
	}

	public function test_boot_hooks_the_woocommerce_compatibility_declaration() {
		Plugin::boot();
		$this->assertSame(
			10,
			has_action( 'before_woocommerce_init', array( Plugin::class, 'declare_woocommerce_compatibility' ) )
		);
	}

	public function test_a_plain_front_end_page_does_not_declare_compatibility() {
		// SPEC §8, #184: declaring makes WooCommerce build its feature list, one query on every page without a model.
		$this->assertFalse( Plugin::needs_compatibility_declaration() );
	}

	public function test_admin_ajax_rest_and_cron_requests_declare_compatibility() {
		set_current_screen( 'dashboard' );
		$this->assertTrue( Plugin::needs_compatibility_declaration() );
		set_current_screen( 'front' );

		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertTrue( Plugin::needs_compatibility_declaration() );
		remove_filter( 'wp_doing_ajax', '__return_true' );

		add_filter( 'wp_doing_cron', '__return_true' );
		$this->assertTrue( Plugin::needs_compatibility_declaration() );
		remove_filter( 'wp_doing_cron', '__return_true' );

		// REST_REQUEST isn't defined until after init, so the URL tells: pretty permalinks, then plain.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : null;
		try {
			$_SERVER['REQUEST_URI'] = '/' . rest_get_url_prefix() . '/wc/v3/products';
			$this->assertTrue( Plugin::needs_compatibility_declaration() );
			$_SERVER['REQUEST_URI'] = '/';
			$_GET['rest_route']     = '/wc/v3/products';
			$this->assertTrue( Plugin::needs_compatibility_declaration() );
		} finally {
			unset( $_GET['rest_route'] );
			$_SERVER['REQUEST_URI'] = $uri ?? '';
		}
	}

	public function test_declaring_compatibility_without_woocommerce_does_nothing() {
		// The shortcode works without WooCommerce: no FeaturesUtil, no notice, no error.
		$this->assertFalse( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class, false ) );
		$logged = 0;
		$count  = static function () use ( &$logged ) {
			++$logged;
		};
		add_action( 'doing_it_wrong_run', $count );
		error_clear_last();

		Plugin::declare_woocommerce_compatibility();

		remove_action( 'doing_it_wrong_run', $count );
		$this->assertSame( 0, $logged );
		$this->assertNull( error_get_last() );
	}

	public function test_without_woocommerce_boot_registers_the_shortcode_and_no_store_hooks() {
		// #51: the shortcode works on any site; the gallery and the product box need WooCommerce.
		$this->assertFalse( class_exists( 'WooCommerce', false ) );
		set_current_screen( 'dashboard' ); // is_admin(), so the product box would register if it were allowed to.
		remove_all_actions( 'init' );
		remove_all_actions( 'wp' );
		$booted = new \ReflectionProperty( Plugin::class, 'booted' );
		$booted->setAccessible( true );
		$booted->setValue( null, false );
		error_clear_last();

		try {
			Plugin::boot();
		} finally {
			$booted->setValue( null, true );
			set_current_screen( 'front' );
		}

		$this->assertSame( 10, has_action( 'init', array( \Performant\ThreeDViewer\Shortcode::class, 'register' ) ) );
		$this->assertFalse( has_action( 'wp', array( \Performant\ThreeDViewer\Gallery::class, 'register' ) ) );
		$this->assertFalse( has_action( 'woocommerce_process_product_meta', array( \Performant\ThreeDViewer\Admin\ProductPanel::class, 'save' ) ) );
		$this->assertFalse( has_action( 'add_meta_boxes_product', array( \Performant\ThreeDViewer\Admin\ProductPanel::class, 'add_meta_box' ) ) );
		$this->assertNull( error_get_last() );
	}

	public function test_without_elementor_the_registrar_hooks_nothing_and_loads_no_widget() {
		// SPEC F12: no Elementor, no Elementor code. ElementorWidgetTest may have loaded the class in this process,
		// so the check on the class is the file's own: Registrar requires it only inside register().
		$this->assertSame( 0, did_action( 'elementor/loaded' ) );
		\Performant\ThreeDViewer\Elementor\Registrar::hook();
		$this->assertFalse( has_action( 'elementor/widgets/register' ) );
		$this->assertSame( 20, has_action( 'plugins_loaded', array( \Performant\ThreeDViewer\Elementor\Registrar::class, 'hook' ) ) );
	}
}
