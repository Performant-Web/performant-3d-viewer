<?php
/**
 * Test-only content for tests/e2e/screenshots.spec.ts (#52), run with `wp eval-file … setup|teardown`.
 *
 * Setup names the site "Example Store" and makes "Oak chair": two photos (drawn here, so nothing is borrowed),
 * the textured box and the spheres from tests/fixtures/models as its two 3D models, each with a poster, the
 * first after photo 1. It also makes a draft post with the block and the box selected. It prints the IDs
 * and URLs as JSON. Teardown removes all of it and puts the site name and "coming soon" back.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.

require_once ABSPATH . 'wp-admin/includes/image.php';

$perf3d_marker = 'perf3d_e2e_screenshots';
$perf3d_saved  = 'perf3d_e2e_screenshots_saved';
$perf3d_action = $args[0] ?? '';

// The store's name and WooCommerce's "coming soon" mode (it hides the store from logged-out visitors).
if ( 'setup' === $perf3d_action && false === get_option( $perf3d_saved ) ) {
	update_option(
		$perf3d_saved,
		array(
			'blogname'                => get_option( 'blogname' ),
			'woocommerce_coming_soon' => get_option( 'woocommerce_coming_soon', 'no' ),
		)
	);
} elseif ( 'teardown' === $perf3d_action && is_array( get_option( $perf3d_saved ) ) ) {
	foreach ( get_option( $perf3d_saved ) as $perf3d_name => $perf3d_value ) {
		update_option( $perf3d_name, $perf3d_value );
	}
	delete_option( $perf3d_saved );
}

foreach ( get_posts( array( 'post_type' => array( 'product', 'post', 'attachment' ), 'post_status' => 'any', 'meta_key' => $perf3d_marker, 'numberposts' => -1 ) ) as $perf3d_old ) {
	'attachment' === $perf3d_old->post_type ? wp_delete_attachment( $perf3d_old->ID, true ) : wp_delete_post( $perf3d_old->ID, true );
}

if ( 'setup' !== $perf3d_action ) {
	return;
}

update_option( 'blogname', 'Example Store' );
update_option( 'woocommerce_coming_soon', 'no' );

/**
 * An 800 × 800 picture of a plain chair in oak on a light background, drawn with GD.
 * $wood is the oak's colour, $back the background's; $turn shifts the legs and back for a second view.
 */
$perf3d_chair = static function ( string $name, array $wood, array $back, int $turn ): string {
	$file  = get_temp_dir() . $name;
	$image = imagecreatetruecolor( 800, 800 );
	$paint = static fn ( array $rgb ): int => (int) imagecolorallocate( $image, $rgb[0], $rgb[1], $rgb[2] );
	$dark  = array_map( static fn ( int $c ): int => (int) ( $c * 0.75 ), $wood );
	imagefill( $image, 0, 0, $paint( $back ) );
	imagefilledellipse( $image, 400, 690, 520, 60, $paint( array_map( static fn ( int $c ): int => (int) ( $c * 0.9 ), $back ) ) );
	imagefilledrectangle( $image, 250 + $turn, 140, 290 + $turn, 440, $paint( $dark ) );
	imagefilledrectangle( $image, 510 - $turn, 140, 550 - $turn, 440, $paint( $dark ) );
	imagefilledrectangle( $image, 250 + $turn, 170, 550 - $turn, 250, $paint( $wood ) );
	imagefilledrectangle( $image, 220, 420, 580, 470, $paint( $wood ) );
	foreach ( array( 240, 530 ) as $x ) {
		imagefilledrectangle( $image, $x, 470, $x + 30, 680, $paint( $dark ) );
	}
	foreach ( array( 280 + $turn, 500 - $turn ) as $x ) {
		imagefilledrectangle( $image, $x, 470, $x + 22, 640, $paint( $dark ) );
	}
	imagepng( $image, $file );
	return $file;
};

/** A plain poster: the model's main colour on the store's light grey. */
$perf3d_poster_image = static function ( string $name, array $rgb ): string {
	$file  = get_temp_dir() . $name;
	$image = imagecreatetruecolor( 800, 800 );
	imagefill( $image, 0, 0, (int) imagecolorallocate( $image, 242, 242, 240 ) );
	imagefilledrectangle( $image, 260, 260, 540, 540, (int) imagecolorallocate( $image, $rgb[0], $rgb[1], $rgb[2] ) );
	imagepng( $image, $file );
	return $file;
};

$perf3d_attach = static function ( string $source, string $name, string $mime, string $title ) use ( $perf3d_marker ): int {
	$uploads = wp_upload_dir();
	$file    = $uploads['path'] . '/' . $name;
	copy( $source, $file );
	$id = wp_insert_attachment(
		array(
			'post_title'     => $title,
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

$perf3d_models  = dirname( __DIR__, 2 ) . '/fixtures/models';
$perf3d_front   = $perf3d_attach( $perf3d_chair( 'oak-chair.png', array( 196, 150, 98 ), array( 236, 232, 225 ), 0 ), 'oak-chair.png', 'image/png', 'Oak chair' );
$perf3d_side    = $perf3d_attach( $perf3d_chair( 'oak-chair-side.png', array( 176, 128, 80 ), array( 224, 228, 230 ), 40 ), 'oak-chair-side.png', 'image/png', 'Oak chair, side' );
$perf3d_box     = $perf3d_attach( $perf3d_models . '/BoxTextured.glb', 'oak-chair.glb', 'model/gltf-binary', 'oak-chair' );
$perf3d_spheres = $perf3d_attach( $perf3d_models . '/MetalRoughSpheresNoTextures.glb', 'oak-chair-finishes.glb', 'model/gltf-binary', 'oak-chair-finishes' );
$perf3d_poster  = $perf3d_attach( $perf3d_poster_image( 'oak-chair-poster.png', array( 196, 150, 98 ) ), 'oak-chair-poster.png', 'image/png', 'Oak chair poster' );
$perf3d_poster2 = $perf3d_attach( $perf3d_poster_image( 'oak-chair-finishes-poster.png', array( 150, 150, 160 ) ), 'oak-chair-finishes-poster.png', 'image/png', 'Oak chair finishes poster' );

$perf3d_product = new WC_Product_Simple();
$perf3d_product->set_name( 'Oak chair' );
$perf3d_product->set_status( 'publish' );
$perf3d_product->set_regular_price( '149' );
$perf3d_product->set_short_description( 'A solid oak dining chair with a curved back. Turn it round in 3D before you buy.' );
$perf3d_product->set_image_id( $perf3d_front );
$perf3d_product->set_gallery_image_ids( array( $perf3d_side ) );
$perf3d_product_id = $perf3d_product->save();
update_post_meta( $perf3d_product_id, $perf3d_marker, 1 );
update_post_meta(
	$perf3d_product_id,
	'_perf3d_models',
	array(
		array(
			'id'     => $perf3d_box,
			'poster' => $perf3d_poster,
			'after'  => 1,
		),
		array(
			'id'     => $perf3d_spheres,
			'poster' => $perf3d_poster2,
			'after'  => 2,
		),
	)
);

$perf3d_post = wp_insert_post(
	array(
		'post_type'     => 'post',
		'post_status'   => 'draft',
		'post_title'    => 'Our oak chair in 3D',
		// A fixed date before the spec's frozen clock, so the editor offers "Publish", not "Schedule".
		'post_date'     => '2026-11-01 10:00:00',
		'post_date_gmt' => '2026-11-01 10:00:00',
		'post_content'  => sprintf( '<!-- wp:performant/viewer-3d {"modelId":%d,"posterId":%d,"alt":"An oak chair"} /-->', $perf3d_box, $perf3d_poster ),
	)
);
update_post_meta( $perf3d_post, $perf3d_marker, 1 );

echo wp_json_encode(
	array(
		'product'    => $perf3d_product_id,
		'productUrl' => get_permalink( $perf3d_product_id ),
		'post'       => $perf3d_post,
	)
);
