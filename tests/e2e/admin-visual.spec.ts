import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { muPlugin, wp } from './utils/plugin';

// Visual regression for the "3D models" box on the product edit screen (#65; SPEC §7 Admin\ProductPanel,
// STANDARDS §7.5 and §8.5): empty and with one model, left-to-right and right-to-left, compared with the
// committed baselines in admin-visual.spec.ts-snapshots/. Element shots of the box only, so WordPress's own
// admin changes don't move them. To accept a change on purpose, regenerate the baselines in the dev image
// with --update-snapshots and show the before and after images in the PR.
//
// Right-to-left comes from tests/e2e/fixtures/rtl.php (no language pack, so the run stays offline) while the
// option perf3d_e2e_rtl is 1; the option is set without autoload and deleted after each RTL test, so the
// autoload and leftover specs never see it.

// The same options as visual.spec.ts.
const SCREENSHOT = { maxDiffPixelRatio: 0.01, threshold: 0.05, animations: 'disabled' } as const;

const fixture = ( action: string ) => {
	const out = testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/product-panel.php ${ action }` );
	return out.includes( '{' ) ? JSON.parse( out.slice( out.indexOf( '{' ) ) ) : null;
};

const rtl = ( on: boolean ) =>
	testsCli( on ? 'wp option update perf3d_e2e_rtl 1 --autoload=no' : 'wp option delete perf3d_e2e_rtl >/dev/null 2>&1 || true' );

let product: number;

const box = ( page: Page ) => page.locator( '#perf3d_models' );

async function openProduct( page: Page, admin: { visitAdminPage: ( p: string, q?: string ) => Promise< unknown > }, dir: 'ltr' | 'rtl' ) {
	await admin.visitAdminPage( 'post.php', `post=${ product }&action=edit` );
	// WordPress writes dir="rtl" on right-to-left screens and no dir at all on left-to-right ones.
	const html = expect( page.locator( 'html' ) );
	await ( dir === 'rtl' ? html.toHaveAttribute( 'dir', 'rtl' ) : html.not.toHaveAttribute( 'dir', 'rtl' ) );
	await expect( box( page ) ).toBeVisible();
	// Images in the box finish loading before the shot.
	await expect
		.poll( () => box( page ).locator( 'img' ).evaluateAll( ( imgs ) => imgs.every( ( img ) => ( img as HTMLImageElement ).complete ) ) )
		.toBe( true );
	await page.mouse.move( 0, 0 );
}

/** Nothing in the box reaches past its left or right edge. */
async function expectNoHorizontalOverflow( page: Page ) {
	const overflow = await box( page ).evaluate( ( el ) => {
		const outer = el.getBoundingClientRect();
		const out = Array.from( el.querySelectorAll( '*' ) )
			.filter( ( child ) => {
				const r = child.getBoundingClientRect();
				return r.width > 0 && ( r.left < outer.left - 0.5 || r.right > outer.right + 0.5 );
			} )
			.map( ( child ) => child.outerHTML.slice( 0, 80 ) );
		return { scroll: el.scrollWidth > el.clientWidth, out };
	} );
	expect( overflow ).toEqual( { scroll: false, out: [] } );
}

test.describe( 'Admin visual regression: the 3D models box', () => {
	test.describe.configure( { mode: 'serial' } );

	// Desktop Chrome only, as visual.spec.ts: the box is an owner's admin screen.
	test.beforeAll( ( {}, testInfo ) => {
		test.skip( testInfo.project.name !== 'chrome', 'Visual baselines are desktop Chrome only (#39)' );
		product = fixture( 'setup' ).product;
		muPlugin( 'rtl.php', true );
	} );

	test.afterAll( () => {
		rtl( false );
		muPlugin( 'rtl.php', false );
		fixture( 'teardown' );
	} );

	test.afterEach( () => {
		rtl( false );
	} );

	for ( const dir of [ 'ltr', 'rtl' ] as const ) {
		test( `no models, ${ dir }: the box matches its baseline`, async ( { page, admin } ) => {
			fixture( 'model 0' );
			rtl( dir === 'rtl' );
			await openProduct( page, admin, dir );
			await expect( box( page ).locator( '.perf3d-model' ) ).toHaveCount( 0 );

			await expect( box( page ) ).toHaveScreenshot( `empty-${ dir }.png`, SCREENSHOT );
			await expectNoHorizontalOverflow( page );
		} );

		test( `one model with a poster after image 1, ${ dir }: the box matches its baseline`, async ( { page, admin } ) => {
			fixture( 'model 1' );
			rtl( dir === 'rtl' );
			await openProduct( page, admin, dir );
			const row = box( page ).locator( '.perf3d-model' );
			await expect( row ).toHaveCount( 1 );
			await expect( row.locator( '.perf3d-model__thumb img' ) ).toBeVisible();
			await expect( row.getByRole( 'combobox', { name: 'Position' } ) ).toHaveValue( '1' );

			await expect( box( page ) ).toHaveScreenshot( `one-model-${ dir }.png`, SCREENSHOT );
			await expectNoHorizontalOverflow( page );

			const thumb = ( await row.locator( '.perf3d-model__thumb' ).boundingBox() )!;
			const name = ( await row.locator( '.perf3d-model__name' ).boundingBox() )!;
			if ( dir === 'rtl' ) {
				expect( thumb.x ).toBeGreaterThanOrEqual( name.x + name.width );
			} else {
				expect( thumb.x + thumb.width ).toBeLessThanOrEqual( name.x );
			}
		} );
	}

	test( 'afterwards the RTL option is gone', () => {
		expect( () => wp( 'option get perf3d_e2e_rtl' ) ).toThrow();
	} );
} );
