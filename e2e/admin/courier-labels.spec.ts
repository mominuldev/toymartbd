import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '@playwright/test';

/*
 * Courier parcel labels (owner request 2026-12-19) against the real app on serve.sh's throwaway
 * SQLite DB: the Settings › Courier labels tab saves, and a confirmed order prints its label PDF
 * from Order detail before any courier is booked. SHOTS_DIR=… saves screenshots for review.
 */
const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const shots = process.env.SHOTS_DIR;

function seedConfirmed(): { id: string; number: string } {
    const php = `
        use App\\Domain\\Customer\\Models\\Customer;
        use App\\Domain\\Inventory\\Models\\StockLevel;
        use App\\Domain\\Inventory\\Models\\StockLocation;
        use Tests\\Feature\\Ordering\\Support\\OrderFixtures;
        $ids = StockLevel::query()->where('location_id', StockLocation::defaultId())->whereRaw('on_hand - reserved >= 5')->orderBy('variant_id')->limit(1)->pluck('variant_id')->all();
        $c = Customer::factory()->create(['name' => 'তানজিলা আক্তার']);
        $o = OrderFixtures::place([$ids[0] => 1], customer: $c, overrides: ['risk_score' => 10, 'risk_level' => 'low', 'status' => 'confirmed', 'confirmed_at' => now()]);
        echo $o->id.','.$o->number;
    `;
    const out = execFileSync(process.env.PHP_BIN ?? 'php', ['artisan', 'tinker', '--execute', php], {
        cwd: root,
        env: { ...process.env, APP_ENV: 'local', DB_CONNECTION: 'sqlite', DB_DATABASE: resolve(root, 'database/e2e.sqlite'), SCOUT_DRIVER: 'null', QUEUE_CONNECTION: 'sync', CACHE_STORE: 'file', SESSION_DRIVER: 'file', STOREFRONT_URL: '' },
        encoding: 'utf8',
        stdio: ['ignore', 'pipe', 'pipe'],
    });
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

test('courier labels: settings tab saves, and a confirmed order prints its label before booking', async ({ page }) => {
    const order = seedConfirmed();
    await page.setViewportSize({ width: 1440, height: 1100 });
    await signIn(page);

    await page.goto('/admin/settings/invoice/courier-labels');
    await expect(page.getByRole('radiogroup', { name: 'Label size' })).toBeVisible();
    if (shots) await page.screenshot({ path: `${shots}/courier-labels-settings.png`, fullPage: true });
    await page.getByRole('switch', { name: 'Item list' }).click();
    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(page.getByText('Courier label settings saved. The next labels you print use them.')).toBeVisible();

    await page.goto(`/admin/orders/${order.id}`);
    await expect(page.getByRole('heading', { level: 1, name: order.number })).toBeVisible();
    const print = page.getByRole('button', { name: 'Print label' });
    await expect(print).toBeVisible();
    if (shots) await page.locator('header, [class*="ContentHeader"]').first().screenshot({ path: `${shots}/order-print-label.png` }).catch(() => page.screenshot({ path: `${shots}/order-print-label.png` }));

    const label = await page.request.get(`/api/v1/admin/orders/${order.id}/label`, { headers: { Accept: 'application/pdf', Referer: 'http://localhost:8124/admin/orders' } });
    expect(label.status()).toBe(200);
    expect(label.headers()['content-type']).toBe('application/pdf');
    if (shots) {
        const { writeFileSync } = await import('node:fs');
        writeFileSync(`${shots}/order-label.pdf`, await label.body());
    }
});
