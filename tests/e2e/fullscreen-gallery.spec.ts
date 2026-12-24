import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { installedThemes } from './global-setup';
import { touchDrag } from './utils/touch';

// Full screen in a product gallery (#16): "Previous", "Next", the arrow keys and a swipe walk every gallery
// slide (images A and B, model M after A, from fixtures/gallery.php) inside our full-screen box.
// WooCommerce's lightbox is left as it is. In Storefront and Twenty Twenty-Five, as the issue asks.
type Products = Record< 'model', string >;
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
const box = ( page: Page ) => page.locator( '.perf3d-slide > .perf3d-viewer' );
const shown = ( page: Page ) => page.locator( '.perf3d-viewer__stage:not([hidden]) > .perf3d-viewer__image' );
const button = ( page: Page, name: string ) => page.getByRole( 'button', { name, exact: true } );

/** The data-large_image of the store image in slide `index`. */
const largeImage = ( page: Page, index: number ) => slides( page ).nth( index ).locator( 'img' ).first().getAttribute( 'data-large_image' );

const inFullScreen = ( page: Page ) => page.evaluate( () => !! document.fullscreenElement?.classList.contains( 'perf3d-viewer' ) );

/** Start M from its slide and open full screen; returns the URLs requested since the page loaded. */
async function openOnModel( page: Page ) {
	const requested: string[] = [];
	page.on( 'request', ( request ) => requested.push( request.url() ) );
	await page.goto( path( products.model ) );
	await expect( slides( page ) ).toHaveCount( 3 );
	await page.locator( '.woocommerce-product-gallery .flex-control-thumbs img' ).nth( 1 ).click();
	await expect( slides( page ).nth( 1 ) ).toHaveClass( /flex-active-slide/ );
	await box( page ).getByRole( 'button', { name: 'View in 3D' } ).click();
	await button( page, 'Full screen' ).click();
	await expect.poll( () => inFullScreen( page ) ).toBe( true );
	return requested;
}

const isActive = ( page: Page, name: string ) =>
	button( page, name ).evaluate( ( el ) => el === document.activeElement );

const isInstalled = ( theme: string ) => installedThemes().includes( theme );

test.describe( 'Full screen in the product gallery', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	let previousTheme = '';

	test.beforeAll( () => {
		previousTheme = wp( 'option get stylesheet' );
		const out = fixture( 'setup' );
		products = JSON.parse( out.slice( out.indexOf( '{' ) ) );
	} );

	test.afterAll( () => {
		fixture( 'teardown' );
		if ( previousTheme && isInstalled( previousTheme ) ) {
			wp( `theme activate ${ previousTheme }` );
		}
	} );

	for ( const theme of THEMES ) {
		test.describe( theme, () => {
			test.beforeAll( () => {
				test.skip( ! isInstalled( theme ), `${ theme } isn't installed on the site under test, although global-setup.ts installs it (#38)` );
				wp( `theme activate ${ theme }` );
			} );

			test( 'Previous shows A, Next shows B, the right arrow from M shows B, and M comes back without a second library request', async ( { page } ) => {
				const requested = await openOnModel( page );
				const a = await largeImage( page, 0 );
				const b = await largeImage( page, 2 );
				expect( a ).toBeTruthy();
				expect( b ).toBeTruthy();

				await button( page, 'Previous' ).click();
				await expect( shown( page ) ).toHaveAttribute( 'src', a! );
				await expect( shown( page ) ).toBeVisible();
				await page.screenshot( { path: test.info().outputPath( `fullscreen-gallery-${ theme }-image.png` ) } );

				await button( page, 'Next' ).click();
				await expect( shown( page ) ).toHaveCount( 0 );
				await expect( box( page ).locator( ':scope > model-viewer' ) ).toBeVisible();
				await page.screenshot( { path: test.info().outputPath( `fullscreen-gallery-${ theme }-model.png` ) } );

				await button( page, 'Next' ).click();
				await expect( shown( page ) ).toHaveAttribute( 'src', b! );

				await button( page, 'Previous' ).click();
				await expect( shown( page ) ).toHaveCount( 0 );
				await box( page ).locator( ':scope > model-viewer' ).focus();
				await page.keyboard.press( 'ArrowRight' );
				await expect( shown( page ) ).toHaveAttribute( 'src', b! );

				await page.keyboard.press( 'ArrowLeft' );
				await expect( box( page ).locator( ':scope > model-viewer' ) ).toBeVisible();
				expect( requested.filter( ( url ) => url.includes( 'model-viewer.min.js' ) ) ).toHaveLength( 1 );
				expect( await inFullScreen( page ) ).toBe( true );
			} );

			test( 'a model that fails in full screen shows its poster and "3D view unavailable", and Next still reaches B', async ( { page } ) => {
				// The 404 is held until full screen is open, so the model fails there.
				let release: () => void = () => {};
				const held = new Promise< void >( ( done ) => ( release = done ) );
				await page.route( '**/perf3d-gallery-box*.glb', async ( route ) => {
					await held;
					await route.fulfill( { status: 404, body: '' } );
				} );
				await openOnModel( page );
				release();

				await expect( box( page ).getByText( '3D view unavailable' ) ).toBeVisible();
				await expect( box( page ).locator( '.perf3d-viewer__poster' ) ).toBeVisible();
				await button( page, 'Next' ).click();
				await expect( shown( page ) ).toHaveAttribute( 'src', ( await largeImage( page, 2 ) )! );
				expect( await inFullScreen( page ) ).toBe( true );
			} );

			test( 'keyboard only: Tab to the viewer, full screen, walk the slides, Escape returns focus', async ( { page } ) => {
				await page.goto( path( products.model ) );
				const start = box( page ).getByRole( 'button', { name: 'View in 3D' } );
				for ( let i = 0; i < 100 && ! ( await start.evaluate( ( el ) => el === document.activeElement ) ); i++ ) {
					await page.keyboard.press( 'Tab' );
				}
				await expect( start ).toBeFocused();
				await page.keyboard.press( 'Enter' );
				await expect( button( page, 'Full screen' ) ).toBeVisible();
				for ( let i = 0; i < 10 && ! ( await isActive( page, 'Full screen' ) ); i++ ) {
					await page.keyboard.press( 'Tab' );
				}
				await expect( button( page, 'Full screen' ) ).toBeFocused();
				await page.keyboard.press( 'Enter' );
				await expect.poll( () => inFullScreen( page ) ).toBe( true );
				// fullscreen.js moves focus to the model once full screen is on; ArrowRight must not race that move.
				const model = box( page ).locator( ':scope > model-viewer' );
				await expect.poll( () => model.evaluate( ( el ) => el === document.activeElement || el.contains( document.activeElement ) ) ).toBe( true );

				await page.keyboard.press( 'ArrowRight' );
				await expect( shown( page ) ).toHaveAttribute( 'src', ( await largeImage( page, 2 ) )! );
				await expect.poll( () => isActive( page, 'Next' ) ).toBe( true );
				await page.keyboard.press( 'Enter' ); // Next, round to A.
				await expect( shown( page ) ).toHaveAttribute( 'src', ( await largeImage( page, 0 ) )! );

				await page.keyboard.press( 'Escape' );
				await expect.poll( () => page.evaluate( () => document.fullscreenElement ) ).toBeNull();
				await expect( button( page, 'Full screen' ) ).toBeFocused();
				await expect( page.locator( '.perf3d-viewer__stage, .perf3d-viewer__nav' ) ).toHaveCount( 0 );
				await expect( box( page ).locator( ':scope > model-viewer' ) ).toBeVisible();
			} );

			test( 'WooCommerce\'s lightbox from image B still opens B, with every gallery slide', async ( { page } ) => {
				await page.goto( path( products.model ) );
				await page.locator( '.woocommerce-product-gallery .flex-control-thumbs img' ).nth( 2 ).click();
				await expect( slides( page ).nth( 2 ) ).toHaveClass( /flex-active-slide/ );
				await page.locator( '.woocommerce-product-gallery__trigger' ).click();
				await expect( page.locator( '.pswp--open' ) ).toBeVisible();
				await expect( page.locator( '.pswp__counter' ) ).toHaveText( `3 / ${ await slides( page ).count() }` );
				await expect( page.locator( '.pswp__img[src*="perf3d-gallery-second"]' ).first() ).toBeVisible();
			} );
		} );
	}

	test.describe( 'touch', () => {
		test.use( { hasTouch: true } );

		test( 'a swipe on an image moves to the next or previous slide', async ( { page } ) => {
			wp( 'theme activate storefront' );
			await openOnModel( page );
			await button( page, 'Next' ).click();
			await expect( shown( page ) ).toHaveAttribute( 'src', ( await largeImage( page, 2 ) )! );

			await touchDrag( page, page.locator( '.perf3d-viewer__stage' ), -200 );
			await expect( shown( page ) ).toHaveAttribute( 'src', ( await largeImage( page, 0 ) )! );
			await touchDrag( page, page.locator( '.perf3d-viewer__stage' ), 200 );
			await expect( shown( page ) ).toHaveAttribute( 'src', ( await largeImage( page, 2 ) )! );
		} );
	} );
} );
