<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Jobs;

use App\Domain\Inbox\Events\InboxConversationChanged;
use App\Domain\Inbox\Exceptions\InboundMediaUnavailable;
use App\Domain\Inbox\Models\InboxInboundMedia;
use App\Domain\Inbox\Services\InboxChannels;
use App\Domain\Inbox\Support\ChatMedia;
use finfo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Copies one photo, video, voice note or file a customer sent to our private disk (F1c) — queued after the
 * message commits, outside any transaction (rule 4). One job per file, so a message of ten stays inside the
 * queue's timeout. The payload is the row's id only.
 *
 * Why copy rather than show Meta's link: WhatsApp's media URL "expire[s] after 5 minutes" and its media id
 * after 7 days, and it needs our access token (never sent to a browser); Messenger and Instagram publish no
 * lifetime for their CDN links (UNVERIFIED — they are signed and expire in practice). A copy also keeps the
 * thread whole for disputes about what a customer showed us.
 *
 * The channel's driver ({@see \App\Domain\Inbox\Contracts\FetchesInboundMedia}) fetches at most
 * `inbox.media.inbound_max_bytes`; the type is sniffed from the bytes (finfo), never trusted from Meta; the
 * file goes to `inbox/inbound/{ulid}.{ext}` and `source` is cleared. A permanent refusal (`gone`,
 * `too_large`, `not_configured`, `refused`) marks the row `failed` at once; a transport error is retried
 * (`inbox.media.inbound_tries`, released with a backoff — never thrown, so a sync queue never fails the
 * webhook) and then marked `failed: transport`. Never logs a URL or a customer's file name.
 */
final class StoreInboundMedia implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** The row counts its own tries and the job is released between them; this is only a ceiling. */
    public int $tries = 10;

    /** Above one download (10 s media lookup + 30 s file), below the queue's retry_after (90 s). */
    public int $timeout = 60;

    public function __construct(public readonly int $mediaId)
    {
        $queue = config('inbox.queue', 'notify');
        $this->onQueue(is_string($queue) ? $queue : 'notify');
    }

    public function handle(InboxChannels $channels): void
    {
        $row = InboxInboundMedia::query()->with('message')->find($this->mediaId);
        if (! $row instanceof InboxInboundMedia || $row->status !== InboxInboundMedia::PENDING) {
            return;
        }
        $row->attempts++;

        try {
            $fetcher = $channels->mediaFetcher($row->message->channel);
            if ($fetcher === null || $row->source === null) {
                throw new InboundMediaUnavailable('not_configured');
            }
            $this->store($row, $fetcher->fetchMedia($row->source, (int) config('inbox.media.inbound_max_bytes', 25 * 1048576)));
        } catch (InboundMediaUnavailable $e) {
            $this->markFailed($row, $e->reason);
        } catch (Throwable $e) {
            Log::warning('inbox.inbound_media.fetch_failed', ['media_id' => $row->id, 'attempt' => $row->attempts, 'error' => $e::class]);
            if ($row->attempts < max(1, (int) config('inbox.media.inbound_tries', 3))) {
                InboxInboundMedia::query()->whereKey($row->id)->update(['attempts' => $row->attempts]);
                $this->release((int) config('inbox.media.inbound_backoff', 60));

                return;
            }
            $this->markFailed($row, 'transport');
        }
    }

    /** The worker gave up on the job itself (a timeout, a crash): say so instead of "saving…" for ever. */
    public function failed(?Throwable $e): void
    {
        $row = InboxInboundMedia::query()->with('message')->find($this->mediaId);
        if ($row instanceof InboxInboundMedia && $row->status === InboxInboundMedia::PENDING) {
            $this->markFailed($row, 'transport');
        }
    }

    private function store(InboxInboundMedia $row, string $bytes): void
    {
        $sniffed = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $mime = self::mime($row->type, is_string($sniffed) ? $sniffed : 'application/octet-stream');
        $path = 'inbox/inbound/'.Str::lower((string) Str::ulid()).'.'.self::extension($mime);
        $diskName = InboxInboundMedia::disk();
        $disk = Storage::disk($diskName);

        if (! $disk->put($path, $bytes)) {
            throw new RuntimeException('Could not write the inbound media file.');
        }

        try {
            $row->forceFill([
                'status' => InboxInboundMedia::STORED,
                'failure' => null,
                'source' => null,
                'disk' => $diskName,
                'path' => $path,
                'mime' => $mime,
                'size_bytes' => strlen($bytes),
                'filename' => self::filename($row, $mime),
                'stored_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            $disk->delete($path);

            throw $e;
        }
        event(new InboxConversationChanged($row->message->conversation_id));
    }

    private function markFailed(InboxInboundMedia $row, string $reason): void
    {
        $row->forceFill(['status' => InboxInboundMedia::FAILED, 'failure' => mb_substr($reason, 0, 32), 'source' => null])->save();
        event(new InboxConversationChanged($row->message->conversation_id));
    }

    /** The stored type: an audio file is normalised like an uploaded voice note (an audio-only MP4 → audio/mp4). */
    private static function mime(string $type, string $sniffed): string
    {
        $sniffed = strtolower(trim(explode(';', $sniffed)[0]));
        if ($type === 'audio') {
            return ChatMedia::normalise('audio', $sniffed) ?? $sniffed;
        }

        return $sniffed === '' ? 'application/octet-stream' : mb_substr($sniffed, 0, 100);
    }

    private static function extension(string $mime): string
    {
        return ChatMedia::AUDIO[$mime] ?? match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'video/mp4' => 'mp4',
            'video/3gpp' => '3gp',
            'video/quicktime' => 'mov',
            'video/webm' => 'webm',
            'application/pdf' => 'pdf',
            default => 'bin',
        };
    }

    /** The customer's own file name (WhatsApp documents), ASCII-folded; else "photo-12.jpg". */
    private static function filename(InboxInboundMedia $row, string $mime): string
    {
        $ext = self::extension($mime);
        $stem = $row->filename === null ? '' : (string) preg_replace('/[^A-Za-z0-9._-]+/', '-', Str::ascii(pathinfo($row->filename, PATHINFO_FILENAME)));
        $stem = mb_substr(trim((string) preg_replace('/-{2,}/', '-', $stem), '-.'), 0, 120);
        $base = $stem !== '' ? $stem : match ($row->type) {
            'image' => 'photo',
            'video' => 'video',
            'audio' => $row->voice ? 'voice-note' : 'audio',
            default => 'file',
        }.'-'.$row->id;

        return $base.'.'.$ext;
    }
}
