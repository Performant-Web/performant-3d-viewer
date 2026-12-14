import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { muPlugin, setPluginActive, wp } from '../utils/plugin';

// P7: no nags outside our own screens (QUALITY §3, #46). Our only admin UI is the "3D models" box on
// the product edit screen (SPEC §7), so no notice of ours may show anywhere else. A notice is ours when
// it is in, or is, an element with data-perf3d-notice, or its text names us.
const SCREENS: Record< string, string > = {
	Dashboard: '/wp-admin/index.php',
	Posts: '/wp-admin/edit.php',
	Pages: '/wp-admin/edit.php?post_type=page',
	Media: '/wp-admin/upload.php',
	Plugins: '/wp-admin/plugins.php',
	Users: '/wp-admin/users.php',
	'Settings → General': '/wp-admin/options-general.php',
	Tools: '/wp-admin/tools.php',
	'WooCommerce → Home': '/wp-admin/admin.php?page=wc-admin',
	'WooCommerce → Settings': '/wp-admin/admin.php?page=wc-settings',
	Products: '/wp-admin/edit.php?post_type=product',
};
// Our own box on the product edit screen (Admin\ProductPanel): what it shows is ours to show.
const OUR_BOX = '#perf3d_models';

/** The notices of ours on a screen, as their text (or their marker, when they have none). */
async function ourNotices( page: Page, url: string ): Promise< string[] > {
	await page.goto( url );
	// WooCommerce's React screens add their notices after load; wait for them, but don't hang on polling.
	await page.waitForLoadState( 'networkidle', { timeout: 10_000 } ).catch( () => undefined );
	return page.evaluate( ( box ) => {
		const notices = Array.from( document.querySelectorAll( '.notice, .update-nag, .error' ) );
		return notices
			.filter( ( el ) => ! el.closest( box ) )
			.filter( ( el ) => el.closest( '[data-perf3d-notice]' ) || el.querySelector( '[data-perf3d-notice]' ) || /3D Viewer|Performant/.test( el.textContent ?? '' ) )
			.map( ( el ) => el.textContent?.replace( /\s+/g, ' ' ).trim() || el.outerHTML.slice( 0, 200 ) );
	}, OUR_BOX );
}

let productId: string;

test.describe( 'No notices of ours outside our box (P7)', () => {
	test.beforeAll( () => {
		// Just activated, as a new owner sees it: an activation-time notice would show now.
		setPluginActive( false );
		setPluginActive( true );
		productId = wp( 'post create --post_type=product --post_title="perf3d no-nags" --post_status=publish --porcelain' );
	} );

	test.afterAll( () => {
		wp( `post delete ${ productId } --force` );
		setPluginActive( true );
	} );

	for ( const [ name, url ] of Object.entries( SCREENS ) ) {
		test( `no notice of ours on ${ name }`, async ( { page } ) => {
			expect( await ourNotices( page, url ) ).toEqual( [] );
		} );
	}

	test( 'no notice of ours on a product edit screen, outside our box', async ( { page } ) => {
		expect( await ourNotices( page, `/wp-admin/post.php?post=${ productId }&action=edit` ) ).toEqual( [] );
	} );

	// P6, the check checked: a notice marked as ours on the Dashboard (tests/e2e/fixtures/self-check-nag.php)
	// is reported. Removing the marker from the fixture, or the attribute check here, makes this fail.
	test( 'self-check: a notice marked data-perf3d-notice on the Dashboard is caught', async ( { page } ) => {
		muPlugin( 'self-check-nag.php', true );
		try {
			expect( await ourNotices( page, SCREENS.Dashboard ) ).toEqual( [ 'perf3d self-check notice' ] );
		} finally {
			muPlugin( 'self-check-nag.php', false );
		}
	} );
} );
