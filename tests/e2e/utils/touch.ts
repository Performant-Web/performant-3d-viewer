import type { Locator, Page } from '@playwright/test';

const STEPS = 10;

/**
 * A one-finger horizontal drag of `dx` px from `startAt` (0 to 1, the centre by default) of the width of `locator` (#134). Playwright's
 * touchscreen only taps, so this sends the touch events through Chromium's DevTools protocol.
 */
export async function touchDrag( page: Page, locator: Locator, dx: number, startAt = 0.5 ): Promise< void > {
	const box = await locator.boundingBox();
	if ( ! box ) {
		throw new Error( 'touchDrag: the element has no box (is it visible?)' );
	}
	const x = box.x + box.width * startAt;
	const y = box.y + box.height / 2;
	const session = await page.context().newCDPSession( page );
	try {
		await session.send( 'Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [ { x, y } ] } );
		// Sent without waiting for each to land (the session keeps their order): FlexSlider swipes on a
		// short drag only if it ends within 550 ms of the touchstart, and one round trip per move on a
		// slow CI runner can take longer than that.
		const moves = Array.from( { length: STEPS }, ( _, i ) => session.send( 'Input.dispatchTouchEvent', {
			type: 'touchMove',
			touchPoints: [ { x: x + ( dx * ( i + 1 ) ) / STEPS, y } ],
		} ) );
		await Promise.all( [ ...moves, session.send( 'Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] } ) ] );
	} finally {
		await session.detach();
	}
}
