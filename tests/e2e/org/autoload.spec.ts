import fs from 'node:fs';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';
import { installedThemes } from '../global-setup';
import { press } from '../utils/press';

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

		let stage = 'newContext';
		await ( async () => {
			const context = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
			const shopper = await context.newPage();
			stage = 'permalink';
			const { pathname, search } = new URL( wp( `eval "echo get_permalink( ${ ids.product } );"` ) );
			// TEMPORARY diagnostics for #22 (reverted next): the failure's state, in a step title bin/check prints.
			const errors: string[] = [];
			shopper.on( 'pageerror', ( e ) => errors.push( 'pageerror ' + e.message.slice( 0, 120 ) ) );
			shopper.on( 'console', ( m ) => m.type() === 'error' && errors.push( 'console ' + m.text().slice( 0, 120 ) ) );
			shopper.on( 'requestfailed', ( r ) => errors.push( 'reqfailed ' + r.url().slice( -60 ) ) );
			stage = 'body';
			let where = 'goto';
			try {
				await shopper.goto( pathname + search );
				where = 'press';
				await press( shopper.locator( '.perf3d-slide' ).getByRole( 'button', { name: 'View in 3D' } ).first(), testInfo );
				where = 'loaded';
				const viewer = shopper.locator( '.perf3d-slide model-viewer' ).first();
				await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
			} catch ( e ) {
				const state = await shopper.evaluate( () => {
					const slides = Array.from( document.querySelectorAll( '.perf3d-slide' ) );
					return JSON.stringify( {
						slides: slides.length,
						cls: slides.map( ( s ) => ( s.querySelector( '.perf3d-viewer' ) || s ).className ),
						mv: document.querySelectorAll( 'model-viewer' ).length,
						def: !! customElements.get( 'model-viewer' ),
						vis: document.visibilityState,
						fsjs: document.documentElement.classList.contains( 'perf3d-fullscreen-ready' ),
						btn: slides.map( ( s ) => { const b = s.querySelector( '.perf3d-viewer__start' ) as HTMLElement | null; return b ? `${ b.offsetWidth }x${ b.offsetHeight }` : 'none'; } ),
						top: ( () => { const b = document.querySelector( '.perf3d-slide .perf3d-viewer__start' ); if ( ! b ) return ''; const r = b.getBoundingClientRect(); const t = document.elementFromPoint( r.x + r.width / 2, r.y + r.height / 2 ); return t ? t.tagName + '.' + t.className : 'null'; } )(),
					} );
				} ).catch( ( x ) => 'eval failed ' + String( x ).slice( 0, 80 ) );
				const msg = String( ( e as Error ).message ).split( '\n' )[ 0 ].slice( 0, 160 );
				await test.step( `DIAG at ${ where }: ${ msg } | ${ state } | ${ errors.slice( 0, 6 ).join( ' ; ' ) }`, () => {
					throw e;
				} );
			}
			stage = 'close';
			await context.close();
		} )().catch( async ( e ) => {
			const msg = String( ( e as Error ).message ).split( '\n' )[ 0 ].slice( 0, 200 );
			await test.step( `DIAG-OUTER at ${ stage }: ${ msg }`, () => {
				throw e;
			} );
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
