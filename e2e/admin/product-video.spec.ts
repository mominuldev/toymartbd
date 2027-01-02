import { expect, test } from '@playwright/test';

// The product's video in the image list: uploaded from the edit page, replaced without removing the
// first one (by an H.264 file in a QuickTime container, as CapCut exports), dragged, and kept.
const shots = process.env.SHOTS_DIR;

const box = (type: string, body: Buffer) => Buffer.concat([Buffer.from([0, 0, (body.length + 8) >> 8, (body.length + 8) & 255]), Buffer.from(type, 'latin1'), body]);
const video = (brand: string) =>
    Buffer.concat([box('ftyp', Buffer.from(`${brand}\0\0\x02\0${brand}`, 'latin1')), box('mdat', Buffer.alloc(200, 1)), box('moov', Buffer.from('stsdavc1'.padEnd(64, '\0'), 'latin1'))]);

test('the image list: video upload, drag, replace from the library and delete, all kept only by the save', async ({ page }) => {
    await page.addInitScript(() => {
        const animate = Element.prototype.animate;
        Element.prototype.animate = function (...args) {
            if (this.tagName === 'LI') document.documentElement.dataset.slides = String(Number(document.documentElement.dataset.slides ?? 0) + 1);
            return animate.apply(this, args);
        };
    });
    await page.goto('/admin/products');
    await page.getByLabel('Email').fill('mominulfed@gmail.com');
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Sign in' }).click();
    await page.getByRole('link', { name: 'Add product' }).click();
    await page.getByLabel('Name (English)').fill('Video Robot');
    await page.getByLabel('Category', { exact: true }).selectOption({ label: 'Puzzles & Games' });
    await page.getByRole('textbox', { name: /^(Selling price|Price)/ }).first().fill('999');
    await page.getByRole('button', { name: 'Create product' }).click();
    await expect(page).toHaveURL(/\/admin\/products\/\d+/);

    const list = page.getByRole('region', { name: 'Product images' });
    const chooseFile = async (button: string, name: string, buffer: Buffer, mimeType: string) => {
        const chooser = page.waitForEvent('filechooser');
        await list.getByRole('button', { name: new RegExp(`^${button}`) }).click({ timeout: 10_000 });
        await (await chooser).setFiles({ name, mimeType, buffer });
    };
    await chooseFile('Add images or a video', 'first.mp4', video('isom'), 'video/mp4');
    await expect(list.getByText('first.mp4')).toBeVisible();
    await chooseFile('Add images or replace the video', 'capcut.mov', video('qt  '), 'video/quicktime');
    await expect(list.getByText('capcut.mp4')).toBeVisible();
    await expect(list.getByText('first.mp4')).toHaveCount(0);

    await list.getByTestId('image-file-input').setInputFiles('database/seeders/assets/products/01-TMB-LEG-CL484.2.png');
    await expect(list.getByRole('button', { name: 'Delete image 1' })).toBeVisible();
    const order = () => list.getByRole('button', { name: /^Reorder/ }).evaluateAll((all) => all.map((b) => (b.getAttribute('aria-label')!.includes('video') ? 'video' : 'image')));
    expect(await order()).toEqual(['image', 'video']);

    const save = async () => {
        await page.getByRole('button', { name: 'Save changes' }).click();
        await expect(page.getByText('Product saved.').first()).toBeVisible();
        await expect(page.getByText('No unsaved changes')).toBeVisible();
    };
    const alt = list.getByLabel('Alt text (English), image 1');

    // Dragged over the image's alt text: the image makes room before the drop.
    const dragVideoToImage = async (dwell: number) => {
        // Clear of the sticky save bar, which lies over the page's bottom edge.
        await alt.evaluate((e) => e.scrollIntoView({ block: 'center' }));
        await list.getByRole('listitem').filter({ hasText: 'capcut.mp4' }).hover({ position: { x: 10, y: 60 } });
        await page.mouse.down();
        const box = (await alt.boundingBox())!;
        await page.mouse.move(box.x + 40, box.y + 15, { steps: 8 });
        await expect.poll(order).toEqual(['video', 'image']);
        if (shots) await list.screenshot({ path: `${shots}/admin-dragging.png` });
        await page.waitForTimeout(dwell);
        await page.mouse.up();
        expect(await order()).toEqual(['video', 'image']);
    };
    await dragVideoToImage(400);
    expect(Number(await page.locator('html').getAttribute('data-slides'))).toBeGreaterThanOrEqual(2);
    // Left without saving: nothing moved.
    await page.reload();
    await expect(alt).toBeVisible();
    await expect.poll(order).toEqual(['image', 'video']);
    await dragVideoToImage(90); // let go while the image still slides from under the pointer
    await save();
    await page.reload();
    await expect(alt).toBeVisible();
    await expect.poll(order).toEqual(['video', 'image']);

    // The alt text is selected with the mouse like any text, without picking the tile up.
    await alt.fill('Blocks in a box');
    await alt.click(); // waits until the page has settled
    const field = (await alt.boundingBox())!;
    await page.mouse.move(field.x + field.width - 6, field.y + 15);
    await page.mouse.down();
    await page.mouse.move(field.x + 4, field.y + 15, { steps: 6 });
    await page.mouse.up();
    expect(await alt.evaluate((e: HTMLInputElement) => (e.selectionEnd ?? 0) - (e.selectionStart ?? 0))).toBeGreaterThan(5);

    // Replace asks the media library, which also takes an upload; the pick waits for the save.
    const src = () => list.locator('img').first().getAttribute('src');
    const before = await src();
    const replace = async () => {
        await list.getByRole('button', { name: 'Replace image 1' }).click();
        const picker = page.getByRole('dialog', { name: 'Replace image 1' });
        await picker.getByRole('tab', { name: 'Upload' }).click();
        await picker.getByTestId('picker-file-input').setInputFiles('database/seeders/assets/products/01-TMB-LEG-CL484.3.png');
        const insert = picker.getByRole('button', { name: 'Insert 1 image' });
        await expect(insert).toBeEnabled();
        if (shots) await page.screenshot({ path: `${shots}/admin-replace-picker.png` });
        await insert.click();
        await expect(picker).toBeHidden();
        await expect(list.getByText('Not saved yet')).toBeVisible();
        await expect.poll(src).not.toBe(before);
    };
    await replace();
    if (shots) await list.screenshot({ path: `${shots}/admin-image-replaced.png` });
    await page.reload();
    await expect.poll(src).toBe(before);
    await replace();
    await save();
    await page.reload();
    await expect(alt).toBeVisible();
    expect(await src()).not.toBe(before);
    await expect.poll(order).toEqual(['video', 'image']);

    // Delete: no dialog, and gone for good only with the save.
    const remove = list.getByRole('button', { name: 'Delete image 1' });
    await remove.click();
    await expect(remove).toHaveCount(0);
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await page.reload();
    await expect(remove).toBeVisible();
    await remove.click();
    await save();
    await page.reload();
    await expect(list.getByText('capcut.mp4')).toBeVisible();
    await expect(remove).toHaveCount(0);

    // The video likewise.
    const removeVideo = list.getByRole('button', { name: 'Remove the video' });
    await removeVideo.click();
    await expect(removeVideo).toHaveCount(0);
    await expect(page.getByRole('dialog')).toHaveCount(0);
    if (shots) await list.screenshot({ path: `${shots}/admin-video-deleted.png` });
    await page.reload();
    await expect(removeVideo).toBeVisible();
    await removeVideo.click();
    await save();
    await page.reload();
    await expect(list.getByRole('button', { name: 'Add images or a video' })).toBeVisible();
    await expect(removeVideo).toHaveCount(0);
});
