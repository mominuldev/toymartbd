<?php

declare(strict_types=1);

use App\Domain\Catalog\Events\BrandChanged;
use App\Domain\Catalog\Events\CategoryChanged;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Seo\Models\SeoMeta;
use App\Domain\Seo\Models\SlugHistory;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

/*
 * DELETE /brands/{brand}/permanently and /categories/{category}/permanently — only one that
 * nothing uses goes for good; any other is a 409 that says why, and nothing changes.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
    (new RolesAndPermissionsSeeder)->run();
    $this->owner = User::factory()->withRole(Role::SuperAdmin)->create()->refresh();
    $this->actingAs($this->owner, 'web');
});

function seoRowsFor(string $type, int $id): void
{
    SeoMeta::query()->create(['seoable_type' => $type, 'seoable_id' => $id, 'title' => 'Typo']);
    SlugHistory::query()->create(['sluggable_type' => $type, 'sluggable_id' => $id, 'old_slug' => 'typpo', 'new_slug' => 'typo']);
}

function seoRowsLeft(string $type, int $id): int
{
    return SeoMeta::for($type, $id)->count() + SlugHistory::query()->where('sluggable_type', $type)->where('sluggable_id', $id)->count();
}

/** The nested set is intact: no node is broken and the bounds are 1…2n without a gap. */
function assertTreeIntact(): void
{
    $bounds = Category::query()->get()->flatMap(fn (Category $c): array => [$c->_lft, $c->_rgt])->sort()->values()->all();
    expect(Category::isBroken())->toBeFalse()->and($bounds)->toBe($bounds === [] ? [] : range(1, count($bounds)));
}

it('deletes an unused brand with its SEO fields and redirects, and audits it', function (): void {
    $brand = Brand::factory()->create(['name' => 'Typo Brand', 'slug' => 'typo']);
    $kept = Brand::factory()->create();
    seoRowsFor('brand', $brand->id);
    seoRowsFor('category', $brand->id);
    Event::fake([BrandChanged::class]);

    $this->deleteJson("/api/v1/admin/brands/{$brand->id}/permanently")->assertNoContent();

    expect(Brand::query()->pluck('id')->all())->toBe([$kept->id])
        ->and(seoRowsLeft('brand', $brand->id))->toBe(0)
        ->and(seoRowsLeft('category', $brand->id))->toBe(2);
    Event::assertDispatched(BrandChanged::class, fn (BrandChanged $e): bool => $e->brandId === $brand->id && $e->slug === 'typo');

    $audit = AuditSensitive::query()->where('action', AuditAction::BrandDeleted->value)->sole();
    expect($audit->user_id)->toBe($this->owner->id)->and($audit->before)->toMatchArray(['name' => 'Typo Brand', 'slug' => 'typo']);
    $row = collect($this->getJson('/api/v1/admin/audit?filter[area]=catalog')->assertOk()->json('data'))->firstWhere('kind', 'brand_deleted');
    expect($row['subject'])->toMatchArray(['type' => 'brand', 'label' => 'Typo Brand']);

    $this->deleteJson("/api/v1/admin/brands/{$brand->id}/permanently")->assertNotFound();
});

it('refuses a brand that products use, archived ones included', function (): void {
    $brand = Brand::factory()->create();
    Product::factory()->create(['brand_id' => $brand->id, 'status' => 'archived']);

    $one = $this->deleteJson("/api/v1/admin/brands/{$brand->id}/permanently")->assertConflict()->json('detail');
    Product::factory()->create(['brand_id' => $brand->id]);
    $two = $this->deleteJson("/api/v1/admin/brands/{$brand->id}/permanently")->assertConflict()->json('detail');

    expect($one)->toStartWith('1 product uses')
        ->and($two)->toStartWith('2 products use')
        ->and(Brand::query()->whereKey($brand->id)->exists())->toBeTrue()
        ->and(AuditSensitive::query()->where('action', AuditAction::BrandDeleted->value)->exists())->toBeFalse();
});

it('deletes an empty category, closes the gap in the tree and frees its slug', function (): void {
    $id = fn (string $name, ?int $parent = null): int => $this->postJson('/api/v1/admin/categories', ['name' => $name, 'parent_id' => $parent])->assertCreated()->json('id');
    $root = $id('Toys');
    $first = $id('Typo', $root);
    $second = $id('Puzzles', $root);
    $other = $id('Books');
    seoRowsFor('category', $first);
    Event::fake([CategoryChanged::class]);

    $this->deleteJson("/api/v1/admin/categories/{$first}/permanently")->assertNoContent();

    expect(Category::withTrashed()->orderBy('id')->pluck('id')->all())->toBe([$root, $second, $other])
        ->and(Category::query()->findOrFail($second)->position)->toBe(0)
        ->and(seoRowsLeft('category', $first))->toBe(0);
    assertTreeIntact();
    Event::assertDispatched(CategoryChanged::class, fn (CategoryChanged $e): bool => $e->categoryId === $first && $e->slug === 'typo');

    $row = collect($this->getJson('/api/v1/admin/audit?filter[area]=catalog')->assertOk()->json('data'))->firstWhere('kind', 'category_deleted');
    expect($row['subject'])->toMatchArray(['type' => 'category', 'label' => 'Typo']);

    $this->postJson('/api/v1/admin/categories', ['name' => 'Typo'])->assertCreated()->assertJsonPath('slug', 'typo');
    assertTreeIntact();
});

it('refuses a category in use and leaves the tree alone', function (Closure $use, string $reason): void {
    $category = Category::factory()->create();
    $use($category);
    $before = Category::query()->orderBy('id')->get(['id', '_lft', '_rgt'])->toArray();

    $detail = $this->deleteJson("/api/v1/admin/categories/{$category->id}/permanently")->assertConflict()->json('detail');

    expect($detail)->toContain($reason)
        ->and(Category::query()->orderBy('id')->get(['id', '_lft', '_rgt'])->toArray())->toBe($before)
        ->and(AuditSensitive::query()->where('action', AuditAction::CategoryDeleted->value)->exists())->toBeFalse();
})->with([
    'an archived subcategory' => [fn (Category $c) => test()->deleteJson('/api/v1/admin/categories/'.test()->postJson('/api/v1/admin/categories', ['name' => 'Child', 'parent_id' => $c->id])->json('id'))->assertNoContent(), '1 subcategory'],
    'an archived product' => [fn (Category $c) => Product::factory()->create(['primary_category_id' => $c->id, 'status' => 'archived']), '1 product is'],
    'a product with it as an extra category' => [fn (Category $c) => Product::factory()->create()->categories()->attach($c->id), '1 product is'],
    // Its category would become null, and such a banner shows on every category page.
    'a banner of its own' => [fn (Category $c) => App\Domain\Content\Models\Banner::query()->create(['placement' => 'announcement_bar', 'name' => 'x', 'title' => 'x', 'category_id' => $c->id]), '1 banner is'],
]);
