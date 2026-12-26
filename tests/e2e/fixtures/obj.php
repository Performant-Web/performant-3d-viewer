<?php
/**
 * Test-only content for tests/e2e/obj.spec.ts, run with `wp eval-file … setup|teardown`.
 *
 * Setup uploads CheckerCube: its MTL and texture first, under the names its OBJ gives, so the conversion finds them.
 * It also uploads a copy of the OBJ whose MTL is not in the media library, so it converts with the default material.
 * Each OBJ goes into the "3D models" box of a published product, with a poster, and the setup prints the products' IDs
 * and URLs as JSON. Teardown deletes all of it, and the GLBs the conversion made with it.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.

require_once ABSPATH . 'wp-admin/includes/image.php';

$perf3d_marker = 'perf3d_e2e_obj';

foreach ( get_posts( array( 'post_type' => array( 'product', 'attachment' ), 'post_status' => 'any', 'meta_key' => $perf3d_marker, 'numberposts' => -1 ) ) as $perf3d_old ) {
	'attachment' === $perf3d_old->post_type ? wp_delete_attachment( $perf3d_old->ID, true ) : wp_delete_post( $perf3d_old->ID, true );
}

if ( 'setup' !== ( $args[0] ?? '' ) ) {
	return;
}

$perf3d_models = dirname( __DIR__, 2 ) . '/fixtures/models';

$perf3d_upload = static function ( string $source, string $name, string $mime ) use ( $perf3d_marker ): int {
	$uploads = wp_upload_dir();
	$file    = $uploads['path'] . '/' . $name;
	copy( $source, $file );
	$id = wp_insert_attachment(
		array(
			'post_title'     => pathinfo( $name, PATHINFO_FILENAME ),
			'post_mime_type' => $mime,
			'post_status'    => 'inherit',
			'guid'           => $uploads['url'] . '/' . $name,
		),
		$file
	);
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	update_post_meta( $id, $perf3d_marker, 1 );
	return $id;
};

// The MTL and texture first: the OBJ's upload converts it using the media library's files of these names.
$perf3d_upload( $perf3d_models . '/CheckerCube.mtl', 'CheckerCube.mtl', 'model/mtl' );
$perf3d_upload( $perf3d_models . '/checker.png', 'checker.png', 'image/png' );
$perf3d_textured = $perf3d_upload( $perf3d_models . '/CheckerCube.obj', 'perf3d-e2e-obj-CheckerCube.obj', 'model/obj' );

// The same OBJ naming a MTL that is not in the library.
$perf3d_source = sys_get_temp_dir() . '/perf3d-e2e-obj-missing.obj';
file_put_contents( $perf3d_source, str_replace( 'mtllib CheckerCube.mtl', 'mtllib CheckerCubeMissing.mtl', (string) file_get_contents( $perf3d_models . '/CheckerCube.obj' ) ) );
$perf3d_missing = $perf3d_upload( $perf3d_source, 'perf3d-e2e-obj-missing.obj', 'model/obj' );
wp_delete_file( $perf3d_source );

$perf3d_poster = $perf3d_upload( ABSPATH . 'wp-admin/images/w-logo-blue.png', 'perf3d-e2e-obj-poster.png', 'image/png' );
$perf3d_main   = $perf3d_upload( ABSPATH . 'wp-admin/images/w-logo-blue.png', 'perf3d-e2e-obj-main.png', 'image/png' );

$perf3d_product = static function ( string $name, int $model ) use ( $perf3d_marker, $perf3d_poster, $perf3d_main ): int {
	$product = new WC_Product_Simple();
	$product->set_name( $name );
	$product->set_status( 'publish' );
	$product->set_image_id( $perf3d_main );
	$product->save();
	update_post_meta( $product->get_id(), $perf3d_marker, 1 );
	\Performant\ThreeDViewer\ProductModels::set( $product->get_id(), array( array( 'id' => $model, 'poster' => $perf3d_poster, 'after' => 1 ) ) );
	return $product->get_id();
};

$perf3d_textured_id = $perf3d_product( 'perf3d e2e obj textured', $perf3d_textured );
$perf3d_missing_id  = $perf3d_product( 'perf3d e2e obj missing mtl', $perf3d_missing );

echo wp_json_encode(
	array(
		'textured'    => $perf3d_textured_id,
		'texturedUrl' => get_permalink( $perf3d_textured_id ),
		'missing'     => $perf3d_missing_id,
		'missingUrl'  => get_permalink( $perf3d_missing_id ),
		'meta'        => wp_get_attachment_metadata( $perf3d_textured ),
		'models'      => get_post_meta( $perf3d_textured_id, '_perf3d_models', true ),
	)
);
