<?php
/**
 * Test-only outbound request log (factory QUALITY §3 no-outbound, performant-3d-viewer#42). tests/ never ships (.distignore).
 *
 * Loaded as a must-use plugin through outbound-log-loader.php, so it sees every request WordPress's
 * HTTP API is asked to make, with our plugin active or not. It changes nothing: the filter returns its
 * first argument as it came. For each request it appends one JSON line to
 * wp-content/uploads/perf3d-e2e-outbound/requests.jsonl, which the spec reads:
 *
 * - url: where the request was going;
 * - ours: the first file of this plugin (outside tests/) in the call stack, or '' when none is. WooCommerce
 *   and core make their own requests on the same site; those aren't this spec's to judge;
 * - loopback: the request goes to the site's own host, which is allowed.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- test-only, never shipped.
// phpcs:disable WordPress.WP.AlternativeFunctions -- writes a test log without the filesystem API.
// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- the backtrace is the point.

add_filter(
	'pre_http_request',
	static function ( $preempt, $args, $url ) {
		$root  = dirname( __DIR__, 3 );
		$roots = array_unique( array( $root . '/', ( realpath( $root ) ? realpath( $root ) : $root ) . '/' ) );
		$ours  = '';
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
			$file = $frame['file'] ?? '';
			foreach ( $roots as $prefix ) {
				if ( str_starts_with( $file, $prefix ) && ! str_starts_with( $file, $prefix . 'tests/' ) ) {
					$ours = substr( $file, strlen( $prefix ) ) . ':' . ( $frame['line'] ?? 0 );
					break 2;
				}
			}
		}

		$line = array(
			'url'      => (string) $url,
			'ours'     => $ours,
			'loopback' => wp_parse_url( (string) $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ),
		);

		$dir = WP_CONTENT_DIR . '/uploads/perf3d-e2e-outbound';
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir, 0777, true );
		}
		file_put_contents( $dir . '/requests.jsonl', wp_json_encode( $line ) . "\n", FILE_APPEND | LOCK_EX );

		return $preempt;
	},
	PHP_INT_MAX,
	3
);
