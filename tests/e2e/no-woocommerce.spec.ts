import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli } from './utils/debug-log';
import { press } from './utils/press';

// WooCommerce missing or deactivated (#51): no fatal and no notice of ours, the shortcode still works,
// and re-activating WooCommerce brings the product's model slides back (the product meta is untouched).
let viewerPages: Record< string, string >;
let products: Record< string, string >;

const wp = ( args: string ) => testsCli( `wp ${ args }` ).trim();
const fixture = ( name: 'viewer' | 'gallery', action: 'setup' | 'teardown' ) =>
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/${ name }.php ${ action }` );
// WooCommerce is network-active on the multisite run.
const woocommerce = ( action: 'activate' | 'deactivate' ) =>
	wp( `plugin ${ action } woocommerce ${ wp( 'eval "echo is_multisite() ? \'--network\' : \'\';"' ) }` );
const json = ( out: string ) => JSON.parse( out.slice( out.indexOf( '{' ) ) );

const path = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

test.describe( 'Without WooCommerce', () => {
	test.describe.configure( { mode: 'serial' } );

	test.beforeAll( () => {
		products = json( fixture( 'gallery', 'setup' ) );
		viewerPages = json( fixture( 'viewer', 'setup' ) );
	} );

	test.afterAll( () => {
		woocommerce( 'activate' );
		fixture( 'viewer', 'teardown' );
		fixture( 'gallery', 'teardown' );
	} );

	test( 'the Plugins screen, a shortcode page and the Dashboard work, with a clean debug.log', async ( { page }, testInfo ) => {
		woocommerce( 'deactivate' );
		clearDebugLog();

		await page.goto( '/wp-admin/plugins.php' );
		await expect( page.locator( '#wpbody-content h1' ).first() ).toHaveText( /Plugins/ );

		await page.goto( path( viewerPages.box ) );
		await press( page.getByRole( 'button', { name: 'View in 3D' } ), testInfo );
		const viewer = page.locator( '.perf3d-viewer model-viewer' );
		await expect( viewer ).toHaveCount( 1 );
		await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );

		await page.goto( '/wp-admin/' );
		await expect( page.locator( '#wpbody-content h1' ).first() ).toBeVisible();

		expect( ourLogLines( readDebugLog() ) ).toEqual( [] );
	} );

	test( 're-activating WooCommerce brings the model slides back', async ( { page } ) => {
		woocommerce( 'activate' );
		clearDebugLog();

		await page.goto( path( products.model ) );
		await expect( page.locator( '.woocommerce-product-gallery .perf3d-slide' ) ).toHaveCount( 1 );

		expect( ourLogLines( readDebugLog() ) ).toEqual( [] );
	} );
} );
