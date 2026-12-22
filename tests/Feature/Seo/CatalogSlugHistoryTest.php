<?php

declare(strict_types=1);

use App\Domain\Catalog\Enums\BrandStatus;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Seo\Models\SlugHistory;
use App\Domain\Seo\Services\RedirectMap;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;

/*
 * A brand slug change from the admin edit is recorded in `slug_history` by Seo's
 * RecordSlugChanges listener (from BrandChanged), so the old URL 301s. The category
 * case is covered in SeoModuleTest.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => 'https://smartjunior.com.bd', 'services.storefront.revalidate_secret' => '']);
    RedirectMap::forget();

    $this->seed(RolesAndPermissionsSeeder::class);
});

it('records a brand slug change from the admin edit and 301s the old URL', function (): void {
    $this->actingAs(User::factory()->withRole(Role::Manager)->create()->refresh(), 'web');
    $brand = Brand::factory()->create(['name' => 'Hape', 'name_bn' => 'হেপ', 'slug' => 'hape-toys', 'status' => BrandStatus::Active]);

    $this->patchJson("/api/v1/admin/brands/{$brand->id}", ['slug' => 'hape'])->assertOk();

    $row = SlugHistory::query()->where('sluggable_type', 'brand')->where('sluggable_id', $brand->id)->sole();
    expect($row->old_slug)->toBe('hape-toys')->and($row->new_slug)->toBe('hape');

    RedirectMap::forget();
    $entry = collect(app(RedirectMap::class)->entries())->firstWhere('from', '/brands/hape-toys');
    expect($entry)->not->toBeNull()
        ->and($entry['to'])->toBe('/brands/hape')
        ->and($entry['status'])->toBe(301);

    // Served to the storefront in the same map.
    auth()->forgetGuards();
    $token = User::factory()->create()->createToken('storefront', ['storefront:read'])->plainTextToken;
    $served = $this->withToken($token)->getJson('/api/v1/storefront/redirects')->assertOk()->json('redirects');
    expect(collect($served)->firstWhere('from', '/brands/hape-toys')['to'])->toBe('/brands/hape');
});

it('records nothing when a brand is edited without a slug change', function (): void {
    $this->actingAs(User::factory()->withRole(Role::Manager)->create()->refresh(), 'web');
    $brand = Brand::factory()->create(['name' => 'Hape', 'name_bn' => 'হেপ', 'slug' => 'hape']);

    $this->patchJson("/api/v1/admin/brands/{$brand->id}", ['name_bn' => 'হেপ টয়েজ'])->assertOk();

    expect(SlugHistory::query()->where('sluggable_type', 'brand')->exists())->toBeFalse();
});
