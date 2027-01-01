import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { dropLocks, Builder, DELIVERY, HOME, readDraft, restoreSeed, sample, shot, signIn, watch, writeDraft } from './builder';

/** Dates, long texts, rich text, small windows, Bangla, the keyboard and axe. */

test.beforeEach(async ({ context }) => {
    dropLocks();
    await signIn(context);
    for (const layout of [HOME, DELIVERY]) await restoreSeed(context, layout);
});
test.afterAll(async ({ browser }) => {
    const context = await browser.newContext();
    await signIn(context);
    for (const layout of [HOME, DELIVERY]) await restoreSeed(context, layout);
    await context.close();
});
const heading = (page: Page) => page.getByLabel('Heading (EN)', { exact: true });

async function axe(page: Page, where: string): Promise<void> {
    // The shop inside the frame has its own accessibility suite.
    const { violations } = await new AxeBuilder({ page }).exclude('iframe').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect.soft(violations.map((v) => `${v.id}: ${v.nodes.map((n) => `${n.target.join(' ')} ${n.any[0]?.message ?? ''}`).slice(0, 4).join(' | ')}`), where).toEqual([]);
}

test('invalid dates are held back, explained, and stop a publish', async ({ page, context }) => {
    const { band, all } = sample();
    await writeDraft(context, DELIVERY, all);
    const builder = await new Builder(page, DELIVERY).open();
    await page.getByRole('tab', { name: 'Visibility' }).click();
    const starts = page.locator('[data-field="starts_at"] input');
    const ends = page.locator('[data-field="ends_at"] input');
    await starts.fill('2027-05-02T09:00');
    await builder.saved();
    await ends.fill('2027-05-01T09:00');
    await expect(page.getByText(/These dates are not saved yet/)).toBeVisible();
    await builder.shot('dates-reversed');
    await page.waitForTimeout(1500);
    expect((await readDraft(context, DELIVERY)).blocks[0]!.ends_at).toBeNull();
    expect(new Date((await readDraft(context, DELIVERY)).blocks[0]!.starts_at!).toISOString()).toBe('2027-05-02T03:00:00.000Z');
    await page.getByRole('button', { name: 'Publish', exact: true }).click();
    await expect(page.getByRole('heading', { name: '1 problem to fix' })).toBeVisible();
    await page.locator('section[aria-labelledby="builder-problems"] li button').click();
    await expect(ends).toBeVisible();
    await page.getByRole('button', { name: 'Go back to the saved dates' }).click();
    await expect(ends).toHaveValue('');

    // Half a date, typed by hand.
    await ends.fill('2027-06-01T09:00');
    await builder.saved();
    await ends.focus();
    await page.keyboard.press('Backspace');
    await expect(page.getByText('Enter the full date and time.')).toBeVisible();
    await builder.pick('Common questions');
    await expect(page.getByRole('button', { name: '1 to fix' })).toBeVisible();
    await builder.shot('date-partial');
    await builder.pick('Talk to us');
    await page.getByRole('tab', { name: 'Visibility' }).click();
    await expect(page.getByText('The end date is not complete, so it is not saved.').or(page.getByText('Enter the full date and time.')).first()).toBeVisible();
    await page.getByRole('button', { name: 'Go back to the saved dates' }).click();
    await expect(ends).toHaveValue('2027-06-01T09:00');
    await starts.fill('');
    await builder.saved();
    await expect.poll(async () => (await readDraft(context, DELIVERY)).blocks[0]!.starts_at).toBeNull();
    expect(band.uuid).toBeTruthy();
});

test('a text that is too long: the field stops, and the page keeps it until it is shorter', async ({ page, context }) => {
    const { band, all } = sample();
    await writeDraft(context, DELIVERY, all);
    const builder = await new Builder(page, DELIVERY).open();
    await heading(page).fill('Long '.repeat(80));
    expect((await heading(page).inputValue()).length).toBe(120);
    await expect(page.getByText('This is the limit: 120 characters.')).toBeVisible();
    await builder.saved();

    // Typed on the page, where nothing stops it.
    const title = builder.section(band.uuid).getByRole('heading');
    await builder.type(title, 'Long '.repeat(40).trim());
    await page.keyboard.press('Enter');
    await page.waitForTimeout(1500);
    await builder.shot('too-long');
    const typed = await heading(page).inputValue();
    console.log('typed on the page:', typed.length, 'characters arrived; status', await builder.status.innerText());
    if (typed.length > 120) {
        // Said once, by the error.
        await expect(page.getByText(/^Too long by 79: at most 120 characters\./)).toHaveCount(1);
        await expect(page.getByText(/characters too long/)).toHaveCount(0);
        await expect(page.getByText(/A text is too long, so its section is not saved yet/)).toBeVisible();
    }
    await builder.pick('Common questions');
    await heading(page).fill('Saved all the same');
    await expect.poll(async () => (await readDraft(context, DELIVERY)).blocks[1]!.content.title).toBe('Saved all the same');
    expect(((await readDraft(context, DELIVERY)).blocks[0]!.content.title as string).length).toBeLessThanOrEqual(120);
    await builder.pick('Long Long');
    await heading(page).fill('Short again');
    await builder.saved();
    await expect.poll(async () => (await readDraft(context, DELIVERY)).blocks[0]!.content.title).toBe('Short again');
});

test('rich text on a seeded page: opening changes nothing, and the caret stays while it saves', async ({ page, context }) => {
    const log = watch(page);
    const before = await readDraft(context, DELIVERY);
    const builder = await new Builder(page, DELIVERY).open();
    const editor = page.getByRole('textbox', { name: 'Text (EN)' });
    await expect(editor).toBeVisible();
    await page.waitForTimeout(2000);
    expect((await readDraft(context, DELIVERY)).lock_version).toBe(before.lock_version);

    await editor.locator('p').first().click();
    await page.keyboard.press('End');
    await page.keyboard.press('Home');
    await page.keyboard.type('Hello ', { delay: 30 });
    await builder.saved(); // the answer arrives
    await page.waitForTimeout(1500);
    await page.keyboard.type('again ', { delay: 30 });
    await builder.saved();
    const html = (await readDraft(context, DELIVERY)).blocks[0]!.content.html as string;
    expect(html).toContain('Hello again ');
    // Nothing else of the text changed.
    expect(html.replace('Hello again ', '')).toBe(before.blocks[0]!.content.html);
    await expect(builder.section(before.blocks[0]!.uuid)).toContainText('Hello again');
    await builder.shot('rich-text');
    // Two bursts of typing, two steps back.
    await page.getByRole('button', { name: 'Undo', exact: true }).click();
    await expect(editor).not.toContainText('again');
    await page.getByRole('button', { name: 'Undo', exact: true }).click();
    await expect(editor).not.toContainText('Hello');
    await builder.saved();
    expect((await readDraft(context, DELIVERY)).blocks[0]!.content.html).toBe(before.blocks[0]!.content.html);
    expect(log).toEqual([]);
});

for (const [width, height] of [[390, 800], [820, 1100]] as const) {
    test(`a ${width} px window shows one pane at a time`, async ({ page, context }) => {
        await page.setViewportSize({ width, height });
        const { band, all } = sample();
        await writeDraft(context, HOME, all);
        const builder = await new Builder(page, HOME).open();
        const panes = page.getByRole('navigation', { name: 'Editor parts' });
        await expect(panes.getByRole('button', { name: 'Page', exact: true })).toHaveAttribute('aria-pressed', 'true');
        await page.waitForTimeout(800);
        await builder.shot(`w${width}-page`);
        await builder.click(builder.section(all[1]!.uuid).getByRole('heading')); // the tools cover the first one
        await panes.getByRole('button', { name: 'Details' }).click();
        await expect(heading(page)).toHaveValue('Common questions');
        await panes.getByRole('button', { name: 'Sections' }).click();
        await builder.pick('Talk to us');
        await panes.getByRole('button', { name: 'Details' }).click();
        await expect(heading(page)).toHaveValue('Talk to us');
        await heading(page).fill('From a small window');
        await builder.shot(`w${width}-details`);
        await panes.getByRole('button', { name: 'Sections' }).click();
        await expect(builder.rows).toHaveCount(4);
        await builder.shot(`w${width}-sections`);
        await page.getByRole('tab', { name: 'Add section' }).click();
        await builder.shot(`w${width}-library`);
        await panes.getByRole('button', { name: 'Page', exact: true }).click();
        await expect(builder.section(band.uuid).getByRole('heading')).toHaveText('From a small window');
        // Nothing sticks out sideways.
        expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(0);
        await builder.saved();
        await page.getByRole('button', { name: 'Publish', exact: true }).click();
        await expect(page.getByRole('dialog').getByRole('button', { name: 'Publish to the store' })).toBeVisible();
        await builder.shot(`w${width}-publish`);
    });
}

test('English and Bangla texts are on tabs of their own, and follow the preview language', async ({ page, context }) => {
    const { all } = sample();
    await writeDraft(context, DELIVERY, all);
    const builder = await new Builder(page, DELIVERY).open();
    const bangla = page.getByLabel('শিরোনাম (বাংলা)', { exact: true });
    await expect(heading(page)).toHaveValue('Talk to us');
    await expect(bangla).toHaveCount(0);

    await page.getByRole('tab', { name: 'বাংলা', exact: true }).click();
    await expect(heading(page)).toHaveCount(0);
    await bangla.fill('আমাদের ফোন করুন');
    await builder.saved();
    expect((await readDraft(context, DELIVERY)).blocks[0]!.content).toMatchObject({ title: 'Talk to us', title_bn: 'আমাদের ফোন করুন' });
    await builder.shot('texts-bangla');
    await axe(page, 'Bangla texts');

    // The choice holds for the next section, and the preview's language brings its own.
    await builder.pick('Common questions');
    await expect(bangla).toHaveValue('সাধারণ প্রশ্ন');
    await builder.language('EN');
    await builder.language('বাং');
    await expect(bangla).toBeVisible();
    await builder.language('EN');
    await expect(heading(page)).toHaveValue('Common questions');
    await builder.shot('texts-english');
});

test('the admin in Bangla', async ({ page, context }) => {
    const { all } = sample();
    await writeDraft(context, DELIVERY, all);
    await page.addInitScript(() => localStorage.setItem('tm-admin-locale', 'bn'));
    await page.goto(DELIVERY.url);
    await page.getByRole('button', { name: 'বাং', exact: true }).click().catch(() => undefined);
    const builder = new Builder(page, DELIVERY);
    await builder.ready();
    await page.waitForTimeout(1500);
    await shot(page, 'admin-bn');
    await expect(page.locator('html')).toHaveAttribute('lang', 'bn');
    await axe(page, 'builder in Bangla');
    await page.locator('[role="tablist"] [role="tab"]').nth(1).click();
    await shot(page, 'admin-bn-library');
    await axe(page, 'library in Bangla');
    await page.locator('main > div').first().getByRole('button').last().click();
    await expect(page.getByRole('dialog').getByRole('checkbox')).toBeVisible();
    await shot(page, 'admin-bn-publish');
    await axe(page, 'publish dialog in Bangla');
    // No English left over, and no Bengali digits (rules 35 and 36).
    const text = await page.getByRole('dialog').innerText();
    const content = ['Delivery policy', 'Delivery questions']; // what the page itself says: which of it is listed depends on what changed since the last publish
    expect.soft(text).not.toMatch(/[০-৯]/);
    expect.soft((text.match(/[A-Za-z]{4,}(?: [A-Za-z]{3,})+/g) ?? []).filter((words) => !content.includes(words)), 'English in the Bangla dialog').toEqual([]);
});

test('axe: the builder, its panels and dialogs', async ({ page, context }) => {
    const { all } = sample();
    await writeDraft(context, HOME, all);
    const builder = await new Builder(page, HOME).open();
    await axe(page, 'outline and content');
    await page.getByRole('tab', { name: 'Style' }).click();
    await axe(page, 'style');
    await page.getByRole('tab', { name: 'Visibility' }).click();
    await axe(page, 'visibility');
    await page.getByRole('tab', { name: 'Add section' }).click();
    await axe(page, 'library');
    await builder.shot('library');
    await page.getByRole('button', { name: 'Publish', exact: true }).click();
    await expect(page.getByRole('dialog').getByRole('checkbox')).toBeVisible();
    await axe(page, 'publish dialog');
    await page.getByRole('dialog').getByRole('radio', { name: 'Set a date and time' }).check();
    await axe(page, 'schedule form');
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: /Version history/ }).click();
    await expect(page.getByRole('dialog').getByRole('listitem').first()).toBeVisible();
    await axe(page, 'version history');
    await page.getByRole('button', { name: 'Compare the live version with the draft' }).click();
    await expect(page.getByRole('dialog').getByText('No differences').or(page.getByRole('dialog').getByText(/^(Added|Removed|Changed)$/)).first()).toBeVisible();
    await page.waitForTimeout(800);
    await axe(page, 'compare');
});

test('keyboard only: list, toolbar and dialogs', async ({ page, context }) => {
    const { faq, band, all } = sample();
    await writeDraft(context, DELIVERY, all);
    const builder = await new Builder(page, DELIVERY).open();
    const order = async () => (await readDraft(context, DELIVERY)).blocks.map((b) => b.uuid);
    const focused = () => page.evaluate(() => (document.activeElement?.getAttribute('aria-label') ?? document.activeElement?.textContent ?? '').trim().slice(0, 60));

    // Every control of a row can be reached with Tab, in order.
    await page.getByRole('tab', { name: 'Outline' }).focus();
    const seen: string[] = [];
    for (let i = 0; i < 9; i++) {
        await page.keyboard.press('Tab');
        seen.push(await focused());
    }
    expect(seen.slice(0, 6)).toEqual(['Add section', 'Reorder Talk to us', 'Talk to usText', 'Hide Talk to us', 'More actions for Talk to us', 'Reorder Common questions']);

    await builder.pick('Talk to us'); // chosen for real: see defects.spec.ts
    await builder.rows.nth(0).getByRole('button', { name: /^More actions/ }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('menu')).toBeVisible();
    await builder.shot('row-menu');
    await page.keyboard.press('Enter'); // Move down
    await expect.poll(order).toEqual([faq.uuid, band.uuid, all[2]!.uuid, all[3]!.uuid]);

    // The toolbar of the canvas.
    await builder.toolbar.getByRole('button').first().focus();
    await page.keyboard.press('ArrowUp');
    await expect.poll(order).toEqual(all.map((b) => b.uuid));
    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('Enter'); // Duplicate
    await expect.poll(async () => (await order()).length).toBe(5);

    // The publish dialog: the focus goes in, stays in, and comes back.
    const publish = page.getByRole('button', { name: 'Publish', exact: true });
    await builder.saved();
    await publish.focus();
    await page.keyboard.press('Enter');
    const dialog = page.getByRole('dialog');
    await expect(dialog.getByRole('checkbox')).toBeVisible();
    for (let i = 0; i < 14; i++) {
        await page.keyboard.press('Tab');
        expect(await page.evaluate(() => document.activeElement === document.body || Boolean(document.activeElement?.closest('dialog'))), `Tab ${i}`).toBe(true);
    }
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(publish).toBeFocused();
});

test('a dark admin', async ({ page, context }) => {
    const { all } = sample();
    await writeDraft(context, HOME, all);
    await page.addInitScript(() => localStorage.setItem('tm-admin-theme', 'admin-dark'));
    const builder = await new Builder(page, HOME).open();
    await page.waitForTimeout(800);
    await builder.shot('dark');
    await axe(page, 'dark builder');
    await page.getByRole('tab', { name: 'Add section' }).click();
    await builder.shot('dark-library');
    await axe(page, 'dark library');
    await page.getByRole('button', { name: 'Publish', exact: true }).click();
    await expect(page.getByRole('dialog').getByRole('checkbox')).toBeVisible();
    await builder.shot('dark-publish');
    await axe(page, 'dark publish dialog');
});
