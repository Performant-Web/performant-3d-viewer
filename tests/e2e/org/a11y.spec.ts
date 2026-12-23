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
// The block (#18, #97): its wrapper on the page and in the editor's canvas, and its panel in the block sidebar.
const BLOCK = [ '.wp-block-performant-viewer-3d' ];
const BLOCK_SIDEBAR = [ '.interface-complementary-area .components-panel' ];
const THEME = 'storefront';
// axe-core is already in node_modules, through @wordpress/e2e-test-utils-playwright: no dependency added.
const AXE = require.resolve( 'axe-core/axe.min.js' );

type Violation = { id: string; impact: string | null; help: string; nodes: { target: unknown[] }[] };
// The editor's canvas is an iframe: axe runs in that frame, against the block inside it.
type Frame = ReturnType< Page[ 'mainFrame' ] >;

const fixture = < T >( name: string, action: string ): T | null => {
	const out = testsCli( `wp eval-file ${ FIXTURES }/${ name }.php ${ action }` );
	return action === 'setup' ? ( JSON.parse( out.slice( out.indexOf( '{' ) ) ) as T ) : null;
};

const path = ( url: string ) => {
	const { pathname, search } = new URL( url );
	return pathname + search;
};

/** axe-core on our elements on the page (or in the editor's canvas frame); at least one of them must be there. */
async function scan( page: Page, selectors: string[] = OURS, scope: Page | Frame = page ): Promise< Violation[] > {
	await scope.addScriptTag( { path: AXE } );
	return scope.evaluate(
		async ( { selectors, tags } ) => {
			const present = selectors.filter( ( selector ) => document.querySelector( selector ) );
			if ( present.length === 0 ) {
				throw new Error( `none of ${ selectors.join( ', ' ) } is on the page` );
			}
			const axe = ( window as unknown as { axe: { run: ( context: unknown, options: unknown ) => Promise< { violations: Violation[] } > } } ).axe;
			const result = await axe.run( { include: present.map( ( selector ) => [ selector ] ) }, { runOnly: { type: 'tag', values: tags } } );
			return result.violations.map( ( { id, impact, help, nodes } ) => ( { id, impact, help, nodes: nodes.map( ( { target } ) => ( { target } ) ) } ) );
		},
		{ selectors, tags: TAGS }
	);
}

/** Fails on serious and critical violations; prints the count of the rest. */
async function expectAccessible( page: Page, state: string, selectors: string[] = OURS, scope: Page | Frame = page ): Promise< void > {
	const violations = await scan( page, selectors, scope );
	const blocking = violations.filter( ( v ) => v.impact === 'serious' || v.impact === 'critical' );
	const minor = violations.filter( ( v ) => v.impact === 'minor' ).length;
	const moderate = violations.filter( ( v ) => v.impact === 'moderate' ).length;
	// eslint-disable-next-line no-console
	console.log( `a11y ${ state }: ${ blocking.length } serious or critical, ${ moderate } moderate, ${ minor } minor${ violations.length ? ` (${ violations.map( ( v ) => `${ v.id }: ${ v.impact }` ).join( ', ' ) })` : '' }` );
	expect( blocking.map( ( v ) => `${ v.id } (${ v.impact }): ${ v.help } at ${ v.nodes.map( ( n ) => JSON.stringify( n.target ) ).join( ', ' ) }` ), state ).toEqual( [] );
}

/** The editor's canvas, where WordPress draws the block being edited. */
async function canvas( page: Page ): Promise< Frame > {
	const handle = await page.waitForSelector( 'iframe[name="editor-canvas"]' );
	return ( await handle.contentFrame() )!;
}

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
				await expectAccessible( page, 'slide with the viewer loaded' );
			} );

			test( 'the model slide when the model 404s: "3D view unavailable"', async ( { page } ) => {
				await openSlide( page, products.missing );
				await page.locator( '.perf3d-slide' ).getByRole( 'button', { name: 'View in 3D' } ).click();
				await expect( page.locator( '.perf3d-slide' ).getByText( '3D view unavailable' ) ).toBeVisible( { timeout: 30_000 } );
				await expectAccessible( page, 'slide with "3D view unavailable"' );
			} );

				const slideViewer = ( page: Page ) => page.locator( '.perf3d-slide' );
				const startSlide = async ( page: Page ) => {
					await slideViewer( page ).getByRole( 'button', { name: 'View in 3D' } ).click();
					await loaded( page, '.perf3d-slide' );
				};

				test( 'full screen 1: the loaded slide, before full screen', async ( { page } ) => {
					await openSlide( page, products.model );
					await startSlide( page );
					await expect( slideViewer( page ).getByRole( 'button', { name: 'Full screen', exact: true } ) ).toBeVisible();
					await expect( slideViewer( page ).getByRole( 'button', { name: 'Reset view' } ) ).toBeVisible();
					await expectAccessible( page, 'slide loaded, before full screen' );
				} );

				test( 'full screen 2: the slide in full screen (Fullscreen API), with "Previous" and "Next"', async ( { page } ) => {
					await openSlide( page, products.model );
					await startSlide( page );
					await slideViewer( page ).getByRole( 'button', { name: 'Full screen', exact: true } ).click();
					await expect.poll( () => page.evaluate( () => !! document.fullscreenElement?.classList.contains( 'perf3d-viewer' ) ) ).toBe( true );
					await expect( page.getByRole( 'button', { name: 'Previous', exact: true } ) ).toBeVisible();
					await expect( page.getByRole( 'button', { name: 'Next', exact: true } ) ).toBeVisible();
					await expect( page.getByRole( 'button', { name: 'Exit full screen' } ) ).toBeVisible();
					await expectAccessible( page, 'slide in full screen' );
				} );

				test.describe( 'iPhone Safari: no Fullscreen API', () => {
					test.use( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } );

					test( 'full screen 3: the slide in the overlay', async ( { page } ) => {
						await page.addInitScript( () => {
							delete ( Element.prototype as Partial< Element > ).requestFullscreen;
							delete ( Element.prototype as { webkitRequestFullscreen?: unknown } ).webkitRequestFullscreen;
						} );
						await openSlide( page, products.model );
						await startSlide( page );
						await slideViewer( page ).getByRole( 'button', { name: 'Full screen', exact: true } ).click();
						await expect( page.locator( '.perf3d-viewer--overlay' ) ).toHaveCount( 1 );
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

		test( 'the shortcode in full screen', async ( { page } ) => {
			await page.goto( path( pages.box ) );
			await page.locator( '.perf3d-viewer' ).getByRole( 'button', { name: 'View in 3D' } ).click();
			await loaded( page, '.perf3d-viewer' );
			await page.locator( '.perf3d-viewer' ).getByRole( 'button', { name: 'Full screen', exact: true } ).click();
			await expect.poll( () => page.evaluate( () => !! document.fullscreenElement?.classList.contains( 'perf3d-viewer' ) ) ).toBe( true );
			await expectAccessible( page, 'shortcode in full screen' );
		} );

		test( 'keyboard: Tab reaches "Full screen", focus is visible, Enter enters, Escape leaves and focus returns', async ( { page } ) => {
			await page.goto( path( pages.box ) );
			await page.locator( '.perf3d-viewer' ).getByRole( 'button', { name: 'View in 3D' } ).click();
			await loaded( page, '.perf3d-viewer' );
			const button = page.locator( '.perf3d-viewer' ).getByRole( 'button', { name: 'Full screen', exact: true } );
			let reached = false;
			for ( let i = 0; i < 60 && ! reached; i++ ) {
				await page.keyboard.press( 'Tab' );
				reached = await button.evaluate( ( el ) => el === document.activeElement );
			}
			expect( reached, '"Full screen" is reachable with Tab' ).toBe( true );
			const focus = await button.evaluate( ( el ) => {
				const style = getComputedStyle( el );
				return { visible: el.matches( ':focus-visible' ), outline: style.outlineStyle !== 'none' && parseFloat( style.outlineWidth ) > 0, shadow: style.boxShadow !== 'none' };
			} );
			expect( focus.visible, 'the browser shows focus' ).toBe( true );
			expect( focus.outline || focus.shadow, 'focus has an outline or a ring' ).toBe( true );
			await page.keyboard.press( 'Enter' );
			await expect.poll( () => page.evaluate( () => !! document.fullscreenElement ) ).toBe( true );
			await page.keyboard.press( 'Escape' );
			await expect.poll( () => page.evaluate( () => !! document.fullscreenElement ) ).toBe( false );
			await expect( page.locator( '.perf3d-viewer' ).getByRole( 'button', { name: 'Full screen', exact: true } ) ).toBeFocused();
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

	// The "3D Viewer" block (#18), on the editor's screen and on the page (#97): its markup is ours, so it's scanned like the rest.
	test.describe( 'the 3D Viewer block', () => {
		let block: { box: number; poster: number; block: string; page: string };

		test.beforeAll( () => {
			block = fixture( 'a11y-block', 'setup' )!;
		} );

		test.afterAll( () => {
			fixture( 'a11y-block', 'teardown' );
		} );

		test( 'in the editor, with no model: the placeholder', async ( { admin, editor, page } ) => {
			await admin.createNewPost( { title: 'perf3d e2e a11y block editor' } );
			await editor.canvas.getByRole( 'textbox', { name: 'Add title' } ).focus();
			await page.keyboard.press( 'End' );
			await page.keyboard.press( 'Enter' );
			await page.keyboard.type( '/3D Viewer' );
			await expect( page.getByRole( 'option', { name: '3D Viewer' } ) ).toBeVisible();
			await page.keyboard.press( 'Enter' );

			const frame = await canvas( page );
			await expect( frame.locator( BLOCK[ 0 ] ).getByText( 'Choose a 3D model' ) ).toBeVisible();
			await expectAccessible( page, 'editor, no model', BLOCK, frame );
		} );

		test( 'in the editor, with a model and a poster: the preview, and the block sidebar open', async ( { admin, editor, page } ) => {
			await admin.createNewPost( { title: 'perf3d e2e a11y block editor' } );
			await editor.insertBlock( { name: 'performant/viewer-3d', attributes: { modelId: block.box, posterId: block.poster, alt: 'A blue box' } } );
			await editor.canvas.locator( BLOCK[ 0 ] ).click();
			await editor.openDocumentSettingsSidebar();
			const blockTab = page.getByRole( 'tab', { name: 'Block' } );
			if ( await blockTab.count() ) {
				await blockTab.click();
			}
			await expect( page.getByRole( 'textbox', { name: 'Alt text' } ) ).toBeVisible();

			const frame = await canvas( page );
			await expectAccessible( page, 'editor, model and poster', BLOCK, frame );
			await expectAccessible( page, 'editor, block sidebar', BLOCK_SIDEBAR );
		} );

		test( 'in the editor, from the keyboard: the placeholder and the sidebar controls are reached with Tab and work with Enter', async ( { admin, editor, page } ) => {
			/** Tab from where focus is until `target` has it; Enter on it opens the media modal, Escape closes it. */
			const tabToAndOpen = async ( target: ReturnType< Page[ 'locator' ] > ) => {
				let reached = false;
				for ( let i = 0; i < 40 && ! reached; i++ ) {
					await page.keyboard.press( 'Tab' );
					reached = await target.evaluate( ( el ) => el === el.ownerDocument.activeElement && el.ownerDocument.hasFocus() );
				}
				expect( reached, `${ await target.textContent() } is reachable with Tab` ).toBe( true );
				await page.keyboard.press( 'Enter' );
				await expect( page.locator( '.media-modal:visible' ) ).toBeVisible();
				await page.keyboard.press( 'Escape' );
				await expect( page.locator( '.media-modal:visible' ) ).toBeHidden();
			};

			await admin.createNewPost( { title: 'perf3d e2e a11y block editor' } );
			await editor.insertBlock( { name: 'performant/viewer-3d' } );
			const placeholder = editor.canvas.locator( BLOCK[ 0 ] );
			await expect( placeholder.getByText( 'Choose a 3D model' ) ).toBeVisible();
			await placeholder.click( { position: { x: 5, y: 5 } } );
			await tabToAndOpen( placeholder.getByRole( 'button', { name: 'Media Library' } ) );

			await admin.createNewPost( { title: 'perf3d e2e a11y block editor' } );
			await editor.insertBlock( { name: 'performant/viewer-3d', attributes: { modelId: block.box, posterId: block.poster, alt: 'A blue box' } } );
			await editor.canvas.locator( BLOCK[ 0 ] ).click();
			await editor.openDocumentSettingsSidebar();
			const blockTab = page.getByRole( 'tab', { name: 'Block' } );
			if ( await blockTab.count() ) {
				await blockTab.click();
			}
			const sidebar = page.locator( BLOCK_SIDEBAR[ 0 ] );
			await sidebar.getByRole( 'button', { name: 'Settings' } ).focus();
			await tabToAndOpen( sidebar.getByRole( 'button', { name: 'Replace poster' } ) );
			const altText = sidebar.getByRole( 'textbox', { name: 'Alt text' } );
			await altText.focus();
			await page.keyboard.press( 'End' );
			await page.keyboard.type( ' on a table' );
			await expect( altText ).toHaveValue( 'A blue box on a table' );
		} );

		test.describe( 'on the page, as a shopper', () => {
			test.use( { storageState: { cookies: [], origins: [] } } );

			test( 'before and after "View in 3D"', async ( { page } ) => {
				await page.goto( path( block.page ) );
				await expectAccessible( page, 'block before "View in 3D"', BLOCK );
				await page.locator( '.wp-block-performant-viewer-3d .perf3d-viewer' ).getByRole( 'button', { name: 'View in 3D' } ).click();
				await loaded( page, '.wp-block-performant-viewer-3d .perf3d-viewer' );
				await expectAccessible( page, 'block with the viewer loaded', BLOCK );
			} );

			test( '"View in 3D" is reached with Tab, shows focus and starts with Enter', async ( { page } ) => {
				await page.goto( path( block.page ) );
				const button = page.locator( '.wp-block-performant-viewer-3d .perf3d-viewer' ).getByRole( 'button', { name: 'View in 3D' } );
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
				await page.keyboard.press( 'Enter' );
				await loaded( page, '.wp-block-performant-viewer-3d .perf3d-viewer' );
			} );

			// P6, the check checked: a poster with no alt text is ours to fix, and the scan names the rule.
			test( 'self-check: a poster with no alt text is a critical violation', async ( { page } ) => {
				await page.goto( path( block.page ) );
				await page.locator( '.wp-block-performant-viewer-3d img' ).evaluate( ( el ) => el.removeAttribute( 'alt' ) );
				const violations = await scan( page, BLOCK );
				expect( violations.filter( ( v ) => v.impact === 'critical' ).map( ( v ) => v.id ) ).toContain( 'image-alt' );
			} );
		} );
	} );
} );
