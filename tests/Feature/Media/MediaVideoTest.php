<?php

declare(strict_types=1);

use App\Domain\Catalog\Media\Models\Media;
use App\Domain\Catalog\Services\MediaUrls;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\MediaKit;

/*
 * Videos in the media library: MP4 or WebM by content, up to 50 MB, on the public disk.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    Storage::fake(MediaUrls::disk());
    Storage::fake(MediaUrls::originalsDisk());
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->actingAs(User::factory()->withRole(Role::Manager)->create()->refresh(), 'web');
});

function libraryVideo(string $brand = 'isom', int $bytes = 400, string $name = 'Toy demo.mp4'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "\x00\x00\x00\x18ftyp{$brand}\x00\x00\x02\x00isomiso2".str_repeat("\x00", $bytes));
}

it('stores a video publicly, ready at once, and lists, counts, downloads, zips and deletes it', function (): void {
    $id = MediaKit::upload(libraryVideo(), ['alt_text' => 'ignored'])->assertCreated()
        ->assertJsonPath('kind', 'video')->assertJsonPath('filename', 'Toy-demo.mp4')->assertJsonPath('alt_text', null)
        ->assertJsonPath('alt_status', 'not_applicable')->assertJsonPath('urls.thumb', null)->json('id');
    $media = Media::query()->findOrFail($id);
    $disk = Storage::disk(MediaUrls::disk());

    $disk->assertExists($media->originalPath());
    expect(Storage::disk(MediaUrls::originalsDisk())->allFiles())->toBe([])
        ->and($media->publicUrl())->toBe(MediaUrls::url($media->base_path.'/video.mp4'));

    $this->getJson('/api/v1/admin/media?filter[kind]=video')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/media/counts')->assertJsonPath('data.kinds.video', 1);
    $this->get("/api/v1/admin/media/{$id}/download")->assertOk()->assertDownload('Toy-demo.mp4');
    $this->get("/m/{$id}/toy-demo.webp")->assertNotFound();

    $response = $this->postJson('/api/v1/admin/media/bulk/download', ['ids' => [$id]])->assertOk();
    $zip = new ZipArchive;
    $path = tempnam(sys_get_temp_dir(), 'zip-test-');
    file_put_contents($path, $response->streamedContent());
    expect($zip->open($path))->toBeTrue()->and($zip->getFromName('Toy-demo.mp4'))->toBe($disk->get($media->originalPath()));
    $zip->close();
    unlink($path);

    $this->deleteJson("/api/v1/admin/media/{$id}")->assertNoContent();
    expect($disk->allFiles())->toBe([]);
});

it('allows a video over the image limit and refuses one over its own, a .mov, and a change of kind', function (): void {
    config(['media.max_bytes' => 1024, 'media.video_max_bytes' => 4096]);
    $id = MediaKit::upload(libraryVideo(bytes: 2048))->assertCreated()->json('id');
    MediaKit::upload(libraryVideo(bytes: 8192))->assertUnprocessable();
    MediaKit::upload(libraryVideo('qt  '))->assertUnprocessable()->assertJsonPath('errors.0.message', __('catalog.video.wrong_type'));

    $replace = fn (UploadedFile $file) => $this->post("/api/v1/admin/media/{$id}/replace", ['file' => $file], ['Accept' => 'application/json']);
    $replace(MediaKit::pdf())->assertUnprocessable();
    $replace(libraryVideo(name: 'second.mp4'))->assertOk()->assertJsonPath('filename', 'second.mp4');
});
