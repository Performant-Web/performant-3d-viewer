import path from 'node:path';
import { test, expect, type Page, type Locator } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// The "3D models" box on the product edit screen (#5): add a model, give it a poster and a place, save, remove.
type Ids = { product: number; model: number; poster: number };
type State = { thumbnail: number; gallery: string; models: Array< { id: number; poster: number; after: number } > | '' };

const fixture = ( action: 'setup' | 'state' | 'teardown' ) => {
	const out = testsCli( `wp eval-file wp-content/plugins/performant-3d-viewer/tests/e2e/fixtures/product-panel.php ${ action }` );
	return out.includes( '{' ) ? JSON.parse( out.slice( out.indexOf( '{' ) ) ) : null;
};

let ids: Ids;
let images: Pick< State, 'thumbnail' | 'gallery' >;

const box = ( page: Page ) => page.locator( '#perf3d_models' );
const modal = ( page: Page ) => page.locator( '.media-modal:visible' );

/** Press key (Tab or Shift+Tab) until the locator has focus: the keyboard-only path to a control. */
async function moveFocusTo( page: Page, target: Locator, key = 'Tab' ) {
	for ( let i = 0; i < 250 && ! ( await target.evaluate( ( el ) => el === document.activeElement ) ); i++ ) {
		await page.keyboard.press( key );
	}
	await expect( target ).toBeFocused();
}

async function openProduct( page: Page, admin: { visitAdminPage: ( p: string, q?: string ) => Promise< unknown > } ) {
	await admin.visitAdminPage( 'post.php', `post=${ ids.product }&action=edit` );
	await expect( box( page ) ).toBeVisible();
}

async function update( page: Page ) {
	// WooCommerce's own notices can share the id and class (10.7.1 shows two on a new store), so pick ours by its text.
	await expect( page.locator( '#message.updated' ).filter( { hasText: 'Product updated.' } ) ).toBeVisible();
	await page.reload();
	await expect( box( page ) ).toBeVisible();
}

async function expectSaved( page: Page ) {
	const row = box( page ).locator( '.perf3d-model' );
	await expect( row ).toHaveCount( 1 );
	await expect( row ).toContainText( 'perf3d-panel-box.glb' );
	await expect( row.locator( '.perf3d-model__thumb img' ) ).toBeVisible();
	await expect( row.getByRole( 'button', { name: 'Change poster' } ) ).toBeVisible();
	await expect( row.getByRole( 'combobox', { name: 'Position' } ) ).toHaveValue( '1' );
	await expect( row.getByRole( 'combobox', { name: 'Position' } ).locator( 'option' ) ).toHaveText( [ 'First', 'After image 1', 'After image 2' ] );
	expect( fixture( 'state' ).models ).toEqual( [ { id: ids.model, poster: ids.poster, after: 1 } ] );
}

async function expectEmpty( page: Page ) {
	await expect( box( page ).locator( '.perf3d-model' ) ).toHaveCount( 0 );
	const state: State = fixture( 'state' );
	expect( state.models ).toBe( '' );
	expect( { thumbnail: state.thumbnail, gallery: state.gallery } ).toEqual( images );
}

test.describe( 'Product panel', () => {
	test.describe.configure( { mode: 'serial' } );

	test.beforeAll( () => {
		ids = fixture( 'setup' );
		const state: State = fixture( 'state' );
		images = { thumbnail: state.thumbnail, gallery: state.gallery };
	} );

	test.afterAll( () => {
		fixture( 'teardown' );
	} );

	test( 'add a model, choose a poster, put it after image 1, update: all of it is still there', async ( { page, admin } ) => {
		await openProduct( page, admin );
		await expect( box( page ) ).toContainText( 'The poster image shows until a shopper opens the 3D view.' );

		await box( page ).getByRole( 'button', { name: 'Add 3D model' } ).click();
		// The frame lists models only.
		await expect( modal( page ).locator( 'li.attachment[aria-label="perf3d-panel-box"]' ) ).toBeVisible();
		await expect( modal( page ).locator( 'li.attachment[aria-label="perf3d-panel-poster"]' ) ).toHaveCount( 0 );
		await modal( page ).locator( 'li.attachment[aria-label="perf3d-panel-box"]' ).click();
		await modal( page ).getByRole( 'button', { name: 'Add to product' } ).click();

		const row = box( page ).locator( '.perf3d-model' );
		await expect( row ).toHaveCount( 1 );
		await expect( page.locator( '#a11y-speak-polite' ) ).toContainText( 'Model added.' );
		const position = row.getByRole( 'combobox', { name: 'Position' } );
		await expect( position ).toHaveValue( '2' );

		await row.getByRole( 'button', { name: 'Choose poster' } ).click();
		await expect( modal( page ).locator( 'li.attachment[aria-label="perf3d-panel-box"]' ) ).toHaveCount( 0 );
		await modal( page ).locator( 'li.attachment[aria-label="perf3d-panel-poster"]' ).click();
		await modal( page ).getByRole( 'button', { name: 'Use as poster' } ).click();
		await expect( row.getByRole( 'button', { name: 'Change poster' } ) ).toBeVisible();

		await position.selectOption( { label: 'After image 1' } );
		await box( page ).screenshot( { path: path.join( process.env.WP_ARTIFACTS_PATH ?? 'artifacts', 'product-panel.png' ) } );
		await page.locator( '#publish' ).click();
		await update( page );

		await expectSaved( page );
	} );

	test( 'set a background colour in "Look", update: the product page\'s viewer box has it', async ( { page, admin } ) => {
		await openProduct( page, admin );
		const row = box( page ).locator( '.perf3d-model' );
		await row.locator( 'summary', { hasText: 'Look' } ).click();
		await row.getByRole( 'button', { name: /Select/ } ).click();
		await row.locator( '.perf3d-model__bg' ).fill( '#ff0000' );
		await page.locator( '#publish' ).click();
		await update( page );

		await expect( row.locator( '.perf3d-model__bg' ) ).toHaveValue( '#ff0000' );
		await page.goto( `/?p=${ ids.product }` );
		await expect( page.locator( '.perf3d-viewer' ).first() ).toHaveCSS( 'background-color', 'rgb(255, 0, 0)' );
	} );

	test( 'choose an environment image in "Look", update: the viewer starts with it as its environment-image', async ( { page, admin } ) => {
		await openProduct( page, admin );
		const row = box( page ).locator( '.perf3d-model' );
		await row.locator( 'summary', { hasText: 'Look' } ).click();
		await row.getByRole( 'button', { name: 'Choose image' } ).click();
		await modal( page ).locator( 'li.attachment[aria-label="perf3d-panel-poster"]' ).click();
		await modal( page ).getByRole( 'button', { name: 'Use as environment image' } ).click();
		await expect( row.locator( '.perf3d-model__env-name' ) ).toContainText( 'perf3d-panel-poster' );
		await page.locator( '#publish' ).click();
		await update( page );

		await expect( row.locator( '.perf3d-model__env-id' ) ).not.toHaveValue( '' );
		await page.goto( `/?p=${ ids.product }` );
		await page.locator( '.perf3d-viewer' ).first().getByRole( 'button', { name: 'View in 3D' } ).click();
		await expect( page.locator( 'model-viewer' ).first() ).toHaveAttribute( 'environment-image', /perf3d-panel-poster[^/]*\.png$/ );
	} );

	test( 'remove the row, update: the panel is empty and the images are unchanged', async ( { page, admin } ) => {
		await openProduct( page, admin );
		await box( page ).getByRole( 'button', { name: 'Remove' } ).click();
		await expect( page.locator( '#a11y-speak-polite' ) ).toContainText( 'Model removed.' );
		await expect( box( page ).getByRole( 'button', { name: 'Add 3D model' } ) ).toBeFocused();
		await page.locator( '#publish' ).click();
		await update( page );

		await expectEmpty( page );
	} );

	test( 'the whole flow works with the keyboard only', async ( { page, admin } ) => {
		await openProduct( page, admin );
		const add = box( page ).getByRole( 'button', { name: 'Add 3D model' } );
		await moveFocusTo( page, add );
		await page.keyboard.press( 'Enter' );
		await moveFocusTo( page, modal( page ).locator( 'li.attachment[aria-label="perf3d-panel-box"]' ) );
		await page.keyboard.press( 'Space' );
		await moveFocusTo( page, modal( page ).getByRole( 'button', { name: 'Add to product' } ) );
		await page.keyboard.press( 'Enter' );

		// Focus moves to the new row's position, which starts at the last option.
		const row = box( page ).locator( '.perf3d-model' );
		const position = row.getByRole( 'combobox', { name: 'Position' } );
		await expect( position ).toBeFocused();
		await page.keyboard.press( 'ArrowUp' );
		await expect( position ).toHaveValue( '1' );

		await moveFocusTo( page, row.getByRole( 'button', { name: 'Choose poster' } ) );
		await page.keyboard.press( 'Enter' );
		await moveFocusTo( page, modal( page ).locator( 'li.attachment[aria-label="perf3d-panel-poster"]' ) );
		await page.keyboard.press( 'Space' );
		await moveFocusTo( page, modal( page ).getByRole( 'button', { name: 'Use as poster' } ) );
		await page.keyboard.press( 'Enter' );
		await expect( row.getByRole( 'button', { name: 'Change poster' } ) ).toBeFocused();

		await moveFocusTo( page, page.locator( '#publish' ), 'Shift+Tab' );
		await page.keyboard.press( 'Enter' );
		await update( page );
		await expectSaved( page );

		await moveFocusTo( page, box( page ).getByRole( 'button', { name: 'Remove' } ) );
		await page.keyboard.press( 'Enter' );
		await moveFocusTo( page, page.locator( '#publish' ), 'Shift+Tab' );
		await page.keyboard.press( 'Enter' );
		await update( page );
		await expectEmpty( page );
	} );
} );
