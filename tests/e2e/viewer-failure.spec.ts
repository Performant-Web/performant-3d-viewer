import { test, expect, type Locator, type Page } from '@wordpress/e2e-test-utils-playwright';
import type { TestInfo } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { installedThemes } from './global-setup';
import { press } from './utils/press';

// Every way the viewer can fail keeps the poster and says "3D view unavailable" (SPEC §5 Must never 5, #79):
// no WebGL, the library blocked, a model that downloads but can't be parsed, and a model that 404s. In a
// gallery slide the store's images and the slider keep working too (Must never 2). The shortcode's 404
// is viewer.spec.ts's; the other three run in both places.
type Pages = Record< 'box' | 'corrupt', string >;
type Products = Record< 'model' | 'corrupt' | 'missing', string >;
let pages: Pages;
let products: Products;

// Storefront: FlexSlider's thumbnails, as gallery.spec.ts sees them in each SPEC §9 theme.
const THEME = 'storefront';
const wp = ( args: string ) => testsCli( `wp ${ args }` ).trim();

const fixture = ( name: 'viewer' | 'gallery', action: 'setup' | 'teardown' ) => {
	const out = testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/${ name }.php ${ action }` );
	return action === 'setup' ? JSON.parse( out.slice( out.indexOf( '{' ) ) ) : null;
};

const path = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

type Failure = {
	name: string;
	/** Breaks the page before it loads. */
	prepare?: ( page: Page ) => Promise< void >;
	shortcode?: keyof Pages;
	product: keyof Products;
};

const FAILURES: Failure[] = [
	{
		name: 'no WebGL',
		// A browser that has no WebGL context to give, as some old phones and locked-down browsers.
		prepare: ( page ) =>
			page.addInitScript( () => {
				const getContext = HTMLCanvasElement.prototype.getContext;
				HTMLCanvasElement.prototype.getContext = function ( this: HTMLCanvasElement, type: string, ...rest: unknown[] ) {
					return type === 'webgl' || type === 'webgl2' ? null : ( getContext as ( ...a: unknown[] ) => unknown ).call( this, type, ...rest );
				} as typeof getContext;
			} ),
		shortcode: 'box',
		product: 'model',
	},
	{
		name: 'the library blocked',
		prepare: ( page ) => page.route( '**/model-viewer.min.js*', ( route ) => route.abort() ),
		shortcode: 'box',
		product: 'model',
	},
	{ name: 'a corrupt model', shortcode: 'corrupt', product: 'corrupt' },
	{ name: 'a model that 404s', product: 'missing' },
];

/** Page errors from now on. */
function pageErrors( page: Page ): string[] {
	const errors: string[] = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	return errors;
}

/** Press "View in 3D" in the container, then: the message, the poster, no button, no <model-viewer>. */
async function expectFailure( container: Locator, testInfo: TestInfo ) {
	await press( container.getByRole( 'button', { name: 'View in 3D' } ), testInfo );
	await expect( container.getByText( '3D view unavailable' ) ).toBeVisible( { timeout: 30_000 } );
	await expect( container.locator( 'img.perf3d-viewer__poster' ) ).toBeVisible();
	await expect( container.getByRole( 'button', { name: 'View in 3D' } ) ).toBeHidden();
	await expect( container.locator( 'model-viewer' ) ).toHaveCount( 0 );
}

const slides = ( page: Page ) => page.locator( '.woocommerce-product-gallery__wrapper > .woocommerce-product-gallery__image' );
const thumbs = ( page: Page ) => page.locator( '.woocommerce-product-gallery .flex-control-thumbs img' );
const imageSources = ( page: Page ) =>
	page.locator( '.woocommerce-product-gallery__wrapper > .woocommerce-product-gallery__image:not(.perf3d-slide) > a > img' )
		.evaluateAll( ( images ) => images.map( ( image ) => image.getAttribute( 'src' ) ?? '' ) );

test.describe( 'Viewer failures', () => {
	// As a shopper sees it: logged out.
	test.use( { storageState: { cookies: [], origins: [] } } );

	let previousTheme = '';

	test.beforeAll( () => {
		previousTheme = wp( 'option get stylesheet' );
		pages = fixture( 'viewer', 'setup' );
		products = fixture( 'gallery', 'setup' );
	} );

	test.afterAll( () => {
		fixture( 'viewer', 'teardown' );
		fixture( 'gallery', 'teardown' );
		// The same guard as gallery.spec.ts: CI's tests site can name a theme that isn't installed.
		if ( previousTheme && installedThemes().includes( previousTheme ) ) {
			wp( `theme activate ${ previousTheme }` );
		}
	} );

	for ( const failure of FAILURES ) {
		if ( failure.shortcode ) {
			const shortcode = failure.shortcode;
			test( `shortcode, ${ failure.name }: the poster stays and "3D view unavailable" shows`, async ( { page }, testInfo ) => {
				const errors = pageErrors( page );
				await failure.prepare?.( page );
				await page.goto( path( pages[ shortcode ] ) );
				await expectFailure( page.locator( '.perf3d-viewer' ), testInfo );
				expect( errors ).toEqual( [] );
			} );
		}
	}

	test( 'an environment image that 404s: the viewer starts, loads, and keeps F4\'s lighting', async ( { page }, testInfo ) => {
		const errors = pageErrors( page );
		await page.route( '**/perf3d-missing-env.jpg', ( route ) => route.fulfill( { status: 404 } ) );
		await page.goto( path( pages.box ) );
		const container = page.locator( '.perf3d-viewer' );
		// The box's attributes as a model with an `env` would print them (the URL is the one that 404s).
		await container.evaluate( ( element ) => {
			const attributes = JSON.parse( element.getAttribute( 'data-perf3d-attributes' ) ?? '{}' );
			attributes[ 'environment-image' ] = '/wp-content/uploads/perf3d-missing-env.jpg';
			element.setAttribute( 'data-perf3d-attributes', JSON.stringify( attributes ) );
		} );
		await press( container.getByRole( 'button', { name: 'View in 3D' } ), testInfo );
		await expect( container ).toHaveClass( /is-loaded/, { timeout: 30_000 } );
		await expect( container.getByText( '3D view unavailable' ) ).toBeHidden();
		await expect( container.locator( 'model-viewer' ) ).toHaveAttribute( 'environment-image', 'neutral' );
		expect( errors ).toEqual( [] );
	} );

	test.describe( 'gallery', () => {
		test.beforeAll( () => {
			test.skip( ! installedThemes().includes( THEME ), `${ THEME } isn't installed, although global-setup.ts installs it (#38)` );
			wp( `theme activate ${ THEME }` );
		} );

		for ( const failure of FAILURES ) {
			test( `${ failure.name }: the poster stays, and the store's images and the slider still work`, async ( { page }, testInfo ) => {
				const errors = pageErrors( page );
				await failure.prepare?.( page );
				await page.goto( path( products[ failure.product ] ) );
				await expect( thumbs( page ) ).toHaveCount( 3 );

				await press( thumbs( page ).nth( 1 ), testInfo );
				await expect( slides( page ).nth( 1 ) ).toHaveClass( /flex-active-slide/ );
				await expectFailure( slides( page ).nth( 1 ), testInfo );

				const images = await imageSources( page );
				expect( images ).toHaveLength( 2 );
				expect( images[ 0 ] ).toContain( 'perf3d-gallery-first' );
				expect( images[ 1 ] ).toContain( 'perf3d-gallery-second' );

				await press( thumbs( page ).nth( 2 ), testInfo );
				await expect( slides( page ).nth( 2 ) ).toHaveClass( /flex-active-slide/ );
				await press( thumbs( page ).nth( 0 ), testInfo );
				await expect( slides( page ).nth( 0 ) ).toHaveClass( /flex-active-slide/ );
				expect( errors ).toEqual( [] );
			} );
		}
	} );
} );
