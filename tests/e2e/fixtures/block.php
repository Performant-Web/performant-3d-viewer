<?php
/**
 * Test-only content for tests/e2e/block.spec.ts, run with `wp eval-file … setup|teardown`.
 *
 * Setup copies a GLB, an STL and a poster into uploads and makes their attachments directly (the upload
 * MIME rules are #2's, not this test's), pages with the block (a GLB, an STL), and a page without it.
 * It prints their IDs and URLs as JSON. Teardown also removes the posts the editor test published.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.

require_once ABSPATH . 'wp-admin/includes/image.php';

$perf3d_marker = 'perf3d_e2e_block';

foreach ( get_posts( array( 'post_type' => array( 'page', 'attachment' ), 'post_status' => 'any', 'meta_key' => $perf3d_marker, 'numberposts' => -1 ) ) as $perf3d_old ) {
	'attachment' === $perf3d_old->post_type ? wp_delete_attachment( $perf3d_old->ID, true ) : wp_delete_post( $perf3d_old->ID, true );
}
foreach ( get_posts( array( 'post_type' => 'post', 'post_status' => 'any', 's' => 'perf3d e2e block editor', 'numberposts' => -1 ) ) as $perf3d_old ) {
	wp_delete_post( $perf3d_old->ID, true );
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

$perf3d_page = static function ( string $title, string $content ) use ( $perf3d_marker ): int {
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $content ) );
	update_post_meta( $id, $perf3d_marker, 1 );
	return $id;
};

$perf3d_box    = $perf3d_attach( dirname( __DIR__, 2 ) . '/fixtures/models/Box.glb', 'perf3d-e2e-block-box.glb', 'model/gltf-binary' );
$perf3d_stl    = $perf3d_attach( dirname( __DIR__, 2 ) . '/fixtures/models/ChamferCube.stl', 'perf3d-e2e-block-stl.stl', 'model/stl' );
$perf3d_poster = $perf3d_attach( ABSPATH . 'wp-admin/images/w-logo-blue.png', 'perf3d-e2e-block-poster.png', 'image/png' );

$perf3d_block     = sprintf( '<!-- wp:performant/viewer-3d {"modelId":%d,"posterId":%d,"alt":"A blue box"} /-->', $perf3d_box, $perf3d_poster );
$perf3d_stl_block = sprintf( '<!-- wp:performant/viewer-3d {"modelId":%d} /-->', $perf3d_stl );

echo wp_json_encode(
	array(
		'block' => get_permalink( $perf3d_page( 'perf3d e2e block page', $perf3d_block ) ),
		'stl'   => get_permalink( $perf3d_page( 'perf3d e2e block stl', $perf3d_stl_block ) ),
		'plain' => get_permalink( $perf3d_page( 'perf3d e2e block plain', '<!-- wp:paragraph --><p>No model here.</p><!-- /wp:paragraph -->' ) ),
	)
);
