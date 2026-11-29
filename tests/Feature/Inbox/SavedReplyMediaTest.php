<?php

declare(strict_types=1);

use App\Domain\Ai\Inbox\AutoReply\AutoReplyToConversation;
use App\Domain\Ai\Services\AiDrivers;
use App\Domain\Catalog\Media\Models\Media;
use App\Domain\Inbox\Actions\IngestInboundMessage;
use App\Domain\Inbox\Drivers\MessengerDriver;
use App\Domain\Inbox\DTOs\InboundMessage;
use App\Domain\Inbox\DTOs\OutboundAttachment;
use App\Domain\Inbox\DTOs\OutboundMessage;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\InboxMediaKind;
use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxMediaFile;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Services\SavedReplyRenderer;
use App\Domain\Inbox\Support\ChatMedia;
use App\Domain\Inbox\Support\ReplyText;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\Feature\Inbox\InboxFixtures;
use Tests\Support\RoleMatrix;

/*
 * F1b — photos, videos and voice notes in saved replies (docs/_design/10-inbox-free-replies.md §19). Photos
 * come from the media library; voice notes and videos are uploaded (or recorded in the browser). Each goes
 * as its own message, sent by URL; a channel that cannot take a file's format never gets half a reply.
 */

const MEDIA_UPLOAD = '/api/v1/admin/inbox/saved-replies/media-files';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Queue::fake();
    Storage::fake('public');
    Storage::fake('local');
    InboxFixtures::configure();
    config(['inbox.media.ffmpeg' => null]);
});

function mediaStaff(Role $role = Role::SuperAdmin): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->withRole($role)->create()->refresh();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

/** @param  list<Permission>  $permissions */
function mediaStaffWith(array $permissions): User
{
    (new RolesAndPermissionsSeeder)->run();
    $role = RoleModel::findOrCreate('media_'.implode('_', array_map(static fn (Permission $p): string => str_replace('.', '_', $p->value), $permissions)), 'web');
    $role->syncPermissions(array_map(static fn (Permission $p): string => $p->value, $permissions));
    $user = User::factory()->create()->refresh();
    $user->assignRole($role);
    auth()->forgetGuards();
    test()->actingAs($user->refresh(), 'web');

    return $user;
}

/** Hand-made bytes that finfo recognises (no codec data: nothing here is ever played). */
function mediaBytes(string $type): string
{
    return match ($type) {
        'm4a' => "\x00\x00\x00\x18ftypM4A \x00\x00\x02\x00M4A isom".str_repeat("\x00", 400),
        'mp4' => "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2".str_repeat("\x00", 400),
        'mp3' => "ID3\x03\x00\x00\x00\x00\x00\x0a".str_repeat("\x00", 10)."\xff\xfb\x90\x64".str_repeat("\x00", 400),
        'ogg' => "OggS\x00\x02".str_repeat("\x00", 20)."\x01\x13OpusHead\x01\x01".str_repeat("\x00", 300),
        'webm' => "\x1a\x45\xdf\xa3\x9f\x42\x86\x81\x01\x42\xf7\x81\x01\x42\xf2\x81\x04\x42\xf3\x81\x08\x42\x82\x84webm\x42\x87\x81\x04\x42\x85\x81\x02".str_repeat("\x00", 300),
        default => 'just some text, not a sound',
    };
}

function mediaFile(InboxMediaKind $kind, string $mime, string $ext): InboxMediaFile
{
    $path = 'inbox/media/'.strtolower((string) Str::ulid()).'.'.$ext;
    Storage::disk('public')->put($path, 'bytes');

    return InboxMediaFile::query()->create(['kind' => $kind, 'path' => $path, 'mime' => $mime, 'filename' => 'note.'.$ext, 'size_bytes' => 5, 'duration_ms' => 4200]);
}

/** A ready library image with a real WebP master on the originals disk (for the JPEG chat copy). */
function mediaImage(): Media
{
    $media = Media::factory()->create();
    $gd = imagecreatetruecolor(40, 30);
    ob_start();
    imagewebp($gd);
    Storage::disk('local')->put($media->originalPath(), (string) ob_get_clean());

    return $media;
}

/** A shared reply: a text, then the given file messages. */
function mediaReply(array $files, array $attributes = [], string $text = 'এই যে আমাদের ম্যাট 👇'): SavedReply
{
    $reply = SavedReply::query()->create(['name' => 'Mat', 'shortcut' => 'mat-'.random_int(1000, 9999), ...$attributes]);
    $reply->messages()->create(['position' => 0, 'kind' => 'text', 'body' => $text]);
    foreach ($files as $i => $file) {
        $reply->messages()->create(['position' => $i + 1, 'kind' => $file instanceof Media ? 'image' : $file->kind->value, 'media_id' => $file instanceof Media ? $file->id : null, 'inbox_media_file_id' => $file instanceof InboxMediaFile ? $file->id : null]);
    }

    return $reply->refresh();
}

describe('uploading a voice note or video', function (): void {
    it('stores a recording by its content on the public disk, named voice-note-…, with the channels that take it', function (): void {
        mediaStaff();

        $res = $this->post(MEDIA_UPLOAD, ['kind' => 'audio', 'recorded' => '1', 'duration_ms' => 6400, 'file' => UploadedFile::fake()->createWithContent('blob', mediaBytes('m4a'))], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('kind', 'audio')
            ->assertJsonPath('mime', 'audio/mp4')
            ->assertJsonPath('duration_ms', 6400)
            ->assertJsonPath('recorded', true)
            ->assertJsonPath('channels', ['whatsapp' => true, 'messenger' => true, 'instagram' => true, 'live_chat' => true]);

        $file = InboxMediaFile::query()->sole();
        expect($file->filename)->toStartWith('voice-note-')->toEndWith('.m4a')
            ->and($file->path)->toMatch('#^inbox/media/[0-9a-z]{26}\.m4a$#')
            ->and($res->json('url'))->toContain($file->path);
        Storage::disk('public')->assertExists($file->path);
    });

    it('keeps a WebM recording as it is without ffmpeg, and says WhatsApp and Instagram cannot take it', function (): void {
        mediaStaff();

        $this->post(MEDIA_UPLOAD, ['kind' => 'audio', 'file' => UploadedFile::fake()->createWithContent('voice.webm', mediaBytes('webm'))], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('mime', 'audio/webm')
            ->assertJsonPath('channels', ['whatsapp' => false, 'messenger' => true, 'instagram' => false, 'live_chat' => true]);
    });

    it('converts a WebM recording to M4A when ffmpeg is configured', function (): void {
        $ffmpeg = trim((string) shell_exec('command -v ffmpeg 2>/dev/null'));
        if ($ffmpeg === '' || ! is_executable($ffmpeg)) {
            $this->markTestSkipped('ffmpeg is not installed here.');
        }
        mediaStaff();
        config(['inbox.media.ffmpeg' => $ffmpeg]);
        $webm = tempnam(sys_get_temp_dir(), 'f1b-').'.webm';
        exec(escapeshellarg($ffmpeg).' -nostdin -loglevel error -y -f lavfi -i sine=frequency=440:duration=1 -c:a libopus '.escapeshellarg($webm), $out, $code);
        if ($code !== 0) {
            $this->markTestSkipped('ffmpeg cannot encode Opus here.');
        }

        $this->post(MEDIA_UPLOAD, ['kind' => 'audio', 'recorded' => '1', 'file' => new UploadedFile($webm, 'blob', null, null, true)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('mime', 'audio/mp4')
            ->assertJsonPath('channels.whatsapp', true)
            ->assertJsonPath('channels.instagram', true);
        expect(InboxMediaFile::query()->sole()->path)->toEndWith('.m4a');
        @unlink($webm);
    });

    it('refuses by content: text as audio, MP3 as video, anything over the limit', function (): void {
        mediaStaff();
        $post = fn (string $kind, string $name, string $bytes) => $this->post(MEDIA_UPLOAD, ['kind' => $kind, 'file' => UploadedFile::fake()->createWithContent($name, $bytes)], ['Accept' => 'application/json']);

        $post('audio', 'note.mp3', mediaBytes('text'))->assertUnprocessable()->assertJsonPath('errors.0.field', 'file');
        $post('video', 'clip.mp4', mediaBytes('mp3'))->assertUnprocessable()->assertJsonPath('errors.0.field', 'file');
        $post('picture', 'clip.mp4', mediaBytes('mp4'))->assertUnprocessable()->assertJsonPath('errors.0.field', 'kind');
        config(['inbox.media.max_bytes' => 100]);
        $post('audio', 'note.mp3', mediaBytes('mp3'))->assertUnprocessable()->assertJsonPath('errors.0.field', 'file');

        expect(InboxMediaFile::query()->count())->toBe(0);
        $post('video', 'clip.mov', mediaBytes('mp4'))->assertUnprocessable(); // still over the 100-byte limit
        config(['inbox.media.max_bytes' => 16 * 1048576]);
        $post('video', 'clip.mov', mediaBytes('mp4'))->assertCreated()->assertJsonPath('mime', 'video/mp4')->assertJsonPath('filename', 'clip.mp4');
    });

    it('needs the right to write a saved reply (403 with inbox.view only)', function (): void {
        $send = fn () => $this->post(MEDIA_UPLOAD, ['kind' => 'audio', 'file' => UploadedFile::fake()->createWithContent('a.m4a', mediaBytes('m4a'))], ['Accept' => 'application/json']);

        mediaStaffWith([Permission::InboxView]);
        $send()->assertForbidden();
        mediaStaffWith([Permission::InboxView, Permission::InboxReply]);
        $send()->assertCreated();
        mediaStaffWith([Permission::InboxView, Permission::InboxManageSavedReplies]);
        $send()->assertCreated();
        RoleMatrix::assert($this, Permission::InboxReply, $send, 201);
    });
});

describe('saving a reply with files', function (): void {
    it('saves a photo and a voice note, and a reply of only a voice note', function (): void {
        mediaStaff();
        $image = mediaImage();
        $voice = mediaFile(InboxMediaKind::Audio, 'audio/mp4', 'm4a');

        $res = $this->postJson('/api/v1/admin/inbox/saved-replies', [
            'name' => 'Mat photo', 'shortcut' => 'mat-photo', 'folder' => null, 'shared' => true,
            'messages' => [
                ['kind' => 'text', 'body' => 'Hi {customer_name}, here it is:'],
                ['kind' => 'image', 'media_id' => $image->id],
                ['kind' => 'audio', 'inbox_media_file_id' => $voice->id],
            ],
        ])->assertCreated();

        expect($res->json('messages.1.kind'))->toBe('image')
            ->and($res->json('messages.1.media.id'))->toBe($image->id)
            ->and($res->json('messages.2.file.id'))->toBe($voice->id)
            ->and($res->json('messages.2.file.duration_ms'))->toBe(4200)
            ->and($res->json('messages.2.file.channels.instagram'))->toBeTrue();

        $this->postJson('/api/v1/admin/inbox/saved-replies', [
            'name' => 'Voice only', 'shortcut' => 'voice-only', 'folder' => null, 'shared' => false,
            'messages' => [['kind' => 'audio', 'inbox_media_file_id' => $voice->id]],
        ])->assertCreated()->assertJsonPath('messages.0.kind', 'audio');

        // The library shows the usage, so the photo cannot be deleted from under the reply.
        $this->getJson('/api/v1/admin/media/'.$image->id)->assertOk()->assertJsonPath('used_in.0.type', 'saved_reply');
    });

    it('refuses an SVG or PDF as a photo, a file of the wrong kind, a missing file and more than 3 files', function (): void {
        mediaStaff();
        $svg = Media::factory()->create(['mime' => 'image/svg+xml', 'original_mime' => 'image/svg+xml', 'renditions' => null]);
        $pdf = Media::factory()->document()->create();
        $video = mediaFile(InboxMediaKind::Video, 'video/mp4', 'mp4');
        $save = fn (array $messages) => $this->postJson('/api/v1/admin/inbox/saved-replies', ['name' => 'X', 'shortcut' => 'x-'.random_int(1000, 9999), 'folder' => null, 'shared' => true, 'messages' => $messages]);

        $save([['kind' => 'image', 'media_id' => $svg->id]])->assertUnprocessable()->assertJsonPath('errors.0.field', 'messages.0.media_id');
        $save([['kind' => 'image', 'media_id' => $pdf->id]])->assertUnprocessable()->assertJsonPath('errors.0.field', 'messages.0.media_id');
        $save([['kind' => 'audio', 'inbox_media_file_id' => $video->id]])->assertUnprocessable()->assertJsonPath('errors.0.field', 'messages.0.inbox_media_file_id');
        $save([['kind' => 'audio']])->assertUnprocessable()->assertJsonPath('errors.0.field', 'messages.0.inbox_media_file_id');
        $save([['kind' => 'audio', 'inbox_media_file_id' => 999999]])->assertUnprocessable();
        $save(array_fill(0, 4, ['kind' => 'video', 'inbox_media_file_id' => $video->id]))->assertUnprocessable()->assertJsonPath('errors.0.field', 'messages');
    });
});

describe('sending', function (): void {
    it('sends the text, then the photo as a JPEG copy and the voice note by link on WhatsApp', function (): void {
        $staff = mediaStaff();
        config(['inbox.whatsapp.driver' => 'cloud', 'inbox.whatsapp.phone_number_id' => '106540352242922', 'inbox.whatsapp.access_token' => 'EAAG-TEST-TOKEN']);
        Http::fake(['graph.facebook.com/*' => Http::sequence()->push(['messages' => [['id' => 'wamid.1']]])->push(['messages' => [['id' => 'wamid.2']]])->push(['messages' => [['id' => 'wamid.3']]])]);
        $image = mediaImage();
        $voice = mediaFile(InboxMediaKind::Audio, 'audio/mp4', 'm4a');
        $reply = mediaReply([$image, $voice]);
        $c = InboxFixtures::conversation();

        $sent = $this->postJson('/api/v1/admin/inbox/conversations/'.$c->id.'/saved-replies/'.$reply->id.'/send', [])->assertAccepted()->json('data');
        expect($sent)->toHaveCount(3)
            ->and($sent[1]['attachment']['type'])->toBe('image')
            ->and($sent[2]['attachment']['type'])->toBe('audio')
            ->and($sent[2]['body'])->toStartWith('🎤 ভয়েস নোট: ');

        foreach (ConversationMessage::query()->where('conversation_id', $c->id)->orderBy('id')->get() as $m) {
            app()->call([new SendInboxMessage($m->id), 'handle']);
            expect($m->refresh()->delivery_status)->toBe(DeliveryStatus::Sent)->and($m->sender_user_id)->toBe($staff->id);
        }

        $copy = 'inbox/images/'.$image->id.'-'.$image->version().'.jpg';
        Storage::disk('public')->assertExists($copy);
        expect(getimagesizefromstring((string) Storage::disk('public')->get($copy))['mime'] ?? null)->toBe('image/jpeg');
        Http::assertSent(fn (HttpRequest $r): bool => ($r['type'] ?? null) === 'text');
        Http::assertSent(fn (HttpRequest $r): bool => ($r['type'] ?? null) === 'image' && str_ends_with((string) ($r['image']['link'] ?? ''), $copy) && ! isset($r['text']));
        Http::assertSent(fn (HttpRequest $r): bool => ($r['type'] ?? null) === 'audio' && str_ends_with((string) ($r['audio']['link'] ?? ''), $voice->path));
    });

    it('posts a Messenger attachment from its URL', function (): void {
        config(['inbox.messenger.page_id' => '1122334455', 'inbox.messenger.page_access_token' => 'EAAP-TEST']);
        Http::fake(['graph.facebook.com/*' => Http::response(['recipient_id' => 'PSID-1', 'message_id' => 'm_1'])]);

        $result = app(MessengerDriver::class)->send(new OutboundMessage(InboxChannel::Messenger, 1, 'PSID-1', '🎤 Voice note: https://x/y.m4a', attachment: new OutboundAttachment('audio', 'https://cdn.example/inbox/media/a.m4a', 'audio/mp4')));

        expect($result->accepted)->toBeTrue();
        Http::assertSent(fn (HttpRequest $r): bool => $r['message'] === ['attachment' => ['type' => 'audio', 'payload' => ['url' => 'https://cdn.example/inbox/media/a.m4a', 'is_reusable' => true]]]
            && $r['messaging_type'] === 'RESPONSE');
    });

    it('refuses a voice note a channel cannot take, before anything is sent', function (): void {
        mediaStaff();
        $webm = mediaFile(InboxMediaKind::Audio, 'audio/webm', 'webm');
        $reply = mediaReply([$webm]);
        $wa = InboxFixtures::conversation();
        $live = InboxFixtures::conversation(['channel' => InboxChannel::LiveChat, 'external_thread_id' => 'lc:abc']);

        $rendered = app(SavedReplyRenderer::class)->render($reply, $wa);
        expect($rendered->ready())->toBeFalse()->and($rendered->attachments[0]['available'])->toBeFalse()
            ->and(app(SavedReplyRenderer::class)->render($reply, $live)->ready())->toBeTrue();

        $this->getJson('/api/v1/admin/inbox/conversations/'.$wa->id.'/saved-replies?filter[search]='.$reply->shortcut)->assertOk()
            ->assertJsonPath('data.0.attachments.0.available', false)->assertJsonPath('data.0.ready', false);
        $this->postJson('/api/v1/admin/inbox/conversations/'.$wa->id.'/saved-replies/'.$reply->id.'/send', [])->assertStatus(409);
        expect(ConversationMessage::query()->where('conversation_id', $wa->id)->where('direction', 'out')->count())->toBe(0);
    });

    it('fails a queued file message whose file is gone, without calling the provider', function (): void {
        config(['inbox.whatsapp.driver' => 'cloud', 'inbox.whatsapp.phone_number_id' => '1', 'inbox.whatsapp.access_token' => 't']);
        Http::fake();
        $c = InboxFixtures::conversation();
        $m = ConversationMessage::query()->create(['conversation_id' => $c->id, 'channel' => InboxChannel::WhatsApp, 'direction' => 'out', 'kind' => 'text', 'body' => '🎤', 'meta' => ['attachment' => ['type' => 'audio', 'file_id' => 4242]], 'delivery_status' => DeliveryStatus::Queued]);

        app()->call([new SendInboxMessage($m->id), 'handle']);

        expect($m->refresh()->delivery_status)->toBe(DeliveryStatus::Failed)->and($m->failure_code)->toBe('attachment_unavailable');
        Http::assertNothingSent();
    });
});

describe('free answers carry files (F2)', function (): void {
    it('answers with the text and the voice note, free — and not at all when the channel cannot take the recording', function (): void {
        AiDrivers::fake();
        $ogg = mediaFile(InboxMediaKind::Audio, 'audio/ogg', 'ogg');
        $webm = mediaFile(InboxMediaKind::Audio, 'audio/webm', 'webm');
        $reply = mediaReply([$ogg], ['auto_send' => true]);
        $reply->triggers()->create(['kind' => SavedReplyTriggerKind::Exact, 'raw' => 'ম্যাটের ছবি', 'normalized' => ReplyText::key('ম্যাটের ছবি')]);
        $webmReply = mediaReply([$webm], ['auto_send' => true]);
        $webmReply->triggers()->create(['kind' => SavedReplyTriggerKind::Exact, 'raw' => 'ভয়েস দিন', 'normalized' => ReplyText::key('ভয়েস দিন')]);

        $ask = function (string $text): Conversation {
            $m = app(IngestInboundMessage::class)->handle(InboxChannel::WhatsApp, new InboundMessage(threadId: '8801'.random_int(100_000_000, 999_999_999), providerMessageId: 'wamid.'.bin2hex(random_bytes(6)), body: $text, sentAt: now(), contactName: 'Nusrat Jahan'));
            app()->call([new AutoReplyToConversation($m->conversation_id, $m->id), 'handle']);

            return $m->conversation()->firstOrFail();
        };

        $answered = $ask('ম্যাটের ছবি?');
        $answers = ConversationMessage::query()->where('conversation_id', $answered->id)->where('meta->author', 'auto')->orderBy('id')->get();
        expect($answers)->toHaveCount(2)
            ->and($answers[1]->meta['attachment'] ?? null)->toBe(['type' => 'audio', 'file_id' => $ogg->id])
            ->and($answers[1]->meta['saved_reply_id'])->toBe($reply->id);
        Queue::assertPushed(SendInboxMessage::class, 2);

        // WhatsApp refuses WebM audio: no half answer — the chat waits for the AI or a person.
        $skipped = $ask('ভয়েস দিন');
        expect(ConversationMessage::query()->where('conversation_id', $skipped->id)->where('meta->author', 'auto')->count())->toBe(0)
            ->and(ChatMedia::accepts(InboxChannel::WhatsApp, 'audio', 'audio/webm'))->toBeFalse()
            ->and(ChatMedia::accepts(InboxChannel::Instagram, 'audio', 'audio/ogg'))->toBeFalse()
            ->and(ChatMedia::accepts(InboxChannel::Messenger, 'audio', 'audio/webm'))->toBeTrue()
            ->and(ChatMedia::accepts(InboxChannel::WebForm, 'image', 'image/jpeg'))->toBeFalse();
    });
});

describe('the admin thread', function (): void {
    it('shows a file message with its type and a URL a browser can play', function (): void {
        mediaStaff();
        $voice = mediaFile(InboxMediaKind::Audio, 'audio/mp4', 'm4a');
        $c = InboxFixtures::conversation();
        ConversationMessage::query()->create(['conversation_id' => $c->id, 'channel' => InboxChannel::WhatsApp, 'direction' => 'out', 'kind' => 'text', 'body' => '🎤 Voice note: x', 'meta' => ['attachment' => ['type' => 'audio', 'file_id' => $voice->id]], 'delivery_status' => DeliveryStatus::Sent]);

        $row = collect($this->getJson('/api/v1/admin/inbox/conversations/'.$c->id.'/messages')->assertOk()->json('data'))->firstWhere('body', '🎤 Voice note: x');
        expect($row['attachment'])->toMatchArray(['type' => 'audio', 'mime' => 'audio/mp4', 'duration_ms' => 4200])
            ->and($row['attachment']['url'])->toContain($voice->path);
    });
});
