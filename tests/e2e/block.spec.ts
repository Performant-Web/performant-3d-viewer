import { test, expect, type Page, type Locator } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { press } from './utils/press';

// The "3D Viewer" block (#18): chosen in the editor from the keyboard, the same viewer as the shortcode on the front end.
let pages: Record< 'block' | 'stl' | 'plain', string >;

const fixture = ( action: 'setup' | 'teardown' ) =>
	testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/block.php ${ action }` );

const path = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

/** Every http(s) URL the page requests from now on. */
function recordRequests( page: Page ): string[] {
	const urls: string[] = [];
	page.on( 'request', ( request ) => {
		if ( /^https?:/.test( request.url() ) ) {
			urls.push( request.url() );
		}
	} );
	return urls;
}

/** Keyboard only: focus the control and press Enter (or another key), as a keyboard user activates it. */
async function activate( page: Page, target: Locator, key = 'Enter' ) {
	await target.focus();
	await expect( target ).toBeFocused();
	await page.keyboard.press( key );
}

/** In the open media modal: find an attachment by its title and select it, from the keyboard. */
async function pickFromLibrary( page: Page, title: string ) {
	const modal = page.locator( '.media-modal:visible' );
	await expect( modal ).toBeVisible();
	const libraryTab = modal.getByRole( 'tab', { name: 'Media Library' } );
	if ( await libraryTab.count() ) {
		await activate( page, libraryTab );
	}
	const search = modal.locator( '#media-search-input' );
	await search.focus();
	await page.keyboard.type( title );
	const item = modal.locator( `li.attachment[aria-label="${ title }"]` );
	await activate( page, item, 'Space' );
	await expect( item ).toHaveAttribute( 'aria-checked', 'true' );
	await activate( page, modal.locator( '.media-button-select' ) );
	await expect( modal ).toBeHidden();
}

async function expectModelLoaded( page: Page ) {
	const viewer = page.locator( '.wp-block-performant-viewer-3d .perf3d-viewer model-viewer' );
	await expect( viewer ).toHaveCount( 1 );
	await expect.poll( () => viewer.evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } ).toBe( true );
}

test.describe( 'Block', () => {
	test.beforeAll( () => {
		const out = fixture( 'setup' );
		pages = JSON.parse( out.slice( out.indexOf( '{' ) ) );
	} );

	test.afterAll( () => {
		fixture( 'teardown' );
	} );

	test( 'from the keyboard: insert, choose a model, a poster and alt text, publish; the front end shows and loads it', async ( { admin, editor, page }, testInfo ) => {
		// The editor is the owner's, on a desktop; the shopper's phone has the front-end test below.
		test.skip( !! testInfo.project.use.hasTouch, 'The editor flow runs on desktop only.' );
		const urls = recordRequests( page );

		await admin.createNewPost( { title: 'perf3d e2e block editor' } );
		await editor.canvas.getByRole( 'textbox', { name: 'Add title' } ).focus();
		await page.keyboard.press( 'End' );
		await page.keyboard.press( 'Enter' );
		await page.keyboard.type( '/3D Viewer' );
		await expect( page.getByRole( 'option', { name: '3D Viewer' } ) ).toBeVisible();
		await page.keyboard.press( 'Enter' );

		const block = editor.canvas.locator( '[data-type="performant/viewer-3d"]' );
		await expect( block.getByText( 'Choose a 3D model' ) ).toBeVisible();
		await activate( page, block.getByRole( 'button', { name: 'Media Library' } ) );
		await pickFromLibrary( page, 'perf3d-e2e-block-box' );
		await expect( block.locator( 'figcaption' ) ).toHaveText( 'perf3d-e2e-block-box.glb' );

		await editor.openDocumentSettingsSidebar();
		const blockTab = page.getByRole( 'tab', { name: 'Block' } );
		if ( await blockTab.count() ) {
			await activate( page, blockTab );
		}
		await activate( page, page.getByRole( 'button', { name: 'Choose poster' } ) );
		await pickFromLibrary( page, 'perf3d-e2e-block-poster' );
		await expect( page.getByRole( 'button', { name: 'Replace poster' } ) ).toBeVisible();
		await expect( block.locator( 'img' ) ).toHaveAttribute( 'src', /perf3d-e2e-block-poster/ );

		await page.getByRole( 'textbox', { name: 'Alt text' } ).focus();
		await page.keyboard.type( 'A blue box' );

		// The editor shows a static preview: it never loads the 3D library.
		expect( urls.filter( ( url ) => url.includes( 'model-viewer.min.js' ) ) ).toEqual( [] );

		const postId = await editor.publishPost();
		expect( urls.filter( ( url ) => url.includes( 'model-viewer.min.js' ) ) ).toEqual( [] );

		await page.goto( `/?p=${ postId }` );
		const viewer = page.locator( '.wp-block-performant-viewer-3d .perf3d-viewer' );
		await expect( viewer.locator( 'img[src*="perf3d-e2e-block-poster"]' ) ).toHaveAttribute( 'alt', 'A blue box' );
		await activate( page, viewer.getByRole( 'button', { name: 'View in 3D' } ) );
		await expectModelLoaded( page );
	} );

	test( 'an STL is chosen in the editor the same way as a GLB, and its name shows in the preview', async ( { admin, editor, page }, testInfo ) => {
		test.skip( !! testInfo.project.use.hasTouch, 'The editor flow runs on desktop only.' );

		await admin.createNewPost( { title: 'perf3d e2e block editor stl' } );
		await editor.canvas.getByRole( 'textbox', { name: 'Add title' } ).focus();
		await page.keyboard.press( 'End' );
		await page.keyboard.press( 'Enter' );
		await page.keyboard.type( '/3D Viewer' );
		await expect( page.getByRole( 'option', { name: '3D Viewer' } ) ).toBeVisible();
		await page.keyboard.press( 'Enter' );

		const block = editor.canvas.locator( '[data-type="performant/viewer-3d"]' );
		await activate( page, block.getByRole( 'button', { name: 'Media Library' } ) );
		await pickFromLibrary( page, 'perf3d-e2e-block-stl' );
		await expect( block.locator( 'figcaption' ) ).toHaveText( 'perf3d-e2e-block-stl.stl' );
		await expect( block.getByText( "isn't ready for 3D view yet" ) ).toHaveCount( 0 );
	} );

	test.describe( 'as a shopper', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );

		test( 'a published block: poster and "View in 3D" first, the model on the first press', async ( { page }, testInfo ) => {
			const urls = recordRequests( page );
			await page.goto( path( pages.block ) );

			const viewer = page.locator( '.wp-block-performant-viewer-3d .perf3d-viewer' );
			await expect( viewer.locator( 'img[src*="perf3d-e2e-block-poster"]' ) ).toHaveAttribute( 'alt', 'A blue box' );
			expect( urls.filter( ( url ) => url.includes( 'model-viewer.min.js' ) || /\.glb(\?|$)/.test( url ) ) ).toEqual( [] );

			await press( viewer.getByRole( 'button', { name: 'View in 3D' } ), testInfo );
			await expectModelLoaded( page );
		} );

		test( 'a published STL block: "View in 3D" loads the GLB made from the STL, from this site', async ( { page }, testInfo ) => {
			const urls = recordRequests( page );
			await page.goto( path( pages.stl ) );

			const viewer = page.locator( '.wp-block-performant-viewer-3d .perf3d-viewer' );
			await press( viewer.getByRole( 'button', { name: 'View in 3D' } ), testInfo );
			await expectModelLoaded( page );
			expect( await viewer.locator( 'model-viewer' ).evaluate( ( el ) => ( el as HTMLElement & { src: string } ).src ) ).toMatch( /perf3d-e2e-block-stl\.stl\.glb$/ );
			const origin = new URL( page.url() ).origin;
			expect( urls.filter( ( url ) => ! url.startsWith( origin ) ) ).toEqual( [] );
		} );

		test( 'a page without the block has nothing of ours in its HTML', async ( { page } ) => {
			const response = await page.goto( path( pages.plain ) );
			expect( await response!.text() ).not.toContain( '/performant-3d-viewer/' );
		} );
	} );
} );
