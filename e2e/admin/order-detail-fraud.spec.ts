import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '@playwright/test';

/*
 * Order detail's "Check fraud" dropdown (Figma 03b · Order detail V2: closed 810:78293, open
 * 816:81615) against the real app on serve.sh's throwaway SQLite DB. BD Courier is never called:
 * the spec saves a test key and a stored answer (the live fixture, parsed by the real client), so
 * the dropdown reads it from the 24 h cache (rule 24e).
 *
 * SHOTS_DIR=… also saves 1440 screenshots for the Figma check.
 */
const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const shots = process.env.SHOTS_DIR;

function seed(): { id: string; number: string } {
    const php = `
        use App\\Domain\\Customer\\Models\\Customer;
        use App\\Domain\\Inventory\\Models\\StockLevel;
        use App\\Domain\\Inventory\\Models\\StockLocation;
        use App\\Domain\\Risk\\Actions\\SaveBdCourierAccount;
        use App\\Domain\\Risk\\Models\\FraudCheckLookup;
        use App\\Domain\\Risk\\Services\\BdCourierClient;
        use Tests\\Feature\\Ordering\\Support\\OrderFixtures;
        $ids = StockLevel::query()->where('location_id', StockLocation::defaultId())->whereRaw('on_hand - reserved >= 5')->orderBy('variant_id')->limit(2)->pluck('variant_id')->all();
        $c = Customer::factory()->create(['name' => 'তানজিলা আক্তার']);
        $o = OrderFixtures::place([$ids[0] => 1, $ids[1] => 1], customer: $c, overrides: ['risk_score' => 10, 'risk_level' => 'low']);
        app(SaveBdCourierAccount::class)->handle('e2e_test_key_0000', null, null);
        $body = json_decode(file_get_contents(base_path('tests/Fixtures/BdCourier/courier-check-live.json')), true);
        $couriers = BdCourierClient::parse($body);
        $counted = array_filter($couriers, fn ($r) => ! $r['rate_only']);
        FraudCheckLookup::query()->create([
            'source' => 'bdcourier', 'phone' => $o->shipping_phone,
            'total_parcels' => array_sum(array_column($counted, 'parcels')),
            'total_delivered' => array_sum(array_column($counted, 'delivered')),
            'total_returned' => array_sum(array_column($counted, 'returned')),
            'couriers' => $couriers,
            'reports' => [['courier' => 'paperfly', 'courier_name' => 'Paperfly', 'details' => 'দুইবার পার্সেল নেননি', 'reported_at' => now()->subDays(7)->toIso8601String()]],
            'fetched_at' => now(),
        ]);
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

test('order detail: Check fraud opens the courier record from the cache, after Edit order', async ({ page }) => {
    const order = seed();
    await page.setViewportSize({ width: 1440, height: 1024 });
    await signIn(page);
    await page.goto(`/admin/orders/${order.id}`);
    await expect(page.getByRole('heading', { level: 1, name: order.number })).toBeVisible();

    const toggle = page.getByRole('button', { name: 'Check fraud' });
    await expect(toggle).toBeVisible();
    if (shots) await page.screenshot({ path: `${shots}/order-detail-closed-1440.png`, fullPage: true });

    await toggle.click();
    const dropdown = page.getByRole('dialog', { name: 'Courier fraud check' });
    await expect(dropdown.getByText('95%').first()).toBeVisible();
    await expect(dropdown.getByText('CarryBee')).toBeVisible();
    if (shots) {
        await page.screenshot({ path: `${shots}/order-detail-open-1440.png` });
        await dropdown.screenshot({ path: `${shots}/order-detail-dropdown.png` });
    }

    await page.keyboard.press('Escape');
    await expect(dropdown).toBeHidden();
    await expect(toggle).toBeFocused();
});
