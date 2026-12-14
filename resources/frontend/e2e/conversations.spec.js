import { expect, test } from '@playwright/test';

test('shows the conversations screen with grouped chats', async ({ page }) => {
    const errors = [];

    page.on('pageerror', (error) => errors.push(String(error)));

    await page.goto('/ai-observability/conversations');

    await expect(page.getByRole('heading', { name: 'Conversations' })).toBeVisible();
    await expect(page.getByPlaceholder('Search conversations, prompts, or responses')).toBeVisible();
    await expect(page.getByTestId('conversations-table')).toBeVisible();
    expect(errors, 'no JavaScript errors on conversations').toEqual([]);
});

test('opens a conversation with full chat turns', async ({ page }) => {
    await page.goto('/ai-observability/conversations');

    await page.getByTestId('conversations-table').getByRole('row').nth(1).click();

    await expect(page.getByTestId('conversation-turns')).toBeVisible();
    await expect(page.getByText('How do I reset my password?')).toBeVisible();
    await expect(page.getByText('A fresh reset link is on its way to your inbox.')).toBeVisible();
});

test('links from trace detail to the conversation', async ({ page }) => {
    await page.goto('/ai-observability/traces/e2e0192f47a000000000000000000011');

    await page.getByRole('link', { name: 'e2e-chat-1' }).click();

    await expect(page.getByTestId('conversation-turns')).toBeVisible();
});
