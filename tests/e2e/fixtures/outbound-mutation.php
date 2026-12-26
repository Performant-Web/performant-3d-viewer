<?php
/**
 * Must-use mutation for the no-outbound self-check (test-only, performant-3d-viewer#150).
 * Copied in by tests/e2e/org/no-outbound.spec.ts for one page load only. It stands in for a block that
 * fetches from outside: a request made while the viewer's markup is built, so a file of ours is in its call stack.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- test-only, never shipped.

add_filter(
	'perf3d_viewer_attributes',
	static function ( $attributes ) {
		wp_remote_get( 'https://example.com/perf3d-self-check', array( 'timeout' => 2 ) );
		return $attributes;
	}
);
