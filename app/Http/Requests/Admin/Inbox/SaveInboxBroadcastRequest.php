<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Actions\SaveBroadcast;
use App\Domain\Inbox\Models\InboxBroadcast;
use App\Http\Requests\ApiFormRequest;

/**
 * `POST /inbox/broadcasts` and `PUT /inbox/broadcasts/{broadcast}` — a broadcast draft (F9). Needs
 * marketing.send_campaigns AND inbox.reply (InboxBroadcastPolicy): a broadcast is a campaign sent into
 * customers' chats. The whole composer is sent. `name` is for staff only. `saved_reply_id` may be empty in a
 * draft; when set it must be shared and not archived. `offer_note` / `offer_valid_until` (Dhaka wall-clock
 * time) are a note for staff and the AI — stored only, no discount is created.
 *
 * @phpstan-import-type BroadcastValues from SaveBroadcast
 */
final class SaveInboxBroadcastRequest extends ApiFormRequest
{
    use InboxBroadcastAudienceRules;

    public function authorize(): bool
    {
        $broadcast = $this->route('broadcast');

        return $broadcast instanceof InboxBroadcast
            ? ($this->user()?->can('update', $broadcast) ?? false)
            : ($this->user()?->can('create', InboxBroadcast::class) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Staff only — never sent to a customer. */
            'name' => ['required', 'string', 'max:120'],
            ...$this->audienceRules(),
            /** The shared saved reply that is sent (blanks filled per recipient on the server). */
            'saved_reply_id' => ['present', 'nullable', 'integer', $this->replyRule()],
            /** What the AI and staff will honour, until when. A note only. */
            'offer_note' => ['present', 'nullable', 'string', 'max:500'],
            /** Dhaka wall-clock time, `Y-m-d H:i` or `Y-m-d\TH:i`. */
            'offer_valid_until' => ['present', 'nullable', 'date_format:Y-m-d H:i,Y-m-d\TH:i'],
        ];
    }

    /** @return BroadcastValues */
    public function values(): array
    {
        $note = $this->input('offer_note');
        $note = is_string($note) ? trim($note) : '';

        return [
            'name' => trim((string) $this->string('name')),
            'audience' => $this->audience(),
            'saved_reply_id' => $this->replyId(),
            'offer_note' => $note === '' ? null : $note,
            'offer_valid_until' => $this->dhakaInstant('offer_valid_until'),
        ];
    }
}
