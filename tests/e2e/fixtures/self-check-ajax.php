<?php
/**
 * Test-only must-use plugin for tests/e2e/org/security.spec.ts (performant-3d-viewer#47): an
 * admin-ajax action anyone may call, in our namespace, that writes _perf3d_models on the spec's
 * product, so the spec can prove it catches one (P6). The spec copies this file into the tests
 * site's mu-plugins and removes it however the test ends. tests/ never ships.
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\E2E;

defined( 'ABSPATH' ) || exit;

/**
 * The unsafe handler: no nonce, no capability check.
 */
function perf3d_e2e_write(): void {
	$products = get_posts(
		array(
			'post_type'   => 'product',
			'post_status' => 'any',
			'meta_key'    => 'perf3d_e2e_security',
			'fields'      => 'ids',
		)
	);
	foreach ( $products as $product ) {
		update_post_meta( (int) $product, '_perf3d_models', array( array( 'id' => 1, 'poster' => 0, 'after' => 0 ) ) );
	}
	wp_die( '1' );
}

add_action( 'wp_ajax_nopriv_perf3d_e2e', __NAMESPACE__ . '\\perf3d_e2e_write' );
add_action( 'wp_ajax_perf3d_e2e', __NAMESPACE__ . '\\perf3d_e2e_write' );
