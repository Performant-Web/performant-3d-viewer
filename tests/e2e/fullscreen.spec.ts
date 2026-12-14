import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// Full screen and "Reset view" (#15): the Fullscreen API where it exists, a full-viewport overlay where it
// doesn't (iPhone Safari, simulated in Chromium by deleting the API), and the camera put back as it was at load.
let box: string;

// Its own browser process (a worker option set at file level starts a new worker), so the window-level full
// screen these tests enter can't carry into later specs. With the browser shared, org/autoload.spec.ts's
// second window never finished loading its model, twice in CI on #22. The same launch options as
// playwright.config.ts (sandbox on, SwiftShader), plus a launch timeout, which is what makes them differ.
test.use( { launchOptions: { chromiumSandbox: true, args: [ '--enable-unsafe-swiftshader' ], timeout: 60_000 } } );

const fixture = ( action: 'setup' | 'teardown' ) =>
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/viewer.php ${ action }` );

const path = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

type Orbit = { theta: number; phi: number; radius: number };

const wrapper = ( page: Page ) => page.locator( '.perf3d-viewer' );
const fullScreen = ( page: Page ) => page.getByRole( 'button', { name: 'Full screen', exact: true } );
const exitFullScreen = ( page: Page ) => page.getByRole( 'button', { name: 'Exit full screen' } );

async function startViewer( page: Page ) {
	await page.getByRole( 'button', { name: 'View in 3D' } ).click();
	const viewer = page.locator( '.perf3d-viewer model-viewer' );
	await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
	return viewer;
}

const orbit = ( page: Page ) =>
	page.locator( '.perf3d-viewer model-viewer' ).evaluate( ( el ) => {
		const { theta, phi, radius } = ( el as HTMLElement & { getCameraOrbit(): Orbit } ).getCameraOrbit();
		return { theta, phi, radius };
	} );

/** The camera once it has stopped moving: model-viewer eases it into place after "load". */
async function settledOrbit( page: Page ) {
	let last = await orbit( page );
	await expect.poll( async () => {
		const now = await orbit( page );
		const moved = Math.max( Math.abs( now.theta - last.theta ), Math.abs( now.phi - last.phi ), Math.abs( now.radius - last.radius ) );
		last = now;
		return moved;
	}, { intervals: [ 250 ] } ).toBeLessThan( 1e-4 );
	return last;
}

async function drag( page: Page ) {
	const box = ( await page.locator( '.perf3d-viewer model-viewer' ).boundingBox() )!;
	const x = box.x + box.width / 2;
	const y = box.y + box.height / 2;
	await page.mouse.move( x, y );
	await page.mouse.down();
	await page.mouse.move( x + 120, y + 40, { steps: 10 } );
	await page.mouse.up();
}

const isActive = ( page: Page, locator: ReturnType< Page[ 'locator' ] > ) =>
	locator.evaluate( ( el ) => el === document.activeElement || el.contains( document.activeElement ) );

/** Press Tab until the locator has focus, as a keyboard user would. */
async function tabTo( page: Page, locator: ReturnType< Page[ 'locator' ] > ) {
	for ( let i = 0; i < 40 && ! ( await isActive( page, locator ) ); i++ ) {
		await page.keyboard.press( 'Tab' );
	}
	await expect( locator ).toBeFocused();
}

test.describe( 'Full screen', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	test.beforeAll( () => {
		const out = fixture( 'setup' );
		box = JSON.parse( out.slice( out.indexOf( '{' ) ) ).box;
	} );

	test.afterAll( () => {
		fixture( 'teardown' );
	} );

	test( 'desktop: fullscreen.js waits for "View in 3D", then the wrapper goes full screen and Escape leaves', async ( { page } ) => {
		const requested: string[] = [];
		page.on( 'request', ( request ) => requested.push( request.url() ) );
		await page.goto( path( box ) );
		await page.waitForLoadState( 'networkidle' );
		expect( requested.filter( ( url ) => url.includes( 'fullscreen.js' ) ) ).toEqual( [] );

		await startViewer( page );
		expect( requested.some( ( url ) => url.includes( '/performant-3d-viewer/assets/js/fullscreen.js' ) ) ).toBe( true );

		await fullScreen( page ).click();
		await expect.poll( () => page.evaluate( () => document.fullscreenElement?.classList.contains( 'perf3d-viewer' ) ?? false ) ).toBe( true );
		await expect( exitFullScreen( page ) ).toBeVisible();
		expect( await isActive( page, page.locator( '.perf3d-viewer model-viewer' ) ) ).toBe( true );
		await page.screenshot( { path: test.info().outputPath( 'fullscreen-api.png' ) } );

		await page.keyboard.press( 'Escape' );
		await expect.poll( () => page.evaluate( () => document.fullscreenElement ) ).toBeNull();
		await expect( fullScreen( page ) ).toBeFocused();
	} );

	test.describe( 'iPhone Safari (no Fullscreen API)', () => {
		test.use( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } );

		test.beforeEach( async ( { page } ) => {
			await page.addInitScript( () => {
				delete ( Element.prototype as Partial< Element > ).requestFullscreen;
				delete ( Element.prototype as { webkitRequestFullscreen?: unknown } ).webkitRequestFullscreen;
			} );
		} );

		test( 'the overlay covers the viewport, holds the page still and keeps Tab inside', async ( { page } ) => {
			// Room to scroll, so a scroll that gets through would show.
			await page.goto( path( box ) );
			await page.evaluate( () => document.body.style.setProperty( 'min-height', '4000px' ) );
			await startViewer( page );
			await page.evaluate( () => window.scrollTo( 0, 200 ) );
			const scrolled = await page.evaluate( () => window.scrollY );

			await fullScreen( page ).click();
			await expect( wrapper( page ) ).toHaveClass( /perf3d-viewer--overlay/ );
			const rect = await wrapper( page ).evaluate( ( el ) => {
				const r = el.getBoundingClientRect();
				return { x: r.x, y: r.y, width: r.width, height: r.height };
			} );
			expect( rect ).toEqual( { x: 0, y: 0, width: 390, height: 844 } );
			await page.screenshot( { path: test.info().outputPath( 'fullscreen-overlay.png' ) } );

			// The page behind is locked, and a wheel turn moves nothing: count the
			// scroll events, wait until the wheel event has arrived and two frames
			// have been drawn (scroll events fire with a frame), then expect none.
			await expect( page.locator( 'html' ) ).toHaveCSS( 'overflow', 'hidden' );
			await page.evaluate( () => {
				const w = window as unknown as { perf3dScrolls: number; perf3dWheels: number };
				w.perf3dScrolls = 0;
				w.perf3dWheels = 0;
				window.addEventListener( 'scroll', () => w.perf3dScrolls++, true );
				window.addEventListener( 'wheel', () => w.perf3dWheels++, { capture: true, passive: true } );
			} );
			await page.mouse.wheel( 0, 600 );
			await expect.poll( () => page.evaluate( () => ( window as unknown as { perf3dWheels: number } ).perf3dWheels ) ).toBeGreaterThan( 0 );
			await page.evaluate( () => new Promise( ( done ) => requestAnimationFrame( () => requestAnimationFrame( done ) ) ) );
			expect( await page.evaluate( () => ( window as unknown as { perf3dScrolls: number } ).perf3dScrolls ) ).toBe( 0 );
			expect( await page.evaluate( () => window.scrollY ) ).toBe( scrolled );

			for ( let i = 0; i < 8; i++ ) {
				await page.keyboard.press( i % 3 === 2 ? 'Shift+Tab' : 'Tab' );
				expect( await isActive( page, wrapper( page ) ) ).toBe( true );
			}

			await exitFullScreen( page ).click();
			await expect( wrapper( page ) ).not.toHaveClass( /perf3d-viewer--overlay/ );
			await expect( fullScreen( page ) ).toBeFocused();
			expect( await page.evaluate( () => getComputedStyle( document.documentElement ).overflow ) ).not.toBe( 'hidden' );
			await page.mouse.wheel( 0, 300 );
			await expect.poll( () => page.evaluate( () => window.scrollY ) ).not.toBe( scrolled );
		} );

		test( 'Escape closes the overlay', async ( { page } ) => {
			await page.goto( path( box ) );
			await startViewer( page );
			await fullScreen( page ).click();
			await expect( wrapper( page ) ).toHaveClass( /perf3d-viewer--overlay/ );
			await page.keyboard.press( 'Escape' );
			await expect( wrapper( page ) ).not.toHaveClass( /perf3d-viewer--overlay/ );
			await expect( fullScreen( page ) ).toBeFocused();
		} );
	} );

	test( '"Reset view" puts the camera back where it was at load', async ( { page } ) => {
		await page.goto( path( box ) );
		await startViewer( page );
		const home = await settledOrbit( page );

		for ( let round = 0; round < 2; round++ ) {
			await drag( page );
			await expect.poll( async () => Math.abs( ( await orbit( page ) ).theta - home.theta ) ).toBeGreaterThan( 0.05 );

			await page.getByRole( 'button', { name: 'Reset view' } ).click();
			await expect.poll( async () => {
				const now = await orbit( page );
				return Math.max( Math.abs( now.theta - home.theta ), Math.abs( now.phi - home.phi ) );
			} ).toBeLessThan( 0.01 );
		}
	} );

	test( 'without fullscreen.js the model still works and only "Full screen" is hidden', async ( { page } ) => {
		const errors: string[] = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'console', ( message ) => message.type() === 'error' && ! message.text().includes( 'Failed to load resource' ) && errors.push( message.text() ) );
		await page.route( /\/assets\/js\/fullscreen\.js/, ( route ) => route.abort() );

		await page.goto( path( box ) );
		await startViewer( page );
		const home = await settledOrbit( page );
		await drag( page );
		await expect.poll( async () => Math.abs( ( await orbit( page ) ).theta - home.theta ) ).toBeGreaterThan( 0.05 );

		await expect( page.getByRole( 'button', { name: 'Reset view' } ) ).toBeVisible();
		await expect( fullScreen( page ) ).toBeHidden();
		expect( errors ).toEqual( [] );
	} );

	// The keyboard-only flow, in two tests so a failure names its half.
	async function startFromKeyboard( page: Page ) {
		await page.goto( path( box ) );
		await tabTo( page, page.getByRole( 'button', { name: 'View in 3D' } ) );
		await page.keyboard.press( 'Enter' );
		const viewer = page.locator( '.perf3d-viewer model-viewer' );
		await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
		return viewer;
	}

	test( 'keyboard only: start, enter full screen, leave with Escape', async ( { page } ) => {
		const viewer = await startFromKeyboard( page );
		await expect( fullScreen( page ) ).toBeVisible();
		await tabTo( page, fullScreen( page ) );
		await page.keyboard.press( 'Enter' );
		await expect.poll( () => page.evaluate( () => !! document.fullscreenElement ) ).toBe( true );
		await expect.poll( () => isActive( page, viewer ) ).toBe( true );

		await page.keyboard.press( 'Escape' );
		await expect.poll( () => page.evaluate( () => document.fullscreenElement ) ).toBeNull();
		await expect( fullScreen( page ) ).toBeFocused();
	} );

	test( 'keyboard only: turn the model with arrow keys, then "Reset view"', async ( { page } ) => {
		await startFromKeyboard( page );
		const home = await settledOrbit( page );
		// The camera eases, so keep pressing until it has moved.
		await expect.poll( async () => {
			await page.keyboard.press( 'ArrowLeft' );
			return Math.abs( ( await orbit( page ) ).theta - home.theta );
		}, { timeout: 15_000 } ).toBeGreaterThan( 0.05 );

		await tabTo( page, page.getByRole( 'button', { name: 'Reset view' } ) );
		await page.keyboard.press( 'Enter' );
		await expect.poll( async () => Math.abs( ( await orbit( page ) ).theta - home.theta ) ).toBeLessThan( 0.01 );
	} );
} );
