<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Models\InboxBroadcast;
use App\Http\Requests\ApiFormRequest;

/**
 * `POST /inbox/broadcasts/reach` — the composer's live count and sample preview (F9). Reads only; inbox.view.
 * The same audience fields as the save request. `saved_reply_id` (optional) fills the reply in for the
 * first recipient as the phone preview; `broadcast_id` leaves that broadcast's own rows out of "recently
 * broadcast".
 */
final class InboxBroadcastReachRequest extends ApiFormRequest
{
    use InboxBroadcastAudienceRules;

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', InboxBroadcast::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->audienceRules(),
            'saved_reply_id' => ['nullable', 'integer'],
            'broadcast_id' => ['nullable', 'integer'],
        ];
    }

    public function broadcastId(): ?int
    {
        $id = $this->input('broadcast_id');

        return is_numeric($id) ? (int) $id : null;
    }
}
