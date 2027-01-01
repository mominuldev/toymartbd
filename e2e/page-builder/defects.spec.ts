import { expect, test, type Page } from '@playwright/test';
import { Builder, DELIVERY, dropLocks, HOME, OWNER, readDraft, restoreSeed, sample, shot, signIn, writeDraft } from './builder';

/**
 * What the first integration run (2027-01-01) found broken. Each test says what should happen, so it
 * fails until the builder does it. Then it belongs in the spec of its subject.
 */
test.beforeEach(async ({ context }) => {
    dropLocks();
    await signIn(context);
});
test.afterAll(async ({ browser }) => {
    const context = await browser.newContext();
    await signIn(context);
    for (const layout of [HOME, DELIVERY]) await restoreSeed(context, layout);
    await context.close();
});
const heading = (page: Page) => page.getByLabel('Heading (EN)', { exact: true });

test('a chosen section is not scrolled under the sticky category bar of the desktop canvas', async ({ page, context }) => {
    await restoreSeed(context, HOME);
    const { blocks } = await readDraft(context, HOME);
    const builder = await new Builder(page, HOME).open();
    await builder.rows.nth(6).locator('button.flex-1').click();
    await builder.still();
    await shot(page, 'defect-sticky-bar');
    const bar = await builder.canvas.locator('.mega-menu').evaluate((el) => el.getBoundingClientRect().bottom);
    const top = await builder.section(blocks[6]!.uuid).evaluate((el) => el.getBoundingClientRect().top);
    expect(top).toBeGreaterThanOrEqual(bar - 1);
});

test('choosing the chosen section again scrolls back to it', async ({ page, context }) => {
    await restoreSeed(context, HOME);
    const { blocks } = await readDraft(context, HOME);
    const builder = await new Builder(page, HOME).open();
    const row = builder.rows.nth(6).locator('button.flex-1');
    await row.click();
    await builder.still();
    await builder.canvas.locator('html').evaluate(() => scrollTo({ top: 0, behavior: 'instant' }));
    await row.click();
    await page.waitForTimeout(400);
    await builder.still();
    await expect(builder.section(blocks[6]!.uuid)).toBeInViewport();
});

test('moving the first section of a fresh page keeps it selected, and the focus in the list', async ({ page, context }) => {
    await writeDraft(context, DELIVERY, sample().all);
    const builder = await new Builder(page, DELIVERY).open();
    await expect(heading(page)).toHaveValue('Talk to us');
    await builder.rows.nth(0).getByRole('button', { name: /^More actions/ }).focus();
    await page.keyboard.press('Enter');
    await page.keyboard.press('Enter'); // Move down
    await expect(builder.rows.nth(1)).toContainText('Talk to us');
    await page.waitForTimeout(500);
    await shot(page, 'defect-selection-jumps');
    await expect.soft(heading(page)).toHaveValue('Talk to us', { timeout: 2000 });
    expect.soft(await page.evaluate(() => document.activeElement === document.body), 'the focus fell to the page').toBe(false);
});

test('half a date typed into an empty field is noticed', async ({ page, context }) => {
    await writeDraft(context, DELIVERY, sample().all);
    await new Builder(page, DELIVERY).open();
    await page.getByRole('tab', { name: 'Visibility' }).click();
    await page.locator('[data-field="ends_at"] input').focus();
    await page.keyboard.type('05');
    await page.keyboard.press('Shift+Tab');
    await expect(page.getByText('Enter the full date and time.')).toBeVisible({ timeout: 3000 });
});

test('after a publish the status says there is nothing unpublished', async ({ page, context }) => {
    await writeDraft(context, DELIVERY, sample().all);
    const builder = await new Builder(page, DELIVERY).open();
    await heading(page).fill(`Status ${Date.now()}`);
    await builder.saved();
    await page.getByRole('button', { name: 'Publish', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('checkbox').check();
    await dialog.getByRole('button', { name: 'Publish to the store' }).click();
    await expect(page.getByText(/^Published version \d+\./)).toBeVisible();
    await shot(page, 'defect-status');
    await expect(builder.status).toHaveText('No unpublished changes', { timeout: 4000 });
});

test('a static page with contents draws its sections in the order of the outline', async ({ page, context }) => {
    const { blocks } = await restoreSeed(context, DELIVERY); // has h2s, so the article layout
    const { band } = sample();
    await writeDraft(context, DELIVERY, [band, ...blocks]);
    const builder = await new Builder(page, DELIVERY).open();
    await shot(page, 'defect-article-order');
    const drawn = await builder.canvas.locator('[data-block-id]').evaluateAll((all) => all.map((el) => el.getAttribute('data-block-id')));
    expect(drawn).toEqual([band, ...blocks].map((b) => b.uuid));
});

for (const [width, height] of [[1600, 1000], [390, 800]] as const) {
    test(`the name tag and the tools leave the text of a section readable (${width} px)`, async ({ page, context }) => {
        await page.setViewportSize({ width, height });
        const { text, all } = sample();
        await writeDraft(context, HOME, [text, ...all.filter((b) => b !== text)]);
        const builder = await new Builder(page, HOME).open();
        await builder.still();
        await shot(page, `defect-tag-${width}`);
        const covered = await builder.section(text.uuid).getByRole('heading').evaluate((el) => {
            const range = document.createRange();
            range.selectNodeContents(el);
            const words = range.getBoundingClientRect();
            return [...document.querySelectorAll('.tm-canvas-tag, .tm-canvas-bar')].some((tool) => {
                const box = tool.getBoundingClientRect();
                return box.width > 0 && box.left < words.right && box.right > words.left && box.top < words.bottom && box.bottom > words.top;
            });
        });
        expect(covered).toBe(false);
    });
}

test('signing in again in the same tab does not lock you out of your own page', async ({ page, context }) => {
    await writeDraft(context, DELIVERY, sample().all);
    await new Builder(page, DELIVERY).open();
    await expect(heading(page)).toBeEnabled();
    await context.clearCookies({ name: /session/ });
    await heading(page).fill('Typed after the session ended');
    await expect(page.getByRole('heading', { name: 'Welcome back' })).toBeVisible();
    await page.getByLabel('Email').fill(OWNER);
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Sign in' }).click();
    await new Builder(page, DELIVERY).ready();
    await page.waitForTimeout(1000);
    await expect(page.getByText('You have these sections open for editing in another tab or window.')).toHaveCount(0);
});
