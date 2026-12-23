import { expect, test } from '@playwright/test';

/*
 * Products ⋯ menu › Delete permanently: a product with stock history is refused with the
 * reason; a fresh copy, never used, is really gone. SHOTS_DIR=… saves screenshots.
 */

const shots = process.env.SHOTS_DIR;

test('deletes an unused copy and refuses a product with history', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.goto('/admin/products');
    await page.getByLabel('Email').fill('mominulfed@gmail.com');
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Sign in' }).click();

    const name = 'Little Tikes First Slide';
    const menuOf = (product: string) => page.getByRole('button', { name: `More actions for ${product}`, exact: true });
    const remove = async (product: string) => {
        await page.getByRole('menuitem', { name: 'Delete permanently' }).click();
        const dialog = page.getByRole('dialog');
        await dialog.getByLabel(`Type ${product} to confirm`).fill(product);
        if (shots) await page.screenshot({ path: `${shots}/delete-dialog.png` });
        await dialog.getByRole('button', { name: 'Delete permanently' }).click();
    };

    await menuOf(name).click();
    if (shots) await page.screenshot({ path: `${shots}/delete-menu.png` });
    await remove(name);
    await expect(page.getByText('This product has stock history, so it cannot be deleted. Archive it instead.')).toBeVisible();
    await expect(menuOf(name)).toBeVisible();

    // A duplicate opens as a new draft: nothing refers to it yet.
    await menuOf(name).click();
    await page.getByRole('menuitem', { name: 'Duplicate' }).click();
    await expect(page).toHaveURL(/\/products\/\d+$/);
    const copy = await page.getByLabel('Name (English)').inputValue();
    await page.goto('/admin/products?status=draft');
    await menuOf(copy).first().click();
    await remove(copy);
    await expect(page.getByText('Product deleted.')).toBeVisible();
    await expect(menuOf(copy)).toHaveCount(0);
});
