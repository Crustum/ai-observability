import { expect, test } from '@playwright/test';

test.beforeEach(async ({ page }) => {
    const errors = [];

    page.on('pageerror', (error) => errors.push(String(error)));
    page.on('console', (message) => {
        if (message.type() === 'error') {
            errors.push(message.text());
        }
    });

    await page.goto('/ai-observability/overview');
    expect(errors, 'no JavaScript errors on load').toEqual([]);
});

test('mounts the shell with the family sidebar', async ({ page }) => {
    await expect(page.getByTestId('sidebar')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Overview' })).toBeVisible();
    await expect(page.getByTestId('theme-switcher')).toBeVisible();
    await expect(page.getByTestId('sidebar-footer')).toContainText('v');
});

test('navigates between overview and traces without a full page load', async ({ page }) => {
    await page.getByRole('link', { name: 'Traces', exact: true }).click();
    await expect(page).toHaveURL(/\/ai-observability\/traces$/);
    await expect(page.getByRole('heading', { name: 'Traces' })).toBeVisible();
});

test('serves a deep-linked trace route through the spa catch-all', async ({ page }) => {
    await page.goto('/ai-observability/traces/018f47a2-4f4e-7d10-9c2f-6f447d7a6001');
    await expect(page.getByTestId('sidebar')).toBeVisible();
});
