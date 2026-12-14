<?php
/**
 * Test-only snapshot of the options table for tests/e2e/org/autoload.spec.ts (factory QUALITY §3, #49),
 * run with `wp eval-file …`. tests/ never ships (.distignore). It changes nothing.
 *
 * Prints JSON with:
 *
 * - autoloaded: every option wp_load_alloptions() loads on each request, name => bytes of its stored value;
 * - ours: every option of this plugin (perf3d_…, and its transients), autoloaded or not, with its size and
 *   the autoload flag as the options table holds it.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- reads the autoload flag, which no API returns.

global $wpdb;

$perf3d_autoloaded = array();
foreach ( wp_load_alloptions( true ) as $perf3d_name => $perf3d_value ) {
	$perf3d_autoloaded[ $perf3d_name ] = strlen( (string) $perf3d_value );
}

$perf3d_ours = array();
foreach ( array( 'perf3d\_%', '\_transient\_perf3d\_%', '\_transient\_timeout\_perf3d\_%', '\_site\_transient\_perf3d\_%', '\_site\_transient\_timeout\_perf3d\_%' ) as $perf3d_like ) {
	$perf3d_rows = $wpdb->get_results(
		$wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS size, autoload FROM {$wpdb->options} WHERE option_name LIKE %s", $perf3d_like ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name.
		ARRAY_A
	);
	foreach ( $perf3d_rows as $perf3d_row ) {
		$perf3d_ours[] = array(
			'name'     => $perf3d_row['option_name'],
			'size'     => (int) $perf3d_row['size'],
			'autoload' => $perf3d_row['autoload'],
		);
	}
}

echo wp_json_encode(
	array(
		'autoloaded' => (object) $perf3d_autoloaded,
		'ours'       => $perf3d_ours,
	)
);
