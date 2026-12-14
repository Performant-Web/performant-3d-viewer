import { request, type FullConfig } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

const WOOCOMMERCE = 'woocommerce';

// The themes gallery.spec.ts runs in besides Twenty Twenty-Five, which ships with WordPress
// (SPEC §9). Neither test site installs them (#32, #38), so setup does, each pinned to an exact
// version so a theme update can't change a run without a commit. Bump them here.
export const THEME_VERSIONS: Record< string, string > = {
	storefront: '4.6.2',
	astra: '4.14.4',
};

// From the list of installed themes, not `wp theme is-installed`, which once answered yes for a
// Storefront that wasn't there (#32).
export function installedThemes(): string[] {
	return testsCli( 'wp theme list --field=name' ).split( /\s+/ ).filter( Boolean );
}

function installThemes(): void {
	const installed = installedThemes();
	for ( const [ theme, version ] of Object.entries( THEME_VERSIONS ) ) {
		if ( installed.includes( theme ) ) {
			continue;
		}
		try {
			testsCli( `wp theme install ${ theme } --version=${ version }` );
		} catch ( error ) {
			throw new Error( `Couldn't install the ${ theme } theme ${ version } from wordpress.org on the test site.\n${ ( error as Error ).message }`, { cause: error } );
		}
	}
}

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

	installThemes();

	await requestContext.dispose();
}
