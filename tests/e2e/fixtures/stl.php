<?php
/**
 * Test-only content for tests/e2e/stl.spec.ts, run with `wp eval-file … setup|teardown`.
 *
 * Setup copies the STL fixture into uploads and generates its metadata, so StlAttachments makes its GLB,
 * then a page whose shortcode shows it, a poster image, and a published product with one image for the
 * panel. It prints the IDs and URLs as JSON. Teardown deletes all of it, and the STLs the spec uploaded.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.

require_once ABSPATH . 'wp-admin/includes/image.php';

$perf3d_marker = 'perf3d_e2e_stl';

$perf3d_old = get_posts( array( 'post_type' => array( 'page', 'product', 'attachment' ), 'post_status' => 'any', 'meta_key' => $perf3d_marker, 'numberposts' => -1 ) );
// The spec's uploads: their titles start with the prefix it gives the file name.
foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'post_mime_type' => 'model/stl', 'numberposts' => -1 ) ) as $perf3d_upload ) {
	if ( str_starts_with( $perf3d_upload->post_title, 'perf3d-e2e-stl-upload' ) ) {
		$perf3d_old[] = $perf3d_upload;
	}
}
foreach ( $perf3d_old as $perf3d_post ) {
	'attachment' === $perf3d_post->post_type ? wp_delete_attachment( $perf3d_post->ID, true ) : wp_delete_post( $perf3d_post->ID, true );
}

if ( 'setup' !== ( $args[0] ?? '' ) ) {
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
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	update_post_meta( $id, $perf3d_marker, 1 );
	return $id;
};

$perf3d_logo   = ABSPATH . 'wp-admin/images/w-logo-blue.png';
$perf3d_stl    = $perf3d_attach( dirname( __DIR__, 2 ) . '/fixtures/models/ChamferCube.stl', 'perf3d-e2e-stl.stl', 'model/stl' );
$perf3d_image  = $perf3d_attach( $perf3d_logo, 'perf3d-e2e-stl-main.png', 'image/png' );
$perf3d_poster = $perf3d_attach( $perf3d_logo, 'perf3d-e2e-stl-poster.png', 'image/png' );

$perf3d_page = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'perf3d e2e stl',
		'post_content' => sprintf( '[performant_3d_viewer id="%d"]', $perf3d_stl ),
	)
);
update_post_meta( $perf3d_page, $perf3d_marker, 1 );

$perf3d_product = new WC_Product_Simple();
$perf3d_product->set_name( 'perf3d e2e stl' );
$perf3d_product->set_status( 'publish' );
$perf3d_product->set_image_id( $perf3d_image );
$perf3d_product->save();
update_post_meta( $perf3d_product->get_id(), $perf3d_marker, 1 );

// An STL with no GLB, as if uploaded before the converter: its row in the panel shows the convert button.
$perf3d_bare = $perf3d_attach( dirname( __DIR__, 2 ) . '/fixtures/models/ChamferCube.stl', 'perf3d-e2e-stl-bare.stl', 'model/stl' );
$perf3d_meta = wp_get_attachment_metadata( $perf3d_bare );
unset( $perf3d_meta[ \Performant\ThreeDViewer\StlAttachments::META_GLB ] );
wp_update_attachment_metadata( $perf3d_bare, $perf3d_meta );

$perf3d_convert = new WC_Product_Simple();
$perf3d_convert->set_name( 'perf3d e2e stl convert' );
$perf3d_convert->set_status( 'publish' );
$perf3d_convert->save();
update_post_meta( $perf3d_convert->get_id(), $perf3d_marker, 1 );
\Performant\ThreeDViewer\ProductModels::set( $perf3d_convert->get_id(), array( array( 'id' => $perf3d_bare, 'poster' => 0, 'after' => 0 ) ) );

echo wp_json_encode(
	array(
		'page'        => get_permalink( $perf3d_page ),
		'product'     => $perf3d_product->get_id(),
		'productUrl'  => get_permalink( $perf3d_product->get_id() ),
		'convert'     => $perf3d_convert->get_id(),
		'glb'         => (string) ( wp_get_attachment_metadata( $perf3d_stl )['perf3d_glb'] ?? '' ),
	)
);
