import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '@playwright/test';

/*
 * Order detail V3 (Figma 824:81263 / 825:82116, dialogs 829:82865 and 829:83099) against the
 * real app on serve.sh's throwaway SQLite DB: the friendly "Where this order is" summary, then
 * the Payments card's Record payment and Issue refund dialogs on a delivered COD order whose
 * cash has not reached us yet. The refund breakdown comes from the server's quote.
 *
 * SHOTS_DIR=… also saves 1440 screenshots for the Figma check.
 */
const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const shots = process.env.SHOTS_DIR;

function seed(delivered = false): { id: string; number: string } {
    const php = delivered
        ? `
        use Tests\\Feature\\Returns\\ReturnsKit;
        $a = ReturnsKit::variant(10, '1200.00', '640.00');
        $b = ReturnsKit::variant(10, '1750.00', '900.00');
        $o = ReturnsKit::deliveredOrder([$a->id => 1, $b->id => 1], shipping: '130.00', collect: false);
        echo $o->id.','.$o->number;
    `
        : `
        use Tests\\Feature\\Returns\\ReturnsKit;
        $a = ReturnsKit::variant(10, '1200.00', '640.00');
        $b = ReturnsKit::variant(10, '1750.00', '900.00');
        $o = Tests\\Feature\\Ordering\\Support\\OrderFixtures::place([$a->id => 1, $b->id => 1], shippingCharge: '130.00');
        echo $o->id.','.$o->number;
    `;
    let out: string;
    try {
        out = execFileSync(process.env.PHP_BIN ?? 'php', ['artisan', 'tinker', '--execute', php], {
            cwd: root,
            env: { ...process.env, APP_ENV: 'local', DB_CONNECTION: 'sqlite', DB_DATABASE: resolve(root, 'database/e2e.sqlite'), SCOUT_DRIVER: 'null', QUEUE_CONNECTION: 'sync', CACHE_STORE: 'file', SESSION_DRIVER: 'file', STOREFRONT_URL: '' },
            encoding: 'utf8',
            stdio: ['ignore', 'pipe', 'pipe'],
        });
    } catch (error) {
        const e = error as { stdout?: string; stderr?: string };
        throw new Error(`Seeding through tinker failed:\n${e.stderr ?? ''}\n${e.stdout ?? ''}`);
    }
    const [id, number] = out.trim().split('\n').pop()!.split(',');
    return { id: id!, number: number! };
}

async function signIn(page: Page) {
    await page.goto('/admin/orders');
    await expect(page.getByRole('heading', { name: 'Welcome back' })).toBeVisible();
    await page.getByLabel('Email').fill('mominulfed@gmail.com');
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page.getByRole('heading', { name: 'Orders', exact: true })).toBeVisible();
}

test('order detail V3: the friendly summary opens every step', async ({ page }) => {
    const order = seed();
    await page.setViewportSize({ width: 1440, height: 1024 });
    await signIn(page);
    await page.goto(`/admin/orders/${order.id}`);
    await expect(page.getByRole('heading', { level: 1, name: order.number })).toBeVisible();

    const summary = page.getByRole('region', { name: 'Where this order is' });
    await expect(summary.getByText('New order, not confirmed yet')).toBeVisible();
    for (const track of ['Order', 'Payment', 'Parcel']) await expect(summary.getByRole('article', { name: track })).toBeVisible();
    if (shots) await summary.screenshot({ path: `${shots}/order-summary-collapsed-1440.png` });

    await summary.getByRole('button', { name: 'Show every step' }).click();
    await expect(summary.getByRole('button', { name: 'Hide steps' })).toHaveAttribute('aria-expanded', 'true');
    await expect(summary.getByRole('article', { name: 'Order' }).getByText('Pending · now')).toBeVisible();
    if (shots) await summary.screenshot({ path: `${shots}/order-summary-expanded-1440.png` });
});

test('order detail V3: Record payment and Issue refund from the Payments card', async ({ page }) => {
    const order = seed(true);
    await page.setViewportSize({ width: 1440, height: 1024 });
    await signIn(page);
    await page.goto(`/admin/orders/${order.id}`);
    await expect(page.getByRole('heading', { level: 1, name: order.number })).toBeVisible();
    if (shots) await page.screenshot({ path: `${shots}/order-detail-v3-1440.png`, fullPage: true });

    const payments = page.getByRole('region', { name: 'Payments' });
    await payments.getByRole('button', { name: 'Record payment' }).click();
    const record = page.getByRole('dialog', { name: 'Record payment' });
    await expect(record.getByText('Booked as cash received, not as a new sale.', { exact: false })).toBeVisible();
    if (shots) await page.screenshot({ path: `${shots}/record-payment-1440.png` });
    await record.getByRole('button', { name: 'Cancel' }).click();
    await expect(record).toBeHidden();

    await payments.getByRole('button', { name: 'Issue refund' }).click();
    const refund = page.getByRole('dialog', { name: 'Issue refund' });
    await expect(refund.getByText('What is the customer returning?')).toBeVisible();
    await refund.getByRole('checkbox').first().click();
    // The server prices the item, then caps it at what was paid: the courier has not paid yet.
    await expect(refund.getByText('Items · 1 ×', { exact: false })).toBeVisible();
    await expect(refund.getByText('Capped at the ৳0 still refundable on this order.')).toBeVisible();
    await expect(refund.getByRole('button', { name: 'Request refund', exact: true })).toBeVisible();
    if (shots) await page.screenshot({ path: `${shots}/issue-refund-1440.png` });
});
