import { gzipSync } from 'node:zlib';
import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { press } from './utils/press';

// The viewer from the shortcode, end to end (#4): poster first, <model-viewer> from our own files on the first interaction.
type Pages = Record< 'box' | 'draco' | 'ktx2' | 'gltf' | 'missing' | 'plain', string >;
let pages: Pages;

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

async function expectModelLoaded( page: Page ) {
	const viewer = page.locator( '.perf3d-viewer model-viewer' );
	await expect( viewer ).toHaveCount( 1 );
	await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
	return viewer;
}

test.describe( 'Viewer', () => {
	// As a shopper sees it: logged out, so no admin bar (and its Gravatar request) on the page.
	test.use( { storageState: { cookies: [], origins: [] } } );

	test.beforeAll( () => {
		const out = fixture( 'setup' );
		pages = JSON.parse( out.slice( out.indexOf( '{' ) ) );
	} );

	test.afterAll( () => {
		fixture( 'teardown' );
	} );

	test( 'before any interaction: the loader, the stylesheet and the poster only', async ( { page } ) => {
		const urls = recordRequests( page );
		const loader = page.waitForResponse( ( response ) => response.url().includes( '/assets/js/loader.js' ) );
		const poster = page.waitForResponse( ( response ) => response.url().includes( 'perf3d-e2e-poster' ) );
		await page.goto( path( pages.box ) );
		await Promise.all( [ loader, poster ] );
		await expect( page.getByRole( 'button', { name: 'View in 3D' } ) ).toBeVisible();

		expect( urls.some( ( url ) => url.includes( '/performant-3d-viewer/assets/js/loader.js' ) ) ).toBe( true );
		expect( urls.some( ( url ) => url.includes( '/performant-3d-viewer/assets/css/viewer.css' ) ) ).toBe( true );
		expect( urls.some( ( url ) => url.includes( 'perf3d-e2e-poster' ) ) ).toBe( true );
		expect( urls.filter( ( url ) => url.includes( 'model-viewer.min.js' ) || /\.glb(\?|$)/.test( url ) ) ).toEqual( [] );

		const body = await ( await loader ).body();
		expect( gzipSync( body ).length ).toBeLessThanOrEqual( 10 * 1024 );
	} );

	for ( const name of [ 'box', 'draco', 'ktx2' ] as const ) {
		test( `"View in 3D" loads ${ name } from this site only`, async ( { page, baseURL }, testInfo ) => {
			const urls = recordRequests( page );
			await page.goto( path( pages[ name ] ) );
			await expect( page.getByRole( 'button', { name: 'View in 3D' } ) ).toBeVisible();
			expect( urls.filter( ( url ) => url.includes( 'model-viewer.min.js' ) || /\.glb(\?|$)/.test( url ) ) ).toEqual( [] );
			await press( page.getByRole( 'button', { name: 'View in 3D' } ), testInfo );
			await expectModelLoaded( page );

			expect( urls.some( ( url ) => url.includes( 'model-viewer.min.js' ) ) ).toBe( true );
			if ( name === 'draco' ) {
				expect( urls.some( ( url ) => url.includes( '/decoders/draco/' ) ) ).toBe( true );
			}
			if ( name === 'ktx2' ) {
				expect( urls.some( ( url ) => url.includes( '/performant-3d-viewer/assets/vendor/model-viewer/decoders/basis/' ) ) ).toBe( true );
			}
			const origin = new URL( baseURL! ).origin;
			expect( urls.filter( ( url ) => new URL( url ).origin !== origin ) ).toEqual( [] );
		} );
	}

	// A self-contained .gltf (#84): buffers and texture are data URIs, so the model is one request to this site.
	test( 'a .gltf shows its poster, and "View in 3D" loads it from this site only', async ( { page, baseURL }, testInfo ) => {
		const urls = recordRequests( page );
		const loader = page.waitForResponse( ( response ) => response.url().includes( '/assets/js/loader.js' ) );
		await page.goto( path( pages.gltf ) ); // Waits for `load`: the deferred loader has run by then.
		await ( await loader ).finished();
		// The poster is lazy, so `load` may come before it: wait for the image itself, not for the network to go quiet.
		const poster = page.locator( 'img.perf3d-viewer__poster' );
		await expect( poster ).toBeVisible();
		await expect.poll( () => poster.evaluate( ( img: HTMLImageElement ) => img.complete && img.naturalWidth > 0 ) ).toBe( true );
		expect( urls.some( ( url ) => url.includes( '/performant-3d-viewer/assets/js/loader.js' ) ) ).toBe( true );
		expect( urls.filter( ( url ) => url.includes( 'model-viewer.min.js' ) || /\.gltf(\?|$)/.test( url ) ) ).toEqual( [] );

		await press( page.getByRole( 'button', { name: 'View in 3D' } ), testInfo );
		await expectModelLoaded( page );

		expect( urls.some( ( url ) => /perf3d-e2e-box(-\d+)?\.gltf(\?|$)/.test( url ) ) ).toBe( true );
		const origin = new URL( baseURL! ).origin;
		expect( urls.filter( ( url ) => new URL( url ).origin !== origin ) ).toEqual( [] );
	} );

	// #142: the poster covers the box while the model loads, and steps aside once it has, so it never shows behind the model.
	test( 'the poster stays while the model loads and is hidden once it has', async ( { page }, testInfo ) => {
		// Hold the model back until the loading state has been checked, so the test doesn't race the download.
		let release!: () => void;
		const held = new Promise< void >( ( resolve ) => ( release = resolve ) );
		await page.route( /\.glb(\?|$)/, async ( route ) => {
			await held;
			await route.continue();
		} );
		await page.goto( path( pages.box ) );
		await press( page.getByRole( 'button', { name: 'View in 3D' } ), testInfo );

		const container = page.locator( '.perf3d-viewer' );
		const poster = page.locator( 'img.perf3d-viewer__poster' );
		const viewer = page.locator( '.perf3d-viewer model-viewer' );
		await expect( viewer ).toHaveCount( 1 );
		expect( await viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ) ).toBe( false );
		await expect( poster ).toHaveCSS( 'visibility', 'visible' );
		await expect( container ).not.toHaveClass( /\bis-loaded\b/ );

		release();
		await expectModelLoaded( page );
		await expect( container ).toHaveClass( /\bis-loaded\b/ );
		await expect( poster ).toHaveCSS( 'visibility', 'hidden' );
	} );

	// SPEC §5.5: a viewer that errors after it loaded gives the poster and the message back.
	test( 'a viewer that fails after loading shows the poster and "3D view unavailable" again', async ( { page }, testInfo ) => {
		await page.goto( path( pages.box ) );
		await press( page.getByRole( 'button', { name: 'View in 3D' } ), testInfo );
		await expectModelLoaded( page );

		const container = page.locator( '.perf3d-viewer' );
		const poster = page.locator( 'img.perf3d-viewer__poster' );
		await expect( container ).toHaveClass( /\bis-loaded\b/ );
		await expect( poster ).toHaveCSS( 'visibility', 'hidden' );

		await page.locator( '.perf3d-viewer model-viewer' ).dispatchEvent( 'error' );

		await expect( container ).not.toHaveClass( /\bis-loaded\b/ );
		await expect( poster ).toHaveCSS( 'visibility', 'visible' );
		await expect( container.getByText( '3D view unavailable' ) ).toBeVisible();
	} );

	test( 'Tab reaches the button and Enter starts the viewer', async ( { page } ) => {
		await page.goto( path( pages.box ) );
		const button = page.getByRole( 'button', { name: 'View in 3D' } );
		for ( let i = 0; i < 60 && ! ( await button.evaluate( ( el ) => el === document.activeElement ) ); i++ ) {
			await page.keyboard.press( 'Tab' );
		}
		await expect( button ).toBeFocused();
		await page.keyboard.press( 'Enter' );
		const viewer = await expectModelLoaded( page );
		await expect( viewer ).toBeFocused();
	} );

	test( 'a model that 404s keeps the poster and says "3D view unavailable"', async ( { page }, testInfo ) => {
		const errors: string[] = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await page.goto( path( pages.missing ) );
		await press( page.getByRole( 'button', { name: 'View in 3D' } ), testInfo );

		await expect( page.getByText( '3D view unavailable' ) ).toBeVisible( { timeout: 30_000 } );
		await expect( page.locator( '.perf3d-viewer__poster' ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: 'View in 3D' } ) ).toBeHidden();
		expect( errors ).toEqual( [] );
	} );

	test( 'a page without the shortcode has nothing of ours', async ( { page } ) => {
		const response = await page.goto( path( pages.plain ) );
		expect( await response!.text() ).not.toContain( '/performant-3d-viewer/' );
	} );
} );
