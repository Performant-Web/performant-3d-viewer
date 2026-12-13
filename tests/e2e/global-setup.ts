import { request, type FullConfig } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

const WOOCOMMERCE = 'woocommerce';

// Log in once as the administrator (wp-stack's account in CI, see playwright.config.ts;
// admin / password in plain wp-env) and save the session for every test.
export default async function globalSetup( config: FullConfig ) {
	const { storageState, baseURL } = config.projects[ 0 ].use;
	const requestContext = await request.newContext( { baseURL } );
	const requestUtils = new RequestUtils( requestContext, {
		storageStatePath: typeof storageState === 'string' ? storageState : undefined,
	} );
	await requestUtils.setupRest();

	// The gallery, product-panel and viewer specs build WooCommerce products. The dev image has
	// WooCommerce active; CI's stack installs it as a companion, and its PHPUnit step then
	// reinstalls the tests site, which leaves every plugin inactive (factory#395).
	const plugins = ( await requestUtils.rest( { path: '/wp/v2/plugins' } ) ) as { plugin: string; status: string }[];
	const woocommerce = plugins.find( ( item ) => item.plugin.split( '/' )[ 0 ] === WOOCOMMERCE );
	if ( ! woocommerce ) {
		throw new Error( 'WooCommerce is not installed on the test site. The dev image installs it (WOOCOMMERCE=on); CI adds it as a companion plugin in ci.yml.' );
	}
	if ( woocommerce.status !== 'active' ) {
		await requestUtils.activatePlugin( WOOCOMMERCE );
	}

	await requestContext.dispose();
}
