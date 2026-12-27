<?php
/**
 * Test-only content for tests/e2e/gallery.spec.ts, run with `wp eval-file … setup|teardown`.
 *
 * Setup makes a GLB attachment directly (the upload MIME rules are #2's), a poster, two product images,
 * and three products: two images with the model after the first image ("model"), the same images and no
 * model ("plain"), and the model with no images ("noimages"). It prints their URLs as JSON.
 * For tests/e2e/viewer-failure.spec.ts (#79), two more like "model" whose model fails: a GLB cut short
 * after 1,024 bytes ("corrupt") and one whose file isn't there ("missing").
 * For #56, a variable product with the model before the main image and two variations ("variable").
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.

require_once ABSPATH . 'wp-admin/includes/image.php';

$perf3d_marker = 'perf3d_e2e_gallery';
$perf3d_soon   = 'perf3d_e2e_gallery_coming_soon';

// WooCommerce's "coming soon" mode hides the store from logged-out visitors; the spec shops logged out.
if ( 'setup' === ( $args[0] ?? '' ) && false === get_option( $perf3d_soon ) ) {
	update_option( $perf3d_soon, get_option( 'woocommerce_coming_soon', 'no' ) );
	update_option( 'woocommerce_coming_soon', 'no' );
} elseif ( 'teardown' === ( $args[0] ?? '' ) && false !== get_option( $perf3d_soon ) ) {
	update_option( 'woocommerce_coming_soon', get_option( $perf3d_soon ) );
	delete_option( $perf3d_soon );
}

foreach ( get_posts( array( 'post_type' => array( 'product', 'attachment' ), 'post_status' => 'any', 'meta_key' => $perf3d_marker, 'numberposts' => -1 ) ) as $perf3d_old ) {
	'attachment' === $perf3d_old->post_type ? wp_delete_attachment( $perf3d_old->ID, true ) : wp_delete_post( $perf3d_old->ID, true );
}

if ( 'setup' !== ( $args[0] ?? '' ) ) {
	return;
}

// A plain 800 × 800 square of one colour, so each image is easy to tell apart in screenshots.
$perf3d_square = static function ( int $red, int $green, int $blue ): string {
	$file  = get_temp_dir() . 'perf3d-square.png';
	$image = imagecreatetruecolor( 800, 800 );
	imagefill( $image, 0, 0, (int) imagecolorallocate( $image, $red, $green, $blue ) );
	imagepng( $image, $file );
	return $file;
};

// $source '' attaches a file that is already in place, or that isn't there at all.
$perf3d_attach = static function ( string $source, string $name, string $mime ) use ( $perf3d_marker ): int {
	$uploads = wp_upload_dir();
	$file    = $uploads['path'] . '/' . $name;
	if ( '' !== $source ) {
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

$perf3d_product = static function ( string $name, array $images, array $models ) use ( $perf3d_marker ): int {
	$product = new WC_Product_Simple();
	$product->set_name( $name );
	$product->set_status( 'publish' );
	$product->set_regular_price( '10' );
	$product->set_image_id( $images[0] ?? 0 );
	$product->set_gallery_image_ids( array_slice( $images, 1 ) );
	$id = $product->save();
	update_post_meta( $id, $perf3d_marker, 1 );
	if ( array() !== $models ) {
		update_post_meta( $id, '_perf3d_models', $models );
	}
	return $id;
};

$perf3d_box    = dirname( __DIR__, 2 ) . '/fixtures/models/Box.glb';
$perf3d_model  = $perf3d_attach( $perf3d_box, 'perf3d-gallery-box.glb', 'model/gltf-binary' );
$perf3d_poster = $perf3d_attach( ABSPATH . 'wp-admin/images/w-logo-blue.png', 'perf3d-gallery-poster.png', 'image/png' );
$perf3d_first  = $perf3d_attach( $perf3d_square( 214, 96, 72 ), 'perf3d-gallery-first.png', 'image/png' );
$perf3d_second = $perf3d_attach( $perf3d_square( 72, 140, 214 ), 'perf3d-gallery-second.png', 'image/png' );
$perf3d_slides = static fn ( int $model ): array => array(
	array(
		'id'     => $model,
		'poster' => $perf3d_poster,
		'after'  => 1,
	),
);

// A valid header and a body cut short: the file downloads, then the library can't parse it (#79).
file_put_contents( wp_upload_dir()['path'] . '/perf3d-gallery-corrupt.glb', (string) file_get_contents( $perf3d_box, false, null, 0, 1024 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- test fixture, a local file.
$perf3d_corrupt = $perf3d_attach( '', 'perf3d-gallery-corrupt.glb', 'model/gltf-binary' );
$perf3d_missing = $perf3d_attach( '', 'perf3d-gallery-missing.glb', 'model/gltf-binary' );
$perf3d_images  = array( $perf3d_first, $perf3d_second );

// A variable product with the model before the main image (#56): "Red" has its own image, not in the
// gallery; "Blue" has the second gallery image.
$perf3d_variable = static function ( array $images, array $models, array $variation_images ) use ( $perf3d_marker ): int {
	$attribute = new WC_Product_Attribute();
	$attribute->set_name( 'Colour' );
	$attribute->set_options( array_keys( $variation_images ) );
	$attribute->set_visible( true );
	$attribute->set_variation( true );

	$product = new WC_Product_Variable();
	$product->set_name( 'perf3d e2e gallery variable' );
	$product->set_status( 'publish' );
	$product->set_image_id( $images[0] );
	$product->set_gallery_image_ids( array_slice( $images, 1 ) );
	$product->set_attributes( array( $attribute ) );
	$id = $product->save();
	update_post_meta( $id, $perf3d_marker, 1 );
	update_post_meta( $id, '_perf3d_models', $models );

	foreach ( $variation_images as $option => $image ) {
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $id );
		$variation->set_attributes( array( 'colour' => $option ) );
		$variation->set_regular_price( '10' );
		$variation->set_image_id( $image );
		update_post_meta( $variation->save(), $perf3d_marker, 1 );
	}
	WC_Product_Variable::sync( $id );
	return $id;
};

$perf3d_own = $perf3d_attach( $perf3d_square( 96, 180, 72 ), 'perf3d-gallery-variation.png', 'image/png' );

$perf3d_ids = array(
	'model'    => $perf3d_product( 'perf3d e2e gallery model', $perf3d_images, $perf3d_slides( $perf3d_model ) ),
	'noshot'   => $perf3d_product(
		'perf3d e2e gallery no screenshot',
		$perf3d_images,
		array(
			array(
				'id'         => $perf3d_model,
				'poster'     => $perf3d_poster,
				'after'      => 1,
				'screenshot' => false,
			),
		)
	),
	'plain'    => $perf3d_product( 'perf3d e2e gallery plain', $perf3d_images, array() ),
	'noimages' => $perf3d_product( 'perf3d e2e gallery no images', array(), $perf3d_slides( $perf3d_model ) ),
	'corrupt'  => $perf3d_product( 'perf3d e2e gallery corrupt', $perf3d_images, $perf3d_slides( $perf3d_corrupt ) ),
	'missing'  => $perf3d_product( 'perf3d e2e gallery missing', $perf3d_images, $perf3d_slides( $perf3d_missing ) ),
	'variable' => $perf3d_variable(
		$perf3d_images,
		array(
			array(
				'id'     => $perf3d_model,
				'poster' => $perf3d_poster,
				'after'  => 0,
			),
		),
		array(
			'Red'  => $perf3d_own,
			'Blue' => $perf3d_second,
		)
	),
);

echo wp_json_encode( array_map( 'get_permalink', $perf3d_ids ) );
