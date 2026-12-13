import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, deliberateNotice, ourLogLines, readDebugLog, testsCli } from './utils/debug-log';

// The clean debug.log check (QUALITY §8 item 4) only means something if the tests site
// logs our notices at all. wp-env turns WP_DEBUG off there by default, which hides them
// (performant-3d-viewer#16). This test makes one on purpose and expects to see it.
test.describe( 'debug.log check', () => {
	test.afterEach( () => deliberateNotice( false ) );

	test( 'catches a PHP notice from our plugin on the tests site', async ( { page } ) => {
		clearDebugLog();
		deliberateNotice( true );

		await page.goto( '/?perf3d-deliberate-notice=1' );

		const caught = ourLogLines( readDebugLog() ).filter( ( line ) => /PHP Notice: .*perf3d-deliberate-notice/.test( line ) );
		expect( caught, 'the tests site must log notices from our files to debug.log' ).not.toEqual( [] );
	} );
} );

// A failing command on the tests site must say why: the Storefront activation failed in CI with
// only "Command failed" to go on (#32).
test( 'a failing tests-site command shows its stderr in the error', () => {
	// printf builds the text, so it is in stderr only, not in the command the error message quotes.
	expect( () => testsCli( 'printf "perf3d: %s\\n" "the reason" >&2; exit 3' ) ).toThrow( /perf3d: the reason/ );
} );
