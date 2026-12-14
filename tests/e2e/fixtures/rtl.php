<?php
/**
 * Test-only must-use plugin for tests/e2e/admin-visual.spec.ts (performant-3d-viewer#65): right-to-left
 * without a language pack, as the core team's RTL Tester plugin does it, while the option perf3d_e2e_rtl
 * is 1. The spec copies this file into the tests site's mu-plugins, sets the option around its RTL tests,
 * and removes both however it ends. tests/ never ships.
 *
 * @package Performant\ThreeDViewer
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function (): void {
		if ( '1' !== (string) get_option( 'perf3d_e2e_rtl' ) || ! isset( $GLOBALS['wp_locale'] ) ) {
			return;
		}
		$GLOBALS['wp_locale']->text_direction = 'rtl'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the point of the fixture.
		// wp_styles() may already exist with the direction it read then, so core's -rtl.css would not load.
		wp_styles()->text_direction = 'rtl';
	}
);
