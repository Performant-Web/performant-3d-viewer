import { execFileSync } from 'node:child_process';
import nodePath from 'node:path';
import { devices, type CDPSession } from '@playwright/test';
import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

/*
 * SPEC §8 on a phone (#28): a 5–10 MB model on a mid-range phone, and pinch zoom without a crash (P4).
 *
 * The phone is Chromium with Pixel 7 settings and the CPU slowed 4×. Two numbers are printed on every run and
 * never asserted (DECISIONS row 109, QUALITY §5.3–4: wall-clock time on a shared runner's software renderer
 * measures the runner, not the viewer, so it is a trend, not a gate):
 * - from the model's response finishing to <model-viewer>'s `load` plus one frame;
 * - from the tap on "View in 3D" to the same point, at 9 Mbit/s and 60 ms.
 * The 3 s budget is checked on a real phone at release (tests/manual/devices.md). What is asserted here:
 * the fixture's size and texture, nothing but the poster and loader before the tap, and pinch zoom (P4).
 * WebKit and real devices are out of scope here (the dev image has only Chromium; QUALITY §7 at release).
 */
const CPU_SLOWDOWN = 4;
const NETWORK = { offline: false, latency: 60, downloadThroughput: ( 9 * 1_000_000 ) / 8, uploadThroughput: ( 3 * 1_000_000 ) / 8 };
const MODEL = /perf3d-e2e-mobile-budget-model\.glb(\?|$)/;

type Timing = { tap: number; responseEnd: number; interactive: number };
type Orbit = { theta: number; phi: number; radius: number };
type Viewer = HTMLElement & { loaded: boolean; getCameraOrbit: () => Orbit };

let site: { url: string; bytes: number; texture: number[] };

// The built model goes where the setup can read it: the site's uploads when the tests run in its container
// (bin/check), the plugin's own artifacts/ folder under wp-env, which mounts the plugin.
function buildModel(): void {
	const root = process.env.PERF3D_WP_ROOT;
	const out = root
		? nodePath.join( root, 'wp-content/uploads/perf3d-e2e-mobile-budget.glb' )
		: nodePath.join( __dirname, '../../artifacts/perf3d-e2e-mobile-budget.glb' );
	const report = execFileSync( 'node', [ nodePath.join( __dirname, 'utils/build-mobile-fixture.mjs' ), out ], { encoding: 'utf8' } );
	process.stdout.write( `Mobile budget model: ${ report }` );
}

const fixture = ( action: 'setup' | 'teardown' ) =>
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/mobile-budget.php ${ action }` );

const relative = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

/** In the page: when the first touch or click happens, and `load` plus one frame on the <model-viewer> the loader adds. */
function timeInPage() {
	const timing: Partial< Timing > = {};
	( window as unknown as { perf3dTiming: Partial< Timing > } ).perf3dTiming = timing;
	const first = () => {
		timing.tap ??= performance.now();
	};
	document.addEventListener( 'touchstart', first, { capture: true, passive: true } );
	document.addEventListener( 'click', first, { capture: true } );
	new MutationObserver( ( records, observer ) => {
		for ( const record of records ) {
			for ( const node of Array.from( record.addedNodes ) ) {
				if ( node instanceof HTMLElement && node.localName === 'model-viewer' ) {
					observer.disconnect();
					node.addEventListener( 'load', () => requestAnimationFrame( () => ( timing.interactive = performance.now() ) ), { once: true } );
				}
			}
		}
	} ).observe( document, { childList: true, subtree: true } );
}

async function tapViewInThree( browserPage: Page ) {
	await browserPage.getByRole( 'button', { name: 'View in 3D' } ).tap();
	const viewer = browserPage.locator( '.perf3d-viewer model-viewer' );
	await expect.poll( () => viewer.evaluate( ( el ) => ( el as Viewer ).loaded ), { timeout: 60_000 } ).toBe( true );
	return viewer;
}

/** One two-finger pinch about (x, y): the fingers move from `from` to `to` pixels apart, in steps. */
async function pinch( cdp: CDPSession, x: number, y: number, from: number, to: number ) {
	const points = ( gap: number ) => [
		{ x: x - gap / 2, y, id: 0 },
		{ x: x + gap / 2, y, id: 1 },
	];
	await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: points( from ) } );
	for ( let step = 1; step <= 10; step++ ) {
		await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: points( from + ( ( to - from ) * step ) / 10 ) } );
	}
	await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] } );
}

test.describe( 'Mobile budget (SPEC §8)', () => {
	// A shopper's phone: logged out, Pixel 7 screen, touch and user agent, whichever project runs the file.
	const { viewport, userAgent, deviceScaleFactor, isMobile, hasTouch } = devices[ 'Pixel 7' ];
	test.use( { storageState: { cookies: [], origins: [] }, viewport, userAgent, deviceScaleFactor, isMobile, hasTouch } );

	test.beforeAll( () => {
		buildModel();
		const out = fixture( 'setup' );
		const parsed = JSON.parse( out.slice( out.indexOf( '{' ) ) );
		site = { url: parsed.page, bytes: parsed.bytes, texture: parsed.texture };
	} );

	test.afterAll( () => {
		fixture( 'teardown' );
	} );

	test( 'the model is 5–10 MB, with a 2048 × 2048 texture', () => {
		expect( site.bytes ).toBeGreaterThanOrEqual( 5 * 1024 * 1024 );
		expect( site.bytes ).toBeLessThanOrEqual( 10 * 1024 * 1024 );
		expect( site.texture ).toEqual( [ 2048, 2048 ] );
	} );

	test( 'only the poster and loader before the tap; on a 4× slower phone, the load times are printed', async ( { page: browserPage } ) => {
		const urls: string[] = [];
		browserPage.on( 'request', ( request ) => urls.push( request.url() ) );
		await browserPage.addInitScript( timeInPage );
		const loader = browserPage.waitForResponse( ( response ) => response.url().includes( '/performant-3d-viewer/assets/js/loader.js' ) );
		const poster = browserPage.waitForResponse( ( response ) => response.url().includes( 'perf3d-e2e-mobile-poster' ) );
		await browserPage.goto( relative( site.url ) );
		await Promise.all( [ loader, poster ] );
		await expect( browserPage.getByRole( 'button', { name: 'View in 3D' } ) ).toBeVisible();

		// Before the tap: the poster and the loader, never the library or the model (SPEC §8).
		expect( urls.some( ( url ) => url.includes( '/performant-3d-viewer/assets/js/loader.js' ) ) ).toBe( true );
		expect( urls.some( ( url ) => url.includes( 'perf3d-e2e-mobile-poster' ) ) ).toBe( true );
		expect( urls.filter( ( url ) => url.includes( 'model-viewer.min.js' ) || /\.glb(\?|$)/.test( url ) ) ).toEqual( [] );

		const cdp = await browserPage.context().newCDPSession( browserPage );
		await cdp.send( 'Emulation.setCPUThrottlingRate', { rate: CPU_SLOWDOWN } );
		await cdp.send( 'Network.enable' );
		await cdp.send( 'Network.emulateNetworkConditions', NETWORK );

		await tapViewInThree( browserPage );
		await expect.poll( () => browserPage.evaluate( () => ( window as unknown as { perf3dTiming: Partial< Timing > } ).perf3dTiming.interactive ) ).toBeDefined();
		const timing = await browserPage.evaluate( ( source ) => {
			const t = ( window as unknown as { perf3dTiming: Timing } ).perf3dTiming;
			const entry = performance.getEntriesByType( 'resource' ).find( ( e ) => new RegExp( source ).test( e.name ) ) as PerformanceResourceTiming | undefined;
			return { ...t, responseEnd: entry ? entry.responseEnd : NaN };
		}, MODEL.source );
		await cdp.send( 'Emulation.setCPUThrottlingRate', { rate: 1 } );

		const afterArrival = Math.round( timing.interactive - timing.responseEnd );
		const fromTap = Math.round( timing.interactive - timing.tap );
		// Printed, never asserted (row 109): a trend for the nightly and the release, not a PR gate.
		const line = `Mobile budget: ${ site.bytes } bytes; response finished → load + frame ${ afterArrival } ms at ${ CPU_SLOWDOWN }× CPU; tap → load + frame ${ fromTap } ms at 9 Mbit/s, 60 ms (SPEC §8's about 3 s is checked on a real phone at release)`;
		process.stdout.write( `${ line }\n` );
		test.info().annotations.push( { type: 'mobile-budget', description: line } );
	} );

	test( 'five pinch gestures zoom the model without crashing the page', async ( { page: browserPage } ) => {
		const problems: string[] = [];
		browserPage.on( 'crash', () => problems.push( 'the page crashed' ) );
		browserPage.on( 'pageerror', ( error ) => problems.push( error.message ) );
		await browserPage.goto( relative( site.url ) );
		const viewer = await tapViewInThree( browserPage );
		const box = ( await viewer.boundingBox() )!;
		const x = box.x + box.width / 2;
		const y = box.y + box.height / 2;
		const before = await viewer.evaluate( ( el ) => ( el as Viewer ).getCameraOrbit().radius );

		const cdp = await browserPage.context().newCDPSession( browserPage );
		const wide = Math.min( box.width, box.height ) * 0.8;
		for ( let gesture = 0; gesture < 5; gesture++ ) {
			// In, out, in, out, in: it ends zoomed in, so the orbit has moved.
			await ( gesture % 2 === 0 ? pinch( cdp, x, y, 60, wide ) : pinch( cdp, x, y, wide, 90 ) );
		}

		await expect.poll( () => viewer.evaluate( ( el ) => ( el as Viewer ).getCameraOrbit().radius ) ).not.toBeCloseTo( before, 3 );
		expect( await viewer.evaluate( ( el ) => ( el as Viewer ).loaded ) ).toBe( true );
		expect( problems ).toEqual( [] );
	} );
} );
