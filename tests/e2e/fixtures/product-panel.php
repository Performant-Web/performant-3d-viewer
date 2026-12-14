<?php
/**
 * Test-only content for tests/e2e/product-panel.spec.ts and admin-visual.spec.ts, run with
 * `wp eval-file … setup|state|model|teardown`.
 *
 * Setup makes a GLB attachment directly (the upload MIME rules are #2's, so REST can't upload it yet), a
 * poster image, and a published product with a main image and one gallery image. It prints their IDs as
 * JSON. State prints the product's images and models as JSON. `model 1` saves the GLB on the product with
 * the poster, after image 1, as the box would; `model 0` empties the list. Teardown deletes all of it.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.

require_once ABSPATH . 'wp-admin/includes/image.php';

$perf3d_marker = 'perf3d_e2e_panel';
$perf3d_action = $args[0] ?? '';
$perf3d_old    = get_posts(
	array(
		'post_type'   => array( 'product', 'attachment' ),
		'post_status' => 'any',
		'meta_key'    => $perf3d_marker,
		'numberposts' => -1,
	)
);

if ( 'state' === $perf3d_action ) {
	foreach ( $perf3d_old as $perf3d_post ) {
		if ( 'product' === $perf3d_post->post_type ) {
			echo wp_json_encode(
				array(
					'thumbnail' => (int) get_post_thumbnail_id( $perf3d_post->ID ),
					'gallery'   => (string) get_post_meta( $perf3d_post->ID, '_product_image_gallery', true ),
					'models'    => get_post_meta( $perf3d_post->ID, '_perf3d_models', true ),
				)
			);
		}
	}
	return;
}

if ( 'model' === $perf3d_action ) {
	$perf3d_ids = array();
	foreach ( $perf3d_old as $perf3d_post ) {
		$perf3d_ids[ 'product' === $perf3d_post->post_type ? 'product' : $perf3d_post->post_title ] = $perf3d_post->ID;
	}
	\Performant\ThreeDViewer\ProductModels::set(
		$perf3d_ids['product'],
		'1' === ( $args[1] ?? '' ) ? array(
			array(
				'id'     => $perf3d_ids['perf3d-panel-box'],
				'poster' => $perf3d_ids['perf3d-panel-poster'],
				'after'  => 1,
			),
		) : array()
	);
	return;
}

foreach ( $perf3d_old as $perf3d_post ) {
	'attachment' === $perf3d_post->post_type ? wp_delete_attachment( $perf3d_post->ID, true ) : wp_delete_post( $perf3d_post->ID, true );
}

if ( 'setup' !== $perf3d_action ) {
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

$perf3d_logo  = ABSPATH . 'wp-admin/images/w-logo-blue.png';
$perf3d_model = $perf3d_attach( dirname( __DIR__, 2 ) . '/fixtures/models/Box.glb', 'perf3d-panel-box.glb', 'model/gltf-binary' );
$perf3d_image = $perf3d_attach( $perf3d_logo, 'perf3d-panel-main.png', 'image/png' );
$perf3d_extra = $perf3d_attach( $perf3d_logo, 'perf3d-panel-gallery.png', 'image/png' );
$perf3d_cover = $perf3d_attach( $perf3d_logo, 'perf3d-panel-poster.png', 'image/png' );

$perf3d_product = new WC_Product_Simple();
$perf3d_product->set_name( 'perf3d e2e panel' );
$perf3d_product->set_status( 'publish' );
$perf3d_product->set_image_id( $perf3d_image );
$perf3d_product->set_gallery_image_ids( array( $perf3d_extra ) );
$perf3d_product->save();
update_post_meta( $perf3d_product->get_id(), $perf3d_marker, 1 );

echo wp_json_encode(
	array(
		'product' => $perf3d_product->get_id(),
		'model'   => $perf3d_model,
		'poster'  => $perf3d_cover,
	)
);
