<?php
/**
 * Test-only performance harness (factory QUALITY §5.1, performant-3d-viewer#36). tests/ never ships (.distignore).
 *
 * Loaded as a must-use plugin through perf-harness-loader.php, so it runs the same way with our plugin
 * active or inactive. On every front-end request it appends one JSON line (URL, query count, query time,
 * peak memory, request time) to wp-content/uploads/perf3d-e2e/requests.jsonl, which the spec reads.
 * Requests carrying an X-Perf3d-Tag header record it, so the spec can tell its own requests apart.
 * Admin, REST, AJAX, cron and WP-CLI requests are left alone. It makes no query of its own.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- test-only, never shipped.
// phpcs:disable WordPress.WP.AlternativeFunctions -- writes a test log without the filesystem API.

if ( ! defined( 'SAVEQUERIES' ) ) {
	define( 'SAVEQUERIES', true );
}

// The spec's own requests (tagged) never spawn WP-Cron, whichever state is measured (#72). WooCommerce
// schedules action_scheduler_run_queue every minute, so otherwise a spawn (a lock transient written, a
// loopback to wp-cron.php that then runs alongside) lands on whichever requests fall due, in either
// state. The spec runs due events with WP-CLI before each state instead, so both start from the same site.
if ( isset( $_SERVER['HTTP_X_PERF3D_TAG'] ) ) {
	remove_action( 'init', 'wp_cron' );
}

add_action(
	'shutdown',
	static function (): void {
		global $wpdb;

		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		$time = 0.0;
		foreach ( (array) $wpdb->queries as $query ) {
			$time += (float) ( $query[1] ?? 0 );
		}

		$dir = WP_CONTENT_DIR . '/uploads/perf3d-e2e';
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir, 0775, true );
		}

		$line = array(
			'url'        => isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '',
			'tag'        => isset( $_SERVER['HTTP_X_PERF3D_TAG'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_PERF3D_TAG'] ) ) : '',
			'queries'    => (int) $wpdb->num_queries,
			'query_ms'   => round( $time * 1000, 2 ),
			'peak_bytes' => memory_get_peak_usage(),
			'request_ms' => round( ( microtime( true ) - (float) ( $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime( true ) ) ) * 1000, 2 ),
		);
		file_put_contents( $dir . '/requests.jsonl', wp_json_encode( $line ) . "\n", FILE_APPEND | LOCK_EX );
	},
	PHP_INT_MAX
);
