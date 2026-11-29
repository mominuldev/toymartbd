import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '@playwright/test';

/*
 * Inbox saved replies, F1 (docs/_design/10-inbox-free-replies.md; Figma B · 48 / B · 49) against
 * the real app: write a shared reply with a blank, find it in the list, then pick it with `/` in a
 * demo conversation (DEMO_SEED_INBOX) and send it. The server fills the blank; the send goes to the
 * `log` driver (QUEUE_CONNECTION=sync), never to Meta. SHOTS_DIR=… saves screenshots for the Figma check.
 */

const shots = process.env.SHOTS_DIR;
const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');

/** A customer writes on WhatsApp, through the real ingest path (no Meta: the `log` driver). Queues run inline here. */
function customerWrites(text: string, thread = '8801700000999', name = 'Rafiq Hasan'): void {
    const php = `
        use App\\Domain\\Inbox\\Actions\\IngestInboundMessage;
        use App\\Domain\\Inbox\\DTOs\\InboundMessage;
        use App\\Domain\\Inbox\\Enums\\InboxChannel;
        app(IngestInboundMessage::class)->handle(InboxChannel::WhatsApp, new InboundMessage(threadId: ${JSON.stringify(thread)}, providerMessageId: 'wamid.e2e.'.uniqid(), body: ${JSON.stringify(text)}, sentAt: now(), contactName: ${JSON.stringify(name)}));
        echo 'ok';
    `;
    execFileSync(process.env.PHP_BIN ?? 'php', ['artisan', 'tinker', '--execute', php], {
        cwd: root,
        env: { ...process.env, APP_ENV: 'local', DB_CONNECTION: 'sqlite', DB_DATABASE: resolve(root, 'database/e2e.sqlite'), SCOUT_DRIVER: 'null', QUEUE_CONNECTION: 'sync', CACHE_STORE: 'file', SESSION_DRIVER: 'file', STOREFRONT_URL: '', BROADCAST_CONNECTION: 'log' },
        encoding: 'utf8',
        stdio: ['ignore', 'pipe', 'pipe'],
    });
}

async function signIn(page: Page, path: string) {
    await page.goto(path);
    await expect(page.getByRole('heading', { name: 'Welcome back' })).toBeVisible();
    await page.getByLabel('Email').fill('mominulfed@gmail.com');
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Sign in' }).click();
}

test.use({ viewport: { width: 1440, height: 1000 } });

test('writes a shared saved reply with a blank, then sends it with / from a conversation', async ({ page }) => {
    await signIn(page, '/admin/inbox/saved-replies');
    await expect(page.getByRole('heading', { name: 'Saved replies', level: 1 })).toBeVisible();

    await page.getByRole('button', { name: 'New reply' }).click();
    const dialog = page.getByRole('dialog', { name: 'New saved reply' });
    await dialog.getByLabel('Name').fill('Delivery charge');
    await dialog.getByLabel(/^Shortcut/).fill('delivery');
    await dialog.getByLabel(/^Folder/).fill('Delivery');
    await dialog.getByLabel('Message 1 · Text').fill('ঢাকার ভিতরে ডেলিভারি চার্জ ');
    await dialog.getByRole('button', { name: 'Add a blank' }).click();
    await dialog.getByRole('button', { name: /Delivery inside Dhaka/ }).click();
    await expect(dialog.getByLabel('Message 1 · Text')).toHaveValue('ঢাকার ভিতরে ডেলিভারি চার্জ {delivery_inside_dhaka}');
    if (shots) await page.screenshot({ path: `${shots}/saved-replies-editor.png` });
    await dialog.getByRole('button', { name: 'Save reply' }).click();

    await expect(page.getByText('Saved reply saved.')).toBeVisible();
    await expect(page.getByText('/delivery', { exact: true })).toBeVisible();
    await expect(page.getByText('{Delivery inside Dhaka}')).toBeVisible();
    if (shots) await page.screenshot({ path: `${shots}/saved-replies-list.png` });

    // Use it from a demo conversation whose window is open.
    await page.goto('/admin/inbox');
    const rows = page.getByRole('region', { name: 'Conversations' }).getByRole('listitem').getByRole('link');
    await expect(page.getByRole('heading', { name: 'Inbox', level: 1 })).toBeVisible();
    await rows.first().waitFor({ timeout: 10_000 }).catch(() => undefined);
    test.skip((await rows.count()) === 0, 'No demo conversations in this seed');
    await rows.first().click();
    const box = page.getByLabel('Reply', { exact: true });
    await expect(box).toBeVisible();
    test.skip(!(await box.isEnabled()), 'The first demo conversation cannot take a free-form reply');

    await box.fill('/deli');
    const picker = page.getByRole('listbox', { name: 'Saved replies' });
    await expect(picker.getByRole('option').first()).toContainText('/delivery');
    if (shots) await page.screenshot({ path: `${shots}/saved-replies-picker.png` });
    await box.press('Enter');

    // The server filled the blank from the published rate card, or left it for staff to finish.
    const text = await box.inputValue();
    expect(text.startsWith('ঢাকার ভিতরে ডেলিভারি চার্জ ')).toBe(true);
    await expect(page.getByText('Saved reply /delivery')).toBeVisible();
    if (text.includes('{delivery_inside_dhaka}')) {
        await expect(page.getByText('Fill in {delivery_inside_dhaka} before sending.')).toBeVisible();
        return;
    }
    expect(text).toMatch(/৳\d/);
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    await expect(page.getByRole('region', { name: /^Messages with / }).getByText(text)).toBeVisible();
});

test('F2: a shared reply answers a matching WhatsApp message by itself, free (Figma B · 48 Auto, 735:64549)', async ({ page }) => {
    await signIn(page, '/admin/inbox/saved-replies');
    await expect(page.getByRole('heading', { name: 'Saved replies', level: 1 })).toBeVisible();

    await page.getByRole('button', { name: 'New reply' }).click();
    const dialog = page.getByRole('dialog', { name: 'New saved reply' });
    await dialog.getByLabel('Name').fill('Payment');
    await dialog.getByLabel(/^Shortcut/).fill('pay');
    await dialog.getByLabel('Message 1 · Text').fill('Cash on delivery all over Bangladesh, or bKash before we ship.');
    const auto = dialog.getByRole('region', { name: '⚡ Answer automatically — free' });
    await auto.getByRole('switch', { name: 'Answer automatically' }).click();
    await auto.getByLabel('When a customer writes…').fill('payment kivabe korbo\nটাকা কিভাবে দিব');
    await auto.getByLabel('Also when a short message has all these words').fill('payment + bkash');
    if (shots) await auto.screenshot({ path: `${shots}/f2-editor-auto.png` });
    await dialog.getByRole('button', { name: 'Save reply' }).click();
    await expect(page.getByText('Saved reply saved.')).toBeVisible();
    await expect(page.getByText('⚡ Auto · free')).toBeVisible();

    const tester = page.getByRole('region', { name: 'Would a customer get a free answer?' });
    await tester.getByLabel('Customer message').fill('Vai, payment kivabe korbo??');
    await tester.getByRole('button', { name: 'Test' }).click();
    await expect(tester.getByText('Answered free')).toBeVisible();
    await expect(tester.getByText('by /pay · matched the line “payment kivabe korbo”')).toBeVisible();
    if (shots) await page.screenshot({ path: `${shots}/f2-list.png` });

    customerWrites('Apu, payment kivabe korbo?');
    // Answered automatically, so no longer Waiting (F5): look in Open.
    await page.goto('/admin/inbox?view=open');
    await page.getByRole('region', { name: 'Conversations' }).getByRole('listitem').getByRole('link', { name: /Rafiq Hasan/ }).click();
    const thread = page.getByRole('region', { name: /^Messages with / });
    await expect(thread.getByText('Cash on delivery all over Bangladesh, or bKash before we ship.')).toBeVisible();
    await expect(thread.getByText('⚡ Saved reply /pay · sent automatically · free')).toBeVisible();
    await expect(thread.getByText('Matched the line “payment kivabe korbo”. No AI was asked. Staff only — the customer sees an ordinary reply.')).toBeVisible();
    if (shots) await thread.screenshot({ path: `${shots}/f2-thread.png` });
});

test('F3: a new customer gets the welcome first, then the free answer (Figma 736:65011, 736:65551)', async ({ page }) => {
    await signIn(page, '/admin/inbox/saved-replies');
    await expect(page.getByRole('heading', { name: 'Saved replies', level: 1 })).toBeVisible();

    // The welcome itself is a shared saved reply.
    await page.getByRole('button', { name: 'New reply' }).click();
    const dialog = page.getByRole('dialog', { name: 'New saved reply' });
    await dialog.getByLabel('Name').fill('Welcome');
    await dialog.getByLabel(/^Shortcut/).fill('welcome');
    await dialog.getByLabel('Message 1 · Text').fill('আসসালামু আলাইকুম! {store_name}-এ স্বাগতম 👋');
    await dialog.getByRole('button', { name: 'Save reply' }).click();
    await expect(page.getByText('Saved reply saved.').first()).toBeVisible();

    const card = page.getByRole('region', { name: '👋 Welcome message' });
    await card.getByRole('switch', { name: 'Send a welcome message' }).click();
    await card.getByLabel('New customers').selectOption({ label: 'Welcome (/welcome)' });
    await card.getByRole('button', { name: 'Save welcome' }).click();
    await expect(page.getByText('Welcome message saved.')).toBeVisible();
    if (shots) await card.screenshot({ path: `${shots}/f3-welcome-card.png` });
    if (shots) await page.screenshot({ path: `${shots}/f3-list.png`, fullPage: true });

    // A brand-new customer asks something /pay answers (F2 made it answer by itself).
    customerWrites('payment kivabe korbo', '8801700000777', 'Sumaiya Akter');
    // Answered automatically, so no longer Waiting (F5): look in Open.
    await page.goto('/admin/inbox?view=open');
    await page.getByRole('region', { name: 'Conversations' }).getByRole('listitem').getByRole('link', { name: /Sumaiya Akter/ }).click();
    const thread = page.getByRole('region', { name: /^Messages with / });
    await expect(thread.getByText('👋 Welcome message /welcome · sent automatically · free')).toBeVisible();
    await expect(thread.getByText('First message from this customer. Not counted as an answer — the chat stays in Needs you.')).toBeVisible();
    await expect(thread.getByText('⚡ Saved reply /pay · sent automatically · free')).toBeVisible();
    if (shots) await thread.screenshot({ path: `${shots}/f3-thread.png` });
});
