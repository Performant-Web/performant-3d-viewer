import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli } from './utils/debug-log';
import { press } from './utils/press';

// An OBJ in a product's gallery (#211, SPEC §12 F7): ObjAttachments made the GLB at upload, the poster slide
// shows, "View in 3D" loads it, and a missing MTL still loads (the default material).
type Fixture = { textured: string; nomtl: string; glb: string; glbNoMtl: string };
let ids: Fixture;

const fixture = ( action: 'setup' | 'teardown' ) =>
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/obj.php ${ action }` );

const urlPath = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

test.describe( 'OBJ', () => {
	test.describe.configure( { mode: 'serial' } );
	test.use( { storageState: { cookies: [], origins: [] } } );

	test.beforeAll( () => {
		clearDebugLog();
		const out = fixture( 'setup' );
		ids = JSON.parse( out.slice( out.indexOf( '{' ) ) );
	} );

	test.afterAll( () => {
		fixture( 'teardown' );
		expect( ourLogLines( readDebugLog() ) ).toEqual( [] );
	} );

	for ( const [ key, glb ] of [ [ 'textured', 'checker' ], [ 'nomtl', 'nomtl' ] ] as const ) {
		test( `the ${ key } OBJ's product: "View in 3D" loads the GLB made from it; nothing leaves the site`, async ( { page, baseURL }, testInfo ) => {
			expect( key === 'textured' ? ids.glb : ids.glbNoMtl ).toMatch( new RegExp( `perf3d-e2e-${ glb }\\.obj\\.glb$` ) );
			const outside: string[] = [];
			page.on( 'request', ( request ) => {
				if ( /^https?:/.test( request.url() ) && new URL( request.url() ).origin !== new URL( baseURL as string ).origin ) {
					outside.push( request.url() );
				}
			} );

			await page.goto( urlPath( ids[ key ] ) );
			const slide = page.locator( '.woocommerce-product-gallery__image.perf3d-slide' );
			await expect( slide ).toHaveCount( 1 );
			const thumbs = page.locator( '.woocommerce-product-gallery .flex-control-thumbs img' );
			await expect( thumbs ).toHaveCount( 3 );
			await thumbs.nth( 1 ).click();
			await expect( slide ).toHaveClass( /flex-active-slide/ );
			await press( slide.getByRole( 'button', { name: 'View in 3D' } ), testInfo );

			const viewer = slide.locator( 'model-viewer' );
			await expect( viewer ).toHaveCount( 1 );
			await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
			expect( await viewer.evaluate( ( el ) => ( el as HTMLElement & { src: string } ).src ) ).toMatch( /\.obj\.glb$/ );
			expect( outside ).toEqual( [] );
		} );
	}
} );
