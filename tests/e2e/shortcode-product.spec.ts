import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { press } from './utils/press';

// `[performant_3d_viewer]` without an id on a single product page shows that product's models from the
// "3D models" box (#67), so a builder's shared product template (Oxygen) can show them. The fixture's
// shortcodes carry the class `perf3d-e2e-shortcode`, which tells them apart from the gallery's own slides.
type Pages = Record< 'product' | 'noid', string >;
let pages: Pages;
let comingSoon = '';

const wp = ( args: string ) => testsCli( `wp ${ args }` ).trim();
const fixture = ( action: 'setup' | 'teardown' ) =>
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/viewer.php ${ action }` );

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

test.describe( 'Shortcode without an id on a product page', () => {
	// As a shopper sees it: logged out.
	test.use( { storageState: { cookies: [], origins: [] } } );

	test.beforeAll( () => {
		// The shopper sees the store, not WooCommerce's "coming soon" page (as gallery.php does).
		comingSoon = wp( 'eval "echo get_option( \'woocommerce_coming_soon\', \'no\' );"' );
		wp( 'option update woocommerce_coming_soon no' );
		const out = fixture( 'setup' );
		pages = JSON.parse( out.slice( out.indexOf( '{' ) ) );
	} );

	test.afterAll( () => {
		fixture( 'teardown' );
		wp( `option update woocommerce_coming_soon ${ comingSoon || 'no' }` );
	} );

	test( "shows both of the product's models with their posters, and loads nothing until asked", async ( { page } ) => {
		expect( pages.product, 'the fixture needs WooCommerce' ).toBeTruthy();
		const urls = recordRequests( page );
		await page.goto( path( pages.product ) );

		const viewers = page.locator( '.perf3d-e2e-shortcode' );
		await expect( viewers ).toHaveCount( 2 );
		await expect( viewers.nth( 0 ) ).toHaveAttribute( 'data-perf3d-src', /perf3d-e2e-box(-\d+)?\.glb$/ );
		await expect( viewers.nth( 1 ) ).toHaveAttribute( 'data-perf3d-src', /perf3d-e2e-box(-\d+)?\.gltf$/ );
		for ( const viewer of await viewers.all() ) {
			const poster = viewer.locator( 'img.perf3d-viewer__poster' );
			await expect( poster ).toHaveAttribute( 'src', /perf3d-e2e-poster/ );
			await poster.scrollIntoViewIfNeeded();
			await expect.poll( () => poster.evaluate( ( img: HTMLImageElement ) => img.complete && img.naturalWidth > 0 ) ).toBe( true );
		}
		// Every poster has loaded and the load event has fired: the page is fully there, and no model was asked for.
		await page.waitForLoadState( 'load' );
		expect( modelRequests( urls ) ).toEqual( [] );
	} );

	test( '"View in 3D" on the second loads that model', async ( { page }, testInfo ) => {
		const urls = recordRequests( page );
		await page.goto( path( pages.product ) );
		const second = page.locator( '.perf3d-e2e-shortcode' ).nth( 1 );

		await press( second.getByRole( 'button', { name: 'View in 3D' } ), testInfo );

		const viewer = second.locator( 'model-viewer' );
		await expect( viewer ).toHaveCount( 1 );
		await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
		await expect( page.locator( '.perf3d-e2e-shortcode' ).nth( 0 ).locator( 'model-viewer' ) ).toHaveCount( 0 );
		expect( urls.some( ( url ) => /perf3d-e2e-box(-\d+)?\.gltf(\?|$)/.test( url ) ) ).toBe( true );
		expect( urls.filter( ( url ) => /\.glb(\?|$)/.test( url ) ) ).toEqual( [] );
	} );

	test( 'a page with the shortcode and no product loads nothing of ours', async ( { page } ) => {
		const urls = recordRequests( page );
		const response = await page.goto( path( pages.noid ) );
		await page.waitForLoadState( 'load' );

		expect( await response!.text() ).not.toContain( '/performant-3d-viewer/' );
		expect( urls.filter( ( url ) => url.includes( '/performant-3d-viewer/' ) ) ).toEqual( [] );
	} );
} );

// F10: the size set in the "3D models" box is the viewer box's size before the viewer starts, and it stays.
test.describe( 'Size set in the "3D models" box', () => {
	test.beforeAll( () => {
		comingSoon = wp( 'eval "echo get_option( \'woocommerce_coming_soon\', \'no\' );"' );
		wp( 'option update woocommerce_coming_soon no' );
		const out = fixture( 'setup' );
		pages = JSON.parse( out.slice( out.indexOf( '{' ) ) );
	} );

	test.afterAll( () => {
		fixture( 'teardown' );
		wp( `option update woocommerce_coming_soon ${ comingSoon || 'no' }` );
	} );

	test( 'a height of 500 holds the box at 500 px, and "View in 3D" does not move it', async ( { page, admin }, testInfo ) => {
		expect( pages.product, 'the fixture needs WooCommerce' ).toBeTruthy();
		const id = wp( `eval "echo url_to_postid( '${ pages.product }' );"` );
		await admin.visitAdminPage( 'post.php', `post=${ id }&action=edit` );
		const row = page.locator( '#perf3d_models .perf3d-model' ).first();
		await row.locator( 'summary', { hasText: 'Look' } ).click();
		await row.getByRole( 'combobox', { name: 'Size' } ).selectOption( 'height' );
		await row.getByLabel( 'Height (px)' ).fill( '500' );
		await page.getByRole( 'button', { name: 'Update' } ).click();
		await expect( page.locator( '#message.updated' ).filter( { hasText: 'Product updated.' } ) ).toBeVisible();

		// Only shifts that move the viewer box or something inside it count: the product page's own blocks
		// (WooCommerce's tabs, below the box) settle on their own schedule and are not what this test is about.
		await page.addInitScript( () => {
			const w = window as unknown as { perf3dShift: number; perf3dLog: string[] };
			w.perf3dShift = 0;
			w.perf3dLog = [];
			new PerformanceObserver( ( list ) => {
				for ( const entry of list.getEntries() ) {
					const shift = entry as unknown as { value: number; startTime: number; sources: Array< { node: Node | null; previousRect: DOMRect; currentRect: DOMRect } > };
					const ours = shift.sources.some( ( { node } ) => {
						const element = node instanceof Element ? node : node?.parentElement;
						// The control bar is an overlay in the box's corner: it grows leftwards when the model loads and
						// adds "Screenshot" (#263, 0.0012), and moves neither the box nor the page.
						return !! element?.closest( '.perf3d-e2e-shortcode' ) && ! element.closest( '.perf3d-viewer__controls' );
					} );
					if ( ours ) {
						w.perf3dShift += shift.value;
						w.perf3dLog.push( `${ Math.round( shift.startTime ) }ms ${ shift.value }: ` + shift.sources.map( ( { node, previousRect, currentRect } ) => `${ ( node as Element | null )?.nodeName }.${ ( node as Element | null )?.className } ${ JSON.stringify( previousRect ) } -> ${ JSON.stringify( currentRect ) }` ).join( ' | ' ) );
					}
				}
			} ).observe( { type: 'layout-shift', buffered: true } );
		} );
		await page.goto( path( pages.product ) );
		await page.waitForLoadState( 'load' );
		// The theme's web fonts arrive after load and nudge the lines above the box by a fraction of a pixel.
		await page.evaluate( () => document.fonts.ready );
		const viewer = page.locator( '.perf3d-e2e-shortcode' ).first();
		await viewer.scrollIntoViewIfNeeded();
		const before = await viewer.boundingBox();
		expect( before!.height ).toBe( 500 );

		const shifts = () => page.evaluate( () => ( window as unknown as { perf3dShift: number } ).perf3dShift );
		const shiftBefore = await shifts();
		await press( viewer.getByRole( 'button', { name: 'View in 3D' } ), testInfo );
		await expect.poll( () => viewer.locator( 'model-viewer' ).evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );

		expect( await viewer.boundingBox() ).toEqual( before );
		const log = await page.evaluate( () => ( window as unknown as { perf3dLog: string[] } ).perf3dLog );
		expect( await shifts(), log.join( '\n' ) ).toBe( shiftBefore );
	} );
} );
