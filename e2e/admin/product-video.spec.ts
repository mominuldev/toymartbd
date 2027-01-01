import { expect, test } from '@playwright/test';

// The product's video in the image list: uploaded from the edit page, replaced without removing the
// first one (by an H.264 file in a QuickTime container, as CapCut exports), dragged, and kept.
const shots = process.env.SHOTS_DIR;

const box = (type: string, body: Buffer) => Buffer.concat([Buffer.from([0, 0, (body.length + 8) >> 8, (body.length + 8) & 255]), Buffer.from(type, 'latin1'), body]);
const video = (brand: string) =>
    Buffer.concat([box('ftyp', Buffer.from(`${brand}\0\0\x02\0${brand}`, 'latin1')), box('mdat', Buffer.alloc(200, 1)), box('moov', Buffer.from('stsdavc1'.padEnd(64, '\0'), 'latin1'))]);

test('a product video is uploaded, replaced and moved on the edit page', async ({ page }) => {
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
    await chooseFile('Replace the video', 'capcut.mov', video('qt  '), 'video/quicktime');
    await expect(list.getByText('capcut.mp4')).toBeVisible();
    await expect(list.getByText('first.mp4')).toHaveCount(0);

    await list.getByTestId('image-file-input').setInputFiles('database/seeders/assets/products/01-TMB-LEG-CL484.2.png');
    await expect(list.getByRole('button', { name: 'Delete image 1' })).toBeVisible();
    const order = () => list.getByRole('button', { name: /^Reorder/ }).evaluateAll((all) => all.map((b) => (b.getAttribute('aria-label')!.includes('video') ? 'video' : 'image')));
    expect(await order()).toEqual(['image', 'video']);
    const saved = page.waitForResponse((r) => r.url().endsWith('/images/reorder') && r.ok());
    await list.getByRole('listitem').filter({ hasText: 'capcut.mp4' }).dragTo(list.getByRole('listitem').filter({ has: page.getByRole('button', { name: 'Delete image 1' }) }), { sourcePosition: { x: 10, y: 60 }, targetPosition: { x: 10, y: 60 } });
    await saved;
    if (shots) await list.screenshot({ path: `${shots}/admin-product-video.png` });

    await page.reload();
    await expect(list.getByText('capcut.mp4')).toBeVisible();
    await expect.poll(order).toEqual(['video', 'image']);
});
