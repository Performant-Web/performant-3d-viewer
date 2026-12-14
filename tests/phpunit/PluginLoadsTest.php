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
}
