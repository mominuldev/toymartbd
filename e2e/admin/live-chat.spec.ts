import { expect, test, type Page } from '@playwright/test';

/**
 * Integrations › Live chat (Figma B · 56 713:60398, docs/api/live-chat.md) on the real app:
 * renders, saves the whole screen and keeps it after a reload. SHOTS_DIR=… saves screenshots
 * for the Figma check.
 */

const shots = process.env.SHOTS_DIR;

async function signIn(page: Page) {
    await page.goto('/admin/login');
    await page.locator('input[type="email"]').fill('mominulfed@gmail.com');
    await page.locator('input[type="password"]').fill('password');
    await page.locator('button[type="submit"]').click();
    await expect(page).not.toHaveURL(/\/login/);
}

test.use({ viewport: { width: 1440, height: 1100 } });

test('Live chat settings (Figma B · 56) render, save and survive a reload', async ({ page }) => {
    await signIn(page);
    await page.goto('/admin/integrations/live-chat');
    await expect(page.getByRole('heading', { level: 1, name: 'Live chat' })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Preview' })).toBeVisible();
    if (shots) await page.screenshot({ path: `${shots}/live-chat-settings.png`, fullPage: true });

    await page.getByLabel('Greeting · English').fill('Hi! Ask us about toys.');
    await page.getByRole('switch', { name: 'Is this in stock?' }).click();
    await page.getByLabel('Add a website').fill('shop.example.com');
    await page.getByRole('button', { name: 'Add', exact: true }).click();
    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Saved' })).toBeVisible();

    await page.reload();
    await expect(page.getByLabel('Greeting · English')).toHaveValue('Hi! Ask us about toys.');
    await expect(page.getByRole('switch', { name: 'Is this in stock?' })).toHaveAttribute('aria-checked', 'false');
    await expect(page.getByText('shop.example.com')).toBeVisible();

    await page.setViewportSize({ width: 1024, height: 900 });
    if (shots) await page.screenshot({ path: `${shots}/live-chat-settings-1024.png`, fullPage: true });
});
