<?php

declare(strict_types=1);

use App\Domain\Content\Blog\Services\BlogCacheTags;
use App\Domain\Content\Jobs\RevalidateStorefrontTags;
use App\Domain\Content\Listeners\RevalidateDeliveryData;
use App\Domain\Content\Services\StoreContentTags;
use App\Domain\Seo\SearchConsole\SearchConsoleSettings;
use App\Domain\Tracking\Actions\RevalidateTrackingConfig;
use App\Http\Controllers\Api\V1\Admin\AttributeController;
use App\Http\Controllers\Api\V1\Storefront\StoreInfoController;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Queue;

/*
 * The storefront cache-tag vocabulary (audit FU-W1, docs/api/revalidation.md) is one JSON file,
 * resources/contract/revalidation-tags.json, copied to the storefront's shared/contract/ by
 * `npm run sync:storefront`. Laravel refuses to dispatch a tag outside it (in the test suite, so
 * every revalidation test in the suite checks its tags), and the storefront's tests check every
 * cached() tag against it — the two lists can no longer drift apart silently.
 */

it('pins the tag vocabulary', function (): void {
    expect(RevalidateStorefrontTags::vocabulary())->toBe([
        ['tag' => 'brands', 'sent' => true],
        ['tag' => 'brand:{slug}', 'sent' => true],
        ['tag' => 'categories', 'sent' => true],
        ['tag' => 'category:{slug}', 'sent' => true],
        ['tag' => 'products', 'sent' => true],
        ['tag' => 'product:{slug}', 'sent' => true],
        ['tag' => 'flash-sale', 'sent' => true],
        ['tag' => 'content:home', 'sent' => true],
        ['tag' => 'delivery', 'sent' => true],
        ['tag' => 'content:blog', 'sent' => true],
        ['tag' => 'content:post:{id}', 'sent' => true],
        ['tag' => 'post:{slug}', 'sent' => true],
        ['tag' => 'seo', 'sent' => true],
        ['tag' => 'seo-settings', 'sent' => true],
        ['tag' => 'page:{slug}', 'sent' => true],
        ['tag' => 'blog_post:{slug}', 'sent' => true],
        ['tag' => 'blog_category:{slug}', 'sent' => true],
        ['tag' => 'blog_tag:{slug}', 'sent' => true],
        ['tag' => 'blog_author:{slug}', 'sent' => true],
        ['tag' => 'home:home', 'sent' => true],
        ['tag' => 'redirects', 'sent' => true],
        ['tag' => 'sitemaps', 'sent' => true],
        ['tag' => 'robots', 'sent' => true],
        ['tag' => 'content:pages', 'sent' => true],
        ['tag' => 'content:page:{slug}', 'sent' => true],
        ['tag' => 'content:menus', 'sent' => true],
        ['tag' => 'content:banners', 'sent' => true],
        ['tag' => 'content:testimonials', 'sent' => true],
        ['tag' => 'store-info', 'sent' => true],
        ['tag' => 'tracking-config', 'sent' => true],
        ['tag' => 'live-chat-config', 'sent' => false],
        ['tag' => 'llms', 'sent' => false],
    ]);
});

it('lists every fixed tag the API sends, and refuses one outside the vocabulary', function (): void {
    $fixed = [
        StoreInfoController::CACHE_TAG, RevalidateDeliveryData::TAG, RevalidateTrackingConfig::TAG, AttributeController::STOREFRONT_TAG,
        BlogCacheTags::LIST, BlogCacheTags::post(12), BlogCacheTags::slug('lego-guide'), SearchConsoleSettings::STOREFRONT_TAG,
        StoreContentTags::PAGES, StoreContentTags::MENUS, StoreContentTags::BANNERS, StoreContentTags::TESTIMONIALS, ...StoreContentTags::pageAll('about-us'),
        'brand:lego', 'category:wooden-toys', 'product:lego-classic-10696', 'blog_author:rina', 'home:home', 'content:home', 'flash-sale',
    ];
    expect(RevalidateStorefrontTags::unlisted($fixed))->toBe([]);

    // Placeholders match their shape only; a tag the storefront never caches is a contract bug.
    expect(RevalidateStorefrontTags::unlisted(['content:post:abc', 'live-chat-config', 'brand', 'product:']))
        ->toBe(['content:post:abc', 'live-chat-config', 'brand', 'product:']);
    expect(fn () => new RevalidateStorefrontTags(['products', 'brand-list']))->toThrow(LogicException::class, 'brand-list');
    // A tag outside the receiver's shape is dropped by the job itself, not refused here.
    expect(RevalidateStorefrontTags::unlisted(['Not A Tag']))->toBe([]);
});

it('purges `seo-settings` when the Search Console verification code changes, and only then', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->actingAs(User::factory()->withRole(Role::SuperAdmin)->create()->refresh(), 'web');
    Queue::fake();
    $purges = static fn (): int => Queue::pushed(RevalidateStorefrontTags::class, static fn (RevalidateStorefrontTags $job): bool => $job->tags === ['seo-settings'])->count();

    $this->putJson('/api/v1/admin/seo/search-console/settings', ['verification_code' => 'google-site-verification-abc'])->assertOk();
    expect($purges())->toBe(1);

    // The same code again, or another field: the storefront's <head> did not change.
    $this->putJson('/api/v1/admin/seo/search-console/settings', ['verification_code' => ' google-site-verification-abc ', 'demo_mode' => true])->assertOk();
    expect($purges())->toBe(1);

    $this->putJson('/api/v1/admin/seo/search-console/settings', ['verification_code' => null])->assertOk();
    expect($purges())->toBe(2);
});
