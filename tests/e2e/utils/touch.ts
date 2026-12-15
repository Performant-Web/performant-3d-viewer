import type { Locator, Page } from '@playwright/test';

const STEPS = 10;

/**
 * A one-finger horizontal drag of `dx` px from the centre of `locator` (#134). Playwright's
 * touchscreen only taps, so this sends the touch events through Chromium's DevTools protocol.
 */
export async function touchDrag( page: Page, locator: Locator, dx: number ): Promise< void > {
	const box = await locator.boundingBox();
	if ( ! box ) {
		throw new Error( 'touchDrag: the element has no box (is it visible?)' );
	}
	const x = box.x + box.width / 2;
	const y = box.y + box.height / 2;
	const session = await page.context().newCDPSession( page );
	try {
		await session.send( 'Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [ { x, y } ] } );
		for ( let step = 1; step <= STEPS; step++ ) {
			await session.send( 'Input.dispatchTouchEvent', {
				type: 'touchMove',
				touchPoints: [ { x: x + ( dx * step ) / STEPS, y } ],
			} );
		}
		await session.send( 'Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] } );
	} finally {
		await session.detach();
	}
}
