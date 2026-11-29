<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\BroadcastRecipientStatus;
use App\Domain\Inbox\Enums\BroadcastStatus;
use App\Domain\Inbox\Exceptions\BroadcastNotAllowed;
use App\Domain\Inbox\Jobs\SendBroadcastChunk;
use App\Domain\Inbox\Models\InboxBroadcast;
use App\Domain\Inbox\Models\InboxBroadcastRecipient;
use App\Domain\Inbox\Services\BroadcastAudience;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Starts a broadcast (F9): "Send now", or the runner reaching a scheduled time. Only after a test landed
 * (`tested_at`; 409 `not_tested`), and only once — a second start finds it `sending` (409
 * `already_started`); the unique (broadcast, conversation) key backs that up.
 *
 * The audience is resolved now ({@see BroadcastAudience::resolve()}), outside the transaction. Under the
 * broadcast's row lock one recipient row is written per chat: `queued` for the audience, `skipped` with the
 * reason for the chats always excluded. Then, after commit, the queued rows go out in chunks of
 * `inbox_broadcasts.per_second`, chunk n delayed n seconds ({@see SendBroadcastChunk}), and each recipient is
 * checked again when its chunk runs. With nobody to send to it is `sent` at once.
 */
final readonly class StartBroadcast
{
    public function __construct(private BroadcastAudience $audience) {}

    public function handle(InboxBroadcast $broadcast, bool $scheduledRun = false): InboxBroadcast
    {
        // Send now with a reply archived since the test: refuse. At a scheduled time it starts anyway and
        // every recipient is skipped `reply_not_ready`, so the list shows what happened.
        if (! $scheduledRun && BroadcastAudience::usableReply($broadcast->saved_reply_id) === null) {
            $message = __('inbox_broadcasts.reply_unavailable');
            throw ValidationException::withMessages(['saved_reply_id' => [is_string($message) ? $message : 'reply_unavailable']]);
        }
        $reach = $this->audience->resolve($broadcast->audienceValues(), $broadcast->id);

        $started = DB::transaction(function () use ($broadcast, $reach, $scheduledRun): InboxBroadcast {
            /** @var InboxBroadcast $row */
            $row = InboxBroadcast::query()->lockForUpdate()->findOrFail($broadcast->id);
            $startable = $scheduledRun
                ? $row->status === BroadcastStatus::Scheduled && $row->scheduled_at !== null && ! $row->scheduled_at->isFuture()
                : in_array($row->status, [BroadcastStatus::Draft, BroadcastStatus::Scheduled], true);
            if (! $startable) {
                throw BroadcastNotAllowed::because('already_started');
            }
            if ($row->tested_at === null) {
                throw BroadcastNotAllowed::because('not_tested');
            }

            $now = now();
            $rows = [];
            foreach ($reach->eligible as $conversation) {
                $rows[] = ['broadcast_id' => $row->id, 'conversation_id' => $conversation->id, 'status' => BroadcastRecipientStatus::Queued->value, 'skip_reason' => null, 'created_at' => $now, 'updated_at' => $now];
            }
            foreach ($reach->excluded as $conversationId => $reason) {
                $rows[] = ['broadcast_id' => $row->id, 'conversation_id' => $conversationId, 'status' => BroadcastRecipientStatus::Skipped->value, 'skip_reason' => $reason->value, 'created_at' => $now, 'updated_at' => $now];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                InboxBroadcastRecipient::query()->insertOrIgnore($chunk);
            }

            $none = $reach->eligible === [];
            $row->forceFill([
                'status' => $none ? BroadcastStatus::Sent : BroadcastStatus::Sending,
                'started_at' => $now,
                'finished_at' => $none ? $now : null,
                'scheduled_at' => $row->scheduled_at ?? $now,
            ])->save();

            return $row;
        });

        if ($started->status === BroadcastStatus::Sending) {
            self::dispatchChunks($started);
        }

        return $started;
    }

    /** Queue the broadcast's queued recipients in rate-limited chunks. */
    public static function dispatchChunks(InboxBroadcast $broadcast): void
    {
        $size = config('inbox_broadcasts.per_second', 20);
        $size = is_int($size) && $size > 0 ? $size : 20;
        $ids = InboxBroadcastRecipient::query()
            ->where('broadcast_id', $broadcast->id)
            ->where('status', BroadcastRecipientStatus::Queued->value)
            ->whereNull('written_at')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        foreach (array_chunk($ids, $size) as $n => $chunk) {
            SendBroadcastChunk::dispatch($broadcast->id, $chunk)->delay(now()->addSeconds($n));
        }
    }
}
