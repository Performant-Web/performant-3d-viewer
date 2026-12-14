import type { Locator, TestInfo } from '@playwright/test';

/**
 * Press a control as the project's shopper does: a tap on a touch device (chrome-mobile),
 * a click on desktop (#39). A tap fires touch events first, which a click never does.
 */
export function press( locator: Locator, testInfo: TestInfo ): Promise< void > {
	return testInfo.project.use.hasTouch ? locator.tap() : locator.click();
}
