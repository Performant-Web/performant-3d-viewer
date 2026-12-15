<?php
/**
 * Test-only content for tests/e2e/viewer.spec.ts, run with `wp eval-file … setup|teardown`.
 *
 * Setup copies the fixture models and a poster into uploads, makes their attachments directly (the
 * upload MIME rules are #2's, not this test's), and pages with the shortcode. It prints their IDs and URLs as JSON.
 * tests/e2e/viewer-failure.spec.ts uses it too, for its "corrupt" page: a GLB cut short after 1,024 bytes (#79).
 * For tests/e2e/shortcode-product.spec.ts (#67), when WooCommerce is active: a product whose content is
 * `[performant_3d_viewer]` and whose "3D models" box holds the GLB, then the glTF ("product"), and a page
 * with the same shortcode and no product ("noid").
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.

require_once ABSPATH . 'wp-admin/includes/image.php';

$perf3d_marker = 'perf3d_e2e_viewer';

foreach ( get_posts( array( 'post_type' => array( 'page', 'product', 'attachment' ), 'post_status' => 'any', 'meta_key' => $perf3d_marker, 'numberposts' => -1 ) ) as $perf3d_old ) {
	'attachment' === $perf3d_old->post_type ? wp_delete_attachment( $perf3d_old->ID, true ) : wp_delete_post( $perf3d_old->ID, true );
}

if ( 'setup' !== ( $args[0] ?? '' ) ) {
	return;
}

$perf3d_attach = static function ( string $source, string $name, string $mime, bool $copy = true ) use ( $perf3d_marker ): int {
	$uploads = wp_upload_dir();
	$file    = $uploads['path'] . '/' . $name;
	if ( $copy ) {
		copy( $source, $file );
	}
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

$perf3d_page = static function ( string $title, string $content ) use ( $perf3d_marker ): int {
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $content ) );
	update_post_meta( $id, $perf3d_marker, 1 );
	return $id;
};

$perf3d_models = dirname( __DIR__, 2 ) . '/fixtures/models';
$perf3d_box    = $perf3d_attach( $perf3d_models . '/Box.glb', 'perf3d-e2e-box.glb', 'model/gltf-binary' );
$perf3d_draco  = $perf3d_attach( $perf3d_models . '/Box-draco.glb', 'perf3d-e2e-box-draco.glb', 'model/gltf-binary' );
$perf3d_ktx2   = $perf3d_attach( $perf3d_models . '/BoxTextured-ktx2.glb', 'perf3d-e2e-box-ktx2.glb', 'model/gltf-binary' );
$perf3d_gltf   = $perf3d_attach( $perf3d_models . '/BoxTextured.gltf', 'perf3d-e2e-box.gltf', 'model/gltf+json' );
$perf3d_gone   = $perf3d_attach( '', 'perf3d-e2e-missing.glb', 'model/gltf-binary', false );
// A valid header and a body cut short: the file downloads, then the library can't parse it (#79).
$perf3d_cut = wp_upload_dir()['path'] . '/perf3d-e2e-corrupt.glb';
file_put_contents( $perf3d_cut, (string) file_get_contents( $perf3d_models . '/Box.glb', false, null, 0, 1024 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- test fixture, a local file.
$perf3d_corrupt = $perf3d_attach( '', 'perf3d-e2e-corrupt.glb', 'model/gltf-binary', false );
$perf3d_poster = $perf3d_attach( ABSPATH . 'wp-admin/images/w-logo-blue.png', 'perf3d-e2e-poster.png', 'image/png' );

$perf3d_ids = array(
	'box'     => $perf3d_page( 'perf3d e2e box', sprintf( '[performant_3d_viewer id="%d" poster="%d"]', $perf3d_box, $perf3d_poster ) ),
	'draco'   => $perf3d_page( 'perf3d e2e draco', sprintf( '[performant_3d_viewer id="%d"]', $perf3d_draco ) ),
	'ktx2'    => $perf3d_page( 'perf3d e2e ktx2', sprintf( '[performant_3d_viewer id="%d"]', $perf3d_ktx2 ) ),
	'gltf'    => $perf3d_page( 'perf3d e2e gltf', sprintf( '[performant_3d_viewer id="%d" poster="%d"]', $perf3d_gltf, $perf3d_poster ) ),
	'missing' => $perf3d_page( 'perf3d e2e missing', sprintf( '[performant_3d_viewer id="%d" poster="%d"]', $perf3d_gone, $perf3d_poster ) ),
	'corrupt' => $perf3d_page( 'perf3d e2e corrupt', sprintf( '[performant_3d_viewer id="%d" poster="%d"]', $perf3d_corrupt, $perf3d_poster ) ),
	'plain'   => $perf3d_page( 'perf3d e2e plain', 'No model here.' ),
	'noid'    => $perf3d_page( 'perf3d e2e noid', '[performant_3d_viewer class="perf3d-e2e-shortcode"]' ),
);

if ( class_exists( 'WC_Product_Simple' ) ) {
	$perf3d_product = new WC_Product_Simple();
	$perf3d_product->set_name( 'perf3d e2e shortcode product' );
	$perf3d_product->set_status( 'publish' );
	$perf3d_product->set_regular_price( '10' );
	$perf3d_product->set_description( '[performant_3d_viewer class="perf3d-e2e-shortcode"]' );
	$perf3d_ids['product'] = $perf3d_product->save();
	update_post_meta( $perf3d_ids['product'], $perf3d_marker, 1 );
	update_post_meta(
		$perf3d_ids['product'],
		'_perf3d_models',
		array(
			array( 'id' => $perf3d_box, 'poster' => $perf3d_poster, 'after' => 0 ),
			array( 'id' => $perf3d_gltf, 'poster' => $perf3d_poster, 'after' => 0 ),
		)
	);
}

echo wp_json_encode( array_map( 'get_permalink', $perf3d_ids ) );
