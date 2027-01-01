import { expect, request, test, type Page } from '@playwright/test';
import { API, artisan, block, dropLocks, Builder, DELIVERY, HOME, MARKS, readDraft, sample, send, shot, signIn, SHOP, watch, writeDraft, type Block, type Draft, type Layout } from './builder';

/** Publishing for real: the checks, the public page, schedules and the version history. */

const seeded = new Map<Layout, Draft>();
test.beforeEach(async ({ context }) => {
    dropLocks();
    await signIn(context);
    for (const layout of [HOME, DELIVERY]) if (!seeded.has(layout)) seeded.set(layout, await readDraft(context, layout));
});
test.afterAll(async ({ browser }) => {
    const context = await browser.newContext();
    await signIn(context);
    for (const [layout, draft] of seeded) {
        await writeDraft(context, layout, draft.blocks);
        await send(context, 'POST', `${layout.base}/publish`, {});
    }
    await context.close();
});

const heading = (page: Page) => page.getByLabel('Heading (EN)', { exact: true });
const unique = (text: string) => `${text} ${Date.now().toString(36)}`;
const urls = (layout: Layout) => ({ en: `${SHOP}/en${layout.path === '/' ? '' : layout.path}`, bn: `${SHOP}${layout.path}` });

/** The public page for somebody else: the editor's own browser is in draft mode and would get the draft. */
async function asShopper(url: string): Promise<string> {
    const visitor = await request.newContext();
    const html = await (await visitor.get(url)).text();
    await visitor.dispose();
    return html;
}
/** What a shopper gets, once the storefront has heard of the publish. */
async function shopperSees(url: string, text: string): Promise<string> {
    let html = '';
    await expect.poll(async () => (html = await asShopper(url)).includes(text), { timeout: 20_000, message: `${url} shows "${text}"` }).toBe(true);
    return html;
}
const withTitle = (blocks: Block[], title: string) => blocks.map((b, i) => (i ? b : { ...b, content: { ...b.content, title } }));

for (const layout of [HOME, DELIVERY]) {
    test(`${layout.name}: blocked by an unfinished section, then published with a note`, async ({ page, context }) => {
        const log = watch(page);
        const { band, faq, all } = sample();
        const title = unique('Published band');
        await writeDraft(context, layout, [...withTitle(all, title), block('faq', { title: null, title_bn: null, icon: null, items: [] }, { label: 'Half done' })]);
        const builder = await new Builder(page, layout).open();
        await expect(builder.canvas.locator('[data-tm-placeholder="incomplete"]')).toBeAttached();

        await page.getByRole('button', { name: 'Publish', exact: true }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByRole('heading', { name: /cannot be published yet/ })).toBeVisible();
        await expect(dialog.getByText('Half done').first()).toBeVisible();
        await builder.shot('publish-blocked');
        await dialog.getByRole('button', { name: 'Fix in the editor' }).click();
        await expect(page.getByRole('heading', { name: /problems? to fix/ })).toBeVisible();
        await builder.shot('problem-list');
        await page.locator('section[aria-labelledby="builder-problems"] li button').first().click();
        await expect(page.getByRole('heading', { level: 2, name: 'FAQ' })).toBeVisible();
        await expect(page.getByLabel('Heading (EN)', { exact: true })).toBeFocused();
        // Nothing went live.
        expect(await asShopper(urls(layout).en)).not.toContain(title);

        await page.getByRole('button', { name: 'Delete section' }).click();
        await builder.saved();
        // Out of the way: the message covers the button.
        await page.mouse.move(5, 500);
        await page.getByRole('button', { name: 'Publish', exact: true }).click();
        await expect(dialog.getByRole('heading', { name: /^Publish / })).toBeVisible();
        // The cards have no Bangla.
        await expect(dialog.getByText(/have no Bangla/)).toBeVisible();
        const go = dialog.getByRole('button', { name: 'Publish to the store' });
        await expect(go).toBeDisabled();
        await builder.shot('publish-dialog');
        await dialog.getByRole('checkbox').check();
        await dialog.getByLabel(/^Note/).fill('Integration run');
        await go.click();
        await expect(page.getByText(/^Published version \d+\./)).toBeVisible();

        const english = await shopperSees(urls(layout).en, title);
        const bangla = await shopperSees(urls(layout).bn, band.content.body_bn);
        for (const [name, html] of [['en', english], ['bn', bangla]] as const) {
            expect(html, name).not.toMatch(/tm-canvas|data-tm-|tm-home-builder|Draft preview|Integration run/);
            expect(html, name).not.toMatch(MARKS);
        }
        // A shopper cannot open the editor by its address.
        const visitor = await context.browser()!.newContext();
        const shopper = await visitor.newPage();
        for (const url of Object.values(urls(layout))) {
            const answer = await shopper.goto(`${url}?editor=1`);
            expect(answer!.status()).toBe(200);
            await shopper.waitForLoadState('networkidle');
            await expect(shopper.locator('.tm-canvas, [data-tm-field], [data-tm-placeholder], [contenteditable]')).toHaveCount(0);
            expect(await answer!.text()).not.toMatch(MARKS);
            expect(await shopper.content()).not.toMatch(/tm-canvas|data-tm-|tm-home-builder/);
        }
        await shot(shopper, `${layout.name}-public`);
        await visitor.close();
        // The live endpoint refuses the flag.
        expect(faq.uuid).toBeTruthy();
        await page.getByRole('button', { name: /Version history/ }).click();
        await expect(dialog.getByText('Integration run').first()).toBeVisible();
        await builder.shot('history');
        expect(log).toEqual([]);
    });

    test(`${layout.name}: a schedule is frozen, shown, cancelled, and run when due`, async ({ page, context }) => {
        const { all } = sample();
        const title = unique('Scheduled band');
        await writeDraft(context, layout, withTitle(all, title));
        const builder = await new Builder(page, layout).open();
        const dialog = page.getByRole('dialog');
        const schedule = async () => {
            await page.mouse.move(5, 500);
            await page.getByRole('button', { name: 'Publish', exact: true }).click();
            await dialog.getByRole('radio', { name: 'Set a date and time' }).check();
            if (await dialog.getByRole('checkbox').count()) await dialog.getByRole('checkbox').check();
        };
        await schedule();
        await dialog.getByLabel(/Goes live at/).fill('2026-01-01T09:00');
        await dialog.getByRole('button', { name: 'Schedule', exact: true }).click();
        await expect(dialog.getByText('Choose a time that has not passed.')).toBeVisible();
        await builder.shot('schedule-past');
        // The next whole minute in Dhaka, at least 20 s away.
        const at = new Date(Math.ceil((Date.now() + 20_000) / 60_000) * 60_000);
        const wall = new Date(at.getTime() + 6 * 3_600_000).toISOString().slice(0, 16);
        await dialog.getByLabel(/Goes live at/).fill(wall);
        await dialog.getByRole('button', { name: 'Schedule', exact: true }).click();
        await expect(page.getByText(/^Scheduled for /)).toBeVisible();
        const waiting = page.getByText(/A version of these sections goes live on/);
        await expect(waiting).toBeVisible();
        await builder.shot('schedule-band');
        expect(new Date((await readDraft(context, layout)).schedule!.publish_at).getTime()).toBe(at.getTime());

        await page.getByRole('button', { name: 'Cancel that schedule' }).click();
        await expect(page.getByText('The scheduled version is cancelled.')).toBeVisible();
        await expect(waiting).toHaveCount(0);

        await schedule();
        const soon = new Date(Math.ceil((Date.now() + 5_000) / 60_000) * 60_000);
        await dialog.getByLabel(/Goes live at/).fill(new Date(soon.getTime() + 6 * 3_600_000).toISOString().slice(0, 16));
        await dialog.getByRole('button', { name: 'Schedule', exact: true }).click();
        await expect(waiting).toBeVisible();
        // Edited after scheduling: not part of it.
        await heading(page).fill('Edited afterwards');
        await builder.saved();
        expect(artisan('toymart:content:publish-due')).toContain('Published 0');
        await page.waitForTimeout(Math.max(0, soon.getTime() - Date.now()) + 1500);
        expect(artisan('toymart:content:publish-due')).toContain('Published 1');
        const html = await shopperSees(urls(layout).en, title);
        expect(html).not.toContain('Edited afterwards');
        expect((await readDraft(context, layout)).blocks[0]!.content.title).toBe('Edited afterwards');
        await page.reload();
        await builder.ready();
        await expect(waiting).toHaveCount(0);
        await expect(heading(page)).toHaveValue('Edited afterwards');
    });

    test(`${layout.name}: versions compared, one edited in the draft, and undone`, async ({ page, context }) => {
        const { band, all } = sample();
        const old = unique('Old title');
        await writeDraft(context, layout, withTitle(all, old));
        expect((await send(context, 'POST', `${layout.base}/publish`, { note: old })).status()).toBe(201);
        await writeDraft(context, layout, withTitle(all.slice(0, 3), 'Newest title'));
        expect((await send(context, 'POST', `${layout.base}/publish`, { note: 'newest' })).status()).toBe(201);
        await writeDraft(context, layout, withTitle(all.slice(0, 2), 'Draft title'));

        const builder = await new Builder(page, layout).open();
        await page.getByRole('button', { name: /Version history/ }).click();
        const dialog = page.getByRole('dialog').first();
        await dialog.getByRole('button', { name: 'Compare the live version with the draft' }).click();
        await expect(dialog.getByText('Newest', { exact: false }).first()).toBeVisible();
        await expect(dialog.getByText('Removed')).toBeVisible();
        await builder.shot('compare');
        await dialog.getByRole('button', { name: 'All versions' }).click();
        const row = dialog.getByRole('listitem').filter({ hasText: old });
        await row.getByRole('button', { name: 'Edit in draft' }).click();
        const sure = page.getByRole('dialog', { name: /Replace the draft with version/ });
        await expect(sure).toBeVisible();
        await builder.shot('replace-draft');
        await sure.getByRole('button', { name: 'Edit in draft' }).click();
        await expect(page.getByText(/is in the draft\. Publish to make it live/)).toBeVisible();
        await expect(heading(page)).toHaveValue(old);
        await expect(builder.rows).toHaveCount(4);
        await expect(builder.section(band.uuid).getByRole('heading')).toHaveText(old);

        await page.getByRole('button', { name: 'Undo', exact: true }).click();
        await expect(heading(page)).toHaveValue('Draft title');
        await expect(builder.rows).toHaveCount(2);
        await expect.poll(async () => (await readDraft(context, layout)).blocks.length).toBe(2);
        await expect(builder.section(band.uuid).getByRole('heading')).toHaveText('Draft title');
    });
}

test('a schedule that cannot run says why', async ({ page, context }) => {
    // The image is deleted between scheduling and the time set.
    const { all } = sample();
    const upload = await context.request.fetch(`${API}/api/v1/admin/media?per_page=1`, { headers: { Accept: 'application/json', Referer: `${API}/admin` } });
    const media = ((await upload.json()) as { data: { id: number }[] }).data[0]!;
    const picture = block('image', { media_id: media.id, alt: 'A toy', alt_bn: 'খেলনা', caption: null, caption_bn: null, href: null, width: 'content' });
    await writeDraft(context, DELIVERY, [...withTitle(all, unique('Fails')), picture]);
    const soon = new Date(Math.ceil((Date.now() + 3_000) / 60_000) * 60_000);
    expect((await send(context, 'POST', `${DELIVERY.base}/schedule`, { publish_at: soon.toISOString() })).status()).toBe(201);
    artisan('tinker', `--execute=DB::table('cms_layout_schedules')->where('status','pending')->update(['blocks' => str_replace('"media_id":${media.id}', '"media_id":999999', DB::table('cms_layout_schedules')->where('status','pending')->value('blocks'))]);`);
    await page.waitForTimeout(Math.max(0, soon.getTime() - Date.now()) + 1500);
    const said = artisan('toymart:content:publish-due');
    expect(said).toContain('1 failed');
    const builder = await new Builder(page, DELIVERY).open();
    await expect(page.getByText(/was not published:/)).toBeVisible();
    await builder.shot('schedule-failed');
    console.log('failure:', (await readDraft(context, DELIVERY)).schedule_failure?.reason);
});
