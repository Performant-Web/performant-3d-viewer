import fs from 'node:fs';
import path from 'node:path';
import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { press } from './utils/press';

// STL models everywhere a GLB works (#26): the viewer shows the GLB StlAttachments made from the STL at upload.
type Fixture = { page: string; product: number; productUrl: string; convert: number; glb: string };
let ids: Fixture;

const fixture = ( action: 'setup' | 'teardown' ) =>
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/stl.php ${ action }` );

const urlPath = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

const STL = path.join( __dirname, '../fixtures/models/ChamferCube.stl' );

async function expectLoaded( page: Page, scope = page.locator( 'body' ) ) {
	const viewer = scope.locator( 'model-viewer' );
	await expect( viewer ).toHaveCount( 1 );
	await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
	return viewer;
}

test.describe( 'STL', () => {
	test.describe.configure( { mode: 'serial' } );

	test.beforeAll( () => {
		const out = fixture( 'setup' );
		ids = JSON.parse( out.slice( out.indexOf( '{' ) ) );
	} );

	test.afterAll( () => {
		fixture( 'teardown' );
	} );

	test.describe( 'as a shopper', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );

		test( 'the shortcode with an STL\'s ID loads the GLB made from it', async ( { page }, testInfo ) => {
			expect( ids.glb ).toMatch( /perf3d-e2e-stl\.stl\.glb$/ );
			await page.goto( urlPath( ids.page ) );
			const src = await page.locator( '.perf3d-viewer' ).getAttribute( 'data-perf3d-src' );
			expect( src?.endsWith( `/${ ids.glb }` ) ).toBe( true );
			await press( page.getByRole( 'button', { name: 'View in 3D' } ), testInfo );
			const viewer = await expectLoaded( page );
			// The loader sets the src property, which <model-viewer> doesn't reflect to the attribute.
			expect( await viewer.evaluate( ( el ) => ( el as HTMLElement & { src: string } ).src ) ).toMatch( /\.stl\.glb$/ );
		} );
	} );

	test( 'upload an STL, add it to a product in the panel: the gallery shows its poster, "View in 3D" loads it', async ( { page, admin }, testInfo ) => {
		test.skip( testInfo.project.name !== 'chrome', 'The admin side is desktop only; the shopper side runs on the phone above' );
		const name = `perf3d-e2e-stl-upload-${ Date.now() }`;

		await admin.visitAdminPage( 'media-new.php' );
		await page.locator( '#plupload-upload-ui input[type="file"]' ).setInputFiles( { name: `${ name }.stl`, mimeType: 'model/stl', buffer: fs.readFileSync( STL ) } );
		const item = page.locator( '#media-items .media-item' ).filter( { hasText: name } );
		await expect( item.getByRole( 'link', { name: /Edit/ } ) ).toBeVisible( { timeout: 30_000 } );
		await expect( item.locator( '.error-div' ) ).toHaveCount( 0 );

		await admin.visitAdminPage( 'post.php', `post=${ ids.product }&action=edit` );
		const box = page.locator( '#perf3d_models' );
		const modal = page.locator( '.media-modal:visible' );
		await box.getByRole( 'button', { name: 'Add 3D model' } ).click();
		await modal.locator( `li.attachment[aria-label="${ name }"]` ).click();
		await modal.getByRole( 'button', { name: 'Add to product' } ).click();
		const row = box.locator( '.perf3d-model' );
		await expect( row ).toHaveCount( 1 );
		await row.getByRole( 'button', { name: 'Choose poster' } ).click();
		await modal.locator( 'li.attachment[aria-label="perf3d-e2e-stl-poster"]' ).click();
		await modal.getByRole( 'button', { name: 'Use as poster' } ).click();
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#message.updated' ).filter( { hasText: 'Product updated.' } ) ).toBeVisible();
		// Converted at upload: no "Prepare for 3D view" on the saved row.
		await expect( box.locator( '.perf3d-model__convert' ) ).toHaveCount( 0 );

		await page.goto( urlPath( ids.productUrl ) );
		const slide = page.locator( '.woocommerce-product-gallery__image.perf3d-slide' );
		await expect( slide ).toHaveCount( 1 );
		await expect( slide.locator( 'img[src*="perf3d-e2e-stl-poster"]' ) ).toHaveCount( 1 );
		// The gallery is the main image plus the STL's poster slide: two thumbnails, and the STL's is the second.
		const thumbs = page.locator( '.woocommerce-product-gallery .flex-control-thumbs img' );
		await expect( thumbs ).toHaveCount( 2 );
		await thumbs.nth( 1 ).click();
		await expect( slide ).toHaveClass( /flex-active-slide/ );
		await slide.getByRole( 'button', { name: 'View in 3D' } ).click();
		const viewer = await expectLoaded( page, slide );
		expect( ( await viewer.evaluate( ( el ) => ( el as HTMLElement & { src: string } ).src ) ).endsWith( `${ name }.stl.glb` ) ).toBe( true );
	} );

	test( 'a refused "Prepare for 3D view" says so and leaves the button usable', async ( { page, admin }, testInfo ) => {
		test.skip( testInfo.project.name !== 'chrome', 'The admin side is desktop only' );
		await page.route( '**/wp-admin/admin-ajax.php', ( route ) => {
			if ( route.request().postData()?.includes( 'perf3d_convert_stl' ) ) {
				return route.fulfill( { status: 403, contentType: 'application/json', body: '{"success":false}' } );
			}
			return route.continue();
		} );
		await admin.visitAdminPage( 'post.php', `post=${ ids.convert }&action=edit` );
		const button = page.locator( '#perf3d_models .perf3d-model__convert' );
		await expect( button ).toHaveCount( 1 );
		await button.click();
		const error = page.locator( '#perf3d_models .perf3d-model__error' );
		await expect( error ).toBeVisible();
		await expect( error ).toHaveText( 'Could not convert the file. Reload the page and try again.' );
		await expect( error ).toHaveAttribute( 'aria-live', 'polite' );
		await expect( button ).toBeEnabled();
	} );
} );
