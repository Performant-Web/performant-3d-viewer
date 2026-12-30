import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { press } from './utils/press';

// Proof for .wporg-readiness.json's allowedHosts (#276, lead decision 2026-12-29): the viewer never contacts
// www.gstatic.com or cdn.jsdelivr.net, the two default URLs inside the vendored @google/model-viewer. Every
// request to another host is aborted and recorded, so nothing leaves the site, then the test fails on it.
// Removing the decoder override from assets/js/loader.js makes this fail: the Draco decoder then comes from gstatic.
// Covers only the box, Draco and KTX2 models opened, rotated and played; not AR, nor any Lottie path.

type Pages = Record< 'box' | 'draco' | 'ktx2', string >;
let pages: Pages;

const fixture = ( action: 'setup' | 'teardown' ) =>
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/viewer.php ${ action }` );

/** Routes every request: the site's own origin goes through, any other http(s) host is aborted and its name recorded. */
function blockOtherHosts( page: Page, origin: string ): string[] {
	const hosts: string[] = [];
	void page.route( '**/*', ( route ) => {
		const url = new URL( route.request().url() );
		if ( ! /^https?:$/.test( url.protocol ) || url.origin === origin ) {
			return route.continue();
		}
		hosts.push( url.host );
		return route.abort();
	} );
	return hosts;
}

test.describe( 'No remote hosts', () => {
	// As a shopper sees it: logged out, so no admin bar requests on the page.
	test.use( { storageState: { cookies: [], origins: [] } } );

	test.beforeAll( () => {
		const out = fixture( 'setup' );
		pages = JSON.parse( out.slice( out.indexOf( '{' ) ) );
	} );

	test.afterAll( () => {
		fixture( 'teardown' );
	} );

	for ( const name of [ 'box', 'draco', 'ktx2' ] as const ) {
		test( `${ name }: opening, rotating and playing the model contacts no other host`, async ( { page, baseURL }, testInfo ) => {
			const origin = new URL( baseURL! ).origin;
			const hosts = blockOtherHosts( page, origin );

			const { pathname, search } = new URL( pages[ name ] );
			await page.goto( pathname + search );
			await press( page.getByRole( 'button', { name: 'View in 3D' } ), testInfo );

			const viewer = page.locator( '.perf3d-viewer model-viewer' );
			// No idle-network wait: it is not a proof. The decoders are fetched before `loaded` turns true, so once the
			// model is loaded every decoder request has already been made and recorded.
			try {
				await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
			} catch ( e ) {
				// A blocked decoder means the model never loads: fail on the host it asked for, not on the timeout.
				expect( hosts, 'hosts contacted after opening' ).toEqual( [] );
				throw e;
			}
			// Asserted before the model's own state, so a blocked decoder fails with the host it asked for.
			expect( hosts, 'hosts contacted after opening' ).toEqual( [] );

			const box = await viewer.boundingBox();
			expect( box ).not.toBeNull();
			const x = box!.x + box!.width / 2;
			const y = box!.y + box!.height / 2;
			await page.mouse.move( x, y );
			await page.mouse.down();
			await page.mouse.move( x + 80, y + 20, { steps: 10 } );
			await page.mouse.up();
			await viewer.evaluate( ( el ) => ( el as HTMLElement & { play?: () => void } ).play?.() );

			// Wait on the state play() leaves behind, not on the network: paused turns false once an animation runs.
			await expect.poll( () => viewer.evaluate( ( el ) => {
				const mv = el as HTMLElement & { loaded: boolean; paused: boolean; availableAnimations: string[] };
				return mv.loaded && ( mv.availableAnimations.length === 0 || mv.paused === false );
			} ), { timeout: 30_000 } ).toBe( true );
			expect( hosts, 'hosts contacted after rotating and playing' ).toEqual( [] );
		} );
	}
} );
