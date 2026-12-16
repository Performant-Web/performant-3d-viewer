import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog } from './utils/debug-log';

const SLUG = 'performant-3d-viewer';
// The plugin's file, as WordPress keys it. The Plugins screen's data-slug and the test utils' plugin map are
// both built from the plugin's name, and the name is not always the slug ("… for WooCommerce").
const PLUGIN = `${ SLUG }/${ SLUG }`;

test.describe( 'Smoke', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils
			.rest( { method: 'PUT', path: `/wp/v2/plugins/${ PLUGIN }`, data: { status: 'inactive' } } )
			.catch( () => {} );
		clearDebugLog();
	} );

	test( 'activates from the Plugins screen with a clean debug.log', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'plugins.php' );
		const row = page.locator( `tr[data-plugin="${ PLUGIN }.php"]` );
		await expect( row ).toBeVisible();

		// Wait for the Plugins screen the activation redirects to, not for Playwright's default "scheduled
		// navigations", which timed out in 2 of 5 runs (#20). The URL has to name the redirect: we are on
		// plugins.php already, and waitForURL returns at once when the current URL matches.
		await Promise.all( [
			page.waitForURL( /plugins\.php\?(.*&)?activate=true/, { waitUntil: 'domcontentloaded' } ),
			row.getByRole( 'link', { name: /^Activate/ } ).click( { noWaitAfter: true } ),
		] );
		await expect( page.locator( `tr[data-plugin="${ PLUGIN }.php"].active` ) ).toBeVisible();

		// Load a few screens so anything we hook into runs at least once.
		for ( const screen of [ 'index.php', 'plugins.php', 'tools.php', 'options-general.php' ] ) {
			await admin.visitAdminPage( screen );
		}
		await page.goto( '/' );

		expect( ourLogLines( readDebugLog() ) ).toEqual( [] );
	} );
} );
