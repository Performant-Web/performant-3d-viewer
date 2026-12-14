<?php
/**
 * Test-only content for tests/e2e/org/frontend-zero.spec.ts, run with `wp eval-file … setup|teardown`.
 *
 * Setup makes a simple product with two images and no models, a post and a page, and prints the five
 * front-end URLs without a model as JSON: the home page, the shop page, that product, the post, the page.
 * Teardown removes what setup made.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.

require_once ABSPATH . 'wp-admin/includes/image.php';

$perf3d_marker = 'perf3d_e2e_frontend_zero';
$perf3d_soon   = 'perf3d_e2e_frontend_zero_coming_soon';

// WooCommerce's "coming soon" mode hides the store from logged-out visitors; the spec shops logged out.
if ( 'setup' === ( $args[0] ?? '' ) && false === get_option( $perf3d_soon ) ) {
	update_option( $perf3d_soon, get_option( 'woocommerce_coming_soon', 'no' ) );
	update_option( 'woocommerce_coming_soon', 'no' );
} elseif ( 'teardown' === ( $args[0] ?? '' ) && false !== get_option( $perf3d_soon ) ) {
	update_option( 'woocommerce_coming_soon', get_option( $perf3d_soon ) );
	delete_option( $perf3d_soon );
}

foreach ( get_posts( array( 'post_type' => array( 'product', 'attachment', 'post', 'page' ), 'post_status' => 'any', 'meta_key' => $perf3d_marker, 'numberposts' => -1 ) ) as $perf3d_old ) {
	'attachment' === $perf3d_old->post_type ? wp_delete_attachment( $perf3d_old->ID, true ) : wp_delete_post( $perf3d_old->ID, true );
}

if ( 'setup' !== ( $args[0] ?? '' ) ) {
	return;
}

$perf3d_image = static function ( string $name, array $rgb ) use ( $perf3d_marker ): int {
	$uploads = wp_upload_dir();
	$file    = $uploads['path'] . '/' . $name;
	$image   = imagecreatetruecolor( 400, 400 );
	imagefill( $image, 0, 0, (int) imagecolorallocate( $image, ...$rgb ) );
	imagepng( $image, $file );
	$id = wp_insert_attachment(
		array(
			'post_title'     => pathinfo( $name, PATHINFO_FILENAME ),
			'post_mime_type' => 'image/png',
			'post_status'    => 'inherit',
			'guid'           => $uploads['url'] . '/' . $name,
		),
		$file
	);
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	update_post_meta( $id, $perf3d_marker, 1 );
	return $id;
};

$perf3d_post = static function ( string $type ) use ( $perf3d_marker ): int {
	return (int) wp_insert_post(
		array(
			'post_type'    => $type,
			'post_status'  => 'publish',
			'post_title'   => "perf3d e2e frontend-zero $type",
			'post_content' => '<!-- wp:paragraph --><p>A ' . $type . ' without a model.</p><!-- /wp:paragraph -->',
			'meta_input'   => array( $perf3d_marker => 1 ),
		)
	);
};

$perf3d_product = new WC_Product_Simple();
$perf3d_product->set_name( 'perf3d e2e frontend-zero product' );
$perf3d_product->set_status( 'publish' );
$perf3d_product->set_regular_price( '10' );
$perf3d_product->set_image_id( $perf3d_image( 'perf3d-frontend-zero-first.png', array( 214, 96, 72 ) ) );
$perf3d_product->set_gallery_image_ids( array( $perf3d_image( 'perf3d-frontend-zero-second.png', array( 72, 140, 214 ) ) ) );
$perf3d_product_id = $perf3d_product->save();
update_post_meta( $perf3d_product_id, $perf3d_marker, 1 );

echo wp_json_encode(
	array(
		'home'    => home_url( '/' ),
		'shop'    => wc_get_page_permalink( 'shop' ),
		'product' => get_permalink( $perf3d_product_id ),
		'post'    => get_permalink( $perf3d_post( 'post' ) ),
		'page'    => get_permalink( $perf3d_post( 'page' ) ),
	)
);
