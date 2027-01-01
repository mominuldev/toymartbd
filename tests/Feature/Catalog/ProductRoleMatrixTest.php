<?php

declare(strict_types=1);

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use Illuminate\Support\Facades\Http;
use Tests\Support\RoleMatrix;

/*
 * 403 role matrix for every admin products endpoint (CLAUDE.md rule 21).
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
});

/**
 * A minimal simple-product document with no cost_price (so only the endpoint's own
 * permission decides), unique per call.
 *
 * @return array<string, mixed>
 */
function roleMatrixProductDocument(int $categoryId, ?string $price = '500'): array
{
    return [
        'name' => 'Matrix Toy '.uniqid(),
        'type' => 'simple',
        'status' => 'active',
        'primary_category_id' => $categoryId,
        'category_ids' => [$categoryId],
        'variants' => [['price' => $price]],
    ];
}

it('guards GET /products with catalog.view', function (): void {
    RoleMatrix::assert($this, Permission::CatalogView, fn () => $this->getJson('/api/v1/admin/products'));
});

it('guards GET /products/{product} with catalog.view', function (): void {
    $product = Product::factory()->create();

    RoleMatrix::assert($this, Permission::CatalogView, fn () => $this->getJson("/api/v1/admin/products/{$product->id}"));
});

it('guards POST /products with catalog.create', function (): void {
    $category = Category::factory()->create();

    RoleMatrix::assert($this, Permission::CatalogCreate, fn () => $this->postJson('/api/v1/admin/products', roleMatrixProductDocument($category->id)), 201);

    $allowed = collect(Role::cases())->filter(fn (Role $role): bool => RoleMatrix::allows($role, Permission::CatalogCreate))->count();
    expect(Product::query()->count())->toBe($allowed);
});

it('guards PUT /products/{product} with catalog.update', function (): void {
    $product = Product::factory()->priced('500.00')->create();
    $document = roleMatrixProductDocument($product->primary_category_id);

    RoleMatrix::assert($this, Permission::CatalogUpdate, fn () => $this->putJson("/api/v1/admin/products/{$product->id}", $document));
});

it('guards a price change on PUT /products/{product} with catalog.update_price', function (): void {
    $product = Product::factory()->priced('500.00')->create();

    RoleMatrix::assert($this, Permission::CatalogUpdatePrice, function () use ($product) {
        $price = (string) random_int(600, 999);

        return $this->putJson("/api/v1/admin/products/{$product->id}", roleMatrixProductDocument($product->primary_category_id, $price));
    });
});

it('guards cost_price on POST /products with catalog.view_cost', function (): void {
    $category = Category::factory()->create();

    foreach (Role::cases() as $role) {
        $allowed = RoleMatrix::allows($role, Permission::CatalogCreate) && RoleMatrix::allows($role, Permission::CatalogViewCost);
        RoleMatrix::assertFor($this, $role, $allowed, function () use ($category) {
            $document = roleMatrixProductDocument($category->id);
            $document['variants'][0]['cost_price'] = '300';

            return $this->postJson('/api/v1/admin/products', $document);
        }, 201);
    }
});

it('leaves a product untouched for a role without catalog.update', function (): void {
    $product = Product::factory()->create(['name' => 'Before']);

    RoleMatrix::assertFor($this, Role::Viewer, false, fn () => $this->putJson("/api/v1/admin/products/{$product->id}", roleMatrixProductDocument($product->primary_category_id)));

    expect($product->refresh()->name)->toBe('Before');
});

it('guards DELETE /products/{product} with catalog.archive', function (): void {
    $product = Product::factory()->create();

    RoleMatrix::assert($this, Permission::CatalogArchive, fn () => $this->deleteJson("/api/v1/admin/products/{$product->id}"), 204);

    expect($product->refresh()->isActive())->toBeFalse();
});

it('guards DELETE /products/{product}/permanently with catalog.archive', function (): void {
    RoleMatrix::assert($this, Permission::CatalogArchive, function () {
        $product = Product::factory()->create();

        return $this->deleteJson("/api/v1/admin/products/{$product->id}/permanently");
    }, 204);
});

it('leaves a product active for a role without catalog.archive', function (): void {
    $product = Product::factory()->create();

    RoleMatrix::assertFor($this, Role::ContentEditor, false, fn () => $this->deleteJson("/api/v1/admin/products/{$product->id}"));

    expect($product->refresh()->isActive())->toBeTrue();
});

it('refuses a guest with 401 on every admin products endpoint', function (string $method, string $uri): void {
    $product = Product::factory()->create();

    $this->json($method, str_replace('{id}', (string) $product->id, $uri), ['name' => 'X'])
        ->assertUnauthorized()
        ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/unauthenticated');
})->with([
    ['GET', '/api/v1/admin/products'],
    ['POST', '/api/v1/admin/products'],
    ['GET', '/api/v1/admin/products/{id}'],
    ['PUT', '/api/v1/admin/products/{id}'],
    ['DELETE', '/api/v1/admin/products/{id}'],
    ['DELETE', '/api/v1/admin/products/{id}/permanently'],
]);

it('guards POST /products/{product}/duplicate with catalog.create', function (): void {
    $product = Product::factory()->create();

    RoleMatrix::assert($this, Permission::CatalogCreate, fn () => $this->postJson("/api/v1/admin/products/{$product->id}/duplicate"), 201);

    $allowed = collect(Role::cases())->filter(fn (Role $role): bool => RoleMatrix::allows($role, Permission::CatalogCreate))->count();
    expect(Product::query()->count())->toBe(1 + $allowed);
});

it('refuses a guest with 401 on duplicate', function (): void {
    $product = Product::factory()->create();

    $this->postJson("/api/v1/admin/products/{$product->id}/duplicate")->assertUnauthorized();
});

it('guards POST /products/margin-preview with catalog.view_cost', function (): void {
    RoleMatrix::assert($this, Permission::CatalogViewCost, fn () => $this->postJson('/api/v1/admin/products/margin-preview', ['rows' => [['price' => '100', 'cost_price' => '60']]]));
});

it('guards POST /products/seo-measure with catalog.view', function (): void {
    RoleMatrix::assert($this, Permission::CatalogView, fn () => $this->postJson('/api/v1/admin/products/seo-measure', ['title' => 'Wooden Train Set']));
});

it('guards the BSTI certificate endpoints: view to download, update to attach or remove', function (): void {
    Illuminate\Support\Facades\Storage::fake(App\Domain\Catalog\Services\MediaUrls::originalsDisk());
    $product = Product::factory()->create();
    $pdf = static fn (): Illuminate\Http\UploadedFile => Illuminate\Http\UploadedFile::fake()->createWithContent('c.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

    RoleMatrix::assert($this, Permission::CatalogUpdate, fn () => $this->post("/api/v1/admin/products/{$product->id}/compliance/certificate", ['file' => $pdf()], ['Accept' => 'application/json']));
    RoleMatrix::assert($this, Permission::CatalogView, fn () => $this->get("/api/v1/admin/products/{$product->id}/compliance/certificate", ['Accept' => 'application/json']));
    RoleMatrix::assert($this, Permission::CatalogUpdate, fn () => $this->deleteJson("/api/v1/admin/products/{$product->id}/compliance/certificate"));
});

it('allows uploading and removing the product video only with catalog.update', function (): void {
    Illuminate\Support\Facades\Storage::fake(App\Domain\Catalog\Services\MediaUrls::disk());
    $product = Product::factory()->create();
    $mp4 = static fn (): Illuminate\Http\UploadedFile => Illuminate\Http\UploadedFile::fake()->createWithContent('v.mp4', "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2".str_repeat("\x00", 400));

    RoleMatrix::assert($this, Permission::CatalogUpdate, fn () => $this->post("/api/v1/admin/products/{$product->id}/video", ['file' => $mp4()], ['Accept' => 'application/json']));
    RoleMatrix::assert($this, Permission::CatalogUpdate, fn () => $this->deleteJson("/api/v1/admin/products/{$product->id}/video"));
});

it('shows stock by location only with inventory.view', function (): void {
    $product = Product::factory()->create();

    foreach (Role::cases() as $role) {
        if (! RoleMatrix::allows($role, Permission::CatalogView)) {
            continue;
        }

        RoleMatrix::assertFor($this, $role, true, fn () => $this->getJson("/api/v1/admin/products/{$product->id}"));
        $json = $this->getJson("/api/v1/admin/products/{$product->id}")->json();

        expect(array_key_exists('stock_by_location', $json))->toBe(RoleMatrix::allows($role, Permission::InventoryView), $role->value);
    }
});
