<?php
/**
 * Test-only must-use plugin for tests/e2e/org/no-nags.spec.ts (performant-3d-viewer#46): a notice
 * marked as ours on the Dashboard, so the spec can prove it catches one (P6). The spec copies this
 * file into the tests site's mu-plugins and removes it however the test ends. tests/ never ships.
 *
 * @package Performant\ThreeDViewer
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_notices',
	static function (): void {
		$screen = get_current_screen();
		if ( $screen && 'dashboard' === $screen->id ) {
			echo '<div class="notice notice-info" data-perf3d-notice="self-check"><p>perf3d self-check notice</p></div>';
		}
	}
);
