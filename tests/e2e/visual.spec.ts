import fs from 'node:fs';
import { test, expect, type Page, type Locator } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// Visual regression (#17, SPEC §5 Must never 3, §9): fixed test models, rendered with the viewer's real defaults
// from a fixed camera, compared with the committed baselines in visual.spec.ts-snapshots/. A change to how a
// model renders fails here. To accept one on purpose, regenerate the baselines in the dev image with
// --update-snapshots and show the before and after images in the PR.
// ChamferCube is an STL: the viewer shows the GLB StlAttachments made from it, with its default material (#26).
// CheckerCube is an OBJ with an MTL and a texture: the GLB ObjAttachments makes from them, textured and red (#211).
const MODELS = [ 'Box', 'Box-draco', 'BoxTextured', 'BoxTextured-gltf', 'BoxTextured-ktx2', 'MetalRoughSpheresNoTextures', 'ChamferCube', 'CheckerCube' ] as const;
type Name = ( typeof MODELS )[ number ];

// The baseline each model is compared with. BoxTextured-gltf is the same box as a self-contained .gltf (#84): it
// must render exactly as the GLB does, so it shares that baseline rather than keeping its own.
const BASELINE: Partial< Record< Name, Name > > = { 'BoxTextured-gltf': 'BoxTextured' };
let pages: Record< Name, string >;

// threshold: how far a pixel's colour may move before it counts as different. Playwright's default (0.2) lets a
// tone-mapping change through; the renderer here is the same on every run (SwiftShader in the dev image).
const SCREENSHOT = { maxDiffPixelRatio: 0.01, threshold: 0.05, animations: 'disabled' } as const;

const fixture = ( action: 'setup' | 'teardown' ) =>
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/visual.php ${ action }` );

const path = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

type ModelViewer = HTMLElement & {
	loaded: boolean;
	jumpCameraToGoal(): void;
	model: {
		materials: {
			pbrMetallicRoughness: {
				baseColorTexture: { setTexture( texture: null ): void };
				setBaseColorFactor( rgba: [ number, number, number, number ] ): void;
			};
		}[];
	};
};

const nextFrames = ( viewer: Locator ) =>
	viewer.evaluate( () => new Promise( ( resolve ) => requestAnimationFrame( () => requestAnimationFrame( resolve ) ) ) );

/** Start the viewer as a shopper does, then fix the camera and wait until the model shows. */
async function openViewer( page: Page, name: Name ): Promise< Locator > {
	// poster-dismissed doesn't bubble, so catch it on the way down.
	await page.addInitScript( () => {
		document.addEventListener( 'poster-dismissed', () => ( ( window as unknown as { perf3dDismissed: boolean } ).perf3dDismissed = true ), true );
	} );
	await page.goto( path( pages[ name ] ) );
	await page.addStyleTag( { content: '.perf3d-viewer { width: 600px !important; max-width: none !important; }' } );
	await page.getByRole( 'button', { name: 'View in 3D' } ).click();

	const viewer = page.locator( '.perf3d-viewer model-viewer' );
	await expect( viewer ).toHaveCount( 1 );
	await viewer.evaluate( ( el ) => {
		el.setAttribute( 'camera-orbit', '30deg 75deg 105%' );
		el.setAttribute( 'interaction-prompt', 'none' );
		el.removeAttribute( 'auto-rotate' );
	} );
	await expect.poll( () => viewer.evaluate( ( el ) => ( el as ModelViewer ).loaded ), { timeout: 30_000 } ).toBe( true );
	await expect.poll( () => page.evaluate( () => !! ( window as unknown as { perf3dDismissed?: boolean } ).perf3dDismissed ), { timeout: 30_000 } ).toBe( true );
	await viewer.evaluate( ( el ) => {
		( el as ModelViewer ).jumpCameraToGoal();
		( document.activeElement as HTMLElement | null )?.blur();
	} );
	await nextFrames( viewer );
	await expect( viewer ).toHaveJSProperty( 'offsetWidth', 600 );
	return viewer;
}

/** Share of pixels that differ (any channel by more than 16 of 255) between two same-size PNGs. */
function diffRatio( page: Page, a: Buffer, b: Buffer ): Promise< number > {
	return page.evaluate(
		async ( [ first, second ] ) => {
			const pixels = async ( base64: string ) => {
				const image = new Image();
				image.src = `data:image/png;base64,${ base64 }`;
				await image.decode();
				const canvas = document.createElement( 'canvas' );
				canvas.width = image.width;
				canvas.height = image.height;
				const context = canvas.getContext( '2d' )!;
				context.drawImage( image, 0, 0 );
				return context.getImageData( 0, 0, image.width, image.height ).data;
			};
			const [ x, y ] = await Promise.all( [ pixels( first ), pixels( second ) ] );
			if ( x.length !== y.length ) {
				return 1;
			}
			let differ = 0;
			for ( let i = 0; i < x.length; i += 4 ) {
				if ( Math.abs( x[ i ] - y[ i ] ) > 16 || Math.abs( x[ i + 1 ] - y[ i + 1 ] ) > 16 || Math.abs( x[ i + 2 ] - y[ i + 2 ] ) > 16 ) {
					differ++;
				}
			}
			return differ / ( x.length / 4 );
		},
		[ a.toString( 'base64' ), b.toString( 'base64' ) ]
	);
}

test.describe( 'Visual regression', () => {
	// As a shopper sees it: logged out, so no admin bar.
	test.use( { storageState: { cookies: [], origins: [] } } );

	// The baselines are 600 × 600 element shots from desktop Chrome: other projects (#39, #40)
	// would only add baselines to keep, and Must never 3 is already guarded here.
	test.beforeAll( ( {}, testInfo ) => {
		test.skip( testInfo.project.name !== 'chrome', 'Visual baselines are desktop Chrome only (#39)' );
		const out = fixture( 'setup' );
		pages = JSON.parse( out.slice( out.indexOf( '{' ) ) );
	} );

	test.afterAll( () => {
		fixture( 'teardown' );
	} );

	for ( const name of MODELS ) {
		test( `${ name } renders as its baseline`, async ( { page } ) => {
			const viewer = await openViewer( page, name );
			await expect( viewer ).toHaveScreenshot( `${ BASELINE[ name ] ?? name }.png`, SCREENSHOT );
		} );
	}

	test( 'BoxTextured shows its texture: the baseline differs from the same box without it', async ( { page }, testInfo ) => {
		const viewer = await openViewer( page, 'BoxTextured' );
		await viewer.evaluate( ( el ) => {
			for ( const material of ( el as ModelViewer ).model.materials ) {
				material.pbrMetallicRoughness.baseColorTexture.setTexture( null );
			}
		} );
		await nextFrames( viewer );
		const untextured = await viewer.screenshot( { animations: 'disabled' } );
		const baseline = fs.readFileSync( testInfo.snapshotPath( 'BoxTextured.png' ) );

		expect( await diffRatio( page, baseline, untextured ) ).toBeGreaterThan( 0.05 );
	} );

	test( 'ChamferCube shows the STL default material: the baseline differs from the same cube in red', async ( { page }, testInfo ) => {
		const viewer = await openViewer( page, 'ChamferCube' );
		await viewer.evaluate( ( el ) => {
			for ( const material of ( el as ModelViewer ).model.materials ) {
				material.pbrMetallicRoughness.setBaseColorFactor( [ 1, 0, 0, 1 ] );
			}
		} );
		await nextFrames( viewer );
		const red = await viewer.screenshot( { animations: 'disabled' } );
		const baseline = fs.readFileSync( testInfo.snapshotPath( 'ChamferCube.png' ) );

		expect( await diffRatio( page, baseline, red ) ).toBeGreaterThan( 0.05 );
	} );
} );
