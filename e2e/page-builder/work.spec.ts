import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Browser, type BrowserContext, type Page } from '@playwright/test';
import { dropLocks, Builder, DELIVERY, EDITOR, HOME, OWNER, readDraft, RETURNS, sample, shot, signIn, SHOP, watch, writeDraft, type Draft, type Layout } from './builder';

/** Saving: autosave, reload, lost work, two people, conflicts, the preview's own token. */

const USED = [HOME, DELIVERY, RETURNS];
const seeded = new Map<Layout, Draft>();
test.beforeEach(async ({ context }) => {
    dropLocks();
    await signIn(context);
    for (const layout of USED) if (!seeded.has(layout)) seeded.set(layout, await readDraft(context, layout));
});
test.afterAll(async ({ browser }) => {
    const context = await browser.newContext();
    await signIn(context);
    for (const [layout, draft] of seeded) await writeDraft(context, layout, draft.blocks);
    await context.close();
});

const second = async (browser: Browser, email = EDITOR): Promise<{ context: BrowserContext; page: Page }> => {
    const context = await browser.newContext({ viewport: { width: 1600, height: 1000 }, timezoneId: 'Asia/Dhaka' });
    await signIn(context, email);
    return { context, page: await context.newPage() };
};
const heading = (page: Page) => page.getByLabel('Heading (EN)', { exact: true });

for (const layout of [HOME, DELIVERY]) {
    test(`${layout.name}: autosave survives a reload, and unsent work survives a closed tab`, async ({ page, context }) => {
        const { all } = sample();
        await writeDraft(context, layout, all);
        const builder = await new Builder(page, layout).open();
        await heading(page).fill('Saved title');
        await builder.saved();
        await page.reload();
        await builder.ready();
        await expect(heading(page)).toHaveValue('Saved title');

        // The server cannot be reached; the tab closes with work in it.
        await page.route('**/draft', (route) => route.abort());
        await heading(page).fill('Never sent');
        await expect(page.getByText('The draft cannot be saved right now.')).toBeVisible();
        await builder.shot('offline');
        await page.close({ runBeforeUnload: false });
        expect((await readDraft(context, layout)).blocks[0]!.content.title).toBe('Saved title');

        const again = await context.newPage();
        const back = new Builder(again, layout);
        await back.open();
        await expect(again.getByText(/had not reached the server/)).toBeVisible();
        await expect(heading(again)).toHaveValue('Never sent');
        await back.shot('recovered');
        await expect.poll(async () => (await readDraft(context, layout)).blocks[0]!.content.title).toBe('Never sent');
        await expect(back.canvas.getByRole('heading', { name: 'Never sent' })).toBeVisible();
        await again.getByRole('button', { name: 'Undo', exact: true }).click();
        await expect(heading(again)).toHaveValue('Saved title');
        await back.saved();
    });

    test(`${layout.name}: work that no longer fits the draft waits for a decision`, async ({ page, context }) => {
        const { all } = sample();
        await writeDraft(context, layout, all);
        await new Builder(page, layout).open();
        await page.route('**/draft', (route) => route.abort());
        await heading(page).fill('My lost title');
        await expect(page.getByText('The draft cannot be saved right now.')).toBeVisible();
        await page.close({ runBeforeUnload: false });
        await writeDraft(context, layout, all.map((b, i) => (i ? b : { ...b, content: { ...b.content, title: 'Newer title' } })));

        const again = await context.newPage();
        const back = await new Builder(again, layout).open();
        await expect(again.getByText(/This browser still has your version from/)).toBeVisible();
        await expect(heading(again)).toHaveValue('Newer title');
        await back.shot('outdated');
        await again.getByRole('button', { name: 'Use my version' }).click();
        await again.getByRole('dialog').getByRole('button', { name: 'Use my version' }).click();
        await expect(heading(again)).toHaveValue('My lost title');
        await expect.poll(async () => (await readDraft(context, layout)).blocks[0]!.content.title).toBe('My lost title');
    });
}

test('two people: the lock, following, taking over, and back', async ({ page, context, browser }) => {
    const layout = DELIVERY;
    const { band, all } = sample();
    await writeDraft(context, layout, all);
    const mine = await new Builder(page, layout).open();
    const other = await second(browser);
    await other.page.clock.install();
    const theirs = await new Builder(other.page, layout).open();

    await expect(other.page.getByText(/Mominul Islam is editing these sections/)).toBeVisible();
    await expect(theirs.toolbar).toHaveCount(0);
    await expect(heading(other.page)).toBeDisabled();
    await expect(other.page.getByRole('tab', { name: 'Add section' })).toHaveCount(0);
    await theirs.section(band.uuid).getByRole('heading').click();
    await expect(theirs.canvas.locator('[contenteditable]')).toHaveCount(0);
    await theirs.shot('locked');

    // Saved changes arrive with the next heartbeat.
    await heading(page).fill('Seen by both');
    await mine.saved();
    await other.page.clock.fastForward(31_000);
    await expect(heading(other.page)).toHaveValue('Seen by both');
    await expect(theirs.section(band.uuid).getByRole('heading')).toHaveText('Seen by both');

    await other.page.getByRole('button', { name: 'Take over' }).click();
    await expect(heading(other.page)).toBeEnabled();
    await expect(other.page.getByText(/is editing these sections/)).toHaveCount(0);
    await heading(other.page).fill('Taken over');
    await theirs.saved();

    // The first editor hears of it: by the heartbeat, or at the latest when a save is refused.
    await heading(page).fill('Too late');
    await expect(page.getByText(/Tanvir Ahmed.* is editing these sections/)).toBeVisible({ timeout: 45_000 });
    await expect(heading(page)).toBeDisabled();
    await mine.shot('lost-lock');
    expect((await readDraft(context, layout)).blocks[0]!.content.title).toBe('Taken over');
    await expect(heading(page)).toHaveValue('Taken over');

    // The other leaves: this one edits again, and its own words are offered back.
    await other.context.close();
    await page.getByRole('button', { name: 'Take over' }).click();
    await expect(heading(page)).toBeEnabled();
    await expect(page.getByText(/This browser still has your version from/)).toBeVisible();
    await mine.shot('back');
});

for (const choice of ['theirs', 'mine'] as const) {
    test(`a conflict, and ${choice} is kept`, async ({ page, context, browser }) => {
        const layout = choice === 'mine' ? HOME : DELIVERY;
        const { band, all } = sample();
        await writeDraft(context, layout, all);
        const builder = await new Builder(page, layout).open();
        const other = await second(browser);
        await writeDraft(other.context, layout, all.slice(0, 3).map((b, i) => (i ? b : { ...b, content: { ...b.content, title: 'Theirs' } })));

        await heading(page).fill('Mine');
        const dialog = page.getByRole('dialog');
        await expect(dialog.getByRole('heading', { name: /Tanvir Ahmed.* saved a newer draft/ })).toBeVisible();
        await builder.shot(`conflict-${choice}`);
        expect((await new AxeBuilder({ page }).exclude('iframe').analyze()).violations.map((v) => v.id)).toEqual([]);
        await page.keyboard.press('Escape');
        await expect(dialog).toBeVisible();
        if (choice === 'theirs') {
            await dialog.getByRole('button', { name: 'Load the saved version' }).click();
            await expect(dialog).toHaveCount(0);
            await expect(heading(page)).toHaveValue('Theirs');
            await expect(builder.rows).toHaveCount(3);
            await expect(builder.section(band.uuid).getByRole('heading')).toHaveText('Theirs');
            await expect(page.getByText(/This browser still has your version from/)).toBeVisible();
            await page.getByRole('button', { name: 'Discard it' }).click();
            await expect(page.getByText(/This browser still has your version from/)).toHaveCount(0);
        } else {
            await dialog.getByRole('button', { name: 'Keep my version' }).click();
            await dialog.getByRole('button', { name: 'Save mine over it' }).click();
            await expect(dialog).toHaveCount(0);
            await builder.saved();
            const now = await readDraft(context, layout);
            expect(now.blocks).toHaveLength(4);
            expect(now.blocks[0]!.content.title).toBe('Mine');
            await expect(builder.section(band.uuid).getByRole('heading')).toHaveText('Mine');
        }
        await other.context.close();
    });
}

test('the preview token is renewed under an open page', async ({ page, context }) => {
    const log = watch(page);
    const { band, all } = sample();
    await writeDraft(context, HOME, all);
    await page.clock.install();
    const builder = await new Builder(page, HOME).open();
    const src = await page.locator('main iframe:not([hidden])').getAttribute('src');
    const cookie = async () => (await context.cookies(SHOP)).find((c) => c.name === 'tm_home_preview')?.value;
    const first = await cookie();
    expect(first).toBeTruthy();

    // As if the ten minutes were over: the cookie is gone, and the admin's own clock asks for a new one.
    await context.clearCookies({ name: 'tm_home_preview' });
    await page.clock.fastForward(8 * 60_000 + 5_000);
    await expect.poll(cookie, { timeout: 30_000 }).toBeTruthy();
    expect(await cookie()).not.toBe(first);
    expect(await page.locator('main iframe:not([hidden])').getAttribute('src')).toBe(src);

    await heading(page).fill('After the renewal');
    await builder.saved();
    await expect(builder.section(band.uuid).getByRole('heading')).toHaveText('After the renewal');
    await builder.type(builder.section(band.uuid).getByRole('heading'), 'Still editable');
    await page.keyboard.press('Enter');
    await expect.poll(async () => (await readDraft(context, HOME)).blocks[0]!.content.title).toBe('Still editable');
    expect(log).toEqual([]);
});

test('two tabs on two pages keep their own draft', async ({ page, context }) => {
    const first = sample();
    const other = sample();
    await writeDraft(context, DELIVERY, first.all);
    await writeDraft(context, RETURNS, other.all);
    const left = await new Builder(page, DELIVERY).open();
    const tab = await context.newPage();
    const right = await new Builder(tab, RETURNS).open();

    await heading(tab).fill('Returns title');
    await right.saved();
    await expect(right.section(other.band.uuid).getByRole('heading')).toHaveText('Returns title');
    // The first tab's page now redraws with the cookie both share.
    await page.bringToFront();
    await heading(page).fill('Delivery title');
    await left.saved();
    await shot(page, 'two-tabs-first');
    await expect(left.section(first.band.uuid).getByRole('heading')).toHaveText('Delivery title');
    await expect(left.canvas.locator('[data-block-id]')).toHaveCount(4);
    await tab.bringToFront();
    await heading(tab).fill('Returns title 2');
    await expect(right.section(other.band.uuid).getByRole('heading')).toHaveText('Returns title 2');
    expect((await readDraft(context, DELIVERY)).blocks[0]!.content.title).toBe('Delivery title');
    expect((await readDraft(context, RETURNS)).blocks[0]!.content.title).toBe('Returns title 2');
});

test('the same page in two tabs of one person', async ({ page, context }) => {
    const { all } = sample();
    await writeDraft(context, DELIVERY, all);
    await new Builder(page, DELIVERY).open();
    const tab = await context.newPage();
    await new Builder(tab, DELIVERY).open();
    await expect(tab.getByText('You have these sections open for editing in another tab or window.')).toBeVisible();
    await shot(tab, 'same-page-two-tabs');
    await tab.getByRole('button', { name: 'Take over' }).click();
    await expect(heading(tab)).toBeEnabled();
});

test('signed out in the middle: the work is kept', async ({ page, context }) => {
    const { all } = sample();
    await writeDraft(context, DELIVERY, all);
    await new Builder(page, DELIVERY).open();
    await context.clearCookies({ name: /session/ });
    await heading(page).fill('Typed after the session ended');
    await page.waitForTimeout(3000);
    await shot(page, 'signed-out');
    await expect(page.getByRole('heading', { name: 'Welcome back' })).toBeVisible();
    await page.getByLabel('Email').fill(OWNER);
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Sign in' }).click();
    await new Builder(page, DELIVERY).ready();
    await shot(page, 'signed-in-again');
    // Its own lock from before is in the way for 90 seconds (defects.spec.ts); the text is not lost.
    const takeOver = page.getByRole('button', { name: 'Take over' });
    if (await takeOver.isVisible()) await takeOver.click();
    const mine = page.getByRole('button', { name: 'Use my version' });
    if (await mine.isVisible()) await mine.click();
    await expect(heading(page)).toHaveValue('Typed after the session ended');
    await expect.poll(async () => (await readDraft(context, DELIVERY)).blocks[0]!.content.title).toBe('Typed after the session ended');
});
