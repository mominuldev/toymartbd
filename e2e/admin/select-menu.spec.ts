import { expect, test } from '@playwright/test';

/*
 * The shared Select's open list wears the admin menu look and is still a native <select>:
 * the mouse, the keyboard and Escape all work on it. SHOTS_DIR=… saves screenshots.
 */

const shots = process.env.SHOTS_DIR;

test('a select opens the styled list and still picks by mouse and keyboard', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.goto('/admin/products');
    await page.getByLabel('Email').fill('mominulfed@gmail.com');
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page.getByRole('heading', { name: 'Products', exact: true })).toBeVisible();

    const type = page.getByRole('combobox', { name: 'Type', exact: true });
    await expect(type).toHaveCSS('appearance', 'base-select');
    // The closed field keeps its height (AdminSelect sm).
    expect((await type.boundingBox())?.height).toBe(32);
    // …and its wrapper adds nothing, or the caret sits off-centre.
    expect((await type.locator('..').boundingBox())?.height).toBe(32);

    await type.click();
    const options = type.locator('option');
    await expect(options.nth(1)).toBeVisible();
    await options.nth(1).hover();
    if (shots) await page.screenshot({ path: `${shots}/select-type.png` });
    await options.nth(1).click();
    await expect(type).not.toHaveValue('');
    await expect(options.nth(1)).toBeHidden();

    // Keyboard: open, move back to "all", choose. Then Escape closes without choosing.
    await type.focus();
    await page.keyboard.press('Space');
    await expect(options.nth(0)).toBeVisible();
    await page.keyboard.press('ArrowUp');
    await page.keyboard.press('Enter');
    await expect(type).toHaveValue('');
    await page.keyboard.press('Space');
    await expect(options.nth(0)).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(options.nth(0)).toBeHidden();
    await expect(type).toHaveValue('');

    const category = page.getByRole('combobox', { name: 'Category', exact: true });
    await category.click();
    await expect(category.locator('option').nth(1)).toBeVisible();
    if (shots) await page.screenshot({ path: `${shots}/select-category.png` });
    await page.keyboard.press('Escape');
});
