<?php
/**
 * Test-only content for tests/e2e/block-product.spec.ts (#83), run with `wp eval-file … setup|teardown`.
 *
 * Setup copies two fixture models and a poster into uploads, makes their attachments directly, and, when
 * WooCommerce is active, a product whose "3D models" box holds the GLB then the glTF ("product") and a
 * product without models ("plain"). It prints their URLs as JSON. The spec saves the template itself.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.

require_once ABSPATH . 'wp-admin/includes/image.php';

$perf3d_marker = 'perf3d_e2e_block_product';

foreach ( get_posts( array( 'post_type' => array( 'product', 'attachment' ), 'post_status' => 'any', 'meta_key' => $perf3d_marker, 'numberposts' => -1 ) ) as $perf3d_old ) {
	'attachment' === $perf3d_old->post_type ? wp_delete_attachment( $perf3d_old->ID, true ) : wp_delete_post( $perf3d_old->ID, true );
}

if ( 'setup' !== ( $args[0] ?? '' ) || ! class_exists( 'WC_Product_Simple' ) ) {
	echo '{}';
	return;
}

$perf3d_attach = static function ( string $source, string $name, string $mime ) use ( $perf3d_marker ): int {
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
	if ( str_starts_with( $mime, 'image/' ) ) {
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	}
	update_post_meta( $id, $perf3d_marker, 1 );
	return $id;
};

$perf3d_product = static function ( string $name ) use ( $perf3d_marker ): int {
	$product = new WC_Product_Simple();
	$product->set_name( $name );
	$product->set_status( 'publish' );
	$product->set_regular_price( '10' );
	$id = $product->save();
	update_post_meta( $id, $perf3d_marker, 1 );
	return $id;
};

$perf3d_models = dirname( __DIR__, 2 ) . '/fixtures/models';
$perf3d_box    = $perf3d_attach( $perf3d_models . '/Box.glb', 'perf3d-e2e-bp-box.glb', 'model/gltf-binary' );
$perf3d_gltf   = $perf3d_attach( $perf3d_models . '/BoxTextured.gltf', 'perf3d-e2e-bp-box.gltf', 'model/gltf+json' );
$perf3d_poster = $perf3d_attach( ABSPATH . 'wp-admin/images/w-logo-blue.png', 'perf3d-e2e-bp-poster.png', 'image/png' );

$perf3d_ids = array(
	'product' => $perf3d_product( 'perf3d e2e block product' ),
	'plain'   => $perf3d_product( 'perf3d e2e block plain' ),
);
update_post_meta(
	$perf3d_ids['product'],
	'_perf3d_models',
	array(
		array( 'id' => $perf3d_box, 'poster' => $perf3d_poster, 'after' => 0 ),
		array( 'id' => $perf3d_gltf, 'poster' => $perf3d_poster, 'after' => 0 ),
	)
);

echo wp_json_encode( array_map( 'get_permalink', $perf3d_ids ) );
