<?php

declare(strict_types=1);

use App\Domain\Inbox\Actions\ExpireInboundMedia;
use App\Domain\Inbox\Actions\IngestInboundMessage;
use App\Domain\Inbox\DTOs\InboundMediaRef;
use App\Domain\Inbox\DTOs\InboundMessage;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Exceptions\InboundMediaUnavailable;
use App\Domain\Inbox\Jobs\StoreInboundMedia;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxInboundMedia;
use App\Domain\Inbox\Services\InboxChannels;
use App\Domain\Inbox\Support\InboundMediaParser;
use App\Domain\Inbox\Support\MetaMediaDownload;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\PumpStream;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Inbox\InboxFixtures;
use Tests\Support\RoleMatrix;

/*
 * F1c — what customers send (docs/_design/10-inbox-free-replies.md §20): captured from the webhook, copied
 * to our private disk by a queued job, and served to staff without trusting the file.
 */

const META_PHOTO = 'https://scontent.xx.fbcdn.net/v/photo.jpg?sig=TEST';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Storage::fake('local');
    InboxFixtures::configure();
});

function inboundJpeg(): string
{
    ob_start();
    imagejpeg(imagecreatetruecolor(8, 6));

    return (string) ob_get_clean();
}

/** @param  array<string, mixed>  $attributes */
function inboundMedia(array $attributes = [], InboxChannel $channel = InboxChannel::Messenger): InboxInboundMedia
{
    Queue::fake();
    $message = app(IngestInboundMessage::class)->handle($channel, new InboundMessage('t-'.uniqid(), 'mid-'.uniqid(), null, now(), unsupportedType: 'image', media: [new InboundMediaRef('image', META_PHOTO)]));
    $row = $message?->inboundMedia()->sole();
    $row->forceFill($attributes)->save();

    return $row->refresh();
}

/** @param  array<string, mixed>  $attributes */
function storedMedia(string $bytes, string $mime, array $attributes = []): InboxInboundMedia
{
    Storage::disk('local')->put('inbox/inbound/test.bin', $bytes);

    return inboundMedia(['status' => 'stored', 'source' => null, 'path' => 'inbox/inbound/test.bin', 'mime' => $mime, 'filename' => 'photo.jpg', 'size_bytes' => strlen($bytes), ...$attributes]);
}

function runStore(InboxInboundMedia $row): InboxInboundMedia
{
    (new StoreInboundMedia($row->id))->handle(app(InboxChannels::class));

    return $row->refresh();
}

function unavailable(Closure $fetch): ?string
{
    try {
        $fetch();
    } catch (InboundMediaUnavailable $e) {
        return $e->reason;
    }

    return null;
}

describe('downloading from Meta', function (): void {
    it('refuses a redirect off Meta before requesting it, and never sends the token there', function (string $target): void {
        Http::fake([
            'scontent.xx.fbcdn.net/*' => Http::response('', 302, ['Location' => $target]),
            '*' => Http::response('SECRET'),
        ]);

        expect(unavailable(fn () => MetaMediaDownload::get(META_PHOTO, 'EAAG-TEST-TOKEN', 1000)))->toBe('refused');
        Http::assertSentCount(1);
        Http::assertNotSent(fn (HttpRequest $r): bool => parse_url($r->url(), PHP_URL_HOST) !== 'scontent.xx.fbcdn.net');
    })->with([
        'cloud metadata' => 'https://169.254.169.254/latest/meta-data/',
        'loopback' => 'https://127.0.0.1/admin',
        'another https site' => 'https://evil.example/steal',
        'a look-alike host' => 'https://fbcdn.net.evil.example/x',
        'plain http on Meta' => 'http://scontent.xx.fbcdn.net/x',
        'credentials in the URL' => 'https://fbcdn.net@evil.example/x',
        'relative' => '/elsewhere',
        'none' => '',
    ]);

    it('checks every hop, not only the first redirect', function (): void {
        Http::fake([
            'scontent.xx.fbcdn.net/*' => Http::response('', 302, ['Location' => 'https://lookaside.fbsbx.com/hop']),
            'lookaside.fbsbx.com/*' => Http::response('', 307, ['Location' => 'https://10.0.0.5/internal']),
            '*' => Http::response('SECRET'),
        ]);

        expect(unavailable(fn () => MetaMediaDownload::get(META_PHOTO, 'EAAG-TEST-TOKEN', 1000)))->toBe('refused');
        Http::assertSentCount(2);
        Http::assertNotSent(fn (HttpRequest $r): bool => str_contains($r->url(), '10.0.0.5'));
    });

    it('follows a redirect inside Meta, with the HTTP client following none itself and the body streamed', function (): void {
        $seen = [];
        Http::fake(function (HttpRequest $request, array $options) use (&$seen) {
            $seen[] = [$options['allow_redirects'], $options['stream'], $options['decode_content']];

            return str_contains($request->url(), 'fbcdn.net')
                ? Http::response('', 302, ['Location' => 'https://lookaside.fbsbx.com/file'])
                : Http::response('bytes');
        });

        expect(MetaMediaDownload::get(META_PHOTO, null, 1000))->toBe('bytes')
            ->and($seen)->toBe([[false, true, false], [false, true, false]]);
    });

    it('gives up on a redirect loop', function (): void {
        Http::fake(['*' => Http::response('', 302, ['Location' => META_PHOTO])]);

        expect(unavailable(fn () => MetaMediaDownload::get(META_PHOTO, null, 1000)))->toBe('refused');
        Http::assertSentCount(4);
    });

    it('stops reading an oversized body that has no Content-Length', function (): void {
        $served = 0;
        // Ten megabytes on offer; the cap is 100 kB.
        $body = new PumpStream(function (int $length) use (&$served) {
            if ($served >= 10 * 1048576) {
                return false;
            }
            $served += $length;

            return str_repeat('x', $length);
        });
        Http::fake(fn () => Create::promiseFor(new PsrResponse(200, [], $body)));

        expect(unavailable(fn () => MetaMediaDownload::get(META_PHOTO, null, 100_000)))->toBe('too_large')
            ->and($served)->toBeLessThan(200_000);
    });

    it('accepts a body of exactly the cap, and refuses a declared size over it unread', function (): void {
        Http::fake([
            'scontent.xx.fbcdn.net/*' => Http::response(str_repeat('x', 1000)),
            'cdn.fbsbx.com/*' => Http::response('x', 200, ['Content-Length' => '1001']),
        ]);

        expect(strlen(MetaMediaDownload::get(META_PHOTO, null, 1000)))->toBe(1000)
            ->and(unavailable(fn () => MetaMediaDownload::get('https://cdn.fbsbx.com/x', null, 1000)))->toBe('too_large');
    });

    it('retries a cut-off body and a server error, but not an expired link', function (): void {
        Http::fake([
            'scontent.xx.fbcdn.net/*' => Http::response('half', 200, ['Content-Length' => '8']),
            'cdn.fbsbx.com/*' => Http::response('', 503),
            'lookaside.fbsbx.com/*' => Http::response('', 403),
        ]);

        expect(fn () => MetaMediaDownload::get(META_PHOTO, null, 1000))->toThrow(RuntimeException::class, 'closed the connection early')
            ->and(fn () => MetaMediaDownload::get('https://cdn.fbsbx.com/x', null, 1000))->toThrow(RuntimeException::class, '503')
            ->and(unavailable(fn () => MetaMediaDownload::get('https://lookaside.fbsbx.com/x', null, 1000)))->toBe('gone');
    });

    it('knows Meta\'s hosts', function (string $url, bool $ok): void {
        expect(InboundMediaParser::isMetaUrl($url))->toBe($ok);
    })->with([
        [META_PHOTO, true],
        ['https://lookaside.fbsbx.com:443/a', true],
        ['https://lookaside.fbsbx.com:8080/a', false],
        ['https://user:pw@lookaside.fbsbx.com/a', false],
        ['https://evil.example\\@fbsbx.com/a', false],
        ["https://fbsbx.com\n.evil.example/a", false],
        ['https://notfbsbx.com/a', false],
        ['ftp://fbsbx.com/a', false],
    ]);
});

describe('capturing', function (): void {
    it('records a Messenger message\'s files and queues one copy each; a sticker or a link off Meta is left out', function (): void {
        Queue::fake([StoreInboundMedia::class]);
        InboxFixtures::post($this, 'messenger', InboxFixtures::body('messenger-attachment'))->assertOk();
        InboxFixtures::post($this, 'messenger', InboxFixtures::body('messenger-attachment'))->assertOk(); // replayed

        expect(InboxInboundMedia::query()->orderBy('position')->pluck('type')->all())->toBe(['image', 'audio'])
            ->and(ConversationMessage::query()->sole()->meta)->toBe(['type' => 'image']);
        Queue::assertPushed(StoreInboundMedia::class, 2);
    });

    it('keeps a WhatsApp caption out of the body, so nothing answers a photo unseen', function (): void {
        Queue::fake([StoreInboundMedia::class]);
        $body = str_replace('"sha256": "abc"', '"sha256": "abc", "caption": "এটার দাম কত?"', InboxFixtures::body('whatsapp-image'));
        InboxFixtures::post($this, 'whatsapp', $body)->assertOk();

        $message = ConversationMessage::query()->sole();
        expect($message->body)->toBeNull()
            ->and($message->meta)->toBe(['type' => 'image', 'caption' => 'এটার দাম কত?'])
            ->and(Conversation::query()->sole()->last_message_preview)->toBe('এটার দাম কত?')
            ->and($message->inboundMedia()->sole()->source)->toBe('1234567890');
    });

    // Queue::fake() ignores afterCommit(), so these run on the real (sync) queue.
    it('downloads only after the commit, never inside the transaction (rule 4)', function (): void {
        $outside = DB::transactionLevel();
        $levels = [];
        Http::fake(function () use (&$levels) {
            $levels[] = DB::transactionLevel();

            return Http::response(inboundJpeg());
        });

        DB::transaction(function () use (&$levels): void {
            app(IngestInboundMessage::class)->handle(InboxChannel::Messenger, new InboundMessage('t', 'm', 'hi', now(), media: [new InboundMediaRef('image', META_PHOTO)]));
            expect($levels)->toBe([]);
        });

        expect($levels)->toBe([$outside])->and(InboxInboundMedia::query()->sole()->status)->toBe('stored');
    });

    it('downloads nothing when the transaction rolls back', function (): void {
        Http::fake();
        try {
            DB::transaction(function (): void {
                app(IngestInboundMessage::class)->handle(InboxChannel::Messenger, new InboundMessage('t', 'm', 'hi', now(), media: [new InboundMediaRef('image', META_PHOTO)]));
                throw new LogicException('stop');
            });
        } catch (LogicException) {
        }

        Http::assertNothingSent();
        expect(InboxInboundMedia::query()->count())->toBe(0);
    });
});

describe('copying', function (): void {
    it('stores the file on the private disk by its content and forgets the link', function (): void {
        Http::fake([META_PHOTO => Http::response(inboundJpeg(), 200, ['Content-Type' => 'text/html'])]);
        $row = runStore(inboundMedia());

        expect($row->status)->toBe('stored')
            ->and($row->mime)->toBe('image/jpeg')
            ->and($row->source)->toBeNull()
            ->and($row->path)->toMatch('#^inbox/inbound/[0-9a-z]{26}\.jpg$#');
        Storage::disk('local')->assertExists((string) $row->path);
    });

    it('looks a WhatsApp file up by id and fetches it with the token', function (): void {
        config(['inbox.whatsapp.access_token' => 'EAAG-TEST-TOKEN']);
        Http::fake([
            '*/1234567890' => Http::response(['url' => 'https://lookaside.fbsbx.com/wa', 'file_size' => 300]),
            'lookaside.fbsbx.com/*' => Http::response(inboundJpeg()),
        ]);

        expect(runStore(inboundMedia(['source' => '1234567890'], InboxChannel::WhatsApp))->status)->toBe('stored');
        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $r): bool => str_contains($r->url(), 'lookaside') && $r->hasHeader('Authorization', 'Bearer EAAG-TEST-TOKEN'));
    });

    it('never sends the WhatsApp token to a link off Meta', function (): void {
        config(['inbox.whatsapp.access_token' => 'EAAG-TEST-TOKEN']);
        Http::fake(['*/1234567890' => Http::response(['url' => 'https://evil.example/wa']), '*' => Http::response('x')]);

        expect(runStore(inboundMedia(['source' => '1234567890'], InboxChannel::WhatsApp))->failure)->toBe('refused');
        Http::assertNotSent(fn (HttpRequest $r): bool => str_contains($r->url(), 'evil.example'));
    });

    it('tries a transport error three times, then says it failed; a finished row is left alone', function (): void {
        Http::fake(['*' => Http::response('', 503)]);
        $row = inboundMedia();

        expect(runStore($row)->only(['status', 'attempts']))->toBe(['status' => 'pending', 'attempts' => 1])
            ->and(runStore($row)->status)->toBe('pending')
            ->and(runStore($row)->only(['status', 'failure', 'source']))->toBe(['status' => 'failed', 'failure' => 'transport', 'source' => null]);
        runStore($row);
        Http::assertSentCount(3);
    });

    it('marks a file it can never have: expired, or no credentials', function (): void {
        Http::fake(['*' => Http::response('', 404)]);

        expect(runStore(inboundMedia())->failure)->toBe('gone')
            ->and(runStore(inboundMedia(['source' => '1'], InboxChannel::WhatsApp))->failure)->toBe('not_configured');
    });

    it('marks the file failed when the worker gives up on the job', function (): void {
        $row = inboundMedia();
        (new StoreInboundMedia($row->id))->failed(null);

        expect($row->refresh()->failure)->toBe('transport');
    });
});

describe('serving', function (): void {
    beforeEach(function (): void {
        (new RolesAndPermissionsSeeder)->run();
        $this->actingAs(User::factory()->withRole(Role::SuperAdmin)->create()->refresh(), 'web');
    });

    it('shows a photo inline, privately, and answers a Range request', function (): void {
        $row = storedMedia(inboundJpeg(), 'image/jpeg');
        $res = $this->get("/api/v1/admin/inbox/inbound-media/{$row->id}")->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        expect($res->headers->get('Content-Disposition'))->toStartWith('inline')
            ->and($res->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
            ->and($res->headers->get('Content-Security-Policy'))->toContain('sandbox');
        $this->get("/api/v1/admin/inbox/inbound-media/{$row->id}", ['Range' => 'bytes=0-9'])->assertStatus(206)->assertHeader('Content-Length', '10');
    });

    it('only ever downloads what could run in the browser, whatever the customer called it', function (string $bytes): void {
        Http::fake([META_PHOTO => Http::response($bytes, 200, ['Content-Type' => 'image/jpeg'])]);
        $row = runStore(inboundMedia(['filename' => 'photo.jpg', 'mime' => 'image/jpeg']));

        $res = $this->get("/api/v1/admin/inbox/inbound-media/{$row->id}")->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        expect($res->headers->get('Content-Disposition'))->toStartWith('attachment')
            ->and($row->shownAs())->toBe('file');
    })->with([
        'SVG' => '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
        'bare SVG' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>',
        'HTML' => '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>',
        'XHTML' => '<?xml version="1.0"?><html xmlns="http://www.w3.org/1999/xhtml"><script>alert(1)</script></html>',
        'PDF' => "%PDF-1.4\n1 0 obj <<>> endobj",
        'script' => 'alert(document.cookie)',
    ]);

    it('is a 404 until it is saved, and lists each file in the thread without the provider link', function (): void {
        $row = inboundMedia();
        $this->get("/api/v1/admin/inbox/inbound-media/{$row->id}", ['Accept' => 'application/json'])->assertNotFound();

        $res = $this->getJson("/api/v1/admin/inbox/conversations/{$row->message->conversation_id}/messages")->assertOk()
            ->assertJsonPath('data.0.inbound_media.0.status', 'pending')
            ->assertJsonPath('data.0.inbound_media.0.url', null);
        expect($res->getContent())->not->toContain('fbcdn');

        $row->forceFill(['status' => 'stored', 'path' => 'x', 'mime' => 'image/svg+xml'])->save();
        $this->getJson("/api/v1/admin/inbox/conversations/{$row->message->conversation_id}/messages")
            ->assertJsonPath('data.0.inbound_media.0.show', 'file')
            ->assertJsonPath('data.0.inbound_media.0.url', "/api/v1/admin/inbox/inbound-media/{$row->id}");
    });

    it('needs inbox.view (role matrix)', function (): void {
        $row = storedMedia(inboundJpeg(), 'image/jpeg');
        RoleMatrix::assert($this, Permission::InboxView, fn () => $this->get("/api/v1/admin/inbox/inbound-media/{$row->id}", ['Accept' => 'application/json']));
    });
});

describe('keeping files for 90 days', function (): void {
    $aged = function (InboxInboundMedia $row, int $days): InboxInboundMedia {
        InboxInboundMedia::query()->whereKey($row->id)->update(['created_at' => now()->subDays($days)->subMinute()]);

        return $row->refresh();
    };

    it('deletes a file after 90 days, not before, and forgets its name', function () use ($aged): void {
        $row = $aged(storedMedia('old', 'image/jpeg'), 89);
        $this->artisan('toymart:inbox:expire-inbound-media')->assertSuccessful();
        expect($row->refresh()->status)->toBe('stored');
        Storage::disk('local')->assertExists('inbox/inbound/test.bin');

        $aged($row, 90);
        $this->artisan('toymart:inbox:expire-inbound-media')->assertSuccessful();
        Storage::disk('local')->assertMissing('inbox/inbound/test.bin');
        expect($row->refresh()->only(['status', 'failure', 'path', 'disk', 'filename', 'source']))
            ->toBe(['status' => 'failed', 'failure' => 'expired', 'path' => null, 'disk' => null, 'filename' => null, 'source' => null])
            ->and(ConversationMessage::query()->whereKey($row->conversation_message_id)->exists())->toBeTrue();

        // A second run finds nothing to do.
        expect(app(ExpireInboundMedia::class)->handle())->toBe(['expired' => 0, 'failed' => 0]);
    });

    it('counts from when we received the file, and clears the link of one never saved', function () use ($aged): void {
        $late = $aged(storedMedia('late', 'image/jpeg', ['stored_at' => now()]), 90);
        $pending = $aged(inboundMedia(), 90);
        $failed = $aged(inboundMedia(['status' => 'failed', 'failure' => 'too_large', 'source' => null, 'filename' => 'nid-card.pdf']), 90);

        expect(app(ExpireInboundMedia::class)->handle())->toBe(['expired' => 3, 'failed' => 0])
            ->and($late->refresh()->failure)->toBe('expired')
            ->and($pending->refresh()->only(['status', 'failure', 'source']))->toBe(['status' => 'failed', 'failure' => 'expired', 'source' => null])
            ->and($failed->refresh()->only(['failure', 'filename']))->toBe(['failure' => 'too_large', 'filename' => null]);
    });

    it('keeps the row for the next run when the disk cannot delete, and still expires the others', function () use ($aged): void {
        $bad = $aged(storedMedia('x', 'image/jpeg', ['disk' => 'no-such-disk']), 90);
        $good = $aged(storedMedia('y', 'image/jpeg'), 90);

        $this->artisan('toymart:inbox:expire-inbound-media')->assertFailed();
        expect($bad->refresh()->only(['status', 'path']))->toBe(['status' => 'stored', 'path' => 'inbox/inbound/test.bin'])
            ->and($good->refresh()->failure)->toBe('expired');
    });
});

describe('Cloudflare R2', function (): void {
    it('is a private disk that reports its errors', function (): void {
        expect(config('filesystems.disks.inbox_r2'))->toMatchArray(['driver' => 's3', 'region' => 'auto', 'throw' => true])
            ->not->toHaveKey('url')->not->toHaveKey('visibility');
    });

    it('remembers where each file is, so changing the disk neither loses nor keeps a file', function (): void {
        Storage::fake('inbox_r2');
        Http::fake([META_PHOTO => Http::response(inboundJpeg())]);
        config(['inbox.media.inbound_disk' => 'inbox_r2']);
        $row = runStore(inboundMedia());
        expect($row->disk)->toBe('inbox_r2')->and($row->isStored())->toBeTrue();

        config(['inbox.media.inbound_disk' => 'local']);
        expect($row->isStored())->toBeTrue();
        InboxInboundMedia::query()->whereKey($row->id)->update(['created_at' => now()->subDays(91)]);
        app(ExpireInboundMedia::class)->handle();
        Storage::disk('inbox_r2')->assertMissing((string) $row->path);
    });

    it('serves a remote file through the admin with Range and the same safety headers', function (): void {
        (new RolesAndPermissionsSeeder)->run();
        $this->actingAs(User::factory()->withRole(Role::SuperAdmin)->create()->refresh(), 'web');
        $bytes = inboundJpeg();
        // Laravel's generic adapter, not its LocalFilesystemAdapter: the branch R2 takes.
        $files = new League\Flysystem\Local\LocalFilesystemAdapter(Storage::disk('local')->path('r2'));
        Storage::set('inbox_r2', new Illuminate\Filesystem\FilesystemAdapter(new League\Flysystem\Filesystem($files), $files));
        Storage::disk('inbox_r2')->put('inbox/inbound/r2.jpg', $bytes);
        $row = inboundMedia(['status' => 'stored', 'source' => null, 'disk' => 'inbox_r2', 'path' => 'inbox/inbound/r2.jpg', 'mime' => 'image/jpeg', 'filename' => 'photo.jpg']);
        $url = "/api/v1/admin/inbox/inbound-media/{$row->id}";

        $res = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        expect($res->streamedContent())->toBe($bytes)
            ->and($res->headers->get('Content-Security-Policy'))->toContain('sandbox')
            ->and($res->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');

        $part = $this->get($url, ['Range' => 'bytes=2-11'])->assertStatus(206)->assertHeader('Content-Length', '10');
        expect($part->streamedContent())->toBe(substr($bytes, 2, 10));
    });
});
