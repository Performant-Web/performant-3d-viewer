import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog } from './utils/debug-log';

// A minimal valid GLB: the 12-byte header plus one JSON chunk, built here so no binary fixture is checked in.
function glb(): Buffer {
	const json = Buffer.from( '{"asset":{"version":"2.0"}}'.padEnd( 28, ' ' ) );
	const chunk = Buffer.alloc( 8 );
	chunk.writeUInt32LE( json.length, 0 );
	chunk.write( 'JSON', 4, 'latin1' );
	const header = Buffer.alloc( 12 );
	header.write( 'glTF', 0, 'latin1' );
	header.writeUInt32LE( 2, 4 );
	header.writeUInt32LE( 12 + chunk.length + json.length, 8 );
	return Buffer.concat( [ header, chunk, json ] );
}

test.describe( 'Uploads', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		// The capability is WooCommerce's edit_products; without WooCommerce no one has it.
		const plugins = await requestUtils.rest( { path: '/wp/v2/plugins', params: { status: 'active' } } );
		const wooActive = ( plugins as Array< { plugin: string } > ).some( ( p ) => p.plugin.startsWith( 'woocommerce/' ) );
		test.skip( ! wooActive, 'WooCommerce is not active on this site' );
		await requestUtils.deleteAllMedia();
		clearDebugLog();
	} );

	test( 'an administrator uploads a GLB in Media → Add Media File', async ( { admin, page, requestUtils } ) => {
		const name = `perf3d-e2e-${ Date.now() }`;
		await admin.visitAdminPage( 'media-new.php' );
		// The browser uploader (plupload) keeps its file input hidden.
		await page
			.locator( '#plupload-upload-ui input[type="file"]' )
			.setInputFiles( { name: `${ name }.glb`, mimeType: 'model/gltf-binary', buffer: glb() } );

		const item = page.locator( '#media-items .media-item' ).filter( { hasText: name } );
		await expect( item.getByRole( 'link', { name: /Edit/ } ) ).toBeVisible( { timeout: 30_000 } );
		await expect( item.locator( '.error-div' ) ).toHaveCount( 0 );

		const media = ( await requestUtils.rest( { path: '/wp/v2/media', params: { search: name } } ) ) as Array< {
			mime_type: string;
		} >;
		expect( media ).toHaveLength( 1 );
		expect( media[ 0 ].mime_type ).toBe( 'model/gltf-binary' );

		await admin.visitAdminPage( 'upload.php', 'mode=list' );
		await expect( page.locator( '#the-list' ) ).toContainText( name );

		expect( ourLogLines( readDebugLog() ) ).toEqual( [] );
	} );
} );
