<?php

declare(strict_types=1);

use App\Models\Enums\SettingGroup;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/*
 * toymart:demo:seed — the demo catalogue and CMS on a deployed host, over SSH (owner request
 * 2026-12-21): no customers, orders, sales, finance or staff; the owner login on the typed
 * password (never the factory one); live settings restored.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    Storage::fake('backups');
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '', 'demo.history_days' => 7]);
});

it('seeds the catalogue and CMS only, with the typed password, and keeps the live settings', function (): void {
    $this->seed(Database\Seeders\RolesAndPermissionsSeeder::class);
    Setting::put('store.name', 'Smart Junior Live', SettingGroup::Store);
    Setting::put('payments.secret', 'k-123', SettingGroup::Payment, encrypted: true);

    $this->artisan('toymart:demo:seed', ['--no-images' => true])
        ->expectsConfirmation('Seed the demo catalogue and content here?', 'yes')
        ->expectsQuestion('Password for the owner login (min 12 characters)', 'a-long-live-pass')
        ->expectsQuestion('Confirm password', 'a-long-live-pass')
        ->assertSuccessful();

    foreach (['categories', 'brands', 'products', 'stock_movements', 'blog_posts', 'banners', 'menus', 'testimonials', 'cms_pages'] as $table) {
        expect(DB::table($table)->count())->toBeGreaterThan(0, "{$table} is empty");
    }
    foreach (['customers', 'orders', 'payments', 'shipments', 'purchases', 'expenses', 'financial_transactions', 'reviews', 'coupons', 'promotions'] as $table) {
        expect(DB::table($table)->count())->toBe(0, "{$table} was seeded");
    }
    expect(Artisan::call('toymart:inventory:reconcile'))->toBe(0, Artisan::output())
        ->and(Artisan::call('toymart:finance:verify'))->toBe(0, Artisan::output());

    $owner = User::query()->where('email', 'mominulfed@gmail.com')->firstOrFail();
    expect(Hash::check('a-long-live-pass', $owner->password))->toBeTrue()
        ->and(Hash::check('password', $owner->password))->toBeFalse()
        ->and(User::query()->where('email', 'manager@toymart.test')->exists())->toBeFalse()
        ->and(Setting::get('store.name'))->toBe('Smart Junior Live')
        ->and(Setting::get('payments.secret'))->toBe('k-123')
        ->and(Storage::disk('backups')->files())->toHaveCount(1);
})->group('slow');

it('changes nothing once orders exist', function (): void {
    $this->seed(Database\Seeders\RolesAndPermissionsSeeder::class);
    config(['demo.transactions' => true]);
    $this->seed(Database\Seeders\DatabaseSeeder::class);
    $orders = DB::table('orders')->count();
    $products = DB::table('products')->count();
    expect($orders)->toBeGreaterThan(0);
    config(['demo.transactions' => false]);

    $this->artisan('toymart:demo:seed', ['--no-images' => true])
        ->expectsConfirmation('Seed the demo catalogue and content here?', 'yes')
        ->expectsQuestion('Password for the owner login (min 12 characters)', 'a-long-live-pass')
        ->expectsQuestion('Confirm password', 'a-long-live-pass')
        ->expectsOutputToContain('Orders already exist')
        ->assertSuccessful();

    expect(DB::table('orders')->count())->toBe($orders)
        ->and(DB::table('products')->count())->toBe($products);
})->group('slow');

it('refuses a short or mismatched password and seeds nothing', function (): void {
    $this->artisan('toymart:demo:seed')
        ->expectsConfirmation('Seed the demo catalogue and content here?', 'yes')
        ->expectsQuestion('Password for the owner login (min 12 characters)', 'short')
        ->assertFailed();

    expect(DB::table('orders')->count())->toBe(0)->and(DB::table('users')->count())->toBe(0);
});
