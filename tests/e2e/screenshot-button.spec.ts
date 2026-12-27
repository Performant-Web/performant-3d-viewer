import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { readFileSync } from 'fs';
import { testsCli } from './utils/debug-log';
import { installedThemes } from './global-setup';

// The "Screenshot" button (#233, SPEC F11): a PNG saved in the visitor's browser, named after the model's
// title, and no button when the model failed, the setting is off or screenshot.js can't load.
type Pages = Record< 'box' | 'missing', string >;
type Products = Record< 'model' | 'noshot', string >;
let pages: Pages;
let products: Products;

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

const shot = ( page: Page ) => page.getByRole( 'button', { name: 'Screenshot', exact: true } );
const PNG = [ 0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a ];

async function started( page: Page ) {
	await page.getByRole( 'button', { name: 'View in 3D' } ).click();
	const viewer = page.locator( '.perf3d-viewer model-viewer' );
	await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
}

async function expectPng( page: Page, name: string ) {
	const download = page.waitForEvent( 'download' );
	await shot( page ).click();
	const file = await download;
	expect( file.suggestedFilename() ).toBe( name );
	const bytes = readFileSync( ( await file.path() )! );
	expect( [ ...bytes.subarray( 0, 8 ) ] ).toEqual( PNG );
}

test.describe( 'Screenshot button', () => {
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
		if ( previousTheme && installedThemes().includes( previousTheme ) ) {
			wp( `theme activate ${ previousTheme }` );
		}
	} );

	test( 'a shortcode viewer saves a PNG named after the model\'s title', async ( { page }, testInfo ) => {
		await page.goto( path( pages.box ) );
		await expect( shot( page ) ).toHaveCount( 0 );
		await started( page );
		// One picture of the control bar with the button, so each CI run carries it (desktop Chrome only).
		if ( testInfo.project.name === 'chrome' ) {
			await testInfo.attach( 'control-bar', { body: await page.locator( '.perf3d-viewer' ).screenshot(), contentType: 'image/png' } );
		}
		await expectPng( page, 'perf3d-e2e-box.png' );
	} );

	test( 'a rejected toBlob shows the error line and the viewer keeps working', async ( { page } ) => {
		await page.goto( path( pages.box ) );
		await started( page );
		await page.locator( '.perf3d-viewer model-viewer' ).evaluate( ( el ) => {
			( el as HTMLElement & { toBlob: () => Promise< Blob > } ).toBlob = () => Promise.reject( new Error( 'no' ) );
		} );
		await shot( page ).click();
		await expect( page.getByText( 'Could not save the screenshot.' ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: 'Reset view' } ) ).toBeVisible();
	} );

	test( 'a model that 404s has no button', async ( { page } ) => {
		await page.goto( path( pages.missing ) );
		await page.getByRole( 'button', { name: 'View in 3D' } ).click();
		await expect( page.getByText( '3D view unavailable' ) ).toBeVisible();
		await expect( shot( page ) ).toHaveCount( 0 );
	} );

	test( 'with screenshot.js unavailable there is no button and Full screen still works', async ( { page } ) => {
		await page.route( '**/assets/js/screenshot.js*', ( route ) => route.fulfill( { status: 404 } ) );
		await page.goto( path( pages.box ) );
		await started( page );
		await expect( page.getByRole( 'button', { name: 'Full screen', exact: true } ) ).toBeVisible();
		await expect( shot( page ) ).toHaveCount( 0 );
	} );

	test.describe( 'in the product gallery', () => {
		test.beforeAll( () => {
			test.skip( ! installedThemes().includes( THEME ), `${ THEME } isn't installed, although global-setup.ts installs it (#38)` );
			wp( `theme activate ${ THEME }` );
		} );

		const showModel = async ( page: Page, url: string ) => {
			await page.goto( path( url ) );
			await page.locator( '.flex-control-thumbs img' ).nth( 1 ).click();
			await page.getByRole( 'button', { name: 'View in 3D' } ).click();
			const viewer = page.locator( '.perf3d-slide model-viewer' );
			await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
		};

		test( 'a slide saves a PNG in full screen', async ( { page } ) => {
			await showModel( page, products.model );
			await page.locator( '.perf3d-slide' ).getByRole( 'button', { name: 'Full screen', exact: true } ).click();
			await expect( page.locator( '.perf3d-slide > .perf3d-viewer.is-fullscreen' ) ).toBeVisible();
			await expectPng( page, 'perf3d-gallery-box.png' );
		} );

		test( 'with the setting off no button is added', async ( { page } ) => {
			await showModel( page, products.noshot );
			await expect( page.locator( '.perf3d-slide [data-perf3d-screenshot]' ) ).toHaveCount( 0 );
			await expect( shot( page ) ).toHaveCount( 0 );
		} );
	} );
} );
