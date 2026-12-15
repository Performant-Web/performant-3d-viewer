import fs from 'node:fs';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';
import { installedThemes } from '../global-setup';
import { press } from '../utils/press';
import type { Page } from '@playwright/test';

// No cost to every page load for a feature on a few pages (§3 P2, P7; factory QUALITY §3 autoload.spec, #49).
// The plugin keeps its data in product meta (SPEC §7), so after activation and the main flow no option of
// ours is autoloaded and ours grow by at most 2 KB. Core's and WooCommerce's options are theirs to judge.
type Ours = { name: string; size: number; autoload: string };
type Snapshot = { autoloaded: Record< string, number >; ours: Ours[] };

const FIXTURES = 'wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures';
const MODEL = 'perf3d-autoload-box';
const SLUG = 'performant-3d-viewer';
const LIMIT = 2048;
const OURS = /^(_site)?(_transient_(timeout_)?)?perf3d_/;

const wp = ( args: string ) => testsCli( `wp ${ args }` ).trim();
const json = < T >( out: string ): T => JSON.parse( out.slice( out.indexOf( '{' ) ) ) as T;
const snapshot = () => json< Snapshot >( testsCli( `wp eval-file ${ FIXTURES }/autoload.php` ) );
const total = ( rows: Ours[] ) => rows.reduce( ( sum, row ) => sum + row.size, 0 );

/** What breaks the rule between two snapshots, by name; empty when nothing does. */
function problems( before: Snapshot, after: Snapshot ): string[] {
	const found: string[] = [];
	for ( const [ name, size ] of Object.entries( after.autoloaded ) ) {
		// Another spec's fixture left behind by a failed run, unchanged by this one, isn't the plugin's.
		const leftover = name.startsWith( 'perf3d_e2e_' ) && before.autoloaded[ name ] === size;
		if ( OURS.test( name ) && ! leftover ) {
			found.push( `${ name } is autoloaded (${ size } bytes)` );
		}
	}
	const growth = total( after.ours ) - total( before.ours );
	if ( growth > LIMIT ) {
		found.push( `options of ours grew by ${ growth } bytes, over ${ LIMIT }: ${ after.ours.map( ( row ) => row.name ).join( ', ' ) }` );
	}
	return found;
}

let net = '';
let previousTheme = '';
let comingSoon = '';
let ids: { product: number };

type Seen = { console: string[]; requests: string[] };

/** Console errors, page errors and every request's outcome on the shopper's page, for a readable failure (#90). */
async function watch( page: Page ): Promise< Seen > {
	const seen: Seen = { console: [], requests: [] };
	page.on( 'console', ( message ) => {
		if ( message.type() === 'error' ) {
			seen.console.push( message.text() );
		}
	} );
	page.on( 'pageerror', ( error ) => seen.console.push( `${ error.name }: ${ error.message }` ) );
	page.on( 'requestfailed', ( request ) => seen.requests.push( `FAILED ${ request.url() } (${ request.failure()?.errorText })` ) );
	page.on( 'response', ( response ) => {
		seen.requests.push( `${ response.status() } ${ response.url() } (${ response.headers()[ 'content-type' ] ?? 'no content-type' })` );
	} );
	// <model-viewer>'s error event doesn't bubble; a capturing listener on the document still sees it.
	await page.addInitScript( () => {
		const store = window as unknown as { perf3dErrors: string[] };
		store.perf3dErrors = [];
		document.addEventListener( 'error', ( event ) => {
			const target = event.target as Element | null;
			if ( target && target.tagName === 'MODEL-VIEWER' ) {
				store.perf3dErrors.push( JSON.stringify( ( event as CustomEvent ).detail ?? null ) );
			}
		}, true );
	} );
	return seen;
}

/** Everything the shopper's page says about a viewer that never reported `loaded`. */
async function whyNotLoaded( page: Page, seen: Seen ): Promise< string > {
	const state = await page.evaluate( () => {
		const container = document.querySelector( '.perf3d-slide .perf3d-viewer' );
		const viewer = container?.querySelector( 'model-viewer' ) as ( HTMLElement & { loaded?: boolean; src?: string } ) | null;
		const error = container?.querySelector( '.perf3d-viewer__error' ) as HTMLElement | null;
		// A press that never lands: the button's box, and what the page has on top of its centre.
		const button = Array.from( document.querySelectorAll( '.perf3d-slide button' ) ).find( ( el ) => /View in 3D/.test( el.textContent ?? '' ) ) as HTMLElement | undefined;
		const box = button?.getBoundingClientRect();
		const onTop = box ? document.elementFromPoint( box.x + box.width / 2, box.y + box.height / 2 ) : null;
		return {
			button: box ? { rect: box.toJSON(), disabled: ( button as HTMLButtonElement ).disabled, onTop: onTop ? `${ onTop.tagName }.${ onTop.className }` : 'nothing' } : 'no "View in 3D" button',
			container: container ? container.className : 'no .perf3d-slide .perf3d-viewer',
			src: container?.getAttribute( 'data-perf3d-src' ),
			url: window.location.href,
			modelViewer: viewer ? { loaded: viewer.loaded, src: viewer.src, rect: viewer.getBoundingClientRect().toJSON() } : 'not created',
			defined: !! window.customElements.get( 'model-viewer' ),
			errorShown: error ? ! error.hidden : 'no .perf3d-viewer__error',
			errorEvents: ( window as unknown as { perf3dErrors?: string[] } ).perf3dErrors ?? [],
		};
	} );
	// Requests that went wrong, and the model's and the library's, whatever their status.
	const requests = seen.requests.filter( ( line ) => ! line.startsWith( '200 ' ) || /model-viewer|decoders|\.(glb|gltf)\b/.test( line ) );
	return [
		JSON.stringify( state ),
		`console errors: ${ seen.console.join( ' | ' ) || 'none' }`,
		`requests since the page loaded: ${ requests.join( ' | ' ) || 'none' }`,
	].join( '; ' );
}

/** whyNotLoaded, never throwing: a failure while collecting the state must not take the failing step's place. */
function pageState( page: Page, seen: Seen ): Promise< string > {
	return whyNotLoaded( page, seen ).catch( ( problem: Error ) => `(no page state: ${ problem.message })` );
}

/** Whether the slide's <model-viewer> reports `loaded` within `timeout` ms; plain polling, so nothing fails a step. */
async function modelLoaded( page: Page, timeout: number ): Promise< boolean > {
	const end = Date.now() + timeout;
	do {
		const loaded = await page.evaluate( () => !! ( document.querySelector( '.perf3d-slide model-viewer' ) as ( Element & { loaded?: boolean } ) | null )?.loaded ).catch( () => false );
		if ( loaded ) {
			return true;
		}
		await new Promise( ( resolve ) => setTimeout( resolve, 500 ) );
	} while ( Date.now() < end );
	return false;
}

/** The state the shopper step needs, set again right before it, so it never depends on what ran before (#90). */
function setShopperState(): { status: string; models: string } {
	wp( 'theme activate twentytwentyfive' );
	wp( 'option update woocommerce_coming_soon no' );
	wp( `plugin activate ${ SLUG } ${ net }` );
	return {
		status: wp( `post get ${ ids.product } --field=post_status` ),
		models: wp( `eval "echo wp_json_encode( get_post_meta( ${ ids.product }, '_perf3d_models', true ) );"` ),
	};
}

test.describe( 'Autoloaded options (QUALITY §3)', () => {
	test.describe.configure( { mode: 'serial' } );

	test.beforeAll( () => {
		net = wp( 'eval "echo is_multisite() ? \'--network\' : \'\';"' );
		// A SPEC §9 theme that ships with WordPress, so the product page has WooCommerce's gallery.
		previousTheme = wp( 'option get stylesheet' );
		wp( 'theme activate twentytwentyfive' );
		comingSoon = wp( 'eval "echo get_option( \'woocommerce_coming_soon\', \'no\' );"' );
		wp( 'option update woocommerce_coming_soon no' );
		ids = json< { product: number } >( testsCli( `wp eval-file ${ FIXTURES }/product-panel.php setup` ) );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		testsCli( 'wp option delete perf3d_e2e_big || true' );
		wp( `plugin activate ${ SLUG } ${ net }` );
		wp( `option update woocommerce_coming_soon ${ comingSoon || 'no' }` );
		if ( previousTheme && previousTheme !== 'twentytwentyfive' && installedThemes().includes( previousTheme ) ) {
			wp( `theme activate ${ previousTheme }` );
		}
		testsCli( `wp eval-file ${ FIXTURES }/product-panel.php teardown` );
		const media = ( await requestUtils.rest( { path: '/wp/v2/media', params: { search: MODEL } } ) ) as Array< { id: number } >;
		for ( const { id } of media ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/media/${ id }`, params: { force: true } } );
		}
	} );

	test( 'activation and the main flow autoload nothing of ours', async ( { page, admin, browser, baseURL, requestUtils }, testInfo ) => {
		test.setTimeout( 300_000 );
		wp( `plugin deactivate ${ SLUG } ${ net }` );
		const before = snapshot();

		await test.step( 'activate the plugin', () => {
			wp( `plugin activate ${ SLUG } ${ net }` );
		} );

		await test.step( 'upload a GLB through the media REST route', async () => {
			const media = ( await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/media',
				multipart: { file: { name: `${ MODEL }.glb`, mimeType: 'model/gltf-binary', buffer: fs.readFileSync( 'tests/fixtures/models/Box.glb' ) } },
			} ) ) as { mime_type?: string; message?: string };
			expect( media.mime_type, media.message ).toBe( 'model/gltf-binary' );
		} );

		await test.step( 'add the model and a poster in the "3D models" box, and update', async () => {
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
		} );

		await test.step( 'as a shopper, open the product page and press "View in 3D"', async () => {
			const { status, models } = setShopperState();
			await test.step( `shopper state: product ${ ids.product } ${ status }, models ${ models }`, () => {
				expect( status, 'the product' ).toBe( 'publish' );
				expect( models, 'the product\'s models' ).toContain( '"id"' );
			} );
			const context = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
			const shopper = await context.newPage();
			const seen = await watch( shopper );
			const { pathname, search } = new URL( wp( `eval "echo get_permalink( ${ ids.product } );"` ) );
			const response = await shopper.goto( pathname + search );
			const slides = await shopper.locator( '.perf3d-slide' ).count();
			// P8: bin/check copies only the failing step's title into the CI job log, and the artifact isn't always
			// reachable (#90), so what the shopper got is in this step's title, and the model's state in the next one's.
			await test.step( `product page: HTTP ${ response?.status() ?? 'none' } at ${ shopper.url() }, ${ slides } .perf3d-slide`, () => {
				expect( response?.status(), 'the product page' ).toBe( 200 );
				expect( slides, 'the .perf3d-slide elements' ).toBeGreaterThan( 0 );
			} );
			seen.requests.length = 0;
			// Playwright names the first step that fails, even when its error is caught (#110's run 49562470444), so
			// the press runs in a step titled with the page's state, and the wait for `loaded` throws nothing.
			await test.step( `press "View in 3D": ${ ( await pageState( shopper, seen ) ).replace( /\s+/g, ' ' ) }`, () =>
				press( shopper.locator( '.perf3d-slide' ).getByRole( 'button', { name: 'View in 3D' } ).first(), testInfo )
			);
			const loaded = await modelLoaded( shopper, 30_000 );
			const why = loaded ? '' : await pageState( shopper, seen );
			if ( ! loaded ) {
				console.log( `model not loaded: ${ why }` );
			}
			await test.step( loaded ? 'the model loaded' : `model not loaded: ${ why.replace( /\s+/g, ' ' ) }`, () => {
				expect( loaded, 'the model-viewer\'s loaded property within 30 s' ).toBe( true );
			} );
			await context.close();
		} );

		const after = snapshot();
		const report = JSON.stringify( { before: before.ours, after: after.ours }, null, 2 );
		console.log( `Options of ours, before activation and after the main flow:\n${ report }` );
		await testInfo.attach( 'options-of-ours.json', { body: report, contentType: 'application/json' } );
		expect( problems( before, after ) ).toEqual( [] );
	} );

	// P6: the spec can fail. A 3,000-byte autoloaded option of ours is caught by name, on both limits.
	test( 'self-check: a big autoloaded perf3d_ option fails', () => {
		const before = snapshot();
		wp( `eval "add_option( 'perf3d_e2e_big', str_repeat( 'x', 3000 ) );"` );
		const found = problems( before, snapshot() );
		wp( 'option delete perf3d_e2e_big' );
		expect( found ).toEqual( [
			'perf3d_e2e_big is autoloaded (3000 bytes)',
			expect.stringMatching( /^options of ours grew by 3000 bytes, over 2048: .*perf3d_e2e_big/ ),
		] );
	} );
} );
