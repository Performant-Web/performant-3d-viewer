import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { installedThemes } from './global-setup';
import { press } from './utils/press';
import type { TestInfo } from '@playwright/test';

// Full screen from the model slide in WooCommerce's gallery (#135, SPEC F3), in each SPEC §9 theme: the
// Fullscreen API on desktop, the overlay where it doesn't exist (iPhone Safari, simulated as in
// fullscreen.spec.ts), and a model that 404s. The gallery is exactly as it was afterwards (Must never 2).
type Products = Record< 'model', string >;
let products: Products;

const THEMES = [ 'storefront', 'twentytwentyfive', 'astra' ];
const wp = ( args: string ) => testsCli( `wp ${ args }` ).trim();
const fixture = ( action: 'setup' | 'teardown' ) =>
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/gallery.php ${ action }` );

const path = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

const slides = ( page: Page ) => page.locator( '.woocommerce-product-gallery__wrapper > .woocommerce-product-gallery__image' );
const thumbs = ( page: Page ) => page.locator( '.woocommerce-product-gallery .flex-control-thumbs img' );
const box = ( page: Page ) => page.locator( '.perf3d-slide > .perf3d-viewer' );
const button = ( page: Page, name: string ) => box( page ).getByRole( 'button', { name, exact: true } );

/** The src of the store's images in the gallery, in DOM order: every slide except ours (as gallery.spec.ts). */
const imageSources = ( page: Page ) =>
	page.locator( '.woocommerce-product-gallery__wrapper > .woocommerce-product-gallery__image:not(.perf3d-slide) > a > img' )
		.evaluateAll( ( images ) => images.map( ( image ) => image.getAttribute( 'src' ) ) );

/** The style attribute of the viewer's every ancestor up to <body>: the overlay may change those (fullscreen.js). */
const ancestorStyles = ( page: Page ) =>
	box( page ).evaluate( ( el ) => {
		const styles: Array< string | null > = [];
		for ( let node = el.parentElement; node && node !== document.body; node = node.parentElement ) {
			styles.push( node.getAttribute( 'style' ) );
		}
		return styles;
	} );

/** The `.flex-viewport` and its track, by their style attribute. */
const sliderStyles = ( page: Page ) =>
	page.evaluate( () => {
		const viewport = document.querySelector( '.woocommerce-product-gallery .flex-viewport' );
		const track = viewport?.querySelector( '.woocommerce-product-gallery__wrapper' );
		return { viewport: viewport?.getAttribute( 'style' ) ?? null, track: track?.getAttribute( 'style' ) ?? null };
	} );

/** Show the model slide with its thumbnail, as the shopper does; the fixture puts it second. */
async function showModel( page: Page, testInfo: TestInfo ) {
	await page.goto( path( products.model ) );
	await expect( slides( page ) ).toHaveCount( 3 );
	await press( thumbs( page ).nth( 1 ), testInfo );
	await expect( slides( page ).nth( 1 ) ).toHaveClass( /flex-active-slide/ );
}

async function startModel( page: Page, testInfo: TestInfo ) {
	await press( button( page, 'View in 3D' ), testInfo );
	const viewer = box( page ).locator( 'model-viewer' );
	await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
}

/**
 * Uncaught errors from now on. Not console errors: <model-viewer> logs the 404 itself with console.error,
 * which is the failure being tested, not an error the page failed to handle (as viewer-failure.spec.ts).
 */
function pageErrors( page: Page ): string[] {
	const errors: string[] = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	return errors;
}

const isInstalled = ( theme: string ) => installedThemes().includes( theme );

test.describe( 'Full screen from a gallery slide', () => {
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
		// The same guard as gallery.spec.ts: CI's tests site can name a theme that isn't installed.
		if ( previousTheme && isInstalled( previousTheme ) ) {
			wp( `theme activate ${ previousTheme }` );
		}
	} );

	for ( const theme of THEMES ) {
		test.describe( theme, () => {
			test.beforeAll( () => {
				// A guard only: global-setup.ts installs every theme here or fails the run (#38).
				test.skip( ! isInstalled( theme ), `${ theme } isn't installed on the site under test, although global-setup.ts installs it (#38)` );
				wp( `theme activate ${ theme }` );
			} );

			test( 'desktop: the slide\'s viewer goes full screen, Escape leaves, the gallery is as it was', async ( { page }, testInfo ) => {
				test.skip( testInfo.project.name !== 'chrome', 'the Fullscreen API is the desktop path; chrome-mobile runs the overlay test' );
				await showModel( page, testInfo );
				const images = await imageSources( page );
				await startModel( page, testInfo );

				await button( page, 'Full screen' ).click();
				await expect.poll( () => page.evaluate( () => {
					const slide = document.querySelector( '.perf3d-slide > .perf3d-viewer' );
					return !! slide && document.fullscreenElement === slide;
				} ) ).toBe( true );
				await page.screenshot( { path: testInfo.outputPath( `slide-fullscreen-api-${ theme }.png` ) } );

				await page.keyboard.press( 'Escape' );
				await expect.poll( () => page.evaluate( () => document.fullscreenElement ) ).toBeNull();
				await expect( slides( page ).nth( 1 ) ).toHaveClass( /flex-active-slide/ );
				await expect( button( page, 'Full screen' ) ).toBeFocused();
				expect( images ).toHaveLength( 2 );
				expect( await imageSources( page ) ).toEqual( images );
			} );

			test.describe( 'iPhone Safari (no Fullscreen API)', () => {
				test.use( { viewport: { width: 390, height: 844 } } );

				test( 'the overlay covers the viewport and nothing is on top; leaving puts the gallery back and the slider still works', async ( { page }, testInfo ) => {
					test.skip( testInfo.project.name !== 'chrome-mobile', 'the overlay is the phone path; chrome runs the Fullscreen API test' );
					await page.addInitScript( () => {
						delete ( Element.prototype as Partial< Element > ).requestFullscreen;
						delete ( Element.prototype as { webkitRequestFullscreen?: unknown } ).webkitRequestFullscreen;
					} );
					await showModel( page, testInfo );
					await startModel( page, testInfo );
					const images = await imageSources( page );
					const slider = await sliderStyles( page );
					const ancestors = await ancestorStyles( page );
					expect( slider.track ).not.toBeNull();

					await press( button( page, 'Full screen' ), testInfo );
					await expect( box( page ) ).toHaveClass( /perf3d-viewer--overlay/ );
					const rect = await box( page ).evaluate( ( el ) => {
						const r = el.getBoundingClientRect();
						const s = getComputedStyle( el );
						// What placed the box, for the failure message: its own position and its offset parent.
						const parent = ( el as HTMLElement ).offsetParent;
						const p = parent ? getComputedStyle( parent ) : null;
						const why = [ s.position, s.left, el.style.cssText, parent?.className, p && [ p.transform, p.translate, p.scale, p.rotate, p.willChange, p.contain, p.containerType, p.filter, p.perspective, p.transformStyle, p.backdropFilter, parent?.getAttribute( 'style' ) ].join( ' / ' ) ].join( ' | ' );
						return { x: r.x, y: r.y, width: r.width, height: r.height, why };
					} );
					expect( Math.abs( rect.x ), rect.why ).toBeLessThanOrEqual( 1 );
					expect( Math.abs( rect.y ) ).toBeLessThanOrEqual( 1 );
					expect( Math.abs( rect.width - 390 ) ).toBeLessThanOrEqual( 1 );
					expect( Math.abs( rect.height - 844 ) ).toBeLessThanOrEqual( 1 );
					// No theme header, sticky bar or gallery element on top of the overlay.
					const onTop = await page.evaluate( () => {
						const viewer = document.querySelector( '.perf3d-slide > .perf3d-viewer' )!;
						return [ [ 5, 5 ], [ window.innerWidth / 2, window.innerHeight / 2 ] ].map( ( [ x, y ] ) => viewer.contains( document.elementFromPoint( x, y ) ) );
					} );
					expect( onTop ).toEqual( [ true, true ] );
					await page.screenshot( { path: testInfo.outputPath( `slide-fullscreen-overlay-${ theme }.png` ) } );

					const scrolled = await page.evaluate( () => window.scrollY );
					await page.mouse.wheel( 0, 600 );
					await page.evaluate( () => new Promise( ( done ) => requestAnimationFrame( () => requestAnimationFrame( done ) ) ) );
					expect( await page.evaluate( () => window.scrollY ) ).toBe( scrolled );

					await press( button( page, 'Exit full screen' ), testInfo );
					await expect( box( page ) ).not.toHaveClass( /perf3d-viewer--overlay/ );
					expect( await ancestorStyles( page ) ).toEqual( ancestors );
					expect( await sliderStyles( page ) ).toEqual( slider );
					expect( images ).toHaveLength( 2 );
					expect( await imageSources( page ) ).toEqual( images );
					await expect( slides( page ).nth( 1 ) ).toHaveClass( /flex-active-slide/ );

					await press( thumbs( page ).nth( 2 ), testInfo );
					await expect( slides( page ).nth( 2 ) ).toHaveClass( /flex-active-slide/ );
				} );
			} );

			test( 'a model that 404s: the poster and "3D view unavailable", no "Full screen", no uncaught error', async ( { page }, testInfo ) => {
				const errors = pageErrors( page );
				await page.route( /perf3d-gallery-box[^/]*\.glb/, ( route ) => route.fulfill( { status: 404, body: '' } ) );
				await showModel( page, testInfo );
				await press( button( page, 'View in 3D' ), testInfo );

				await expect( box( page ).getByText( '3D view unavailable' ) ).toBeVisible( { timeout: 30_000 } );
				await expect( box( page ).locator( 'img.perf3d-viewer__poster' ) ).toBeVisible();
				await expect( page.getByRole( 'button', { name: 'Full screen', exact: true } ) ).toBeHidden();
				expect( errors ).toEqual( [] );
			} );
		} );
	}
} );
