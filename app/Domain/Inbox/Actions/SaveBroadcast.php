<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\BroadcastStatus;
use App\Domain\Inbox\Exceptions\BroadcastNotAllowed;
use App\Domain\Inbox\Models\InboxBroadcast;
use App\Domain\Inbox\Services\BroadcastAudience;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Creates a broadcast draft or edits one (F9). Only a draft can be edited (409 otherwise). Choosing a
 * different saved reply clears the test: what goes out must be what a test showed. The audience and the
 * staff-only offer note can change without a new test.
 *
 * @phpstan-import-type AudienceValues from BroadcastAudience
 *
 * @phpstan-type BroadcastValues array{name: string, audience: AudienceValues, saved_reply_id: int|null, offer_note: string|null, offer_valid_until: Carbon|null}
 */
final readonly class SaveBroadcast
{
    /** @param  BroadcastValues  $values */
    public function handle(?InboxBroadcast $broadcast, array $values, ?int $userId): InboxBroadcast
    {
        return DB::transaction(function () use ($broadcast, $values, $userId): InboxBroadcast {
            if ($broadcast === null) {
                return InboxBroadcast::query()->create([
                    ...$values,
                    'status' => BroadcastStatus::Draft,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
            }

            /** @var InboxBroadcast $row */
            $row = InboxBroadcast::query()->lockForUpdate()->findOrFail($broadcast->id);
            if ($row->status !== BroadcastStatus::Draft) {
                throw BroadcastNotAllowed::because('not_draft');
            }
            $replyChanged = $row->saved_reply_id !== $values['saved_reply_id'];
            $row->fill([...$values, 'updated_by' => $userId]);
            if ($replyChanged) {
                $row->forceFill(['tested_at' => null, 'tested_by' => null]);
            }
            $row->save();

            return $row;
        });
    }
}
