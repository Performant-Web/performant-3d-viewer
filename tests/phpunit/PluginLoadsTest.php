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
}
