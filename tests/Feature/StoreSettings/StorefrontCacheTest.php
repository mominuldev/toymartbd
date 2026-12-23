<?php

declare(strict_types=1);

use App\Domain\Content\Services\StorefrontCache;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Seo\Services\RedirectMap;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Orders\Support;
use Tests\Support\RoleMatrix;

/*
 * Settings › Site & branding › Clear cache: one signed call to the storefront, answered
 * before staff are told it worked.
 */

const CACHE_CLEAR_URL = '/api/v1/admin/settings/storefront-cache/clear';

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Http::preventStrayRequests();
    config(['services.storefront.url' => 'https://shop.test/', 'services.storefront.revalidate_secret' => 'clear-cache-secret']);
});

it('purges every whole-group tag at once, signed, without the queue', function (): void {
    Queue::fake();
    Http::fake(['shop.test/*' => Http::response(['revalidated' => []])]);
    Support::actingAs(Role::Manager);

    $this->postJson(CACHE_CLEAR_URL)->assertNoContent();

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request): bool {
        $signature = 'sha256='.hash_hmac('sha256', $request->header('X-Revalidate-Timestamp')[0].'.'.$request->body(), 'clear-cache-secret');

        return $request->url() === 'https://shop.test/api/revalidate'
            && $request->header('X-Revalidate-Signature')[0] === $signature
            && $request->data()['tags'] === StorefrontCache::tags();
    });
    Queue::assertNothingPushed();
});

it('drops the API\'s own copies first, and keeps everything in the store that is not a copy', function (): void {
    $copies = ['cms:layout:home', RedirectMap::CACHE_KEY, 'search:vocabulary:v1', 'inventory:low-stock-count:'.StockLocation::defaultId()];
    foreach ([...$copies, 'payments:bkash:token'] as $key) {
        Cache::put($key, ['old'], 600);
    }
    $leftWhenShopIsCalled = null;
    Http::fake(['shop.test/*' => function () use ($copies, &$leftWhenShopIsCalled) {
        $leftWhenShopIsCalled = array_values(array_filter($copies, fn (string $key): bool => Cache::has($key)));

        return Http::response(['revalidated' => []]);
    }]);
    Support::actingAs(Role::Manager);

    $this->postJson(CACHE_CLEAR_URL)->assertNoContent();

    expect($leftWhenShopIsCalled)->toBe([])->and(Cache::get('payments:bkash:token'))->toBe(['old']);
});

it('covers products, categories, content, SEO and store details', function (): void {
    expect(StorefrontCache::tags())
        ->toContain('products', 'categories', 'brands', 'flash-sale', 'content:home', 'content:pages', 'content:menus', 'content:banners', 'content:testimonials', 'content:blog', 'delivery', 'seo', 'sitemaps', 'robots', 'store-info', 'tracking-config', 'live-chat-config', 'llms')
        ->each->not->toContain('{');
});

it('says so when the shop does not confirm', function (Closure $answer, int $status, string $message): void {
    Http::fake(['shop.test/*' => $answer]);
    Support::actingAs(Role::Manager);

    $this->postJson(CACHE_CLEAR_URL)->assertStatus($status)->assertJsonPath('detail', __($message));
})->with([
    'wrong secret' => [fn () => Http::response([], 401), 409, 'store_settings.cache_refused'],
    'shop error' => [fn () => Http::response([], 502), 503, 'store_settings.cache_unreachable'],
    'shop down' => [fn () => throw new ConnectionException('refused'), 503, 'store_settings.cache_unreachable'],
]);

it('says so when the shop is not connected, and sends nothing', function (): void {
    config(['services.storefront.revalidate_secret' => '']);
    Http::fake();
    Support::actingAs(Role::Manager);

    $this->postJson(CACHE_CLEAR_URL)->assertConflict()->assertJsonPath('detail', __('store_settings.cache_not_connected'));
    Http::assertNothingSent();
});

it('allows six clears a minute', function (): void {
    Http::fake(['shop.test/*' => Http::response(['revalidated' => []])]);
    Support::actingAs(Role::Manager);

    foreach (range(1, 6) as $_) {
        $this->postJson(CACHE_CLEAR_URL)->assertNoContent();
    }
    $this->postJson(CACHE_CLEAR_URL)->assertTooManyRequests();
});

it('guards the clear with settings.update', function (Role $role, bool $allowed): void {
    Http::fake(['shop.test/*' => Http::response(['revalidated' => []])]);
    RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->postJson(CACHE_CLEAR_URL), 204);
})->with(RoleMatrix::dataset(Permission::SettingsUpdate));

it('refuses a guest with 401', function (): void {
    $this->postJson(CACHE_CLEAR_URL)->assertUnauthorized();
});
