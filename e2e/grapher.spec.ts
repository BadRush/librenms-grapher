import { expect, test } from '@playwright/test';

test.describe('LibreNMS Grapher TV & Builder', () => {
    test.skip(!process.env.LIBRENMS_TV_URL, 'Requires LIBRENMS_TV_URL pointing to a seeded TV Display URL');

    test('renders clean TV topbar with 3h default and allows range switching', async ({ page }) => {
        await page.goto(process.env.LIBRENMS_TV_URL!);
        await expect(page.getByRole('button', { name: '15m' })).toBeVisible();
        await expect(page.getByRole('button', { name: '1h' })).toBeVisible();
        await expect(page.getByRole('button', { name: '3h' })).toBeVisible();
        await expect(page.getByRole('button', { name: /Custom/ })).toBeVisible();

        await page.getByRole('button', { name: '15m' }).click();
        await expect(page.locator('article').first()).toBeVisible();
    });
});
