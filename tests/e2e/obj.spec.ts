import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, clearDebugLog, readDebugLog, ourLogLines } from './utils/debug-log';

// OBJ models (#211, SPEC §12 F7): the viewer shows the GLB ObjAttachments made from the OBJ at upload, textured by its MTL.
type Fixture = { textured: number; texturedUrl: string; missing: number; missingUrl: string; meta: unknown; models: unknown };
let ids: Fixture;

const fixture = ( action: 'setup' | 'teardown' ) =>
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/obj.php ${ action }` );

const urlPath = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

async function expectLoaded( page: Page, scope = page.locator( 'body' ) ) {
	const viewer = scope.locator( 'model-viewer' );
	await expect( viewer ).toHaveCount( 1 );
	await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
	return viewer;
}

/** Open a product's gallery slide with the OBJ's poster and click its "View in 3D". */
async function viewInSlide( page: Page, productUrl: string ) {
	await page.goto( urlPath( productUrl ) );
	const slide = page.locator( '.woocommerce-product-gallery__image.perf3d-slide' );
	if ( 0 === ( await slide.count() ) ) {
		const html = await page.locator( 'body' ).evaluate( ( el ) => ( el.querySelector( '.woocommerce-product-gallery' )?.outerHTML ?? el.outerHTML ).slice( 0, 1800 ) );
		throw new Error( `No model slide. Fixture: ${ JSON.stringify( ids ) } Page: ${ html }` );
	}
	// The gallery is the main image, then the model's poster slide: the model's is the second thumbnail.
	await page.locator( '.woocommerce-product-gallery .flex-control-thumbs img' ).nth( 1 ).click();
	await expect( slide ).toHaveClass( /flex-active-slide/ );
	await slide.getByRole( 'button', { name: 'View in 3D' } ).click();
	return slide;
}

test.describe( 'OBJ', () => {
	test.describe.configure( { mode: 'serial' } );

	test.beforeAll( () => {
		clearDebugLog();
		const out = fixture( 'setup' );
		ids = JSON.parse( out.slice( out.indexOf( '{' ) ) );
		// A GLB must exist before the page is asked to show it: say what the conversion made if it did not.
		expect( JSON.stringify( { meta: ids.meta, models: ids.models } ) ).toContain( '.obj.glb' );
	} );

	test.afterAll( () => {
		fixture( 'teardown' );
		// Our files and fatal errors only: core and other plugins may log their own notices.
		expect( ourLogLines( readDebugLog() ) ).toEqual( [] );
	} );

	test.describe( 'as a shopper', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );

		test( 'a product with an OBJ with its MTL and texture: "View in 3D" loads the model, and nothing leaves the site', async ( { page } ) => {
			const origin = new URL( ids.texturedUrl ).origin;
			const outside: string[] = [];
			page.on( 'request', ( request ) => {
				const url = new URL( request.url() );
				if ( 'data:' !== url.protocol && 'blob:' !== url.protocol && url.origin !== origin ) {
					outside.push( request.url() );
				}
			} );

			const slide = await viewInSlide( page, ids.texturedUrl );
			const viewer = await expectLoaded( page, slide );
			expect( await viewer.evaluate( ( el ) => ( el as HTMLElement & { src: string } ).src ) ).toMatch( /\.obj\.glb$/ );
			expect( outside ).toEqual( [] );
		} );

		test( 'a product whose OBJ names an MTL that is not in the library: the model still loads, with the default material', async ( { page } ) => {
			const slide = await viewInSlide( page, ids.missingUrl );
			const viewer = await expectLoaded( page, slide );
			expect( await viewer.evaluate( ( el ) => ( el as HTMLElement & { src: string } ).src ) ).toMatch( /\.obj\.glb$/ );
		} );
	} );
} );
