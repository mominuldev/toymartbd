<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\DeleteUnusedProduct;
use App\Domain\Catalog\Actions\DuplicateProduct;
use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Services\MediaUrls;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * The product page's video: a link in the product document, or an uploaded file shown instead of it.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '', 'media.cdn_url' => null]);
    Storage::fake(MediaUrls::disk());
    Storage::fake(MediaUrls::originalsDisk());

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->actingAs(User::factory()->withRole(Role::Manager)->create()->refresh(), 'web');
});

function videoFile(string $type = 'mp4', string $name = 'Toy demo.mp4'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, match ($type) {
        'mp4' => "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2".str_repeat("\x00", 400),
        'mov' => "\x00\x00\x00\x14ftypqt  \x00\x00\x02\x00qt  ".str_repeat("\x00", 400),
        default => '<html><script>alert(1)</script></html>',
    });
}

function uploadVideo(Product $product, UploadedFile $file): TestResponse
{
    return test()->post("/api/v1/admin/products/{$product->id}/video", ['file' => $file], ['Accept' => 'application/json']);
}

/** @param  array<string, mixed>  $overrides */
function saveVideoDocument(Product $product, array $overrides): TestResponse
{
    return test()->putJson("/api/v1/admin/products/{$product->id}", [
        'name' => $product->name,
        'type' => 'simple',
        'status' => $product->status->value,
        'primary_category_id' => $product->primary_category_id,
        'category_ids' => [$product->primary_category_id],
        'variants' => [['price' => '2450.00']],
        ...$overrides,
    ]);
}

function storefrontVideo(Product $product): mixed
{
    $token = User::factory()->create(['is_active' => false])->createToken('storefront', ['storefront:read'])->plainTextToken;
    app('auth')->forgetGuards();

    $video = test()->withToken($token)->getJson('/api/v1/storefront/products/'.$product->slug)->assertOk()->json('video');
    // Back to a clean admin request: no token, no remembered storefront user.
    test()->flushHeaders();
    app('auth')->forgetGuards();

    return $video;
}

it('saves a video link, keeps it when omitted and clears it on null', function (): void {
    $product = Product::factory()->create();
    $link = 'https://youtu.be/Abc_def-123';

    saveVideoDocument($product, ['video_url' => $link])->assertOk()->assertJsonPath('video_url', $link)->assertJsonPath('video_file', null);
    saveVideoDocument($product, [])->assertOk()->assertJsonPath('video_url', $link);
    saveVideoDocument($product, ['video_url' => null])->assertOk()->assertJsonPath('video_url', null);
});

it('refuses a link the product page cannot play', function (string $link): void {
    saveVideoDocument(Product::factory()->create(), ['video_url' => $link])
        ->assertUnprocessable()->assertJsonPath('errors.0.field', 'video_url');
})->with(['https://example.com/page', 'http://youtu.be/Abc_def-123', 'javascript:alert(1)', 'https://example.com/a b.mp4']);

it('gives the storefront the player of a link, and null without a video', function (): void {
    expect(storefrontVideo(Product::factory()->create()))->toBeNull()
        ->and(storefrontVideo(Product::factory()->create(['video_url' => 'https://youtu.be/Abc_def-123'])))->toBe([
            'url' => 'https://youtu.be/Abc_def-123',
            'kind' => 'youtube',
            'src' => 'https://www.youtube-nocookie.com/embed/Abc_def-123?autoplay=1&playsinline=1&rel=0',
            'position' => 0,
        ]);
});

it('uploads a video, shows it instead of the link, replaces it and removes it', function (): void {
    $product = Product::factory()->create(['video_url' => 'https://youtu.be/Abc_def-123']);
    $disk = Storage::disk(MediaUrls::disk());

    uploadVideo($product, videoFile())->assertOk()->assertJsonPath('video_file.name', 'Toy-demo.mp4');
    $first = (string) $product->refresh()->video_path;
    $disk->assertExists($first);
    expect($first)->toEndWith('.mp4');

    uploadVideo($product, videoFile())->assertOk();
    $second = (string) $product->refresh()->video_path;
    $disk->assertMissing($first);
    $disk->assertExists($second);

    // Saving the document never touches the upload.
    saveVideoDocument($product, [])->assertOk()->assertJsonPath('video_file.url', MediaUrls::url($second));

    $this->deleteJson("/api/v1/admin/products/{$product->id}/video")->assertOk()->assertJsonPath('video_file', null);
    $this->deleteJson("/api/v1/admin/products/{$product->id}/video")->assertOk();
    $disk->assertMissing($second);
    expect($product->refresh()->video_url)->toBe('https://youtu.be/Abc_def-123');

    $product->forceFill(['video_path' => $second])->save();
    expect(storefrontVideo($product))->toBe(['url' => MediaUrls::url($second), 'kind' => 'file', 'src' => MediaUrls::url($second), 'position' => 0]);
});

it('refuses a file that is not an MP4 or WebM video by content, or is too large', function (): void {
    $product = Product::factory()->create();

    uploadVideo($product, videoFile('html'))->assertUnprocessable()->assertJsonPath('errors.0.field', 'file');
    uploadVideo($product, videoFile('mov'))->assertUnprocessable()->assertJsonPath('errors.0.field', 'file');
    config(['media.video_max_bytes' => 1024]);
    uploadVideo($product, UploadedFile::fake()->create('big.mp4', 2, 'video/mp4'))->assertUnprocessable()->assertJsonPath('errors.0.field', 'file');

    expect($product->refresh()->video_path)->toBeNull()
        ->and(Storage::disk(MediaUrls::disk())->allFiles())->toBe([]);
});

it('keeps a file a duplicated product still shows, and deletes it with the last one', function (): void {
    $source = Product::factory()->create();
    uploadVideo($source, videoFile())->assertOk();
    $copy = app(DuplicateProduct::class)->handle($source->refresh());
    $path = (string) $source->video_path;
    expect($copy->video_path)->toBe($path);

    $this->deleteJson("/api/v1/admin/products/{$source->id}/video")->assertOk();
    Storage::disk(MediaUrls::disk())->assertExists($path);

    app(DeleteUnusedProduct::class)->handle($copy, null);
    Storage::disk(MediaUrls::disk())->assertMissing($path);
});

it('places the video among the images, and keeps its place when images come and go', function (): void {
    $product = Product::factory()->create(['video_url' => 'https://youtu.be/Abc_def-123']);
    $image = fn (int $position, bool $primary = false): int => ProductImage::factory()->create(['product_id' => $product->id, 'position' => $position, 'is_primary' => $primary, 'path' => "products/x/{$position}", 'rendition_widths' => [160, 1200]])->id;
    $ids = [$image(0), $image(1), $image(2, primary: true)];
    $url = "/api/v1/admin/products/{$product->id}/images/reorder";
    $position = fn (): ?int => $product->refresh()->video_position;

    // After every image until it is moved.
    expect(storefrontVideo($product)['position'])->toBe(3);
    $this->actingAs(User::factory()->withRole(Role::Manager)->create()->refresh(), 'web');

    $this->postJson($url, ['ids' => $ids, 'video_position' => 1])->assertOk();
    expect($position())->toBe(1);
    $this->postJson($url, ['ids' => $ids])->assertOk();
    expect($position())->toBe(1);
    // The storefront leads with the primary image, so it also comes before the video.
    expect(storefrontVideo($product)['position'])->toBe(2);

    $this->actingAs(User::factory()->withRole(Role::Manager)->create()->refresh(), 'web');
    $this->deleteJson("/api/v1/admin/products/{$product->id}/images/{$ids[0]}")->assertNoContent();
    expect($position())->toBe(0)->and(storefrontVideo($product)['position'])->toBe(0);

    $this->actingAs(User::factory()->withRole(Role::Manager)->create()->refresh(), 'web');
    $this->postJson($url, ['ids' => [$ids[1], $ids[2]], 'video_position' => 2])->assertOk();
    expect($position())->toBeNull();
    $this->postJson($url, ['ids' => [$ids[1], $ids[2]], 'video_position' => -1])->assertUnprocessable();
});

it('refreshes the product page when only the video moves, and not when nothing moved', function (): void {
    $product = Product::factory()->create(['video_url' => 'https://youtu.be/Abc_def-123']);
    $ids = [
        ProductImage::factory()->create(['product_id' => $product->id, 'position' => 0])->id,
        ProductImage::factory()->create(['product_id' => $product->id, 'position' => 1])->id,
    ];
    Event::fake([ProductChanged::class]);

    $move = fn () => $this->postJson("/api/v1/admin/products/{$product->id}/images/reorder", ['ids' => $ids, 'video_position' => 1])->assertOk();
    $move();
    Event::assertDispatched(ProductChanged::class, fn (ProductChanged $e): bool => $e->slug === $product->slug);
    $move();
    Event::assertDispatchedTimes(ProductChanged::class, 1);
});

it('plays a library video, follows its replacement, and protects it from deletion while used', function (): void {
    $product = Product::factory()->create();
    uploadVideo($product, videoFile())->assertOk();
    $own = (string) $product->refresh()->video_path;
    $video = fn (array $body) => $this->postJson("/api/v1/admin/products/{$product->id}/video", $body);

    $media = $this->post('/api/v1/admin/media', ['file' => videoFile(name: 'Library demo.mp4')], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('kind', 'video')->assertJsonPath('processing_status', 'ready')->assertJsonPath('mime', 'video/mp4')->json();

    $video(['media_id' => $media['id']])->assertOk()->assertJsonPath('video_file.url', $media['public_url'])->assertJsonPath('video_file.name', 'Library-demo.mp4');
    Storage::disk(MediaUrls::disk())->assertMissing($own);
    $this->deleteJson("/api/v1/admin/media/{$media['id']}")->assertConflict()->assertJsonPath('usages.0.type', 'product_video');

    Event::fake([ProductChanged::class]);
    $replaced = $this->post("/api/v1/admin/media/{$media['id']}/replace", ['file' => videoFile()], ['Accept' => 'application/json'])->assertOk()->json('public_url');
    Event::assertDispatched(ProductChanged::class, fn (ProductChanged $e): bool => $e->slug === $product->slug);
    expect($replaced)->not->toBe($media['public_url'])->and(storefrontVideo($product)['src'])->toBe($replaced);

    $this->actingAs(User::factory()->withRole(Role::Manager)->create()->refresh(), 'web');
    $this->deleteJson("/api/v1/admin/products/{$product->id}/video")->assertOk()->assertJsonPath('video_file', null);
    $this->getJson("/api/v1/admin/media/{$media['id']}")->assertOk()->assertJsonPath('used_in', []);

    $pdf = $this->post('/api/v1/admin/media', ['file' => Tests\Feature\Media\MediaKit::pdf()], ['Accept' => 'application/json'])->json('id');
    $video(['media_id' => $pdf])->assertUnprocessable();
    $video(['media_id' => 999999])->assertUnprocessable();
    $video([])->assertUnprocessable();
});

it('takes H.264 in a QuickTime container as MP4, and refuses HEVC', function (): void {
    $product = Product::factory()->create();
    // The video data comes first, as CapCut writes it: the codec is found in the moov box after it.
    $file = fn (string $codec): UploadedFile => UploadedFile::fake()->createWithContent('capcut.mp4', "\x00\x00\x00\x14ftypqt  \x00\x00\x02\x00qt  \x00\x00\x01\x00mdat".str_repeat("\x01", 248)."\x00\x00\x00\x40moov".str_pad("stsd{$codec}", 56, "\x00"));

    uploadVideo($product, $file('avc1'))->assertOk()->assertJsonPath('video_file.name', 'capcut.mp4');
    expect((string) $product->refresh()->video_path)->toEndWith('.mp4');
    uploadVideo($product, $file('hvc1'))->assertUnprocessable();
});

it('removes the video with the save, and keeps it when the save is refused', function (): void {
    $product = Product::factory()->create(['type' => 'simple', 'status' => 'draft', 'video_url' => 'https://youtu.be/Abc_def-123']);
    uploadVideo($product, videoFile())->assertOk();
    $key = (string) $product->refresh()->video_path;

    saveVideoDocument($product, ['remove_video' => true, 'name' => ''])->assertUnprocessable();
    saveVideoDocument($product, ['remove_video' => true, 'variants' => [['price' => '-1']]])->assertUnprocessable();
    saveVideoDocument($product, ['remove_video' => false])->assertOk();
    expect($product->refresh()->video_path)->toBe($key);
    Storage::disk(MediaUrls::disk())->assertExists($key);

    Event::fake([ProductChanged::class]);
    saveVideoDocument($product, ['remove_video' => true])->assertOk()
        ->assertJsonPath('video_file', null)
        ->assertJsonPath('video_url', 'https://youtu.be/Abc_def-123');
    expect($product->refresh()->video_path)->toBeNull();
    Storage::disk(MediaUrls::disk())->assertMissing($key);
    Event::assertDispatched(ProductChanged::class);

    saveVideoDocument($product, ['remove_video' => true])->assertOk(); // nothing left to remove
    test()->postJson('/api/v1/admin/products', ['remove_video' => true])->assertUnprocessable()->assertJsonFragment(['field' => 'remove_video']);
});
