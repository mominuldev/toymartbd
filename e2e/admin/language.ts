import type { Page } from '@playwright/test';

/**
 * Switch a signed-in admin page to Bangla. Since 2026-12-21 the language sits in the user menu
 * (Figma 855:85863), not the topbar: open the account menu, pick বাংলা. The sign-in page keeps
 * its own EN | বাং switch.
 */
export async function switchToBangla(page: Page): Promise<void> {
    await page.getByRole('banner').locator('button[aria-haspopup="menu"]').click();
    await page.getByRole('menuitemradio', { name: 'বাংলা' }).click();
    // The menu stays open after a choice (so themes can be compared); close it before going on.
    await page.keyboard.press('Escape');
}
