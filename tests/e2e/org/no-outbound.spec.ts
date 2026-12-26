import fs from 'node:fs';
import type { TestInfo } from '@playwright/test';
import { test, expect, type Browser, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';
import { installedThemes } from '../global-setup';
import { press } from '../utils/press';
import { cubeStl } from '../utils/stl';

// Nothing leaves the site (SPEC §10, SPEC §5 Must never 4, factory QUALITY §3, #42), through the
// plugin's main flows. Server side, a must-use log (tests/e2e/fixtures/outbound-log.php) records each
// request the HTTP API makes and whether a file of ours is in its call stack. Browser side, every
// request to another host counts as ours unless the same page made it with the plugin inactive.
type Logged = { url: string; ours: string; loopback: boolean };
type Ids = { product: number; model: number; poster: number };

const FIXTURES = 'wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures';
const MU_PLUGIN = 'wp-content/mu-plugins/perf3d-outbound-log.php';
const LOG_DIR = 'wp-content/uploads/perf3d-e2e-outbound';
const MUTATION = 'wp-content/mu-plugins/perf3d-outbound-mutation.php';
const MODEL = 'perf3d-outbound-box';
const SLUG = 'performant-3d-viewer';

const wp = ( args: string ) => testsCli( `wp ${ args }` ).trim();
const json = < T >( out: string ): T => JSON.parse( out.slice( out.indexOf( '{' ) ) ) as T;
const outboundLog = ( on: boolean ) =>
	testsCli(
		on
			? `mkdir -p wp-content/mu-plugins && cp ${ FIXTURES }/outbound-log-loader.php ${ MU_PLUGIN } && rm -rf ${ LOG_DIR }`
			: `rm -f ${ MU_PLUGIN } && rm -rf ${ LOG_DIR }`
	);
const path = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

let net = '';
let previousTheme = '';
let comingSoon = '';
let ids: Ids;
// The STL uploaded in its flow, deleted in afterAll (with it, its GLB: SPEC §7, STL).
let stlId = 0;
// The page the block flow publishes, deleted in afterAll.
let blockPostId = 0;
let blockPage = '';
let pages: { draco: string; product: string; edit: string };
let siteHost = '';
// Hosts other than the site's that the same pages request with the plugin inactive.
let baseline = new Set< string >();
// This test's requests to other hosts.
let thirdParty: string[] = [];

/** The logged requests from our files to other hosts since the last call; the log starts again empty. */
function oursSinceLastCheck(): string[] {
	const lines = testsCli( `cat ${ LOG_DIR }/requests.jsonl 2>/dev/null; rm -f ${ LOG_DIR }/requests.jsonl` )
		.split( '\n' )
		.filter( ( line ) => line.startsWith( '{' ) )
		.map( ( line ) => JSON.parse( line ) as Logged );
	return lines.filter( ( line ) => line.ours && ! line.loopback ).map( ( line ) => `${ line.url } (from ${ line.ours })` );
}

function watch( page: Page, into: string[] ) {
	page.on( 'request', ( request ) => {
		const url = request.url();
		if ( /^https?:/.test( url ) && new URL( url ).hostname !== siteHost ) {
			into.push( url );
		}
	} );
}

/** The other hosts each flow's pages request with the plugin inactive: as the administrator, and logged out. */
async function recordBaseline( browser: Browser, baseURL: string ) {
	const urls: string[] = [];
	const visit = async ( storageState: string | undefined, paths: string[] ) => {
		const context = await browser.newContext( { baseURL, storageState: storageState ?? { cookies: [], origins: [] } } );
		const page = await context.newPage();
		watch( page, urls );
		for ( const target of paths ) {
			await page.goto( target );
			// The block editor never goes network-idle (its own outside requests hang), so wait for its canvas;
			// the requests it starts on load are already in the baseline by then.
			if ( target.includes( 'post-new.php' ) ) {
				await page.waitForSelector( '.edit-post-visual-editor', { timeout: 120_000 } );
			} else {
				await page.waitForLoadState( 'networkidle' );
			}
		}
		await context.close();
	};
	await visit( process.env.STORAGE_STATE_PATH, [ '/wp-admin/plugins.php', path( pages.edit ), '/wp-admin/post-new.php?post_type=page' ] );
	await visit( undefined, [ path( pages.product ), path( pages.draco ) ] );
	baseline = new Set( urls.map( ( url ) => new URL( url ).hostname ) );
}

test.describe( 'No outbound requests (QUALITY §3)', () => {
	test.describe.configure( { mode: 'serial' } );

	test.beforeAll( async ( { browser, baseURL } ) => {
		// Fixtures, a theme switch and five page loads for the baseline.
		test.setTimeout( 300_000 );
		siteHost = new URL( baseURL! ).hostname;
		net = wp( 'eval "echo is_multisite() ? \'--network\' : \'\';"' );
		// A SPEC §9 theme that ships with WordPress, so the product page has WooCommerce's gallery.
		previousTheme = wp( 'option get stylesheet' );
		wp( 'theme activate twentytwentyfive' );
		// The shopper sees the store, not WooCommerce's "coming soon" page (as gallery.php does).
		comingSoon = wp( 'eval "echo get_option( \'woocommerce_coming_soon\', \'no\' );"' );
		wp( 'option update woocommerce_coming_soon no' );
		ids = json< Ids >( testsCli( `wp eval-file ${ FIXTURES }/product-panel.php setup` ) );
		const viewer = json< { draco: string } >( testsCli( `wp eval-file ${ FIXTURES }/viewer.php setup` ) );
		pages = {
			draco: viewer.draco,
			product: wp( `eval "echo get_permalink( ${ ids.product } );"` ),
			edit: `${ baseURL }/wp-admin/post.php?post=${ ids.product }&action=edit`,
		};

		// The first flow is activating the plugin, so it starts inactive.
		wp( `plugin deactivate ${ SLUG } ${ net }` );
		await recordBaseline( browser, baseURL! );
		outboundLog( true );
	} );

	// The log leaves the tests site whether the spec passed or failed, and the plugin is active again.
	test.afterAll( async ( { requestUtils } ) => {
		outboundLog( false );
		wp( `plugin activate ${ SLUG } ${ net }` );
		wp( `option update woocommerce_coming_soon ${ comingSoon || 'no' }` );
		if ( previousTheme && previousTheme !== 'twentytwentyfive' && installedThemes().includes( previousTheme ) ) {
			wp( `theme activate ${ previousTheme }` );
		}
		testsCli( `wp eval-file ${ FIXTURES }/product-panel.php teardown` );
		testsCli( `wp eval-file ${ FIXTURES }/viewer.php teardown` );
		if ( stlId ) {
			wp( `post delete ${ stlId } --force` );
		}
		if ( blockPostId ) {
			wp( `post delete ${ blockPostId } --force` );
		}
		const media = ( await requestUtils.rest( { path: '/wp/v2/media', params: { search: MODEL } } ) ) as Array< { id: number } >;
		for ( const { id } of media ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/media/${ id }`, params: { force: true } } );
		}
	} );

	test.beforeEach( ( { page } ) => {
		thirdParty = [];
		watch( page, thirdParty );
	} );

	// Checked after every flow, failed or not, so a model that can't load still names the request that broke it.
	test.afterEach( () => {
		expect.soft( oursSinceLastCheck(), 'outbound HTTP requests from our PHP' ).toEqual( [] );
		expect.soft( thirdParty.filter( ( url ) => ! baseline.has( new URL( url ).hostname ) ), 'browser requests to other hosts that the plugin-inactive run did not make' ).toEqual( [] );
	} );

	test( 'activate the plugin on the Plugins screen', async ( { page, admin } ) => {
		test.skip( net !== '', 'multisite: activated from the network admin, not this screen' );
		await admin.visitAdminPage( 'plugins.php' );
		await page.locator( `tr[data-plugin^="${ SLUG }/"] .activate a` ).click( { timeout: 60_000 } );
		await expect( page.locator( `tr[data-plugin^="${ SLUG }/"].active` ) ).toHaveCount( 1 );
		await page.waitForLoadState( 'networkidle' );
	} );

	test( 'upload a GLB through the media REST route', async ( { requestUtils } ) => {
		if ( net ) {
			wp( `plugin activate ${ SLUG } ${ net }` );
		}
		const media = ( await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/media',
			multipart: { file: { name: `${ MODEL }.glb`, mimeType: 'model/gltf-binary', buffer: fs.readFileSync( 'tests/fixtures/models/Box.glb' ) } },
		} ) ) as { mime_type?: string; message?: string };
		expect( media.mime_type, media.message ).toBe( 'model/gltf-binary' );
	} );

	// The upload request runs our STL to GLB conversion (SPEC §7, STL), a server path of ours (#127).
	test( 'upload an STL through the media REST route', async ( { requestUtils } ) => {
		const media = ( await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/media',
			multipart: { file: { name: 'perf3d-outbound-cube.stl', mimeType: 'model/stl', buffer: cubeStl() } },
		} ) ) as { id?: number; message?: string };
		expect( media.id, media.message ).toBeTruthy();
		stlId = media.id!;
		// A request that converted nothing proves nothing.
		const glb = wp( `eval "echo wp_get_attachment_metadata( ${ stlId } )['perf3d_glb'] ?? '';"` );
		expect( glb, 'the STL\'s perf3d_glb metadata' ).toMatch( /\.glb$/ );
	} );

	test( 'add the model and a poster in the "3D models" panel, and update', async ( { page, admin } ) => {
		const box = page.locator( '#perf3d_models' );
		const modal = page.locator( '.media-modal:visible' );
		await admin.visitAdminPage( 'post.php', `post=${ ids.product }&action=edit` );
		await box.getByRole( 'button', { name: 'Add 3D model' } ).click();
		await modal.locator( `li.attachment[aria-label="${ MODEL }"]` ).click();
		await modal.getByRole( 'button', { name: 'Add to product' } ).click();

		const row = box.locator( '.perf3d-model' );
		await row.getByRole( 'button', { name: 'Choose poster' } ).click();
		await modal.locator( 'li.attachment[aria-label="perf3d-panel-poster"]' ).click();
		await modal.getByRole( 'button', { name: 'Use as poster' } ).click();
		await row.getByRole( 'combobox', { name: 'Position' } ).selectOption( { label: 'First' } );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#message.updated' ).filter( { hasText: 'Product updated.' } ) ).toBeVisible();
		await page.waitForLoadState( 'networkidle' );
	} );

	// The block flow (#18): the editor's block inserts the uploaded GLB and the poster, then publishes.
	test( 'insert the "3D Viewer" block on a page, choose the model and poster, and publish', async ( { page, admin, editor } ) => {
		const modal = page.locator( '.media-modal:visible' );
		await admin.createNewPost( { postType: 'page', title: 'perf3d outbound block' } );
		await editor.canvas.getByRole( 'textbox', { name: 'Add title' } ).focus();
		await page.keyboard.press( 'End' );
		await page.keyboard.press( 'Enter' );
		await page.keyboard.type( '/3D Viewer' );
		await expect( page.getByRole( 'option', { name: '3D Viewer' } ) ).toBeVisible();
		await page.keyboard.press( 'Enter' );

		const block = editor.canvas.locator( '[data-type="performant/viewer-3d"]' );
		await block.getByRole( 'button', { name: 'Media Library' } ).click();
		await modal.locator( `li.attachment[aria-label="${ MODEL }"]` ).click();
		await modal.locator( '.media-button-select' ).click();
		await expect( modal ).toBeHidden();

		await editor.openDocumentSettingsSidebar();
		const blockTab = page.getByRole( 'tab', { name: 'Block' } );
		if ( await blockTab.count() ) {
			await blockTab.click();
		}
		await page.getByRole( 'button', { name: 'Choose poster' } ).click();
		await modal.locator( 'li.attachment[aria-label="perf3d-panel-poster"]' ).click();
		await modal.locator( '.media-button-select' ).click();
		await expect( modal ).toBeHidden();
		await page.getByRole( 'textbox', { name: 'Alt text' } ).fill( 'A blue box' );

		blockPostId = await editor.publishPost();
		blockPage = `/?p=${ blockPostId }`;
	} );

	test.describe( 'as a shopper', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );

		const startViewer = async ( page: Page, scope: string, testInfo: TestInfo ) => {
			await page.waitForLoadState( 'networkidle' );
			await press( page.locator( scope ).getByRole( 'button', { name: 'View in 3D' } ).first(), testInfo );
			const viewer = page.locator( `${ scope } model-viewer` ).first();
			await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
			await page.waitForLoadState( 'networkidle' );
		};

		test( 'the product page: start the viewer from the gallery slide', async ( { page }, testInfo ) => {
			await page.goto( path( pages.product ) );
			await startViewer( page, '.perf3d-slide', testInfo );
		} );

		test( 'a page with the shortcode for the Draco model', async ( { page }, testInfo ) => {
			await page.goto( path( pages.draco ) );
			await startViewer( page, '.perf3d-viewer', testInfo );
		} );

		test( 'the published block page: start the viewer', async ( { page }, testInfo ) => {
			await page.goto( blockPage );
			await startViewer( page, '.wp-block-performant-viewer-3d', testInfo );
		} );

		// Evidence the check above can fail (QUALITY §8.1): a request made while the block renders must be reported with our file.
		test( 'self-check: a request made while the block renders is caught', async ( { page } ) => {
			oursSinceLastCheck();
			testsCli( `cp ${ FIXTURES }/outbound-mutation.php ${ MUTATION }` );
			let caught: string[];
			try {
				await page.goto( blockPage );
				caught = oursSinceLastCheck();
			} finally {
				testsCli( `rm -f ${ MUTATION }` );
			}
			expect( caught.some( ( line ) => line.startsWith( 'https://example.com/perf3d-self-check (from ' ) && line.includes( 'src/' ) ) ).toBe( true );
		} );
	} );

	test( 'deactivate the plugin on the Plugins screen', async ( { page, admin } ) => {
		test.skip( net !== '', 'multisite: deactivated from the network admin, not this screen' );
		await admin.visitAdminPage( 'plugins.php' );
		await page.locator( `tr[data-plugin^="${ SLUG }/"] .deactivate a` ).click( { timeout: 60_000 } );
		await expect( page.locator( `tr[data-plugin^="${ SLUG }/"].inactive` ) ).toHaveCount( 1 );
		await page.waitForLoadState( 'networkidle' );
	} );
} );
