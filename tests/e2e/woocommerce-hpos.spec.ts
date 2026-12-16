import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, readDebugLog, testsCli } from './utils/debug-log';

// HPOS on, as on every new store (SPEC §9, #37): WooCommerce must list the plugin as compatible with
// its custom order tables, and say nothing against it on the Plugins screen or the Features settings.
const PLUGIN = 'performant-3d-viewer/performant-3d-viewer.php';
const NAME = 'Performant 3D Viewer for WooCommerce';
const OPTION = 'woocommerce_custom_orders_table_enabled';

const wp = ( args: string ) => testsCli( `wp ${ args }` ).trim();

/** The PHP is single-quoted for the shell, so its backslashes and double quotes reach PHP as written. */
const php = ( code: string ) => {
	const out = wp( `eval '${ code }'` );
	return out.slice( out.indexOf( '{' ) );
};

// An option that was never saved reads as '' here; `wp option get` would fail on it instead.
const NEVER_SAVED = '';

test.describe( 'WooCommerce HPOS', () => {
	let previous = NEVER_SAVED;

	test.beforeAll( () => {
		previous = php( `echo "{", get_option( "${ OPTION }", "" );` ).slice( 1 );
		wp( `option update ${ OPTION } yes` );
		clearDebugLog();
	} );

	test.afterAll( () => {
		if ( previous === NEVER_SAVED ) {
			wp( `option delete ${ OPTION }` );
		} else {
			wp( `option update ${ OPTION } ${ previous }` );
		}
	} );

	test( 'WooCommerce lists the plugin as compatible with HPOS', () => {
		const info = JSON.parse(
			php( String.raw`echo wp_json_encode( Automattic\WooCommerce\Utilities\FeaturesUtil::get_compatible_plugins_for_feature( "custom_order_tables" ) );` )
		) as Record< 'compatible' | 'incompatible' | 'uncertain', string[] >;

		expect( info.compatible ).toContain( PLUGIN );
		expect( info.incompatible ).not.toContain( PLUGIN );
		expect( info.uncertain ).not.toContain( PLUGIN );
	} );

	test( 'the Plugins screen and the Features settings name no incompatibility', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'plugins.php' );
		await expect( page.locator( `tr[data-plugin="${ PLUGIN }"]` ).first() ).toBeVisible();
		await expect( page.locator( `tr[data-plugin="${ PLUGIN }"][data-plugin-row-type="feature-incomp-warn"]` ) ).toHaveCount( 0 );

		// The list WooCommerce links to from "incompatible plugins": ours is not in it.
		await admin.visitAdminPage( 'plugins.php', 'plugin_status=incompatible_with_feature&feature_id=custom_order_tables' );
		await expect( page.locator( `tr[data-plugin="${ PLUGIN }"]` ) ).toHaveCount( 0 );

		await admin.visitAdminPage( 'admin.php', 'page=wc-settings&tab=advanced&section=features' );
		await expect( page.locator( '#wpbody-content' ) ).toBeVisible();
		await expect( page.locator( '#wpbody-content' ) ).not.toContainText( NAME );
	} );

	test( 'debug.log has no wrong-use notice from WooCommerce features', () => {
		const lines = readDebugLog()
			.split( '\n' )
			.filter( ( line ) => /FeaturesController|FeaturesUtil|before_woocommerce_init/.test( line ) );
		expect( lines ).toEqual( [] );
	} );
} );

// Block checkout (STANDARDS §7.3, #63): the plugin never touches the cart or checkout, so WooCommerce must
// list it as compatible with the cart and checkout blocks, and the Plugins screen must not warn about it.
test.describe( 'WooCommerce cart and checkout blocks', () => {
	test( 'WooCommerce lists the plugin as compatible with the cart and checkout blocks', () => {
		const info = JSON.parse(
			php( String.raw`echo wp_json_encode( Automattic\WooCommerce\Utilities\FeaturesUtil::get_compatible_plugins_for_feature( "cart_checkout_blocks" ) );` )
		) as Record< 'compatible' | 'incompatible' | 'uncertain', string[] >;

		expect( info.compatible ).toContain( PLUGIN );
		expect( info.incompatible ).not.toContain( PLUGIN );
		expect( info.uncertain ).not.toContain( PLUGIN );
	} );

	test( 'the Plugins screen names no incompatibility with the cart and checkout blocks', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'plugins.php' );
		await expect( page.locator( `tr[data-plugin="${ PLUGIN }"]` ).first() ).toBeVisible();
		await expect( page.locator( `tr[data-plugin="${ PLUGIN }"][data-plugin-row-type="feature-incomp-warn"]` ) ).toHaveCount( 0 );

		await admin.visitAdminPage( 'plugins.php', 'plugin_status=incompatible_with_feature&feature_id=cart_checkout_blocks' );
		await expect( page.locator( `tr[data-plugin="${ PLUGIN }"]` ) ).toHaveCount( 0 );
	} );
} );
