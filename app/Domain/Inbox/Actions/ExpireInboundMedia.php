<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Models\InboxInboundMedia;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Deletes the files customers sent once they are `inbox.media.inbound_retention_days` old (owner decision
 * 2026-11-29: 90 days), counted from when we received them. The row stays, as `failed: expired`, so the
 * thread says the file was deleted; its path, name and any leftover provider link are cleared.
 *
 * The stored file goes first, outside any transaction (a remote disk is an HTTP call, rule 4), and from the
 * disk it was saved on. If that fails the row keeps its path, so the next run tries again and no private
 * file is forgotten. One bad file never stops the others.
 */
final readonly class ExpireInboundMedia
{
    /** @return array{expired: int, failed: int} */
    public function handle(): array
    {
        $cutoff = now()->subDays(max(1, (int) config('inbox.media.inbound_retention_days', 90)));
        $expired = 0;
        $failed = 0;

        InboxInboundMedia::query()
            ->where('created_at', '<', $cutoff)
            ->where(static fn ($q) => $q->whereNotNull('path')->orWhereNotNull('source')->orWhereNotNull('filename')->orWhere('status', InboxInboundMedia::PENDING))
            ->chunkById(200, function ($rows) use (&$expired, &$failed): void {
                foreach ($rows as $row) {
                    try {
                        if ($row->path !== null && ! Storage::disk($row->storageDisk())->delete($row->path)) {
                            throw new RuntimeException('The disk did not delete the file.');
                        }
                        $row->forceFill([
                            'status' => InboxInboundMedia::FAILED,
                            // A file that never arrived keeps its own reason.
                            'failure' => $row->status === InboxInboundMedia::FAILED ? $row->failure : InboxInboundMedia::EXPIRED,
                            'source' => null, 'path' => null, 'disk' => null, 'filename' => null,
                        ])->save();
                        $expired++;
                    } catch (Throwable $e) {
                        // Never the path or the exception text: both can identify a customer's file.
                        Log::error('inbox.inbound_media.expire_failed', ['media_id' => $row->id, 'error' => $e::class]);
                        $failed++;
                    }
                }
            });

        return ['expired' => $expired, 'failed' => $failed];
    }
}
