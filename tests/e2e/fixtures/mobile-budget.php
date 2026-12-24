<?php
/**
 * Test-only content for tests/e2e/mobile-budget.spec.ts (#28), run with `wp eval-file … setup|teardown`.
 *
 * The spec builds the 5–10 MB model (tests/e2e/utils/build-mobile-fixture.mjs) and writes it to
 * uploads/perf3d-e2e-mobile-budget.glb when it runs inside the site's container (bin/check), or to the
 * plugin's own artifacts/ folder under wp-env, which mounts the plugin. Setup moves it into this month's
 * uploads folder, makes its attachment and a page with the shortcode and a poster, and prints the page's URL as JSON.
 *
 * @package Performant\ThreeDViewer
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- runs in wp eval-file's scope, test-only.

require_once ABSPATH . 'wp-admin/includes/image.php';

$perf3d_marker = 'perf3d_e2e_mobile_budget';

foreach ( get_posts( array( 'post_type' => array( 'page', 'attachment' ), 'post_status' => 'any', 'meta_key' => $perf3d_marker, 'numberposts' => -1 ) ) as $perf3d_old ) {
	'attachment' === $perf3d_old->post_type ? wp_delete_attachment( $perf3d_old->ID, true ) : wp_delete_post( $perf3d_old->ID, true );
}

if ( 'setup' !== ( $args[0] ?? '' ) ) {
	return;
}

$perf3d_uploads = wp_upload_dir();
$perf3d_built   = array_values(
	array_filter(
		array(
			$perf3d_uploads['basedir'] . '/perf3d-e2e-mobile-budget.glb',
			dirname( __DIR__, 3 ) . '/artifacts/perf3d-e2e-mobile-budget.glb',
		),
		'is_file'
	)
);
if ( ! $perf3d_built ) {
	WP_CLI::error( 'The mobile budget model was not built: tests/e2e/mobile-budget.spec.ts builds it before setup.' );
}

$perf3d_attach = static function ( string $source, string $name, string $mime ) use ( $perf3d_marker, $perf3d_uploads ): int {
	$file = $perf3d_uploads['path'] . '/' . $name;
	copy( $source, $file );
	$id = wp_insert_attachment(
		array(
			'post_title'     => pathinfo( $name, PATHINFO_FILENAME ),
			'post_mime_type' => $mime,
			'post_status'    => 'inherit',
			'guid'           => $perf3d_uploads['url'] . '/' . $name,
		),
		$file
	);
	if ( str_starts_with( $mime, 'image/' ) ) {
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	}
	update_post_meta( $id, $perf3d_marker, 1 );
	return $id;
};

$perf3d_model = $perf3d_attach( $perf3d_built[0], 'perf3d-e2e-mobile-budget-model.glb', 'model/gltf-binary' );
wp_delete_file( $perf3d_built[0] );
$perf3d_poster = $perf3d_attach( ABSPATH . 'wp-admin/images/w-logo-blue.png', 'perf3d-e2e-mobile-poster.png', 'image/png' );

$perf3d_page = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'perf3d e2e mobile budget',
		'post_content' => sprintf( '[performant_3d_viewer id="%d" poster="%d"]', $perf3d_model, $perf3d_poster ),
	)
);
update_post_meta( $perf3d_page, $perf3d_marker, 1 );

// The base-colour texture's size, read from the GLB's own image: its JSON chunk names the bufferView.
$perf3d_glb     = (string) file_get_contents( get_attached_file( $perf3d_model ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local test file.
$perf3d_json    = json_decode( substr( $perf3d_glb, 20, unpack( 'V', $perf3d_glb, 12 )[1] ), true );
$perf3d_view    = $perf3d_json['bufferViews'][ $perf3d_json['images'][0]['bufferView'] ];
$perf3d_bin     = 20 + unpack( 'V', $perf3d_glb, 12 )[1] + 8;
$perf3d_texture = getimagesizefromstring( substr( $perf3d_glb, $perf3d_bin + $perf3d_view['byteOffset'], $perf3d_view['byteLength'] ) );

echo wp_json_encode(
	array(
		'page'    => get_permalink( $perf3d_page ),
		'bytes'   => strlen( $perf3d_glb ),
		'texture' => $perf3d_texture ? array( $perf3d_texture[0], $perf3d_texture[1] ) : null,
	)
);
