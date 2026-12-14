import { expect, test } from '@playwright/test';

test('shows the traces screen with search and filters', async ({ page }) => {
    const errors = [];

    page.on('pageerror', (error) => errors.push(String(error)));

    await page.goto('/ai-observability/traces');

    await expect(page.getByRole('heading', { name: 'Traces' })).toBeVisible();
    await expect(page.getByPlaceholder('Search prompt, response, tool, error, or trace ID')).toBeVisible();
    await expect(page.getByRole('button', { name: /Filters/ })).toBeVisible();
    expect(errors, 'no JavaScript errors on traces').toEqual([]);
});

test('filters collapse opens the full filter grid', async ({ page }) => {
    await page.goto('/ai-observability/traces');

    await page.getByRole('button', { name: /Filters/ }).click();
    await expect(page.locator('#trace-filters')).toBeVisible();
    await expect(page.getByLabel('Status')).toBeVisible();
    await expect(page.getByLabel('Agent')).toBeVisible();
});

test('report presets render through the same screen', async ({ page }) => {
    await page.goto('/ai-observability/traces?view=failures');

    await expect(page.getByRole('heading', { name: 'Failures' })).toBeVisible();
});
