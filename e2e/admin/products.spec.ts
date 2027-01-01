import { expect, test, type Page } from '@playwright/test';

async function signIn(page: Page) {
    await page.goto('/admin/products');
    await expect(page.getByRole('heading', { name: 'Welcome back' })).toBeVisible();
    await page.getByLabel('Email').fill('mominulfed@gmail.com');
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page.getByRole('heading', { name: 'Products', exact: true })).toBeVisible();
}

test('owner creates a Color × Size product, edits one variant price, and it survives a reload', async ({ page }) => {
    await signIn(page);

    await page.getByRole('link', { name: 'Add product' }).click();
    await page.getByLabel('Name (English)').fill('Rainbow Stacking Rings');
    await page.getByLabel('নাম (বাংলা)', { exact: true }).fill('রংধনু স্ট্যাকিং রিং');
    await page.getByLabel('Category', { exact: true }).selectOption({ label: 'Puzzles & Games' });
    // Seeded variant-defining attributes (CatalogReferenceSeeder): Color and Size. The
    // Variants section is always on the page; the first option makes the product variable.
    await page.getByLabel('Add option').selectOption({ label: 'Color' });
    await page.getByLabel('Add a Color value').selectOption({ label: 'Red' });
    await page.getByLabel('Add a Color value').selectOption({ label: 'Blue' });
    await page.getByLabel('Add option').selectOption({ label: 'Size' });
    await page.getByLabel('Add a Size value').selectOption({ label: 'Small' });
    await page.getByLabel('Add a Size value').selectOption({ label: 'Medium' });
    await page.getByLabel('Add a Size value').selectOption({ label: 'Large' });
    await expect(page.getByRole('switch', { name: /^Sell / })).toHaveCount(6);

    // The rich-text description: bold text in English, then Bangla through the EN | বাং switch.
    const editor = page.getByRole('textbox', { name: 'Description' }).first();
    await editor.click();
    await page.keyboard.type('Stacks to ');
    await page.getByRole('button', { name: 'Bold' }).click();
    await page.keyboard.type('six rings');
    await page.getByRole('button', { name: /Switch the description language/ }).click();
    await page.locator('[role="textbox"][lang="bn"]').click();
    await page.keyboard.type('ছয়টি রিং');

    // One price for every combination, then save: the server generates the SKUs.
    await page.getByRole('checkbox', { name: 'Select all variants' }).check();
    await page.getByLabel('Value to apply').fill('999');
    await page.getByRole('button', { name: 'Apply' }).click();
    await page.getByRole('button', { name: 'Create product' }).click();
    await expect(page.getByText('Product created.')).toBeVisible();
    await expect(page).toHaveURL(/\/admin\/products\/\d+(\?tab=\w+)?$/);
    await expect(page.getByLabel('SKU — Blue / Medium')).toHaveValue(/^TM-\d{5}-BLUE-MEDIUM$/);
    await expect(page.getByLabel('Price — Blue / Medium', { exact: true })).toHaveValue('999.00');

    await page.getByLabel('Price — Blue / Medium', { exact: true }).fill('1299');
    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(page.getByText('Product saved.')).toBeVisible();

    await page.reload();
    await expect(page.getByLabel('Price — Blue / Medium', { exact: true })).toHaveValue('1299.00');
    // Saved as sanitised HTML and loaded back into the editor.
    await expect(page.locator('[role="textbox"][lang="en"] strong')).toHaveText('six rings');
    await expect(page.getByLabel('Price — Red / Small', { exact: true })).toHaveValue('999.00');

    // The list shows the server's price range as given.
    await page.goto('/admin/products?q=Rainbow');
    await expect(page.getByRole('link', { name: 'Rainbow Stacking Rings' })).toBeVisible();
    await expect(page.getByText('৳999 – ৳1,299')).toBeVisible();
});

test('the Inventory tab brings "Stock by branch" into view below the sticky topbar and keeps the tab active', async ({ page }) => {
    await signIn(page);
    await page.setViewportSize({ width: 1440, height: 900 });

    // A seeded demo product with stock (DemoCatalogSeeder).
    await page.getByRole('table').getByRole('link').first().click();
    await expect(page).toHaveURL(/\/admin\/products\/\d+$/);

    const tabs = page.getByRole('navigation', { name: 'Product sections' });
    const inventory = tabs.getByRole('link', { name: /^Inventory/ });
    await inventory.click();
    await expect(page).toHaveURL(/\?tab=inventory$/);

    const heading = page.getByRole('heading', { name: 'Stock by branch' });
    await expect(heading).toBeInViewport();
    // Let the smooth scroll settle, then check the geometry against the sticky chrome.
    await page.waitForTimeout(1200);
    const topbar = await page.locator('header').first().boundingBox();
    const strip = await tabs.boundingBox();
    const box = await heading.boundingBox();
    expect(topbar && strip && box).toBeTruthy();
    expect(strip!.y).toBeGreaterThanOrEqual(topbar!.y + topbar!.height - 1);
    expect(box!.y).toBeGreaterThan(strip!.y + strip!.height);
    await expect(inventory).toHaveAttribute('aria-current', 'location');

    // Every tab jumps to its section and stays the active one.
    for (const name of ['General', 'Media', 'Pricing', 'Variants', 'Inventory', 'SEO', 'Related']) {
        const tab = tabs.getByRole('link', { name: new RegExp(`^${name}`) });
        await tab.click();
        await page.waitForTimeout(900);
        await expect(tab).toHaveAttribute('aria-current', 'location');
    }
});

test('Print labels opens as its own page from a row’s ⋯ menu', async ({ page }) => {
    await page.setViewportSize({ width: 1920, height: 1080 });
    await signIn(page);

    await page.getByRole('button', { name: /^More actions for / }).first().click();
    await page.getByRole('menuitem', { name: 'Print labels' }).click();
    await expect(page).toHaveURL(/\/admin\/products\/labels\?ids=\d+$/);
    await expect(page.getByRole('heading', { level: 1, name: 'Print barcode labels' })).toBeVisible();
    await expect(page.getByRole('img', { name: 'Sample label' })).toBeVisible();
    await expect(page.getByRole('button', { name: /^Print \d+ labels?$/ })).toBeEnabled();

    const shots = process.env.SHOTS_DIR;
    if (shots) await page.screenshot({ path: `${shots}/labels-1920.png`, fullPage: true });
    await page.setViewportSize({ width: 390, height: 844 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    if (shots) await page.screenshot({ path: `${shots}/labels-390.png`, fullPage: true });
});

test('the product form previews a live product and goes back to the list', async ({ page }) => {
    await signIn(page);
    await page.goto('/admin/products?status=active');
    await page.getByRole('table').getByRole('link').first().click();
    await expect(page).toHaveURL(/\/admin\/products\/\d+/);

    const preview = page.getByRole('link', { name: /^Preview product/ });
    await expect(preview).toHaveAttribute('href', /^https?:\/\/[^/]+\/products\/[a-z0-9-]+$/);
    await expect(preview).toHaveAttribute('target', '_blank');
    for (const width of [1440, 390]) {
        await page.setViewportSize({ width, height: 900 });
        await expect(page.getByRole('link', { name: 'Back to product list' })).toBeVisible();
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        if (process.env.SHOTS_DIR) await page.screenshot({ path: `${process.env.SHOTS_DIR}/product-form-${width}.png` });
    }

    await page.getByRole('link', { name: 'Back to product list' }).click();
    await expect(page).toHaveURL(/\/admin\/products$/);
    await expect(page.getByRole('heading', { name: 'Products', exact: true })).toBeVisible();
});

test('a live product’s custom slug can be changed again and again, each time confirming the redirect', async ({ page }) => {
    await signIn(page);
    await page.goto('/admin/products?status=active');
    await page.getByRole('table').getByRole('link').first().click();
    const slug = page.getByLabel('Slug', { exact: true });

    for (const [typed, saved] of [['My Custom Toy', 'my-custom-toy'], ['second-custom-toy', 'second-custom-toy']] as const) {
        await slug.fill(typed);
        await slug.blur();
        await expect(slug).toHaveValue(saved);
        await page.getByRole('checkbox', { name: 'I understand the old URL will redirect' }).check();
        const response = page.waitForResponse((r) => r.request().method() === 'PUT' && /\/products\/\d+$/.test(r.url()));
        await page.getByRole('button', { name: 'Save changes' }).click();
        expect((await response).status()).toBe(200);
        await expect(page.getByRole('link', { name: /^Preview product/ })).toHaveAttribute('href', new RegExp(`/products/${saved}$`));
        await page.reload();
        await expect(slug).toHaveValue(saved);
    }
});
