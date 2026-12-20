<?php

declare(strict_types=1);

namespace App\Domain\Payment\Actions;

use Illuminate\Support\Facades\DB;

/**
 * Retention for `webhook_receipts` (audit D-18, rule 20; owner decision 2026-12-21): the body
 * and headers of every gateway or courier receipt older than `retention.webhook_payload_days`
 * (30) are blanked — they carry names, phones and addresses — and `redacted_at` is stamped.
 * The row stays: UNIQUE (provider, external_event_id) is what stops a replayed webhook from
 * being processed twice. Returns the rows redacted.
 */
final readonly class RedactWebhookReceipts
{
    public function handle(?int $days = null): int
    {
        $days ??= (int) config('retention.webhook_payload_days', 30);
        $cutoff = now()->subDays($days);
        $total = 0;

        DB::table('webhook_receipts')
            ->whereNull('redacted_at')
            ->where('created_at', '<', $cutoff)
            ->select('id')
            ->chunkById(500, function ($rows) use (&$total): void {
                $total += DB::table('webhook_receipts')
                    ->whereIn('id', $rows->pluck('id')->all())
                    ->update(['payload' => '{}', 'headers' => null, 'redacted_at' => now()]);
            });

        return $total;
    }
}
