import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// Model slides in WooCommerce's own product gallery (#6), in each theme the issue covers. A theme that
// isn't installed on the site under test is skipped, with the reason in the report.
type Products = Record< 'model' | 'plain' | 'noimages', string >;
let products: Products;

const THEMES = [ 'storefront', 'twentytwentyfive' ];
const wp = ( args: string ) => testsCli( `wp ${ args }` ).trim();

const fixture = ( action: 'setup' | 'teardown' ) =>
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/gallery.php ${ action }` );

const path = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

const slides = ( page: Page ) => page.locator( '.woocommerce-product-gallery__wrapper > .woocommerce-product-gallery__image' );
const thumbs = ( page: Page ) => page.locator( '.woocommerce-product-gallery .flex-control-thumbs img' );

/** The src of each store image's <img>, in gallery order: every slide except ours. */
const imageSources = ( page: Page ) =>
	page.locator( '.woocommerce-product-gallery__wrapper > .woocommerce-product-gallery__image:not(.perf3d-slide) > a > img' )
		.evaluateAll( ( images ) => images.map( ( image ) => image.getAttribute( 'src' ) ) );

// From the list of installed themes, not `wp theme is-installed`. That command answers only with
// its exit status. On the stack site it once answered "installed" for a Storefront that wasn't
// there, and the activation that followed failed with "The 'storefront' theme could not be found"
// (#32). An answer that has to name the theme can't be a false yes.
function isInstalled( theme: string ): boolean {
	return wp( 'theme list --field=name' ).split( /\s+/ ).includes( theme );
}

test.describe( 'Gallery', () => {
	// As a shopper sees it: logged out.
	test.use( { storageState: { cookies: [], origins: [] } } );

	let previousTheme = '';

	test.beforeAll( () => {
		previousTheme = wp( 'option get stylesheet' );
		const out = fixture( 'setup' );
		products = JSON.parse( out.slice( out.indexOf( '{' ) ) );
	} );

	test.afterAll( () => {
		fixture( 'teardown' );
		// After CI's PHPUnit step the tests site names a theme that isn't installed ("default"):
		// there is nothing to go back to, and trying failed the last test of every run once.
		if ( previousTheme && isInstalled( previousTheme ) ) {
			wp( `theme activate ${ previousTheme }` );
		}
	} );

	for ( const theme of THEMES ) {
		test.describe( theme, () => {
			test.beforeAll( () => {
				// Neither test site installs Storefront: the dev image doesn't, and the stack
				// site's companions are plugins only (#32).
				test.skip( ! isInstalled( theme ), `${ theme } isn't installed on the site under test: neither the dev image nor the CI stack installs it (#32)` );
				wp( `theme activate ${ theme }` );
			} );

			test( 'two images and one model: three slides and three thumbnails, the images as without the plugin', async ( { page }, testInfo ) => {
				const net = wp( 'eval "echo is_multisite() ? \'--network\' : \'\';"' );
				wp( `plugin deactivate performant-3d-viewer ${ net }` );
				let without: Array< string | null >;
				try {
					await page.goto( path( products.model ) );
					await expect( thumbs( page ) ).toHaveCount( 2 );
					without = await imageSources( page );
				} finally {
					wp( `plugin activate performant-3d-viewer ${ net }` );
				}

				await page.goto( path( products.model ) );
				await expect( slides( page ) ).toHaveCount( 3 );
				await expect( thumbs( page ) ).toHaveCount( 3 );
				await expect( slides( page ).nth( 1 ) ).toHaveClass( /perf3d-slide/ );
				await expect( slides( page ).nth( 1 ).getByRole( 'button', { name: 'View in 3D' } ) ).toHaveCount( 1 );
				await expect( thumbs( page ).nth( 1 ) ).toHaveAttribute( 'src', /perf3d-gallery-poster/ );
				expect( without ).toHaveLength( 2 );
				expect( await imageSources( page ) ).toEqual( without );

				await thumbs( page ).nth( 1 ).click();
				await expect( slides( page ).nth( 1 ) ).toHaveClass( /flex-active-slide/ );
				await page.waitForLoadState( 'networkidle' );
				const shot = await page.locator( '.woocommerce-product-gallery' ).screenshot();
				await testInfo.attach( `gallery-${ theme }.png`, {
					body: shot,
					contentType: 'image/png',
				} );
			} );

			test( 'nothing heavy before an interaction; the thumbnail and "View in 3D" load the viewer', async ( { page } ) => {
				const urls: string[] = [];
				page.on( 'request', ( request ) => urls.push( request.url() ) );
				const heavy = () => urls.filter( ( url ) => url.includes( 'model-viewer.min.js' ) || /\.glb(\?|$)/.test( url ) );

				await page.goto( path( products.model ) );
				await page.waitForLoadState( 'networkidle' );
				expect( heavy() ).toEqual( [] );

				await thumbs( page ).nth( 1 ).click();
				await expect( slides( page ).nth( 1 ) ).toHaveClass( /flex-active-slide/ );
				await slides( page ).nth( 1 ).getByRole( 'button', { name: 'View in 3D' } ).click();

				const viewer = slides( page ).nth( 1 ).locator( 'model-viewer' );
				await expect( viewer ).toHaveCount( 1 );
				await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
				expect( heavy().some( ( url ) => url.includes( 'model-viewer.min.js' ) ) ).toBe( true );
				expect( heavy().some( ( url ) => url.includes( 'perf3d-gallery-box' ) ) ).toBe( true );
			} );

			test( 'the lightbox from the image after the model opens that image', async ( { page } ) => {
				await page.goto( path( products.model ) );
				await thumbs( page ).nth( 2 ).click();
				await expect( slides( page ).nth( 2 ) ).toHaveClass( /flex-active-slide/ );
				await page.locator( '.woocommerce-product-gallery__trigger' ).click();

				await expect( page.locator( '.pswp--open' ) ).toBeVisible();
				await expect( page.locator( '.pswp__counter' ) ).toHaveText( '3 / 3' );
				const current = page.locator( '.pswp__img[src*="perf3d-gallery-second"]' ).first();
				await expect( current ).toBeVisible();
				const box = await current.boundingBox();
				const width = page.viewportSize()!.width;
				expect( box!.x + box!.width / 2 ).toBeGreaterThan( 0 );
				expect( box!.x + box!.width / 2 ).toBeLessThan( width );
			} );

			test( 'without images the model follows WooCommerce\'s placeholder', async ( { page } ) => {
				await page.goto( path( products.noimages ) );
				const wrapper = page.locator( '.woocommerce-product-gallery__wrapper' );
				await expect( wrapper.locator( '> *' ) ).toHaveCount( 2 );
				await expect( wrapper.locator( '> *' ).first() ).toHaveClass( /woocommerce-product-gallery__image--placeholder/ );
				await expect( wrapper.locator( '> *' ).nth( 1 ) ).toHaveClass( /perf3d-slide/ );
			} );

			test( 'a product without models has nothing of ours', async ( { page } ) => {
				const response = await page.goto( path( products.plain ) );
				expect( await response!.text() ).not.toContain( '/performant-3d-viewer/' );
			} );
		} );
	}
} );
