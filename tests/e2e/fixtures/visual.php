<?php
/**
 * Test-only content for tests/e2e/visual.spec.ts, run with `wp eval-file … setup|teardown`.
 *
 * Setup copies each fixture model into uploads, makes its attachment directly, and a page per model whose
 * shortcode prints Viewer::render() with the viewer's real defaults (no poster). It prints the pages' URLs as JSON.
 * `BoxTextured-gltf` is the same box as a self-contained .gltf (#84), keyed by name; the others are GLBs.
 * The STL gets its metadata generated, so StlAttachments makes the GLB the viewer shows (#26).
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.

require_once ABSPATH . 'wp-admin/includes/image.php';

$perf3d_marker = 'perf3d_e2e_visual';

foreach ( get_posts( array( 'post_type' => array( 'page', 'attachment' ), 'post_status' => 'any', 'meta_key' => $perf3d_marker, 'numberposts' => -1 ) ) as $perf3d_old ) {
	'attachment' === $perf3d_old->post_type ? wp_delete_attachment( $perf3d_old->ID, true ) : wp_delete_post( $perf3d_old->ID, true );
}

if ( 'setup' !== ( $args[0] ?? '' ) ) {
	return;
}

$perf3d_models = dirname( __DIR__, 2 ) . '/fixtures/models';
$perf3d_urls   = array();

$perf3d_fixtures = array(
	'Box'                         => 'Box.glb',
	'Box-draco'                   => 'Box-draco.glb',
	'BoxTextured'                 => 'BoxTextured.glb',
	'BoxTextured-gltf'            => 'BoxTextured.gltf',
	'BoxTextured-ktx2'            => 'BoxTextured-ktx2.glb',
	'MetalRoughSpheresNoTextures' => 'MetalRoughSpheresNoTextures.glb',
	'ChamferCube'                 => 'ChamferCube.stl',
	'CheckerCube'                 => 'CheckerCube.obj',
);

// CheckerCube's OBJ names its MTL and texture by file name, and the conversion finds them by that name (#211):
// they go in first, under their own names, so the OBJ's upload below finds them.
foreach ( array( 'CheckerCube.mtl' => 'model/mtl', 'checker.png' => 'image/png' ) as $perf3d_companion => $perf3d_mime ) {
	$perf3d_uploads = wp_upload_dir();
	$perf3d_file    = $perf3d_uploads['path'] . '/' . $perf3d_companion;
	copy( $perf3d_models . '/' . $perf3d_companion, $perf3d_file );
	$perf3d_id = wp_insert_attachment(
		array(
			'post_title'     => pathinfo( $perf3d_companion, PATHINFO_FILENAME ),
			'post_mime_type' => $perf3d_mime,
			'post_status'    => 'inherit',
			'guid'           => $perf3d_uploads['url'] . '/' . $perf3d_companion,
		),
		$perf3d_file
	);
	update_post_meta( $perf3d_id, $perf3d_marker, 1 );
}

foreach ( $perf3d_fixtures as $perf3d_name => $perf3d_source ) {
	$perf3d_ext     = pathinfo( $perf3d_source, PATHINFO_EXTENSION );
	$perf3d_uploads = wp_upload_dir();
	$perf3d_file    = $perf3d_uploads['path'] . '/perf3d-e2e-visual-' . $perf3d_name . '.' . $perf3d_ext;
	copy( $perf3d_models . '/' . $perf3d_source, $perf3d_file );

	$perf3d_model = wp_insert_attachment(
		array(
			'post_title'     => $perf3d_name,
			'post_mime_type' => array( 'gltf' => 'model/gltf+json', 'stl' => 'model/stl', 'obj' => 'model/obj' )[ $perf3d_ext ] ?? 'model/gltf-binary',
			'post_status'    => 'inherit',
			'guid'           => $perf3d_uploads['url'] . '/' . basename( $perf3d_file ),
		),
		$perf3d_file
	);
	if ( in_array( $perf3d_ext, array( 'stl', 'obj' ), true ) ) { // Its metadata makes the GLB the viewer shows.
		wp_update_attachment_metadata( $perf3d_model, wp_generate_attachment_metadata( $perf3d_model, $perf3d_file ) );
	}
	update_post_meta( $perf3d_model, $perf3d_marker, 1 );

	$perf3d_page = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'perf3d e2e visual ' . $perf3d_name,
			'post_content' => sprintf( '[performant_3d_viewer id="%d"]', $perf3d_model ),
		)
	);
	update_post_meta( $perf3d_page, $perf3d_marker, 1 );

	$perf3d_urls[ $perf3d_name ] = get_permalink( $perf3d_page );
}

echo wp_json_encode( $perf3d_urls );
