import fs from 'node:fs';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli } from '../utils/debug-log';
import { installedThemes } from '../global-setup';
import { press } from '../utils/press';
import { cubeStl } from '../utils/stl';

// A clean uninstall is a promise we test (§3 P7; factory QUALITY §3, §3.1; #43). Activate, our screen (the
// "3D models" box, SPEC §7), the main flow, deactivate, uninstall: nothing of ours is left behind, the store's
// files stay (SPEC §10), and debug.log has nothing from our files at any step (P8).
//
// The tests site's plugin folder is this repository, mounted, so the plugin is never deleted: `wp plugin
// uninstall --skip-delete` runs uninstall.php and keeps the files, and the plugin is activated again after.
type Scan = { leftovers: string[]; kept: Record< string, { attachment: boolean; file: boolean } > };

const FIXTURES = 'wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures';
const SLUG = 'performant-3d-viewer';
const MODEL = 'perf3d-lifecycle-box';
const POSTER = 'perf3d-lifecycle-poster';
const IMAGE = 'perf3d-lifecycle-main';
const STL = 'perf3d-e2e-lifecycle-cube';
const OBJ = 'perf3d-e2e-lifecycle-obj';
// A unit cube as six quads; with no mtllib it is converted with the default material.
const CUBE_OBJ = [ 'v 0 0 0', 'v 1 0 0', 'v 1 1 0', 'v 0 1 0', 'v 0 0 1', 'v 1 0 1', 'v 1 1 1', 'v 0 1 1', 'f 1 4 3 2', 'f 5 6 7 8', 'f 1 2 6 5', 'f 2 3 7 6', 'f 3 4 8 7', 'f 4 1 5 8' ].join( '\n' ) + '\n';

const wp = ( args: string ) => testsCli( `wp ${ args }` ).trim();
const fixture = ( args: Array< number | string > ) => {
	const out = testsCli( `wp eval-file ${ FIXTURES }/lifecycle.php ${ args.join( ' ' ) }` );
	return JSON.parse( out.slice( out.indexOf( '{' ) ) );
};
// IDs are attachments that must stay; paths (relative to the uploads folder) are derived GLBs that must go.
const scan = ( ids: number[], glbs: string[] = [] ) => fixture( [ 'scan', ...ids, ...glbs ] ) as Scan;

let net = '';
let previousTheme = '';
let comingSoon = '';
let product = 0;

test.describe( 'Lifecycle: activate to uninstall (QUALITY §3.1)', () => {
	test.beforeAll( () => {
		net = wp( 'eval "echo is_multisite() ? \'--network\' : \'\';"' );
		// A SPEC §9 theme that ships with WordPress, so the product page has WooCommerce's gallery.
		previousTheme = wp( 'option get stylesheet' );
		wp( 'theme activate twentytwentyfive' );
		comingSoon = wp( 'eval "echo get_option( \'woocommerce_coming_soon\', \'no\' );"' );
		wp( 'option update woocommerce_coming_soon no' );
	} );

	// Whether a run passed or failed, the next one, and later specs, find the plugin active and none of its content.
	test.afterEach( async ( { requestUtils } ) => {
		wp( `plugin activate ${ SLUG } ${ net }` );
		if ( product ) {
			wp( `post delete ${ product } --force` );
			product = 0;
		}
		for ( const search of [ MODEL, POSTER, IMAGE, STL, OBJ ] ) {
			const media = ( await requestUtils.rest( { path: '/wp/v2/media', params: { search } } ) ) as Array< { id: number } >;
			for ( const { id } of media ) {
				await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/media/${ id }`, params: { force: true } } );
			}
		}
	} );

	test.afterAll( () => {
		wp( `option update woocommerce_coming_soon ${ comingSoon || 'no' }` );
		if ( previousTheme && previousTheme !== 'twentytwentyfive' && installedThemes().includes( previousTheme ) ) {
			wp( `theme activate ${ previousTheme }` );
		}
	} );

	test( 'uninstall leaves nothing of ours and keeps the store\'s files', async ( { page, admin, browser, baseURL, requestUtils }, testInfo ) => {
		test.setTimeout( 300_000 );
		const upload = async ( name: string, mimeType: string, buffer: Buffer ) => {
			const media = ( await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/media',
				multipart: { file: { name, mimeType, buffer } },
			} ) ) as { id?: number; mime_type?: string; message?: string };
			expect( media.mime_type, media.message ).toBe( mimeType );
			return media.id!;
		};
		const png = Buffer.from( testsCli( 'base64 -w0 wp-admin/images/w-logo-blue.png' ).trim(), 'base64' );
		const kept: number[] = [];
		const glbs: string[] = [];

		wp( `plugin deactivate ${ SLUG } ${ net }` );
		clearDebugLog();

		await test.step( 'activate the plugin', () => {
			wp( `plugin activate ${ SLUG } ${ net }` );
		} );

		await test.step( 'upload a GLB and a poster over REST', async () => {
			kept.push( await upload( `${ MODEL }.glb`, 'model/gltf-binary', fs.readFileSync( 'tests/fixtures/models/Box.glb' ) ) );
			kept.push( await upload( `${ POSTER }.png`, 'image/png', png ) );
			const image = await upload( `${ IMAGE }.png`, 'image/png', png );
			product = Number(
				wp( `eval '$p = new WC_Product_Simple(); $p->set_name( "perf3d e2e lifecycle" ); $p->set_status( "publish" ); $p->set_image_id( ${ image } ); echo $p->save();'` )
			);
			expect( product ).toBeGreaterThan( 0 );
		} );

		await test.step( 'upload an STL over REST; it is converted to a GLB beside it', async () => {
			const stl = await upload( `${ STL }.stl`, 'model/stl', cubeStl() );
			kept.push( stl );
			// The check after uninstall is only worth something if there was a GLB to remove (SPEC §7, STL).
			const derived = fixture( [ 'glb', stl ] ) as { glb: string | null; exists: boolean };
			expect( derived.glb, 'the STL\'s perf3d_glb metadata' ).toMatch( /\.glb$/ );
			expect( derived.exists, `the derived GLB ${ derived.glb } exists` ).toBe( true );
			glbs.push( derived.glb! );
		} );

		await test.step( 'upload an OBJ over REST; it is converted to a GLB beside it', async () => {
			const obj = await upload( `${ OBJ }.obj`, 'model/obj', Buffer.from( CUBE_OBJ ) );
			kept.push( obj );
			// The same rule as STL's (SPEC §7 Uninstall, #214): the GLB goes, the OBJ stays.
			const derived = fixture( [ 'glb', obj ] ) as { glb: string | null; exists: boolean };
			expect( derived.glb, 'the OBJ\'s perf3d_glb metadata' ).toMatch( /\.glb$/ );
			expect( derived.exists, `the derived GLB ${ derived.glb } exists` ).toBe( true );
			glbs.push( derived.glb! );
		} );

		await test.step( 'add the model and its poster in the "3D models" box, and update', async () => {
			const box = page.locator( '#perf3d_models' );
			const modal = page.locator( '.media-modal:visible' );
			await admin.visitAdminPage( 'post.php', `post=${ product }&action=edit` );
			await box.getByRole( 'button', { name: 'Add 3D model' } ).click();
			await modal.locator( `li.attachment[aria-label="${ MODEL }"]` ).click();
			await modal.getByRole( 'button', { name: 'Add to product' } ).click();
			const row = box.locator( '.perf3d-model' );
			await row.getByRole( 'button', { name: 'Choose poster' } ).click();
			await modal.locator( `li.attachment[aria-label="${ POSTER }"]` ).click();
			await modal.getByRole( 'button', { name: 'Use as poster' } ).click();
			await row.getByRole( 'combobox', { name: 'Position' } ).selectOption( { label: 'First' } );
			await page.locator( '#publish' ).click();
			await expect( page.locator( '#message.updated' ).filter( { hasText: 'Product updated.' } ) ).toBeVisible();
			// The scan below is only worth something if there was something of ours to remove.
			expect( scan( [] ).leftovers ).toContain( `${ net ? 'site 1 ' : 'site ' }postmeta: _perf3d_models` );
		} );

		await test.step( 'as a shopper, open the product page and press "View in 3D"', async () => {
			const context = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
			try {
				const shopper = await context.newPage();
				const { pathname, search } = new URL( wp( `eval "echo get_permalink( ${ product } );"` ) );
				await shopper.goto( pathname + search );
				await press( shopper.locator( '.perf3d-slide' ).getByRole( 'button', { name: 'View in 3D' } ).first(), testInfo );
				const viewer = shopper.locator( '.perf3d-slide model-viewer' ).first();
				// <model-viewer> fetches the model once it is on screen; the page may have scrolled while it loaded.
				await viewer.scrollIntoViewIfNeeded();
				await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
			} finally {
				await context.close();
			}
		} );

		await test.step( 'deactivate and uninstall, keeping the checkout', () => {
			wp( `plugin deactivate ${ SLUG } ${ net }` );
			wp( `plugin uninstall ${ SLUG } --skip-delete` );
		} );

		const result = scan( kept, glbs );
		const report = JSON.stringify( result, null, 2 );
		console.log( `After uninstall:\n${ report }` );
		await testInfo.attach( 'lifecycle-scan.json', { body: report, contentType: 'application/json' } );

		expect.soft( result.leftovers, 'QUALITY §3.1: nothing of ours left after uninstall' ).toEqual( [] );
		for ( const id of kept ) {
			expect.soft( result.kept[ id ], `SPEC §10: attachment ${ id } and its file stay` ).toEqual( { attachment: true, file: true } );
		}
		expect.soft( ourLogLines( readDebugLog() ), 'debug.log: nothing from our files at any step' ).toEqual( [] );
		expect( fs.existsSync( 'uninstall.php' ), 'the checkout is kept' ).toBe( true );
	} );
} );
