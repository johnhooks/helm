import { test as base } from '@playwright/test';

// Playwright creates an isolated browser context for each test. Pages
// within a test intentionally share their IndexedDB database.
export const test = base.extend({
	page: async ({ page }, use) => {
		await page.goto('/');
		await page.evaluate(async () => {
			window.helm.dc = await window.helm.datacore.createDatacore({
				userId: 1,
			});
		});
		await use(page); // eslint-disable-line react-hooks/rules-of-hooks
		if (!page.isClosed()) {
			await page.evaluate(() => window.helm.dc?.close());
		}
	},
});

export { expect } from '@playwright/test';
