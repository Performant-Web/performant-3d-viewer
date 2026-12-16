import fs from 'node:fs';
import nodePath from 'node:path';
import { test, expect, type Page, type Locator } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { installedThemes } from './global-setup';

// The wordpress.org screenshots (#52), from the real screens: .wordpress-org/screenshot-1.png … screenshot-5.png.
// Not part of the normal e2e run. To make them again, on the dev stack (bin/dev shell, in the plugin folder):
//
//   npx playwright test --grep @screenshots
//
// (or PERF3D_SCREENSHOTS=1 with any other way of running this file). Storefront, "Example Store", the
// "Oak chair" product from fixtures/screenshots.php; the camera and the clock are fixed so two runs match.
const OUT = nodePath.resolve( process.cwd(), '.wordpress-org' );
const DESKTOP = { width: 1280, height: 800 };
const PHONE = { width: 390, height: 844 };
const ORBIT = '30deg 75deg 105%';

type Ids = { product: number; productUrl: string; post: number };
let ids: Ids;
let previousTheme = '';

const wp = ( args: string ) => testsCli( `wp ${ args }` ).trim();
const fixture = ( action: 'setup' | 'teardown' ) =>
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/screenshots.php ${ action }` );

const path = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

// Other plugins' notices, Query Monitor and the account name (random in CI) aren't ours to show.
const ADMIN_CSS = '.notice:not(#perf3d_models *), .update-nag, .woocommerce-layout__notice-list, #wp-admin-bar-query-monitor, #wp-admin-bar-my-account { display: none !important; }';
const NO_CARET = '* { caret-color: transparent !important; }';

const slides = ( page: Page ) => page.locator( '.woocommerce-product-gallery__wrapper > .woocommerce-product-gallery__image' );
const button = ( page: Page, name: string ) => page.getByRole( 'button', { name, exact: true } );

async function save( page: Page, n: number ) {
	fs.mkdirSync( OUT, { recursive: true } );
	await page.screenshot( { path: nodePath.join( OUT, `screenshot-${ n }.png` ), animations: 'disabled', caret: 'hide' } );
}

async function prepare( page: Page ) {
	await page.clock.setFixedTime( new Date( '2026-12-01T10:00:00Z' ) );
	await page.addInitScript( () => {
		document.addEventListener( 'poster-dismissed', () => ( ( window as unknown as { perf3dDismissed: boolean } ).perf3dDismissed = true ), true );
	} );
}

/** Fix the camera of the viewer that's showing, and wait until its model is drawn. */
async function settle( page: Page, viewer: Locator ) {
	await expect( viewer ).toHaveCount( 1, { timeout: 15_000 } );
	await viewer.evaluate( ( el, orbit ) => {
		el.setAttribute( 'camera-orbit', orbit );
		el.setAttribute( 'interaction-prompt', 'none' );
		el.removeAttribute( 'auto-rotate' );
	}, ORBIT );
	await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
	await expect.poll( () => page.evaluate( () => !! ( window as unknown as { perf3dDismissed?: boolean } ).perf3dDismissed ), { timeout: 30_000 } ).toBe( true );
	await viewer.evaluate( async ( el ) => {
		( el as HTMLElement & { jumpCameraToGoal(): void } ).jumpCameraToGoal();
		( document.activeElement as HTMLElement | null )?.blur();
		await new Promise( ( resolve ) => requestAnimationFrame( () => requestAnimationFrame( resolve ) ) );
	} );
}

/** The product page with the model slide showing and its model loaded. */
async function openModelSlide( page: Page ) {
	await page.goto( path( ids.productUrl ) );
	await expect( slides( page ) ).toHaveCount( 4 );
	await page.locator( '.woocommerce-product-gallery .flex-control-thumbs img' ).nth( 1 ).click();
	await expect( slides( page ).nth( 1 ) ).toHaveClass( /flex-active-slide/ );
	await slides( page ).nth( 1 ).getByRole( 'button', { name: 'View in 3D' } ).click();
	await settle( page, slides( page ).nth( 1 ).locator( 'model-viewer' ) );
}

async function openFullScreen( page: Page ) {
	await openModelSlide( page );
	await slides( page ).nth( 1 ).getByRole( 'button', { name: 'Full screen' } ).click();
	await expect.poll( () => page.evaluate( () => !! document.fullscreenElement?.classList.contains( 'perf3d-viewer' ) ) ).toBe( true );
	await expect( button( page, 'Previous' ) ).toBeVisible();
	await expect( button( page, 'Next' ) ).toBeVisible();
	await settle( page, page.locator( '.perf3d-viewer:fullscreen model-viewer' ) );
}

test.describe( 'wordpress.org screenshots @screenshots', () => {
	test.describe.configure( { mode: 'serial' } );
	test.use( { viewport: DESKTOP, deviceScaleFactor: 1, locale: 'en-US' } );

	test.beforeAll( ( {}, testInfo ) => {
		test.skip( ! process.env.PERF3D_SCREENSHOTS, 'Makes the wordpress.org screenshots: npx playwright test --grep @screenshots' );
		test.skip( testInfo.project.name !== 'chrome', 'One set of screenshots, from desktop Chrome' );
		if ( ! installedThemes().includes( 'storefront' ) ) {
			throw new Error( "Storefront isn't installed on the site under test; global-setup.ts installs it (#38)" );
		}
		previousTheme = wp( 'option get stylesheet' );
		wp( 'theme activate storefront' );
		const out = fixture( 'setup' );
		ids = JSON.parse( out.slice( out.indexOf( '{' ) ) );
	} );

	test.afterAll( () => {
		if ( ! ids ) {
			return;
		}
		fixture( 'teardown' );
		if ( previousTheme && installedThemes().includes( previousTheme ) ) {
			wp( `theme activate ${ previousTheme }` );
		}
	} );

	test.describe( 'as a shopper', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );

		test( '1: the product gallery with a model slide among the photos', async ( { page } ) => {
			await prepare( page );
			await openModelSlide( page );
			await page.locator( '.woocommerce-product-gallery' ).evaluate( ( el ) => window.scrollTo( 0, el.getBoundingClientRect().top + window.scrollY - 40 ) );
			await save( page, 1 );
		} );

		test( '2: full screen, with Previous and Next', async ( { page } ) => {
			await prepare( page );
			await openFullScreen( page );
			await save( page, 2 );
		} );

		test( '3: full screen on a phone-sized screen', async ( { page } ) => {
			await page.setViewportSize( PHONE );
			await prepare( page );
			await openFullScreen( page );
			await save( page, 3 );
		} );
	} );

	test( '4: the "3D models" box on the product edit screen', async ( { admin, page } ) => {
		await prepare( page );
		await admin.visitAdminPage( 'post.php', `post=${ ids.product }&action=edit` );
		await page.addStyleTag( { content: ADMIN_CSS + NO_CARET } );
		const box = page.locator( '#perf3d_models' );
		await expect( box.locator( '.perf3d-model' ) ).toHaveCount( 2 );
		await expect( box.locator( '.perf3d-model__thumb img' ) ).toHaveCount( 2 );
		await box.evaluate( ( el ) => window.scrollTo( 0, el.getBoundingClientRect().top + window.scrollY - 120 ) );
		await save( page, 4 );
	} );

	test( '5: the block in the editor, with a model chosen', async ( { admin, editor, page } ) => {
		await prepare( page );
		// editPost closes the welcome guide, as createNewPost does.
		await admin.editPost( ids.post );
		await page.addStyleTag( { content: ADMIN_CSS + NO_CARET } );
		const block = editor.canvas.locator( '[data-type="performant/viewer-3d"]' );
		await expect( block.locator( 'img' ) ).toBeVisible();
		await block.click();
		await editor.openDocumentSettingsSidebar();
		const blockTab = page.getByRole( 'tab', { name: 'Block' } );
		if ( await blockTab.count() ) {
			await blockTab.click();
		}
		await expect( page.getByRole( 'button', { name: 'Replace poster' } ) ).toBeVisible();
		await page.mouse.move( 0, 0 );
		await save( page, 5 );
	} );
} );
