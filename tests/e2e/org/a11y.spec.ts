import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';
import { wp } from '../utils/plugin';
import { installedThemes } from '../global-setup';

// Everyone can use what we print (P1, P7; SPEC §6 F1–F3, §5 Must never 5; factory QUALITY §3, #50).
// axe-core scans only our elements, so core, WooCommerce and theme violations don't fail us: the
// "3D models" box, the gallery slide and the viewer, in every state they have. Serious and critical
// violations fail; minor and moderate ones are printed for the PR.
const FIXTURES = 'wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures';
const OURS = [ '#perf3d_models', '.perf3d-slide', '.perf3d-viewer' ];
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21aa' ];
const THEME = 'storefront';
// axe-core is already in node_modules, through @wordpress/e2e-test-utils-playwright: no dependency added.
const AXE = require.resolve( 'axe-core/axe.min.js' );

type Violation = { id: string; impact: string | null; help: string; nodes: { target: unknown[] }[] };

const fixture = < T >( name: string, action: string ): T | null => {
	const out = testsCli( `wp eval-file ${ FIXTURES }/${ name }.php ${ action }` );
	return action === 'setup' ? ( JSON.parse( out.slice( out.indexOf( '{' ) ) ) as T ) : null;
};

const path = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

/** axe-core on our elements on the page; at least one of them must be there. */
async function scan( page: Page ): Promise< Violation[] > {
	await page.addScriptTag( { path: AXE } );
	return page.evaluate(
		async ( { selectors, tags } ) => {
			const present = selectors.filter( ( selector ) => document.querySelector( selector ) );
			if ( present.length === 0 ) {
				throw new Error( `none of ${ selectors.join( ', ' ) } is on the page` );
			}
			const axe = ( window as unknown as { axe: { run: ( context: unknown, options: unknown ) => Promise< { violations: Violation[] } > } } ).axe;
			const result = await axe.run( { include: present.map( ( selector ) => [ selector ] ) }, { runOnly: { type: 'tag', values: tags } } );
			return result.violations.map( ( { id, impact, help, nodes } ) => ( { id, impact, help, nodes: nodes.map( ( { target } ) => ( { target } ) ) } ) );
		},
		{ selectors: OURS, tags: TAGS }
	);
}

/** Fails on serious and critical violations; prints the count of the rest. */
async function expectAccessible( page: Page, state: string ): Promise< void > {
	const violations = await scan( page );
	const blocking = violations.filter( ( v ) => v.impact === 'serious' || v.impact === 'critical' );
	const minor = violations.filter( ( v ) => v.impact === 'minor' ).length;
	const moderate = violations.filter( ( v ) => v.impact === 'moderate' ).length;
	// eslint-disable-next-line no-console
	console.log( `a11y ${ state }: ${ blocking.length } serious or critical, ${ moderate } moderate, ${ minor } minor${ violations.length ? ` (${ violations.map( ( v ) => `${ v.id }: ${ v.impact }` ).join( ', ' ) })` : '' }` );
	expect( blocking.map( ( v ) => `${ v.id } (${ v.impact }): ${ v.help } at ${ v.nodes.map( ( n ) => JSON.stringify( n.target ) ).join( ', ' ) }` ), state ).toEqual( [] );
}

const fullScreen = ( page: Page ) => page.getByRole( 'button', { name: 'Full screen', exact: true } );

/** True when our viewer (not the page) is the element in full screen. */
const inFullScreen = ( page: Page ) => page.evaluate( () => !! document.fullscreenElement?.classList.contains( 'perf3d-viewer' ) );

const loaded = ( page: Page, container: string ) =>
	expect
		.poll( () => page.locator( `${ container } model-viewer` ).evaluate( ( el ) => ( el as HTMLElement & { loaded: boolean } ).loaded ), { timeout: 30_000 } )
		.toBe( true );

test.describe( 'axe-core: no serious or critical violation in what we print (QUALITY §3)', () => {
	test.describe( 'the "3D models" box', () => {
		let ids: { product: number; model: number; poster: number };

		/** The product's models, as the box saves them: `poster` 0 is none. None deletes the meta (a no-op, not an error, when there is none). */
		const models = ( list: { poster: number }[] ) =>
			wp( `post meta ${ list.length ? `update ${ ids.product } _perf3d_models '${ JSON.stringify( list.map( ( { poster }, i ) => ( { id: ids.model, poster, after: i % 2 } ) ) ) }' --format=json` : `delete ${ ids.product } _perf3d_models || true` }` );

		test.beforeAll( () => {
			ids = fixture( 'product-panel', 'setup' )!;
		} );

		test.afterAll( () => {
			fixture( 'product-panel', 'teardown' );
		} );

		const STATES: [ string, () => { poster: number }[], number ][] = [
			[ 'empty', () => [], 0 ],
			[ 'with two models, one with a poster and one without', () => [ { poster: ids.poster }, { poster: 0 } ], 2 ],
			[ 'at the 10-model limit', () => Array.from( { length: 10 }, ( _, i ) => ( { poster: i % 2 ? 0 : ids.poster } ) ), 10 ],
		];

		for ( const [ name, list, count ] of STATES ) {
			test( name, async ( { page, admin } ) => {
				models( list() );
				await admin.visitAdminPage( 'post.php', `post=${ ids.product }&action=edit` );
				await expect( page.locator( '#perf3d_models .perf3d-model' ) ).toHaveCount( count );
				if ( count === 10 ) {
					await expect( page.locator( '#perf3d_models .perf3d-panel__add' ) ).toBeDisabled();
				}
				await expectAccessible( page, `box ${ name }` );
			} );
		}
	} );

	test.describe( 'as a shopper', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );

		let previousTheme = '';
		let products: Record< 'model' | 'missing', string >;
		let pages: Record< 'box', string >;

		test.beforeAll( () => {
			previousTheme = wp( 'option get stylesheet' );
			products = fixture( 'gallery', 'setup' )!;
			pages = fixture( 'viewer', 'setup' )!;
		} );

		test.afterAll( () => {
			fixture( 'gallery', 'teardown' );
			fixture( 'viewer', 'teardown' );
			if ( previousTheme && installedThemes().includes( previousTheme ) ) {
				wp( `theme activate ${ previousTheme }` );
			}
		} );

		test.describe( `a product page in ${ THEME }`, () => {
			test.beforeAll( () => {
				test.skip( ! installedThemes().includes( THEME ), `${ THEME } isn't installed, although global-setup.ts installs it (#38)` );
				wp( `theme activate ${ THEME }` );
			} );

			/** The model is the second slide: its thumbnail brings it into view. */
			const openSlide = async ( page: Page, url: string ) => {
				await page.goto( path( url ) );
				await page.locator( '.woocommerce-product-gallery .flex-control-thumbs img' ).nth( 1 ).click();
				await expect( page.locator( '.perf3d-slide' ) ).toHaveClass( /flex-active-slide/ );
			};

			test( 'the model slide before "View in 3D"', async ( { page } ) => {
				await openSlide( page, products.model );
				await expect( page.locator( '.perf3d-slide' ).getByRole( 'button', { name: 'View in 3D' } ) ).toBeVisible();
				await expectAccessible( page, 'slide before "View in 3D"' );
			} );

			test( 'the model slide after the viewer has loaded', async ( { page } ) => {
				await openSlide( page, products.model );
				await page.locator( '.perf3d-slide' ).getByRole( 'button', { name: 'View in 3D' } ).click();
				await loaded( page, '.perf3d-slide' );
				await expect( fullScreen( page ) ).toBeVisible();
				await expect( page.getByRole( 'button', { name: 'Reset view', exact: true } ) ).toBeVisible();
				await expectAccessible( page, 'slide with the viewer loaded' );
			} );

			test( 'the model slide when the model 404s: "3D view unavailable"', async ( { page } ) => {
				await openSlide( page, products.missing );
				await page.locator( '.perf3d-slide' ).getByRole( 'button', { name: 'View in 3D' } ).click();
				await expect( page.locator( '.perf3d-slide' ).getByText( '3D view unavailable' ) ).toBeVisible( { timeout: 30_000 } );
				await expectAccessible( page, 'slide with "3D view unavailable"' );
			} );

			test( 'the model slide in full screen, through the Fullscreen API', async ( { page } ) => {
				await openSlide( page, products.model );
				await page.locator( '.perf3d-slide' ).getByRole( 'button', { name: 'View in 3D' } ).click();
				await loaded( page, '.perf3d-slide' );
				await fullScreen( page ).click();
				await expect.poll( () => inFullScreen( page ) ).toBe( true );
				await expect( page.getByRole( 'button', { name: 'Previous', exact: true } ) ).toBeVisible();
				await expect( page.getByRole( 'button', { name: 'Next', exact: true } ) ).toBeVisible();
				await expectAccessible( page, 'slide in full screen' );
				await page.keyboard.press( 'Escape' );
			} );

			test.describe( 'iPhone Safari overlay (no Fullscreen API)', () => {
				test.use( { viewport: { width: 390, height: 844 } } );

				test.beforeEach( async ( { page } ) => {
					await page.addInitScript( () => {
						delete ( Element.prototype as Partial< Element > ).requestFullscreen;
						delete ( Element.prototype as { webkitRequestFullscreen?: unknown } ).webkitRequestFullscreen;
					} );
				} );

				test( 'the model slide in the overlay', async ( { page } ) => {
					await openSlide( page, products.model );
					await page.locator( '.perf3d-slide' ).getByRole( 'button', { name: 'View in 3D' } ).click();
					await loaded( page, '.perf3d-slide' );
					await fullScreen( page ).click();
					await expect( page.locator( '.perf3d-slide .perf3d-viewer' ) ).toHaveClass( /perf3d-viewer--overlay/ );
					await expect( page.getByRole( 'button', { name: 'Previous', exact: true } ) ).toBeVisible();
					await expectAccessible( page, 'slide in the overlay' );
				} );
			} );
		} );

		test( 'the shortcode on a page, before and after "View in 3D"', async ( { page } ) => {
			await page.goto( path( pages.box ) );
			await expectAccessible( page, 'shortcode before "View in 3D"' );
			await page.locator( '.perf3d-viewer' ).getByRole( 'button', { name: 'View in 3D' } ).click();
			await loaded( page, '.perf3d-viewer' );
			await expectAccessible( page, 'shortcode with the viewer loaded' );
		} );

		test( 'the shortcode viewer in full screen, through the Fullscreen API', async ( { page } ) => {
			await page.goto( path( pages.box ) );
			await page.locator( '.perf3d-viewer' ).getByRole( 'button', { name: 'View in 3D' } ).click();
			await loaded( page, '.perf3d-viewer' );
			await fullScreen( page ).click();
			await expect.poll( () => inFullScreen( page ) ).toBe( true );
			await expectAccessible( page, 'shortcode in full screen' );
			await page.keyboard.press( 'Escape' );
		} );

		test( 'keyboard: Tab reaches "Full screen", Enter enters, Escape leaves and focus returns', async ( { page } ) => {
			await page.goto( path( pages.box ) );
			const start = page.locator( '.perf3d-viewer' ).getByRole( 'button', { name: 'View in 3D' } );
			for ( let i = 0; i < 60 && ! ( await start.evaluate( ( el ) => el === document.activeElement ) ); i++ ) {
				await page.keyboard.press( 'Tab' );
			}
			await expect( start ).toBeFocused();
			await page.keyboard.press( 'Enter' );
			await loaded( page, '.perf3d-viewer' );
			let reached = false;
			for ( let i = 0; i < 60 && ! reached; i++ ) {
				await page.keyboard.press( 'Tab' );
				reached = await fullScreen( page ).evaluate( ( el ) => el === document.activeElement );
			}
			expect( reached, '"Full screen" is reachable with Tab' ).toBe( true );
			const focus = await fullScreen( page ).evaluate( ( el ) => {
				const style = getComputedStyle( el );
				return { visible: el.matches( ':focus-visible' ), outline: style.outlineStyle !== 'none' && parseFloat( style.outlineWidth ) > 0, shadow: style.boxShadow !== 'none' };
			} );
			expect( focus.visible, 'the browser shows focus' ).toBe( true );
			expect( focus.outline || focus.shadow, 'focus has an outline or a ring' ).toBe( true );
			await page.keyboard.press( 'Enter' );
			await expect.poll( () => inFullScreen( page ) ).toBe( true );
			await page.keyboard.press( 'Escape' );
			await expect.poll( () => page.evaluate( () => document.fullscreenElement ) ).toBeNull();
			await expect( fullScreen( page ) ).toBeFocused();
		} );

		for ( const key of [ 'Enter', 'Space' ] ) {
			test( `keyboard: Tab reaches "View in 3D", focus is visible, ${ key } starts the viewer`, async ( { page } ) => {
				await page.goto( path( pages.box ) );
				const button = page.locator( '.perf3d-viewer' ).getByRole( 'button', { name: 'View in 3D' } );
				await expect( button ).toBeVisible();
				let reached = false;
				for ( let i = 0; i < 60 && ! reached; i++ ) {
					await page.keyboard.press( 'Tab' );
					reached = await button.evaluate( ( el ) => el === document.activeElement );
				}
				expect( reached, '"View in 3D" is reachable with Tab' ).toBe( true );
				const focus = await button.evaluate( ( el ) => {
					const style = getComputedStyle( el );
					return { visible: el.matches( ':focus-visible' ), outline: style.outlineStyle !== 'none' && parseFloat( style.outlineWidth ) > 0, shadow: style.boxShadow !== 'none' };
				} );
				expect( focus.visible, 'the browser shows focus' ).toBe( true );
				expect( focus.outline || focus.shadow, 'focus has an outline or a ring' ).toBe( true );
				await page.keyboard.press( key );
				await expect( page.locator( '.perf3d-viewer model-viewer' ) ).toHaveCount( 1 );
				await loaded( page, '.perf3d-viewer' );
			} );
		}

		// P6, the check checked: "View in 3D" without its words has no accessible name, and the scan says so.
		test( 'self-check: a "View in 3D" button with no text or label is a critical violation', async ( { page } ) => {
			await page.goto( path( pages.box ) );
			await page.locator( '.perf3d-viewer__start' ).evaluate( ( el ) => {
				el.textContent = '';
				el.removeAttribute( 'aria-label' );
			} );
			const violations = await scan( page );
			expect( violations.filter( ( v ) => v.impact === 'critical' ).map( ( v ) => v.id ) ).toContain( 'button-name' );
		} );
	} );
} );
