import { expect, test } from '@playwright/test';

test('switches the theme from the sidebar switcher', async ({ page }) => {
    await page.goto('/ai-observability/overview');

    await page.getByTestId('theme-switcher').getByRole('button', { name: /Theme:/ }).click();
    await page.getByRole('menuitem', { name: 'Dark' }).or(page.getByRole('button', { name: 'Dark' })).click();

    await expect
        .poll(() => page.evaluate(() => document.querySelector('style[data-scheme="dark"]')?.media))
        .not.toBe('max-width: 1px');
    expect(await page.evaluate(() => localStorage.getItem('ai-observability-theme'))).toBe('dark');
});

test('restores the stored theme on reload', async ({ page }) => {
    await page.goto('/ai-observability/overview');
    await page.evaluate(() => localStorage.setItem('ai-observability-theme', 'dark'));
    await page.reload();

    await expect
        .poll(() => page.evaluate(() => document.querySelector('style[data-scheme="dark"]')?.media))
        .not.toBe('max-width: 1px');
});

test('applies the light theme when chosen', async ({ page }) => {
    await page.goto('/ai-observability/overview');

    await page.getByTestId('theme-switcher').getByRole('button', { name: /Theme:/ }).click();
    await page.getByRole('menuitem', { name: 'Light' }).or(page.getByRole('button', { name: 'Light' })).click();

    await expect
        .poll(() => page.evaluate(() => document.querySelector('style[data-scheme="dark"]')?.media))
        .toBe('max-width: 1px');
    expect(await page.evaluate(() => localStorage.getItem('ai-observability-theme'))).toBe('light');
});
