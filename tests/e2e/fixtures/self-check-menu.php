<?php
/**
 * Test-only must-use plugin for tests/e2e/org/menus.spec.ts (performant-3d-viewer#46): a Tools
 * submenu that appears only while this plugin is active, so the spec can prove it catches one (P6).
 * The spec copies this file into the tests site's mu-plugins and removes it however the test ends.
 * tests/ never ships.
 *
 * @package Performant\ThreeDViewer
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function (): void {
		// Must-use plugins load before ours, so the check waits for admin_menu.
		if ( defined( 'PERF3D_VERSION' ) ) {
			add_management_page( 'perf3d self-check', 'perf3d self-check', 'manage_options', 'perf3d-self-check', '__return_null' );
		}
	}
);
