<?php
/**
 * Test-only leftover scan for tests/e2e/org/lifecycle.spec.ts (factory QUALITY §3.1, #43, #126), run with
 * `wp eval-file … scan [attachment IDs…] [GLB paths…]` (a number is an ID, anything else a path relative
 * to the uploads folder), or `wp eval-file … glb <STL or OBJ attachment ID>`. tests/ never ships (.distignore).
 * It changes nothing.
 *
 * scan prints JSON with:
 *
 * - leftovers: everything of ours still stored, as "where: name" lines: options, post and user meta,
 *   cron hooks and uploads folders on every site of a network, the perf3d_glb, perf3d_glb_error and
 *   perf3d_obj_missing keys in each STL or OBJ attachment's metadata, each GLB path given that still exists, network options, and tables;
 * - kept: for each attachment ID given, whether the attachment and its file still exist (SPEC §10).
 *
 * glb prints the STL's or OBJ's derived GLB, { "glb": path or null, "exists": bool }, so the spec can check the
 * conversion happened before uninstall and keep the path for the scan after it.
 *
 * Other specs' test markers (perf3d_e2e_…) and results folders (uploads/perf3d-e2e) are the tests',
 * not the plugin's, so the scan leaves them out.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a leftover scan reads the tables themselves.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only table names are interpolated.

global $wpdb;

if ( 'glb' === ( $args[0] ?? '' ) ) {
	$perf3d_stl = wp_get_attachment_metadata( (int) ( $args[1] ?? 0 ), true );
	$perf3d_glb = is_array( $perf3d_stl ) && is_string( $perf3d_stl['perf3d_glb'] ?? null ) ? $perf3d_stl['perf3d_glb'] : null;
	echo wp_json_encode(
		array(
			'glb'    => $perf3d_glb,
			'exists' => null !== $perf3d_glb && file_exists( wp_upload_dir( null, false )['basedir'] . '/' . $perf3d_glb ),
		)
	);
	return;
}

$perf3d_ids   = array();
$perf3d_paths = array();
foreach ( array_slice( $args, 1 ) as $perf3d_arg ) {
	if ( ctype_digit( (string) $perf3d_arg ) ) {
		$perf3d_ids[] = (int) $perf3d_arg;
	} else {
		$perf3d_paths[] = (string) $perf3d_arg;
	}
}

$perf3d_option = '/^(_site)?(_transient_(timeout_)?)?_?perf3d_/';
$perf3d_meta   = '/^_?perf3d_/';
$perf3d_test   = '/perf3d_e2e/';
$perf3d_found  = array();

$perf3d_report = static function ( string $where, array $names, string $pattern ) use ( &$perf3d_found, $perf3d_test ): void {
	foreach ( array_unique( $names ) as $name ) {
		if ( preg_match( $pattern, (string) $name ) && ! preg_match( $perf3d_test, (string) $name ) ) {
			$perf3d_found[] = "{$where}: {$name}";
		}
	}
};

$perf3d_scan_site = static function ( string $site ) use ( $wpdb, $perf3d_report, $perf3d_option, $perf3d_meta, $perf3d_paths, &$perf3d_found ): void {
	$like = '%perf3d\_%';
	$perf3d_report( "{$site} options", $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ), $perf3d_option );
	$perf3d_report( "{$site} postmeta", $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $like ) ), $perf3d_meta );
	$hooks = array();
	foreach ( (array) _get_cron_array() as $events ) {
		$hooks = array_merge( $hooks, array_keys( (array) $events ) );
	}
	$perf3d_report( "{$site} cron", $hooks, '/^perf3d_/' );
	$base = wp_upload_dir( null, false )['basedir'];
	foreach ( (array) glob( $base . '/*perf3d*', GLOB_ONLYDIR ) as $dir ) {
		if ( ! str_starts_with( basename( $dir ), 'perf3d-e2e' ) ) {
			$perf3d_found[] = "{$site} uploads: " . basename( $dir );
		}
	}
	foreach ( $perf3d_paths as $path ) {
		if ( file_exists( $base . '/' . $path ) ) {
			$perf3d_found[] = "{$site} uploads: {$path}";
		}
	}
	// SPEC §7 "Uninstall": the keys live inside _wp_attachment_metadata, which the meta key scan can't see.
	$models = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'any',
			'post_mime_type' => 'model/stl,model/obj',
			'fields'         => 'ids',
			'numberposts'    => -1,
		)
	);
	foreach ( $models as $id ) {
		$metadata = wp_get_attachment_metadata( (int) $id, true );
		foreach ( array( 'perf3d_glb', 'perf3d_glb_error', 'perf3d_obj_missing' ) as $key ) {
			if ( is_array( $metadata ) && array_key_exists( $key, $metadata ) ) {
				$perf3d_found[] = "{$site} attachment meta: {$key} (#{$id})";
			}
		}
	}
};

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $perf3d_site ) {
		switch_to_blog( (int) $perf3d_site );
		try {
			$perf3d_scan_site( "site {$perf3d_site}" );
		} finally {
			restore_current_blog();
		}
	}
	$perf3d_report( 'sitemeta', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", '%perf3d\_%' ) ), $perf3d_option );
} else {
	$perf3d_scan_site( 'site' );
}

$perf3d_report( 'usermeta', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", '%perf3d\_%' ) ), $perf3d_meta );
foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', '%perf3d%' ) ) as $perf3d_table ) {
	$perf3d_found[] = "table: {$perf3d_table}";
}

$perf3d_kept = array();
foreach ( $perf3d_ids as $perf3d_id ) {
	$perf3d_file               = get_attached_file( (int) $perf3d_id );
	$perf3d_kept[ $perf3d_id ] = array(
		'attachment' => 'attachment' === get_post_type( (int) $perf3d_id ),
		'file'       => is_string( $perf3d_file ) && file_exists( $perf3d_file ),
	);
}

echo wp_json_encode(
	array(
		'leftovers' => $perf3d_found,
		'kept'      => (object) $perf3d_kept,
	)
);
