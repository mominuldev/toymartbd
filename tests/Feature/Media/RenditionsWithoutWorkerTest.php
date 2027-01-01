<?php

declare(strict_types=1);

use App\Domain\Catalog\Enums\ImageProcessingStatus;
use App\Domain\Catalog\Jobs\GenerateImageRenditions;
use App\Domain\Catalog\Media\Models\Media;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Models\Enums\Role;
use App\Models\User;
use App\Support\RunJobSync;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\MediaKit;

/*
 * The hosting runs no queue worker, so an image left to the `database` queue stayed
 * `processing` with no preview. The other suites use the sync queue and cannot see that.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    config([
        'queue.default' => 'database',
        'services.storefront.url' => '',
        'services.storefront.revalidate_secret' => '',
        'media.cdn_url' => null,
    ]);
    Storage::fake('public');
    Storage::fake('local');

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->actingAs(User::factory()->withRole(Role::Manager)->create()->refresh(), 'web');
});

function queuedRenditionJobs(): int
{
    return DB::table('jobs')->where('payload', 'like', '%Renditions%')->count();
}

it('readies a library upload and its replacement in the request', function (): void {
    $upload = MediaKit::upload(MediaKit::image())->assertCreated()->assertJsonPath('processing_status', 'ready');
    expect($upload->json('urls.thumb'))->not->toBeNull();

    $media = Media::query()->sole();
    $this->post("/api/v1/admin/media/{$media->id}/replace", ['file' => MediaKit::image('new.jpg', 900, 900)], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('processing_status', 'ready');

    expect(queuedRenditionJobs())->toBe(0);
});

it('readies a product image and its crop in the request', function (): void {
    $product = Product::factory()->create();

    $upload = $this->post("/api/v1/admin/products/{$product->id}/images", ['file' => MediaKit::image()], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('processing_status', 'ready');
    expect($upload->json('urls.thumb'))->not->toBeNull();

    $image = ProductImage::query()->sole();
    $this->postJson("/api/v1/admin/products/{$product->id}/images/{$image->id}/crop", ['x' => 0, 'y' => 0, 'width' => 200, 'height' => 200])
        ->assertOk()->assertJsonPath('processing_status', 'ready');

    expect(queuedRenditionJobs())->toBe(0);
});

it('marks the image failed, without throwing, when its renditions cannot be made', function (): void {
    $image = ProductImage::factory()->create([
        'path' => 'products/1/no-master',
        'processing_status' => ImageProcessingStatus::Processing,
    ]);

    RunJobSync::for(new GenerateImageRenditions($image->id));

    expect($image->refresh()->processing_status)->toBe(ImageProcessingStatus::Failed);
});
