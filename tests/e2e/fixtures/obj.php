<?php
/**
 * Test-only content for tests/e2e/obj.spec.ts, run with `wp eval-file … setup|teardown`.
 *
 * Setup puts the MTL and the texture in the media library, then the OBJ (so its upload finds them), then a
 * second OBJ whose MTL is not in the library. Each goes on a product with two images and a poster, the
 * model after the first image. It prints the products' URLs as JSON.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.

require_once ABSPATH . 'wp-admin/includes/image.php';

$perf3d_marker = 'perf3d_e2e_obj';
$perf3d_soon   = 'perf3d_e2e_obj_coming_soon';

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

$perf3d_models = dirname( __DIR__, 2 ) . '/fixtures/models';

// A plain 800 × 800 square of one colour, so each image is easy to tell apart.
$perf3d_square = static function ( int $red, int $green, int $blue ): string {
	$file  = get_temp_dir() . 'perf3d-square.png';
	$image = imagecreatetruecolor( 800, 800 );
	imagefill( $image, 0, 0, (int) imagecolorallocate( $image, $red, $green, $blue ) );
	imagepng( $image, $file );
	return $file;
};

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
	// Images and OBJs get their metadata; ObjAttachments converts the OBJ here, as at an upload.
	if ( 'model/mtl' !== $mime ) {
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	}
	update_post_meta( $id, $perf3d_marker, 1 );
	return $id;
};

$perf3d_product = static function ( string $name, int $model ) use ( $perf3d_marker, $perf3d_attach, $perf3d_square ): int {
	$first  = $perf3d_attach( $perf3d_square( 214, 96, 72 ), 'perf3d-obj-first.png', 'image/png' );
	$second = $perf3d_attach( $perf3d_square( 72, 140, 214 ), 'perf3d-obj-second.png', 'image/png' );
	$poster = $perf3d_attach( ABSPATH . 'wp-admin/images/w-logo-blue.png', 'perf3d-obj-poster.png', 'image/png' );

	$product = new WC_Product_Simple();
	$product->set_name( $name );
	$product->set_status( 'publish' );
	$product->set_regular_price( '10' );
	$product->set_image_id( $first );
	$product->set_gallery_image_ids( array( $second ) );
	$id = $product->save();
	update_post_meta( $id, $perf3d_marker, 1 );
	update_post_meta(
		$id,
		'_perf3d_models',
		array(
			array(
				'id'     => $model,
				'poster' => $poster,
				'after'  => 1,
			),
		)
	);
	return $id;
};

// The MTL and the texture first, under the names the OBJ asks for.
$perf3d_attach( $perf3d_models . '/CheckerCube.mtl', 'CheckerCube.mtl', 'model/mtl' );
$perf3d_attach( $perf3d_models . '/checker.png', 'checker.png', 'image/png' );
$perf3d_obj = $perf3d_attach( $perf3d_models . '/CheckerCube.obj', 'perf3d-e2e-checker.obj', 'model/obj' );

// The same cube asking for an MTL that is not in the library.
$perf3d_bare = get_temp_dir() . 'perf3d-nomtl.obj';
file_put_contents( $perf3d_bare, str_replace( 'CheckerCube.mtl', 'NotInTheLibrary.mtl', (string) file_get_contents( $perf3d_models . '/CheckerCube.obj' ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- test fixture, a local file.
$perf3d_nomtl = $perf3d_attach( $perf3d_bare, 'perf3d-e2e-nomtl.obj', 'model/obj' );

echo wp_json_encode(
	array(
		'textured' => get_permalink( $perf3d_product( 'perf3d e2e obj textured', $perf3d_obj ) ),
		'nomtl'    => get_permalink( $perf3d_product( 'perf3d e2e obj no mtl', $perf3d_nomtl ) ),
		'glb'      => (string) ( wp_get_attachment_metadata( $perf3d_obj )['perf3d_glb'] ?? '' ),
		'glbNoMtl' => (string) ( wp_get_attachment_metadata( $perf3d_nomtl )['perf3d_glb'] ?? '' ),
	)
);
