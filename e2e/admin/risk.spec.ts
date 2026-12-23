import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '@playwright/test';

/*
 * Fraud & risk premium pass (Figma 504:75986) against the real Laravel app on serve.sh's
 * throwaway SQLite DB: an order held for a call says in words why it waits, a call outcome is
 * one tap, confirming releases it; the phone lookup gives a verdict from OUR level with the
 * couriers' record as its own block (rule 24); risk rules show the points used as you type.
 * SHOTS_DIR=… also saves 1440 and 390 screenshots for the Figma check.
 */
const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const shots = process.env.SHOTS_DIR;

function seedHeld(): { id: string; number: string; phone: string } {
    const php = `
        use App\\Domain\\Customer\\Models\\Customer;
        use App\\Domain\\Inventory\\Models\\StockLevel;
        use Tests\\Feature\\Ordering\\Support\\OrderFixtures;
        $id = StockLevel::query()->where('location_id', App\\Domain\\Inventory\\Models\\StockLocation::defaultId())->whereRaw('on_hand - reserved >= 3')->orderBy('variant_id')->value('variant_id');
        $c = Customer::factory()->create(['name' => 'শাহরিয়ার কবির']);
        $signals = [
            ['code' => 'cancellation_rate', 'weight' => 25, 'value' => '4/7', 'contribution' => 25],
            ['code' => 'courier_return_rate', 'weight' => 25, 'value' => '2/3', 'contribution' => 25],
            ['code' => 'failed_delivery', 'weight' => 15, 'value' => '3', 'contribution' => 15],
            ['code' => 'value_above_norm', 'weight' => 10, 'value' => '6260.00/2100.00', 'contribution' => 10],
            ['code' => 'address_quality', 'weight' => 5, 'value' => '9', 'contribution' => 5],
        ];
        $o = OrderFixtures::place([$id => 1], customer: $c, overrides: ['status' => 'on_hold', 'risk_score' => 80, 'risk_level' => 'high', 'verification_status' => 'pending', 'risk_flags' => ['signals' => $signals, 'hold_reasons' => ['high_risk_score'], 'computed_at' => now()->toIso8601ZuluString()]]);
        echo $o->number.','.$o->shipping_phone.','.$o->id;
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
        throw new Error(`Seeding a held order through tinker failed:\n${e.stderr ?? ''}\n${e.stdout ?? ''}`);
    }
    const [number = '', phone = '', id = ''] = out.trim().split('\n').pop()!.split(',');
    return { id, number, phone };
}

/**
 * BD Courier cannot answer in e2e, but which reason depends on run order: order-detail-fraud.spec.ts
 * saves a test key on the shared DB, so later specs see a refused key rather than no key. Either way
 * it must be words, never a number (rule 24e).
 */
const BD_COURIER_CANNOT_ANSWER = /BD Courier (is not connected|did not accept the API key|gave no answer)|BD Courier’s plan has no calls left/;

async function signIn(page: Page) {
    await page.goto('/admin/risk/queue');
    await expect(page.getByRole('heading', { name: 'Welcome back' })).toBeVisible();
    await page.getByLabel('Email').fill('mominulfed@gmail.com');
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page.getByRole('heading', { name: 'Orders to check', exact: true })).toBeVisible();
}

async function shot(page: Page, name: string) {
    if (!shots) return;
    await page.screenshot({ path: `${shots}/${name}.png`, fullPage: true });
}

test('works a held order in plain words: why it waits, one-tap outcome, confirm releases it', async ({ page }) => {
    const held = seedHeld();
    await page.setViewportSize({ width: 1440, height: 1000 });
    await signIn(page);

    const list = page.getByRole('list', { name: 'Held orders' });
    const card = list.getByRole('button', { name: new RegExp(held.number) });
    await expect(card).toContainText('Cancelled 4 of their 7 past orders');
    await card.click();

    const panel = page.getByRole('region', { name: 'Chosen order' });
    await expect(panel.getByRole('heading', { name: /Call শাহরিয়ার কবির/ })).toBeVisible();
    const why = panel.getByRole('region', { name: 'Why this order is paused' });
    await expect(why).toContainText('Our score is high for this phone');
    // Our score and BD Courier stay two named cards; not connected is words, never a zero (rules 24, 24e).
    const ours = panel.getByRole('region', { name: 'Our score' });
    await expect(ours).toContainText('2 of 3 parcels came back from the courier');
    await expect(ours).toContainText('+25');
    await expect(ours).toContainText('Our record with this phone');
    const courier = panel.getByRole('region', { name: 'BD Courier' });
    await expect(courier).toContainText(BD_COURIER_CANNOT_ANSWER);
    await expect(courier).not.toContainText('%');
    await shot(page, 'risk-queue-1440');

    await panel.getByRole('button', { name: 'No answer' }).click();
    await expect(page.getByText('Saved: No answer')).toBeVisible();
    await expect(panel.getByText(/^No answer$/).first()).toBeVisible();

    await page.setViewportSize({ width: 390, height: 844 });
    await expect(page.getByRole('link', { name: 'Call now' }).last()).toBeVisible();
    await shot(page, 'risk-queue-390');
    await page.setViewportSize({ width: 1440, height: 1000 });

    await panel.getByRole('button', { name: 'Confirmed — send to courier' }).click();
    await expect(page.getByText(`${held.number} verified and confirmed`)).toBeVisible();
    await expect(list.getByRole('button', { name: new RegExp(held.number) })).toHaveCount(0);
});

test('looks up a phone: a verdict from our level, our record and the couriers’ record apart', async ({ page }) => {
    const held = seedHeld();
    await page.setViewportSize({ width: 1440, height: 1000 });
    await signIn(page);
    await page.getByRole('link', { name: 'Phone lookup' }).first().click();

    const field = page.getByRole('textbox', { name: 'Phone number' });
    await field.focus();
    await page.keyboard.type(held.phone);
    // Focus is the box's border colour alone, no ring (owner request 2026-12-23); the input
    // inside draws none of its own (regression 2026-11-17).
    // (Tailwind's shadow-none computes to transparent layers; any visible colour would be a ring.)
    expect(await field.evaluate((el) => getComputedStyle(el).boxShadow)).not.toMatch(/rgb\(|rgba\((?!0, 0, 0, 0\))/);
    const box = field.locator('xpath=..');
    expect(await box.evaluate((el) => getComputedStyle(el).boxShadow)).not.toMatch(/rgb\(|rgba\((?!0, 0, 0, 0\))/);
    const focused = await box.evaluate((el) => getComputedStyle(el).borderTopColor);
    if (shots) await page.locator('form').first().screenshot({ path: `${shots}/risk-lookup-focus.png` });
    await field.blur();
    await expect(box).not.toHaveCSS('border-top-color', focused);
    await page.getByRole('button', { name: 'Look up' }).click();
    const ours = page.getByRole('region', { name: 'Our score' });
    await expect(ours).toContainText('Our record with this phone');
    // BD Courier's record is its own card, never merged into ours (rules 24, 24e).
    const courier = page.getByRole('region', { name: 'BD Courier' });
    await expect(courier).toContainText(BD_COURIER_CANNOT_ANSWER);
    await expect(courier).not.toContainText('%');
    await expect(page.getByRole('region', { name: 'List status' })).toContainText('No list');
    await shot(page, 'risk-lookup-1440');
    await page.setViewportSize({ width: 390, height: 844 });
    await shot(page, 'risk-lookup-390');
});

test('order detail: our score as the RiskScoreCard panel, the courier record behind Check fraud (Figma 241:32807)', async ({ page }) => {
    const held = seedHeld();
    await page.setViewportSize({ width: 1440, height: 1000 });
    await signIn(page);
    await page.goto(`/admin/orders/${held.id}`);

    const ours = page.getByRole('region', { name: 'Smart Junior risk score' });
    await expect(ours).toContainText('High risk · 80 / 100');
    await expect(ours).toContainText('80 / 100');
    await expect(ours).toContainText('2 signals not triggered.');
    // The couriers' record is never merged into our panel (rule 24): since order detail v3 it
    // opens from the header's "Check fraud" (rule 24e), covered by order-detail-fraud.spec.ts.
    await expect(page.getByRole('region', { name: 'Courier-verified delivery record' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Check fraud' })).toBeVisible();
    if (shots) {
        // Tall enough that the sticky topbar never sits over the panel in the element shot.
        await page.setViewportSize({ width: 1440, height: 2400 });
        await page.evaluate(() => window.scrollTo(0, 0));
        await ours.screenshot({ path: `${shots}/risk-order-panels-1440.png` });
    }
});

test('risk rules: plain questions, points used as you type, saved for new orders', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await signIn(page);
    await page.getByRole('link', { name: 'Risk rules' }).first().click();

    const thin = page.getByRole('textbox', { name: 'Points for Thin address' });
    await expect(thin).not.toHaveValue('');
    await expect(page.getByRole('heading', { name: 'When should an order be paused for a call?' })).toBeVisible();
    await expect(page.getByRole('textbox', { name: 'Minutes between orders' })).toBeVisible();
    await shot(page, 'risk-rules-1440');

    const before = Number(await thin.inputValue());
    await thin.fill(String(before + 1));
    await page.getByRole('button', { name: 'Save rules' }).click();
    await expect(page.getByText('Risk rules saved')).toBeVisible();
    // Put it back so the shared run stays on the owner's values.
    await thin.fill(String(before));
    await page.getByRole('button', { name: 'Save rules' }).click();
    await expect(page.getByText('Risk rules saved').last()).toBeVisible();

    await page.setViewportSize({ width: 390, height: 844 });
    await shot(page, 'risk-rules-390');
});
