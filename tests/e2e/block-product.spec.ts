import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { press } from './utils/press';

// The "3D Viewer" block with no model chosen, placed in a block theme's Single Product template, shows each
// product's models from the "3D models" box, as the shortcode without an id does (#83, #67).
type Pages = Record< 'product' | 'plain', string >;
let pages: Pages;
let comingSoon = '';
let theme = '';

const TEMPLATE = 'twentytwentyfive//single-product';
const wp = ( args: string ) => testsCli( `wp ${ args }` ).trim();
const fixture = ( action: 'setup' | 'teardown' ) =>
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/block-product.php ${ action }` );

const path = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

/** Every http(s) URL the page requests from now on. */
function recordRequests( page: Page ): string[] {
	const urls: string[] = [];
	page.on( 'request', ( request ) => {
		if ( /^https?:/.test( request.url() ) ) {
			urls.push( request.url() );
		}
	} );
	return urls;
}

const modelRequests = ( urls: string[] ) =>
	urls.filter( ( url ) => url.includes( 'model-viewer.min.js' ) || /\.(glb|gltf)(\?|$)/.test( url ) );

test.describe( 'Block with no model in a Single Product template', () => {
	// As a shopper sees it: logged out.
	test.use( { storageState: { cookies: [], origins: [] } } );

	test.beforeAll( async ( { requestUtils } ) => {
		comingSoon = wp( 'eval "echo get_option( \'woocommerce_coming_soon\', \'no\' );"' );
		wp( 'option update woocommerce_coming_soon no' );
		theme = wp( 'option get stylesheet' );
		await requestUtils.activateTheme( 'twentytwentyfive' );
		const out = fixture( 'setup' );
		pages = JSON.parse( out.slice( out.indexOf( '{' ) ) );
		// The block alone, with no model chosen, as the owner leaves it in Site Editor → Templates → Single Product.
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/templates',
			data: {
				slug: 'single-product',
				title: 'Single Product',
				status: 'publish',
				content: '<!-- wp:post-title /-->\n<!-- wp:performant/viewer-3d {"align":"wide"} /-->',
			},
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/templates/${ TEMPLATE }`, params: { force: true } } ).catch( () => undefined );
		await requestUtils.activateTheme( theme || 'twentytwentyfive' );
		fixture( 'teardown' );
		wp( `option update woocommerce_coming_soon ${ comingSoon || 'no' }` );
	} );

	test( "shows both of the product's models with their posters, and loads nothing until asked", async ( { page } ) => {
		expect( pages.product, 'the fixture needs WooCommerce' ).toBeTruthy();
		const urls = recordRequests( page );
		await page.goto( path( pages.product ) );

		await expect( page.locator( '.wp-block-performant-viewer-3d' ) ).toHaveCount( 1 );
		const viewers = page.locator( '.wp-block-performant-viewer-3d.alignwide .perf3d-viewer' );
		await expect( viewers ).toHaveCount( 2 );
		await expect( viewers.nth( 0 ) ).toHaveAttribute( 'data-perf3d-src', /perf3d-e2e-bp-box(-\d+)?\.glb$/ );
		await expect( viewers.nth( 1 ) ).toHaveAttribute( 'data-perf3d-src', /perf3d-e2e-bp-box(-\d+)?\.gltf$/ );
		for ( const viewer of await viewers.all() ) {
			const poster = viewer.locator( 'img.perf3d-viewer__poster' );
			await expect( poster ).toHaveAttribute( 'src', /perf3d-e2e-bp-poster/ );
			await poster.scrollIntoViewIfNeeded();
			await expect.poll( () => poster.evaluate( ( img: HTMLImageElement ) => img.complete && img.naturalWidth > 0 ) ).toBe( true );
		}
		await page.waitForLoadState( 'load' );
		expect( modelRequests( urls ) ).toEqual( [] );
	} );

	test( '"View in 3D" on the second loads that model', async ( { page }, testInfo ) => {
		const urls = recordRequests( page );
		await page.goto( path( pages.product ) );
		const viewers = page.locator( '.wp-block-performant-viewer-3d .perf3d-viewer' );
		const second = viewers.nth( 1 );

		await press( second.getByRole( 'button', { name: 'View in 3D' } ), testInfo );

		const viewer = second.locator( 'model-viewer' );
		await expect( viewer ).toHaveCount( 1 );
		await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
		await expect( viewers.nth( 0 ).locator( 'model-viewer' ) ).toHaveCount( 0 );
		expect( urls.some( ( url ) => /perf3d-e2e-bp-box(-\d+)?\.gltf(\?|$)/.test( url ) ) ).toBe( true );
		expect( urls.filter( ( url ) => /\.glb(\?|$)/.test( url ) ) ).toEqual( [] );
	} );

	test( 'a product without models loads nothing of ours', async ( { page } ) => {
		const urls = recordRequests( page );
		const response = await page.goto( path( pages.plain ) );
		await page.waitForLoadState( 'load' );

		const html = await response!.text();
		expect( html ).toContain( 'perf3d e2e block plain' );
		expect( html ).not.toContain( '/performant-3d-viewer/' );
		expect( urls.filter( ( url ) => url.includes( '/performant-3d-viewer/' ) ) ).toEqual( [] );
	} );
} );
