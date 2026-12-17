<?php
/**
 * Test-only helper for tests/e2e/org/security.spec.ts (performant-3d-viewer#47), run with
 * `wp eval-file … <action>`:
 *
 * - setup <password>: a product with a model, an STL in the "Convert again" state, and one user per role
 *   the spec calls as; prints their IDs as JSON.
 * - state: a hash of every product's _perf3d_models meta, every perf3d_ option, the number of
 *   attachments with a 3D MIME type, and for every STL its perf3d_glb and perf3d_glb_error metadata and the
 *   files derived from it, with the parts, as JSON.
 * - stl-reset <STL attachment ID>: puts the STL back in the setup state (no GLB, the error metadata).
 * - nonce <user ID> <logged-in cookie> <action,action,…>: the nonces that user's browser session would get.
 * - entry-points: every wp_ajax_*, wp_ajax_nopriv_*, admin_post_* and admin_post_nopriv_* action
 *   with a callback in our namespace, as JSON. Run with `--context=admin`, so admin-only hooks are added.
 * - teardown: deletes the product, the users and everything they uploaded.
 *
 * tests/ never ships.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.

use Performant\ThreeDViewer\Formats;

require_once ABSPATH . 'wp-admin/includes/user.php';

$perf3d_marker = 'perf3d_e2e_security';
$perf3d_roles  = array( 'subscriber', 'contributor', 'author', 'shop_manager' );
$perf3d_action = $args[0] ?? '';

if ( 'state' === $perf3d_action ) {
	global $wpdb;
	$perf3d_models = array();
	foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $perf3d_id ) {
		$perf3d_models[ $perf3d_id ] = get_post_meta( $perf3d_id, '_perf3d_models', true );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- test-only, reads every option of ours.
	$perf3d_options = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name", $wpdb->esc_like( 'perf3d_' ) . '%' ), ARRAY_A );
	$perf3d_files   = count( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'post_mime_type' => array_values( Formats::MIME_TYPES ), 'numberposts' => -1, 'fields' => 'ids' ) ) );
	$perf3d_stls    = array();
	foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'post_mime_type' => Formats::MIME_TYPES['stl'], 'numberposts' => -1, 'fields' => 'ids' ) ) as $perf3d_id ) {
		$perf3d_meta               = wp_get_attachment_metadata( $perf3d_id );
		$perf3d_stls[ $perf3d_id ] = array(
			'perf3d_glb'       => $perf3d_meta['perf3d_glb'] ?? null,
			'perf3d_glb_error' => $perf3d_meta['perf3d_glb_error'] ?? null,
			'derived'          => array_map( 'basename', (array) glob( get_attached_file( $perf3d_id ) . '.glb*' ) ),
		);
	}
	$perf3d_parts   = array(
		'models'      => $perf3d_models,
		'options'     => $perf3d_options,
		'attachments' => $perf3d_files,
		'stls'        => $perf3d_stls,
	);
	echo wp_json_encode( array( 'hash' => md5( (string) wp_json_encode( $perf3d_parts ) ) ) + $perf3d_parts );
	return;
}

if ( 'nonce' === $perf3d_action ) {
	// wp_create_nonce() ties a nonce to the user and their session token, read from the logged-in cookie.
	$_COOKIE[ LOGGED_IN_COOKIE ] = (string) ( $args[2] ?? '' );
	wp_set_current_user( (int) ( $args[1] ?? 0 ) );
	$perf3d_nonces = array();
	foreach ( explode( ',', (string) ( $args[3] ?? '' ) ) as $perf3d_nonce_action ) {
		$perf3d_nonces[ $perf3d_nonce_action ] = wp_create_nonce( $perf3d_nonce_action );
	}
	echo wp_json_encode( $perf3d_nonces );
	return;
}

if ( 'entry-points' === $perf3d_action ) {
	global $wp_filter;
	$perf3d_ours  = static function ( $callback ): bool {
		if ( is_string( $callback ) ) {
			$name = $callback;
		} elseif ( is_array( $callback ) && isset( $callback[0] ) ) {
			$name = is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0];
		} elseif ( $callback instanceof Closure ) {
			$name = ( new ReflectionFunction( $callback ) )->getNamespaceName() . '\\';
		} else {
			$name = is_object( $callback ) ? get_class( $callback ) : '';
		}
		return 0 === stripos( ltrim( $name, '\\' ), 'Performant\\ThreeDViewer\\' );
	};
	$perf3d_found = array();
	foreach ( $wp_filter as $perf3d_hook => $perf3d_filter ) {
		if ( ! preg_match( '/^(wp_ajax_nopriv_|wp_ajax_|admin_post_nopriv_|admin_post_)(.+)$/', (string) $perf3d_hook, $perf3d_match ) ) {
			continue;
		}
		foreach ( $perf3d_filter->callbacks as $perf3d_priority ) {
			foreach ( $perf3d_priority as $perf3d_entry ) {
				if ( $perf3d_ours( $perf3d_entry['function'] ) ) {
					$perf3d_found[ $perf3d_hook ] = array(
						'hook'   => $perf3d_hook,
						'kind'   => str_starts_with( $perf3d_match[1], 'wp_ajax' ) ? 'ajax' : 'admin-post',
						'action' => $perf3d_match[2],
					);
				}
			}
		}
	}
	echo wp_json_encode( array_values( $perf3d_found ) );
	return;
}

if ( 'stl-reset' === $perf3d_action ) {
	$perf3d_stl_id = (int) ( $args[1] ?? 0 );
	foreach ( (array) glob( get_attached_file( $perf3d_stl_id ) . '.glb*' ) as $perf3d_derived ) {
		wp_delete_file( $perf3d_derived );
	}
	wp_update_attachment_metadata( $perf3d_stl_id, array( 'perf3d_glb_error' => 'The STL file could not be read' ) );
	return;
}

// Setup and teardown both start from nothing of ours.
foreach ( $perf3d_roles as $perf3d_role ) {
	$perf3d_user = get_user_by( 'login', 'perf3d_sec_' . $perf3d_role );
	if ( $perf3d_user ) {
		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'author' => $perf3d_user->ID, 'numberposts' => -1 ) ) as $perf3d_post ) {
			wp_delete_attachment( $perf3d_post->ID, true );
		}
		wp_delete_user( $perf3d_user->ID );
	}
}
foreach ( get_posts( array( 'post_type' => array( 'product', 'attachment' ), 'post_status' => 'any', 'meta_key' => $perf3d_marker, 'numberposts' => -1 ) ) as $perf3d_post ) {
	'attachment' === $perf3d_post->post_type ? wp_delete_attachment( $perf3d_post->ID, true ) : wp_delete_post( $perf3d_post->ID, true );
}

if ( 'setup' !== $perf3d_action ) {
	return;
}

$perf3d_uploads = wp_upload_dir();
$perf3d_file    = $perf3d_uploads['path'] . '/perf3d-secret-model.glb';
copy( dirname( __DIR__, 2 ) . '/fixtures/models/Box.glb', $perf3d_file );
$perf3d_model = wp_insert_attachment(
	array(
		'post_title'     => 'perf3d-secret-model',
		'post_mime_type' => 'model/gltf-binary',
		'post_status'    => 'inherit',
		'guid'           => $perf3d_uploads['url'] . '/perf3d-secret-model.glb',
	),
	$perf3d_file
);
update_post_meta( $perf3d_model, $perf3d_marker, 1 );

// An STL that "Convert again" would change: no GLB, and the error the first conversion left.
$perf3d_stl_file = $perf3d_uploads['path'] . '/perf3d-secret-stl.stl';
copy( dirname( __DIR__, 2 ) . '/fixtures/models/ChamferCube.stl', $perf3d_stl_file );
$perf3d_stl = wp_insert_attachment(
	array(
		'post_title'     => 'perf3d-secret-stl',
		'post_mime_type' => Formats::MIME_TYPES['stl'],
		'post_status'    => 'inherit',
		'guid'           => $perf3d_uploads['url'] . '/perf3d-secret-stl.stl',
	),
	$perf3d_stl_file
);
update_post_meta( $perf3d_stl, $perf3d_marker, 1 );
wp_update_attachment_metadata( $perf3d_stl, array( 'perf3d_glb_error' => 'The STL file could not be read' ) );

$perf3d_product = new WC_Product_Simple();
$perf3d_product->set_name( 'perf3d e2e security' );
$perf3d_product->set_status( 'publish' );
$perf3d_product->save();
update_post_meta( $perf3d_product->get_id(), $perf3d_marker, 1 );
// A saved model, so there is something a refusal could leak or a bad handler could change.
Performant\ThreeDViewer\ProductModels::set( $perf3d_product->get_id(), array( array( 'id' => $perf3d_model ) ) );

$perf3d_users = array();
foreach ( $perf3d_roles as $perf3d_role ) {
	$perf3d_users[ $perf3d_role ] = wp_insert_user(
		array(
			'user_login' => 'perf3d_sec_' . $perf3d_role,
			'user_pass'  => (string) ( $args[1] ?? wp_generate_password() ),
			'user_email' => 'perf3d_sec_' . $perf3d_role . '@example.org',
			'role'       => $perf3d_role,
		)
	);
}

echo wp_json_encode(
	array(
		'product'  => $perf3d_product->get_id(),
		'model'    => $perf3d_model,
		'stl'      => $perf3d_stl,
		'modelUrl' => wp_get_attachment_url( $perf3d_model ),
		'users'    => $perf3d_users,
	)
);
