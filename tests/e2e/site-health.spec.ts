import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// Copy diagnostics (#54, CORE C8): our facts in Tools → Site Health → Info, and in the text core's
// "Copy site info to clipboard" copies. The button's text is its data-clipboard-text, so we read that
// instead of the system clipboard, which headless browsers don't share.
test.describe( 'Site Health → Info', () => {
	test( 'shows the Performant 3D Viewer section, and the copied text includes it', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'site-health.php', 'tab=debug' );

		const toggle = page.getByRole( 'button', { name: 'Performant 3D Viewer' } );
		await expect( toggle ).toBeVisible();
		await toggle.click();

		const panel = page.locator( '#health-check-accordion-block-performant-3d-viewer' );
		await expect( panel ).toBeVisible();
		await expect( panel ).toContainText( 'Plugin version' );
		await expect( panel ).toContainText( 'Bundled model-viewer version' );
		await expect( panel ).toContainText( 'Products with 3D models' );
		await expect( panel ).toContainText( 'Active theme' );

		const copied = ( await page.locator( '.site-health-copy-buttons .copy-button' ).getAttribute( 'data-clipboard-text' ) ) ?? '';
		expect( copied ).toContain( '### performant-3d-viewer ###' );
		expect( copied ).toMatch( /^products: \d+$/m );
		expect( copied ).toMatch( /^glb: \d+$/m );
	} );
} );
