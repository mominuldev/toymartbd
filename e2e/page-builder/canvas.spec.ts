import { expect, test } from '@playwright/test';
import { dropLocks, Builder, DELIVERY, HOME, readDraft, sample, signIn, watch, writeDraft, type Draft, type Layout } from './builder';

/** Canvas: select, type, toolbar, drag, keys. The page and the language in every combination. */

const CASES = [HOME, DELIVERY].flatMap((layout) => (['EN', 'বাং'] as const).map((language) => ({ layout, language })));
const seeded = new Map<Layout, Draft>();

test.beforeEach(async ({ context }) => {
    dropLocks();
    await signIn(context);
    for (const layout of [HOME, DELIVERY]) if (!seeded.has(layout)) seeded.set(layout, await readDraft(context, layout));
});
test.afterAll(async ({ browser }) => {
    const context = await browser.newContext();
    await signIn(context);
    for (const [layout, draft] of seeded) await writeDraft(context, layout, draft.blocks);
    await context.close();
});

for (const { layout, language } of CASES) {
    const bn = language !== 'EN';
    const name = `${layout.name} ${bn ? 'bn' : 'en'}`;
    const key = (field: string) => (bn ? `${field}_bn` : field);

    test(`${name}: outlines, select, and a click opens the field`, async ({ page, context }) => {
        const log = watch(page);
        const { band, faq, why, text, all } = sample();
        await writeDraft(context, layout, all);
        const builder = await new Builder(page, layout).open({ language });
        for (const device of ['Desktop', 'Tablet', 'Mobile']) {
            await page.getByRole('button', { name: device, exact: true }).click();
            const width = { Desktop: 1280, Tablet: 768, Mobile: 390 }[device];
            await expect.poll(() => builder.canvas.locator('html').evaluate(() => innerWidth)).toBe(width);

            const title = bn ? 'আমাদের সাথে কথা বলুন' : 'Talk to us';
            await builder.click(builder.section(band.uuid).getByText(title));
            await expect(builder.toolbar).toBeVisible();
            await expect(builder.toolbar.getByRole('button')).toHaveCount(6);
            const field = page.getByLabel(bn ? 'শিরোনাম (বাংলা)' : 'Heading (EN)', { exact: true });
            await expect(field).toHaveValue(title);
            await expect(builder.canvas.locator('[contenteditable]')).toHaveCount(1);
            await page.keyboard.press('Escape');

            // A question is a control of the page: it selects and opens its field, and cannot be typed in.
            await builder.click(builder.section(faq.uuid).getByText(bn ? 'এটা কি নিরাপদ?' : 'Is it safe?').first());
            await expect(page.getByLabel(bn ? 'প্রশ্ন (বাংলা)' : 'Question (EN)', { exact: true })).toHaveValue(bn ? 'এটা কি নিরাপদ?' : 'Is it safe?');
            await expect(builder.canvas.locator('[contenteditable]')).toHaveCount(0);

            await builder.click(builder.section(why.uuid).getByText('Pay on delivery'));
            await expect(page.getByRole('heading', { level: 2, name: 'Numbered cards' })).toBeVisible();
            await page.keyboard.press('Escape');
            await builder.click(builder.section(text.uuid).getByText(bn ? 'শুধু আসল খেলনা।' : 'Real toys only.'));
            await expect(page.getByRole('heading', { level: 2, name: 'Rich text' })).toBeVisible();

            // The outline and the tools stay inside the frame.
            const bar = (await builder.toolbar.boundingBox())!;
            const frame = (await page.locator('main iframe:not([hidden])').boundingBox())!;
            expect(bar.x).toBeGreaterThanOrEqual(frame.x - 1);
            expect(bar.x + bar.width).toBeLessThanOrEqual(frame.x + frame.width + 1);
            await builder.shot(`${bn ? 'bn' : 'en'}-select-${device.toLowerCase()}`);
        }
        await builder.saved();
        expect((await readDraft(context, layout)).blocks.map((b) => b.content)).toEqual(all.map((b) => expect.objectContaining(b.content)));
        expect(log).toEqual([]);
    });

    test(`${name}: typing on the page lands in the right field, through a refresh`, async ({ page, context }) => {
        const log = watch(page);
        const { band, why, all } = sample();
        const before = await writeDraft(context, layout, all);
        const builder = await new Builder(page, layout).open({ language });

        // In and out of two fields, one of them showing English for want of Bangla: nothing changes.
        await builder.click(builder.section(band.uuid).getByText(bn ? 'আমাদের সাথে' : 'Talk to us'));
        await builder.click(builder.section(why.uuid).getByText('How to order'));
        await builder.click(builder.section(band.uuid).getByText(bn ? 'আমরা প্রতিদিন' : 'We answer'));
        await page.keyboard.press('Enter');
        await page.waitForTimeout(1500);
        expect((await readDraft(context, layout)).lock_version).toBe(before.lock_version);

        const words = bn ? 'শিশুর হাসি, আমাদের খুশি ১০০%' : 'Call us any time';
        const more = bn ? ' — ক্ষ্ম জ্ঞ' : ' you like';
        const title = builder.section(band.uuid).getByRole('heading');
        await builder.type(title, words);
        // The autosave answers and asks for a redraw while the field is still open.
        await page.waitForResponse((r) => r.url().endsWith('/draft') && r.request().method() === 'PUT' && r.ok());
        await page.waitForTimeout(1200);
        await expect(builder.canvas.locator('[contenteditable]')).toBeFocused();
        await page.keyboard.type(more, { delay: 15 });
        await expect(title).toHaveText(words + more);
        await expect(page.getByLabel(bn ? 'শিরোনাম (বাংলা)' : 'Heading (EN)', { exact: true })).toHaveValue(words + more);
        await page.keyboard.press('Enter');
        await builder.saved();
        await page.waitForTimeout(1500); // the redraw that waited
        await expect(title).toHaveText(words + more);

        await builder.type(builder.section(why.uuid).getByText('Choose a toy'), bn ? 'খেলনা বাছুন' : 'Pick a toy');
        await page.keyboard.press('Enter');
        await expect.poll(async () => (await readDraft(context, layout)).blocks[2]!.content.items[0]).toMatchObject(
            bn ? { title: 'Choose a toy', title_bn: 'খেলনা বাছুন', body: 'Any toy.', body_bn: null } : { title: 'Pick a toy', title_bn: null },
        );
        const after = (await readDraft(context, layout)).blocks[0]!.content;
        expect(after[key('title')]).toBe(words + more);
        expect(after[bn ? 'title' : 'title_bn']).toBe(band.content[bn ? 'title' : 'title_bn']);
        expect(JSON.stringify(await readDraft(context, layout))).not.toMatch(/[\u2060-\u2064\u200b]/);
        await builder.shot(`${bn ? 'bn' : 'en'}-typed`);
        expect(log).toEqual([]);
    });
}

for (const layout of [HOME, DELIVERY]) {
    test(`${layout.name}: toolbar, undo and redo, also after a save`, async ({ page, context }) => {
        const log = watch(page);
        const { band, faq, why, text, all } = sample();
        await writeDraft(context, layout, all);
        const builder = await new Builder(page, layout).open();
        const order = async () => (await readDraft(context, layout)).blocks.map((b) => b.uuid);
        const shown = () => builder.canvas.locator('[data-block-id]').evaluateAll((els) => els.map((el) => el.getAttribute('data-block-id')));
        const start = all.map((b) => b.uuid);

        await builder.pick('How to order');
        await expect(builder.toolbar).toBeVisible();
        await builder.tool('up').click();
        await expect.poll(order).toEqual([band.uuid, why.uuid, faq.uuid, text.uuid]);
        await expect.poll(shown).toEqual([band.uuid, why.uuid, faq.uuid, text.uuid]);
        await builder.tool('down').click();
        await expect.poll(order).toEqual(start);
        await expect.poll(shown).toEqual(start);

        await builder.tool('duplicate').click();
        await expect.poll(async () => (await order()).length).toBe(5);
        await expect.poll(async () => (await shown()).length).toBe(5);
        const copy = (await order())[3]!;
        expect(start).not.toContain(copy);
        await expect(builder.canvas.locator(`[data-tm-frame="${copy}"][data-kind="selected"]`)).toBeAttached();

        await builder.tool('toggle').click();
        await expect(page.locator('aside[data-theme="admin-dark"]')).toHaveCount(0); // the admin menu makes room for the page
        const dimmed = builder.canvas.locator(`[data-block-id="${copy}"][data-tm-hidden]`);
        await expect(dimmed).toHaveCSS('opacity', '0.4'); // the section itself, not a card in its place
        await expect(dimmed.locator('[data-tm-placeholder]')).toHaveCount(0);
        expect((await readDraft(context, layout)).blocks[3]!.is_enabled).toBe(false);
        await builder.shot('hidden');
        await builder.tool('toggle').click();
        await expect(builder.section(copy)).toHaveCSS('opacity', '1');

        await builder.tool('remove').click();
        await expect.poll(order).toEqual(start);
        await expect.poll(shown).toEqual(start);
        await expect(page.getByText(/deleted\. Undo brings it back\./)).toBeVisible();
        await builder.shot('removed');

        // All of it was saved. Undo brings the copy back under its own identity, then takes each step back.
        const undo = page.getByRole('button', { name: 'Undo', exact: true });
        const redo = page.getByRole('button', { name: 'Redo', exact: true });
        await undo.click();
        await expect.poll(order).toEqual([band.uuid, faq.uuid, why.uuid, copy, text.uuid]);
        await expect.poll(shown).toEqual([band.uuid, faq.uuid, why.uuid, copy, text.uuid]);
        await undo.click(); // shown → hidden
        await undo.click(); // hidden → shown
        await undo.click(); // duplicate
        await expect.poll(order).toEqual(start);
        await undo.click(); // down
        await expect.poll(order).toEqual([band.uuid, why.uuid, faq.uuid, text.uuid]);
        await undo.click(); // up
        await expect.poll(order).toEqual(start);
        await expect(undo).toBeDisabled();
        for (let i = 0; i < 6; i++) await redo.click();
        await expect(redo).toBeDisabled();
        await builder.saved();
        expect(await order()).toEqual(start);
        expect(log).toEqual([]);
    });

    test(`${layout.name}: keys in the canvas and in the admin`, async ({ page, context }) => {
        const { band, all } = sample();
        await writeDraft(context, layout, all);
        const builder = await new Builder(page, layout).open();
        const title = builder.section(band.uuid).getByRole('heading');
        const field = page.getByLabel('Heading (EN)', { exact: true });
        const stored = async () => (await readDraft(context, layout)).blocks[0]!.content.title;

        // Save from the canvas, sooner than the autosave pause.
        await builder.type(title, 'From the canvas');
        const saving = page.waitForRequest((r) => r.url().endsWith('/draft') && r.method() === 'PUT', { timeout: 700 });
        await page.keyboard.press('ControlOrMeta+s');
        await saving;
        await expect.poll(stored).toBe('From the canvas');
        await page.keyboard.press('Enter');

        // Undo and redo while the focus is in the canvas, outside a text.
        await builder.toolbar.getByRole('button').first().focus();
        await page.keyboard.press('ControlOrMeta+z');
        await expect(field).toHaveValue('Talk to us');
        await expect(title).toHaveText('Talk to us');
        await expect.poll(stored).toBe('Talk to us');
        await page.keyboard.press('ControlOrMeta+Shift+z');
        await expect(field).toHaveValue('From the canvas');
        await expect(title).toHaveText('From the canvas');
        await expect.poll(stored).toBe('From the canvas');

        // The same from the panel's field.
        await field.fill('From the panel');
        await page.keyboard.press('ControlOrMeta+s');
        await expect.poll(stored).toBe('From the panel');
        await expect(title).toHaveText('From the panel');
        await page.keyboard.press('ControlOrMeta+z');
        await expect(field).toHaveValue('From the canvas');
        await expect(title).toHaveText('From the canvas');
        await page.keyboard.press('ControlOrMeta+Shift+z');
        await expect(field).toHaveValue('From the panel');
        await expect.poll(stored).toBe('From the panel');
    });

    test(`${layout.name}: drag on the canvas, from the library, and in the list`, async ({ page, context }) => {
        const { band, faq, why, text, all } = sample();
        await writeDraft(context, layout, all);
        const builder = await new Builder(page, layout).open();
        const order = async () => (await readDraft(context, layout)).blocks.map((b) => b.uuid);
        const start = all.map((b) => b.uuid);

        for (const device of ['Desktop', 'Mobile']) {
            await page.getByRole('button', { name: device, exact: true }).click();
            await builder.pick('Common questions');
            await builder.pick('Talk to us');
            await expect(builder.toolbar).toBeVisible();
            await builder.still();
            // The grip, down past the middle of the questions.
            const grip = (await builder.canvas.locator('[data-grip]').boundingBox())!;
            await page.mouse.move(grip.x + grip.width / 2, grip.y + grip.height / 2);
            await page.mouse.down();
            // Near its edges the page scrolls under the drag: first to the middle, then to the place.
            await page.mouse.move(grip.x, 500, { steps: 8 });
            await builder.still();
            const target = (await builder.section(faq.uuid).boundingBox())!;
            await page.mouse.move(grip.x, target.y + target.height - 6, { steps: 8 });
            await expect(builder.canvas.locator('[data-tm-line]')).toBeVisible();
            await builder.shot(`drag-canvas-${device.toLowerCase()}`);
            await page.mouse.up();
            await expect.poll(order).toEqual([faq.uuid, band.uuid, why.uuid, text.uuid]);
            await page.getByRole('button', { name: 'Undo', exact: true }).click();
            await expect.poll(order).toEqual(start);
            await expect.poll(() => builder.canvas.locator('[data-block-id]').first().getAttribute('data-block-id')).toBe(band.uuid);

            // A new section from the library, onto the line between the questions and the cards.
            await page.getByRole('tab', { name: 'Add section' }).click();
            await page.getByRole('searchbox').fill('feature');
            const item = (await page.getByRole('button', { name: 'Add Feature tiles' }).boundingBox())!;
            const gap = (await builder.section(faq.uuid).boundingBox())!;
            await page.mouse.move(item.x + 20, item.y + 20);
            await page.mouse.down();
            await page.mouse.move(gap.x + gap.width / 2, gap.y + gap.height - 4, { steps: 10 });
            await expect(builder.canvas.locator('[data-tm-line]')).toContainText('Feature tiles');
            await builder.shot(`drag-library-${device.toLowerCase()}`);
            await page.mouse.up();
            await expect.poll(async () => (await readDraft(context, layout)).blocks.map((b) => b.type)).toEqual(['cta_band', 'faq', 'feature_tiles', 'numbered_cards', 'rich_text']);
            await expect(builder.canvas.locator('[data-tm-line]')).toHaveCount(0);
            await page.getByRole('button', { name: 'Undo', exact: true }).click();
            await expect.poll(order).toEqual(start);
            await page.getByRole('tab', { name: 'Outline' }).click();
        }

        // The list: by mouse …
        await builder.rows.nth(3).dragTo(builder.rows.nth(0));
        await expect.poll(order).toEqual([text.uuid, band.uuid, faq.uuid, why.uuid]);
        // … and by keyboard.
        await builder.rows.nth(0).getByRole('button', { name: /^Reorder/ }).focus();
        for (const key of ['Space', 'ArrowDown', 'ArrowDown', 'ArrowDown']) await page.keyboard.press(key);
        await expect(page.getByText(/moved to position 4 of 4/)).toBeAttached();
        await page.keyboard.press('Space');
        await expect.poll(order).toEqual(start);
        await builder.rows.nth(0).getByRole('button', { name: /^Reorder/ }).focus();
        for (const key of ['Space', 'ArrowDown', 'Escape']) await page.keyboard.press(key);
        await page.waitForTimeout(1500);
        expect(await order()).toEqual(start);
    });
}
