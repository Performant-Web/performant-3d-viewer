import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { muPlugin, setPluginActive } from '../utils/plugin';

// SPEC §7 declares no admin menu of ours: the only admin UI is the "3D models" box on the product edit
// screen. So activating the plugin adds no admin menu or submenu link, no admin-bar item and no
// Dashboard widget (QUALITY §3, P7, #46).
type Snapshot = { menu: string[]; adminBar: string[]; widgets: string[] };

async function snapshot( page: Page ): Promise< Snapshot > {
	await page.goto( '/wp-admin/index.php' );
	return page.evaluate( () => {
		const unique = ( values: ( string | null )[] ) => [ ...new Set( values.filter( ( v ): v is string => !! v ) ) ].sort();
		return {
			// Links, not labels: labels carry counts (updates, orders) that change between loads.
			menu: unique( Array.from( document.querySelectorAll( '#adminmenu a' ), ( a ) => a.getAttribute( 'href' ) ) ),
			adminBar: unique( Array.from( document.querySelectorAll( '#wpadminbar li[id]' ), ( li ) => li.id ) ),
			widgets: unique( Array.from( document.querySelectorAll( '#dashboard-widgets .postbox[id]' ), ( box ) => box.id ) ),
		};
	} );
}

/** What the Dashboard gains and loses when the plugin goes from inactive to active. The plugin is active after. */
async function changesOnActivation( page: Page ) {
	let off: Snapshot;
	let on: Snapshot;
	try {
		setPluginActive( false );
		off = await snapshot( page );
		setPluginActive( true );
		on = await snapshot( page );
	} finally {
		setPluginActive( true );
	}
	const diff = ( key: keyof Snapshot ) => ( {
		added: on[ key ].filter( ( item ) => ! off[ key ].includes( item ) ),
		removed: off[ key ].filter( ( item ) => ! on[ key ].includes( item ) ),
	} );
	return { menu: diff( 'menu' ), adminBar: diff( 'adminBar' ), widgets: diff( 'widgets' ) };
}

const NONE = { added: [], removed: [] };

test.describe( 'No menus of ours (SPEC §7)', () => {
	test( 'activating adds no admin menu link, admin-bar item or Dashboard widget', async ( { page } ) => {
		expect( await changesOnActivation( page ) ).toEqual( { menu: NONE, adminBar: NONE, widgets: NONE } );
	} );

	// P6, the check checked: a Tools submenu that shows only while we are active
	// (tests/e2e/fixtures/self-check-menu.php) is reported.
	test( 'self-check: a Tools submenu added while active is caught', async ( { page } ) => {
		muPlugin( 'self-check-menu.php', true );
		try {
			const changes = await changesOnActivation( page );
			expect( changes.menu.added ).toEqual( [ 'tools.php?page=perf3d-self-check' ] );
		} finally {
			muPlugin( 'self-check-menu.php', false );
		}
	} );
} );
