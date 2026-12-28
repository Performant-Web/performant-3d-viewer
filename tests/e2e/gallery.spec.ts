import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { installedThemes } from './global-setup';
import { press } from './utils/press';
import { touchDrag } from './utils/touch';
import type { Locator } from '@playwright/test';

// Model slides in WooCommerce's own product gallery (#6), in each SPEC §9 theme. global-setup.ts
// installs the pinned Storefront and Astra (#38); Twenty Twenty-Five ships with WordPress.
type Products = Record< 'model' | 'plain' | 'noimages' | 'variable', string >;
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

/** The src of each store image's <img>, in gallery order: every slide except ours. */
const imageSources = ( page: Page ) =>
	page.locator( '.woocommerce-product-gallery__wrapper > .woocommerce-product-gallery__image:not(.perf3d-slide) > a > img' )
		.evaluateAll( ( images ) => images.map( ( image ) => image.getAttribute( 'src' ) ) );

type Orbit = { theta: number };
const theta = ( viewer: Locator ) =>
	viewer.evaluate( ( el ) => ( el as HTMLElement & { getCameraOrbit: () => Orbit } ).getCameraOrbit().theta );

const PHONE_ONLY = 'touch drag is a phone gesture (#39)';

const colour = ( page: Page ) => page.locator( 'form.variations_form select[name="attribute_colour"]' );

type Slider = { animating: boolean };
type WithJQuery = { jQuery?: ( selector: string ) => { data: ( key: string ) => Slider | undefined } };

/**
 * Slide `index` is showing and FlexSlider has finished moving there. FlexSlider ignores a move asked for
 * while it animates, and WooCommerce slides 20 ms after a variation changes, so the next step waits.
 */
const settledOn = async ( page: Page, index: number ) => {
	await expect( slides( page ).nth( index ) ).toHaveClass( /flex-active-slide/ );
	await expect.poll( () => page.evaluate( () => {
		const slider = ( window as unknown as WithJQuery ).jQuery?.( '.woocommerce-product-gallery' ).data( 'flexslider' );
		return !! slider && ! slider.animating;
	} ) ).toBe( true );
};

/** What the model slide shows, which choosing a variation must never change (#56). */
const modelSlide = async ( page: Page ) => ( {
	thumb: await slides( page ).first().getAttribute( 'data-thumb' ),
	poster: await slides( page ).first().locator( '.perf3d-viewer__poster' ).getAttribute( 'src' ),
	nav: await thumbs( page ).first().getAttribute( 'src' ),
} );

// From the list of installed themes, not `wp theme is-installed`. That command answers only with
// its exit status. On the stack site it once answered "installed" for a Storefront that wasn't
// there, and the activation that followed failed with "The 'storefront' theme could not be found"
// (#32). An answer that has to name the theme can't be a false yes.
const isInstalled = ( theme: string ) => installedThemes().includes( theme );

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
				// A guard only: global-setup.ts installs every theme here or fails the run (#38).
				test.skip( ! isInstalled( theme ), `${ theme } isn't installed on the site under test, although global-setup.ts installs it (#38)` );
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

				await press( thumbs( page ).nth( 1 ), testInfo );
				await expect( slides( page ).nth( 1 ) ).toHaveClass( /flex-active-slide/ );
				await expect.poll( () => page.locator( '.woocommerce-product-gallery img' ).evaluateAll( ( imgs ) => imgs.every( ( img ) => ( img as HTMLImageElement ).complete ) ) ).toBe( true );
				const shot = await page.locator( '.woocommerce-product-gallery' ).screenshot();
				await testInfo.attach( `gallery-${ theme }.png`, {
					body: shot,
					contentType: 'image/png',
				} );
			} );

			test( 'nothing heavy before an interaction; the thumbnail and "View in 3D" load the viewer', async ( { page }, testInfo ) => {
				const urls: string[] = [];
				page.on( 'request', ( request ) => urls.push( request.url() ) );
				const heavy = () => urls.filter( ( url ) => url.includes( 'model-viewer.min.js' ) || /\.glb(\?|$)/.test( url ) );

				await page.goto( path( products.model ) );
				await expect( thumbs( page ) ).toHaveCount( 3 );
				expect( heavy() ).toEqual( [] );

				await press( thumbs( page ).nth( 1 ), testInfo );
				await expect( slides( page ).nth( 1 ) ).toHaveClass( /flex-active-slide/ );
				await press( slides( page ).nth( 1 ).getByRole( 'button', { name: 'View in 3D' } ), testInfo );

				const viewer = slides( page ).nth( 1 ).locator( 'model-viewer' );
				await expect( viewer ).toHaveCount( 1 );
				await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
				expect( heavy().some( ( url ) => url.includes( 'model-viewer.min.js' ) ) ).toBe( true );
				expect( heavy().some( ( url ) => url.includes( 'perf3d-gallery-box' ) ) ).toBe( true );
			} );

			test( 'a touch drag on the loaded model turns it and leaves the model slide showing', async ( { page }, testInfo ) => {
				test.skip( testInfo.project.name !== 'chrome-mobile', PHONE_ONLY );
				await page.goto( path( products.model ) );
				await press( thumbs( page ).nth( 1 ), testInfo );
				await settledOn( page, 1 );
				await press( slides( page ).nth( 1 ).getByRole( 'button', { name: 'View in 3D' } ), testInfo );
				const viewer = slides( page ).nth( 1 ).locator( 'model-viewer' );
				await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
				const before = await theta( viewer );

				await touchDrag( page, viewer, -150 );

				await expect.poll( async () => Math.abs( ( await theta( viewer ) ) - before ) ).toBeGreaterThan( 0.1 );
				await settledOn( page, 1 );
				// Checked again once FlexSlider is still: a swipe the loader let through would have moved on by now.
				await expect( slides( page ).nth( 1 ) ).toHaveClass( /flex-active-slide/ );
				await expect( slides( page ).nth( 2 ) ).not.toHaveClass( /flex-active-slide/ );
			} );

			test( 'the same touch drag on a photo still swipes the slider', async ( { page }, testInfo ) => {
				// The control: it proves the drag reaches FlexSlider, so the test above can't pass for nothing.
				test.skip( testInfo.project.name !== 'chrome-mobile', PHONE_ONLY );
				await page.goto( path( products.model ) );
				await expect( slides( page ) ).toHaveCount( 3 );
				await settledOn( page, 0 );
				// The drag is aimed at where the slide is now: let the photos finish loading first, as they move it (a cold page, not a cached one).
				await expect.poll( () => page.locator( '.woocommerce-product-gallery img' ).evaluateAll( ( imgs ) => imgs.every( ( img ) => ( img as HTMLImageElement ).complete ) ) ).toBe( true );

				// Past half the slide: FlexSlider moves on for that however slow the drag, where a shorter one
				// must also end within 550 ms of the touchstart, which a busy runner can miss.
				const { width } = ( await slides( page ).first().boundingBox() )!;
				await touchDrag( page, slides( page ).first(), -Math.round( width * 0.6 ), 0.9 );

				await settledOn( page, 1 );
			} );

			test( 'the lightbox from the image after the model opens that image', async ( { page }, testInfo ) => {
				await page.goto( path( products.model ) );
				await press( thumbs( page ).nth( 2 ), testInfo );
				await expect( slides( page ).nth( 2 ) ).toHaveClass( /flex-active-slide/ );
				await press( page.locator( '.woocommerce-product-gallery__trigger' ), testInfo );

				await expect( page.locator( '.pswp--open' ) ).toBeVisible();
				await expect( page.locator( '.pswp__counter' ) ).toHaveText( '3 / 3' );
				const current = page.locator( '.pswp__img[src*="perf3d-gallery-second"]' ).first();
				await expect( current ).toBeVisible();
				const box = await current.boundingBox();
				const width = page.viewportSize()!.width;
				expect( box!.x + box!.width / 2 ).toBeGreaterThan( 0 );
				expect( box!.x + box!.width / 2 ).toBeLessThan( width );
			} );

			test( 'a variable product with the model first: the variation\'s image shows in the main image, as without the plugin', async ( { page } ) => {
				const net = wp( 'eval "echo is_multisite() ? \'--network\' : \'\';"' );
				wp( `plugin deactivate performant-3d-viewer ${ net }` );
				let without: Array< string | null >;
				try {
					await page.goto( path( products.variable ) );
					await expect( thumbs( page ) ).toHaveCount( 2 );
					await colour( page ).selectOption( 'Red' );
					await expect( slides( page ).first().locator( 'img.wp-post-image' ) ).toHaveAttribute( 'src', /perf3d-gallery-variation/ );
					without = await imageSources( page );
				} finally {
					wp( `plugin activate performant-3d-viewer ${ net }` );
				}

				await page.goto( path( products.variable ) );
				await expect( thumbs( page ) ).toHaveCount( 3 );
				await expect( slides( page ).first() ).toHaveClass( /perf3d-slide/ );
				const model = await modelSlide( page );

				await colour( page ).selectOption( 'Red' );
				const main = slides( page ).nth( 1 );
				await expect( main.locator( 'img.wp-post-image' ) ).toHaveAttribute( 'src', /perf3d-gallery-variation/ );
				await expect( main ).toHaveAttribute( 'data-thumb', /perf3d-gallery-variation/ );
				await expect( main.locator( 'a' ) ).toHaveAttribute( 'href', /perf3d-gallery-variation\.png$/ );
				await expect( thumbs( page ).nth( 1 ) ).toHaveAttribute( 'src', /perf3d-gallery-variation/ );
				await expect( main ).toHaveClass( /flex-active-slide/ );
				expect( await modelSlide( page ) ).toEqual( model );
				expect( without ).toHaveLength( 2 );
				expect( await imageSources( page ) ).toEqual( without );
			} );

			test( 'a variable product with the model first: an image in the gallery slides to it, Clear restores, the model still loads', async ( { page }, testInfo ) => {
				await page.goto( path( products.variable ) );
				await expect( thumbs( page ) ).toHaveCount( 3 );
				const model = await modelSlide( page );
				const first = await slides( page ).nth( 1 ).locator( 'img.wp-post-image' ).getAttribute( 'src' );
				const firstThumb = await thumbs( page ).nth( 1 ).getAttribute( 'src' );

				await colour( page ).selectOption( 'Red' );
				await expect( thumbs( page ).nth( 1 ) ).toHaveAttribute( 'src', /perf3d-gallery-variation/ );
				await settledOn( page, 1 );
				await colour( page ).selectOption( 'Blue' );
				await settledOn( page, 2 );

				await press( page.locator( 'form.variations_form .reset_variations' ), testInfo );
				await expect( slides( page ).nth( 1 ).locator( 'img.wp-post-image' ) ).toHaveAttribute( 'src', first! );
				await expect( thumbs( page ).nth( 1 ) ).toHaveAttribute( 'src', firstThumb! );
				await settledOn( page, 1 );
				expect( await modelSlide( page ) ).toEqual( model );

				await press( thumbs( page ).first(), testInfo );
				await expect( slides( page ).first() ).toHaveClass( /flex-active-slide/ );
				await press( slides( page ).first().getByRole( 'button', { name: 'View in 3D' } ), testInfo );
				const viewer = slides( page ).first().locator( 'model-viewer' );
				await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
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
