<?php

declare(strict_types=1);

use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\InboxMediaKind;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxMediaFile;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Services\ChatAttachments;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Inbox\InboxFixtures;
use Tests\Support\RoleMatrix;

/* F1c — a one-off file from the composer, and the prune of uploads nothing uses (§20). */

beforeEach(function (): void {
    Http::preventStrayRequests();
    Queue::fake();
    Storage::fake('public');
    Storage::fake('local');
    InboxFixtures::configure();
    (new RolesAndPermissionsSeeder)->run();
    $this->actingAs(User::factory()->withRole(Role::SuperAdmin)->create()->refresh(), 'web');
});

function composerFile(InboxMediaKind $kind = InboxMediaKind::Audio, string $mime = 'audio/mp4'): InboxMediaFile
{
    $path = 'inbox/media/'.strtolower((string) Str::ulid()).'.bin';
    Storage::disk('public')->put($path, 'bytes');

    return InboxMediaFile::query()->create(['kind' => $kind, 'path' => $path, 'mime' => $mime, 'filename' => 'note.bin', 'size_bytes' => 5]);
}

function sendFile(Conversation $conversation, InboxMediaFile $file, ?string $body = null)
{
    return test()->postJson("/api/v1/admin/inbox/conversations/{$conversation->id}/files", ['inbox_media_file_id' => $file->id, 'body' => $body]);
}

it('sends the text first, then the file, each through its own queued job', function (): void {
    $conversation = InboxFixtures::conversation();
    $file = composerFile();

    sendFile($conversation, $file, 'শুনুন')->assertStatus(202)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.body', 'শুনুন')
        ->assertJsonPath('data.1.attachment.type', 'audio');

    expect(ConversationMessage::query()->latest('id')->first()?->meta)->toBe(['attachment' => ['type' => 'audio', 'file_id' => $file->id]]);
    Queue::assertPushed(SendInboxMessage::class, 2);
});

it('refuses a format the channel cannot carry before anything is queued', function (InboxChannel $channel, string $mime): void {
    sendFile(InboxFixtures::conversation(['channel' => $channel]), composerFile(mime: $mime), 'text')->assertConflict();

    expect(ConversationMessage::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'WebM on WhatsApp' => [InboxChannel::WhatsApp, 'audio/webm'],
    'Ogg on Instagram' => [InboxChannel::Instagram, 'audio/ogg'],
    'anything on the web form' => [InboxChannel::WebForm, 'audio/mp4'],
]);

it('sends neither the text nor the file after the window closed, or when the file is gone', function (): void {
    sendFile(InboxFixtures::conversation(['last_inbound_at' => now()->subHours(25)]), composerFile(), 'text')->assertConflict();

    $file = composerFile();
    Storage::disk('public')->delete($file->path);
    sendFile(InboxFixtures::conversation(), $file, 'text')->assertConflict();

    $this->postJson('/api/v1/admin/inbox/conversations/'.InboxFixtures::conversation()->id.'/files', ['inbox_media_file_id' => 999999])
        ->assertUnprocessable();
    expect(ConversationMessage::query()->count())->toBe(0);
});

it('keeps an uploaded photo as a small JPEG every channel takes, and sends it', function (): void {
    $upload = fn (UploadedFile $f) => $this->post('/api/v1/admin/inbox/saved-replies/media-files', ['kind' => 'image', 'file' => $f], ['Accept' => 'application/json']);

    $id = $upload(UploadedFile::fake()->image('My photo.png', 2000, 1000))->assertCreated()
        ->assertJsonPath('kind', 'image')->assertJsonPath('mime', 'image/jpeg')->assertJsonPath('filename', 'My-photo.jpg')
        ->assertJsonPath('channels.instagram', true)->json('id');
    $file = InboxMediaFile::query()->findOrFail($id);
    expect(getimagesizefromstring((string) Storage::disk('public')->get($file->path)))->toMatchArray([0 => 1600, 1 => 800, 'mime' => 'image/jpeg']);

    sendFile(InboxFixtures::conversation(), $file)->assertStatus(202)->assertJsonPath('data.0.attachment.type', 'image');
    $out = app(ChatAttachments::class)->outbound(ConversationMessage::query()->sole()->meta['attachment'] ?? null, InboxChannel::Instagram);
    expect($out?->type)->toBe('image')->and($out?->mime)->toBe('image/jpeg');

    $upload(UploadedFile::fake()->createWithContent('x.jpg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'))->assertUnprocessable();
    config(['inbox.media.image_max_pixels' => 100]);
    $upload(UploadedFile::fake()->image('big.png', 20, 20))->assertUnprocessable();
});

it('needs inbox.reply (role matrix)', function (): void {
    $conversation = InboxFixtures::conversation();
    $file = composerFile();
    RoleMatrix::assert($this, Permission::InboxReply, fn () => sendFile($conversation, $file), 202);
});

describe('pruning', function (): void {
    it('deletes only old uploads that no saved reply and no message uses', function (): void {
        $orphan = composerFile();
        $inReply = composerFile();
        $queued = composerFile();
        $sent = composerFile();
        $reply = SavedReply::query()->create(['name' => 'Old', 'shortcut' => 'old', 'archived_at' => now()]);
        $reply->messages()->create(['position' => 0, 'kind' => 'audio', 'inbox_media_file_id' => $inReply->id]);
        sendFile(InboxFixtures::conversation(), $queued)->assertStatus(202);
        sendFile(InboxFixtures::conversation(), $sent)->assertStatus(202);
        ConversationMessage::query()->latest('id')->first()?->update(['delivery_status' => 'sent']);

        $this->travel(23)->hours();
        $this->artisan('toymart:inbox:prune-media')->assertSuccessful();
        expect(InboxMediaFile::query()->count())->toBe(4);

        $this->travel(2)->hours();
        $young = composerFile();
        $this->artisan('toymart:inbox:prune-media')->expectsOutputToContain('Deleted 1 ')->assertSuccessful();

        expect(InboxMediaFile::query()->orderBy('id')->pluck('id')->all())->toBe([$inReply->id, $queued->id, $sent->id, $young->id]);
        Storage::disk('public')->assertMissing($orphan->path);
        Storage::disk('public')->assertExists([$inReply->path, $queued->path, $sent->path, $young->path]);
    });

    it('gives a file its grace period again when it is sent', function (): void {
        $file = composerFile();
        $this->travel(3)->days();
        sendFile(InboxFixtures::conversation(), $file)->assertStatus(202);

        expect($file->refresh()->updated_at?->isToday())->toBeTrue();
    });
});
